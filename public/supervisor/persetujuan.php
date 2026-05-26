<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['supervisor', 'admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';

$pdo = get_pdo();
$settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch();

// Baca konfigurasi foonte untuk flag notify_on_approval
$cfg = require __DIR__ . '/../../config/config.php';
$foonteCfg = $cfg['foonte'] ?? [];
$notifyOnApproval = !empty($foonteCfg['notify_on_approval']); // pastikan ini true jika ingin mengirim WA

// Kirim WA via Fonnte — versi verbose (mengembalikan array) dan tanpa suppression operator
function sendWA_verbose(string $targetRaw, string $message): array
{
  $cfg = require __DIR__ . '/../../config/config.php';
  $gw  = $cfg['foonte'] ?? [];
  if (empty($gw['enabled'])) return ['ok' => false, 'reason' => 'gateway_disabled'];

  $apiKey  = $gw['api_key'] ?? '';
  $baseUrl = $gw['base_url'] ?? 'https://api.fonnte.com/send';
  if ($apiKey === '') return ['ok' => false, 'reason' => 'no_api_key'];

  // Normalisasi nomor (opsional)
  $target = preg_replace('/\D+/', '', $targetRaw);
  if ($target !== '' && $target[0] === '0') {
    $target = '62' . substr($target, 1);
  }

  $ch = curl_init();
  curl_setopt_array($ch, [
    CURLOPT_URL => $baseUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => [
      'target'  => $target,
      'message' => $message
    ],
    CURLOPT_HTTPHEADER => [
      'Authorization: ' . $apiKey
    ],
    CURLOPT_TIMEOUT => 15
  ]);
  $resp = curl_exec($ch);
  $err  = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

  /** @noinspection PhpDeprecationInspection */
  if (function_exists('curl_close')) curl_close($ch);

  $result = [
    'ok' => false,
    'http' => $code,
    'error' => $err,
    'response' => (string)$resp,
    'reason' => null,
  ];

  if ($err) {
    $result['reason'] = 'curl_error';
    error_log("[FONNTE] CURL error: {$err}");
    return $result;
  }

  if ($code < 200 || $code >= 300) {
    $result['reason'] = 'http_error';
    error_log("[FONNTE] HTTP {$code} RESP=" . substr((string)$resp, 0, 1000));
    return $result;
  }

  $json = json_decode((string)$resp, true);
  $ok = (is_array($json) && (
    (isset($json['status']) && strtolower((string)$json['status']) === 'success') ||
    (isset($json['detail']) && stripos((string)$json['detail'], 'success') !== false) ||
    (!empty($json['id']) && is_array($json['id'])) ||
    (isset($json['process']) && in_array(strtolower((string)$json['process']), ['pending', 'queue', 'queued', 'success', 'sent'], true))
  ));

  $result['ok'] = $ok;
  $result['reason'] = $ok ? 'ok' : 'unexpected_response';

  if (!$ok) {
    error_log("[FONNTE] Unexpected response: " . substr((string)$resp, 0, 1000));
  }

  return $result;
}

/**
 * Handle aksi Approve/Reject via POST untuk tiga jenis:
 * - overtime (lembur) -> tabel overtime_requests
 * - permission (ijin per-jam) -> tabel permission_requests
 * - leave (cuti) -> tabel leave_requests
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();
  $action = $_POST['action'] ?? '';
  $id = (int)($_POST['id'] ?? 0);
  $type = $_POST['type'] ?? ''; // expected: overtime|permission|leave

  if ($id > 0 && in_array($action, ['approve', 'reject'], true) && in_array($type, ['overtime', 'permission', 'leave'], true)) {
    // helper to send WA only when enabled and log failure
    $notify_user = function ($userId, $msg) use ($pdo, $notifyOnApproval) {
      if (!$notifyOnApproval) return ['ok' => false, 'reason' => 'notify_disabled'];
      $usr = $pdo->prepare("SELECT phone FROM users WHERE id=? LIMIT 1");
      $usr->execute([$userId]);
      $emp = $usr->fetch();
      if (!$emp || empty($emp['phone'])) {
        return ['ok' => false, 'reason' => 'no_phone'];
      }
      $res = sendWA_verbose((string)$emp['phone'], $msg);
      if (!$res['ok']) {
        error_log("WA notify failed for user {$userId}: " . json_encode($res));
      }
      return $res;
    };

    if ($action === 'approve') {
      if ($type === 'overtime') {
        // Ambil request PENDING
        $st = $pdo->prepare("SELECT * FROM overtime_requests WHERE id=? AND status='PENDING' LIMIT 1");
        $st->execute([$id]);
        if ($row = $st->fetch()) {
          $start = new DateTime($row['start_time']);
          $end   = new DateTime($row['end_time']);

          // Jam pulang dipadankan ke tanggal start_time
          $jp = $settings['jam_pulang'] ?? '17:00:00';
          $jpDateTime = DateTime::createFromFormat('Y-m-d H:i:s', $start->format('Y-m-d') . ' ' . $jp);
          if (!$jpDateTime) {
            $jpDateTime = clone $start;
          }

          // Mulai lembur efektif
          $effectiveStart = ($start > $jpDateTime) ? $start : $jpDateTime;
          $hours = 0;
          if ($end > $effectiveStart) {
            $hours = ($end->getTimestamp() - $effectiveStart->getTimestamp()) / 3600;
          }
          $minHours = (float)($settings['lembur_min_jam'] ?? 1.0);
          if ($hours < $minHours) $hours = 0;
          $hours = round($hours, 2);

          // Update status dan total_hours
          $up = $pdo->prepare("UPDATE overtime_requests SET status='APPROVED', approved_by=?, approved_at=NOW(), total_hours=? WHERE id=? AND status='PENDING'");
          $up->execute([$_SESSION['user']['id'], $hours, $id]);

          // Kirim WA ke karyawan (hanya jika notify diaktifkan dan nomor ada)
          $msg = "Pengajuan lembur Anda disetujui.\n" .
            "- Mulai: " . $start->format('Y-m-d H:i:s') . "\n" .
            "- Selesai: " . $end->format('Y-m-d H:i:s') . "\n" .
            "- Jam dihitung: " . $hours . " jam";

          $notifyRes = $notify_user($row['user_id'], $msg);
          $q = $notifyRes['ok'] ? 'sent' : ($notifyRes['reason'] ?? 'failed');

          header('Location: persetujuan.php?ok=approved&type=overtime&notify=' . urlencode($q));
          exit;
        } else {
          header('Location: persetujuan.php?err=NotFoundOrNotPending&type=overtime');
          exit;
        }
      } elseif ($type === 'permission') {
        // IJIN per-jam (permission_requests)
        $st = $pdo->prepare("SELECT * FROM permission_requests WHERE id=? AND status='PENDING' LIMIT 1");
        $st->execute([$id]);
        if ($row = $st->fetch()) {
          $start = new DateTime($row['start_time']);
          $end   = new DateTime($row['end_time']);
          $hours = 0;
          if ($end > $start) {
            $hours = round(($end->getTimestamp() - $start->getTimestamp()) / 3600, 2);
          }

          $up = $pdo->prepare("UPDATE permission_requests SET status='APPROVED', approved_by=?, approved_at=NOW() WHERE id=? AND status='PENDING'");
          $up->execute([$_SESSION['user']['id'], $id]);

          $msg = "Pengajuan ijin Anda disetujui.\n" .
            "- Mulai: " . $start->format('Y-m-d H:i') . "\n" .
            "- Selesai: " . $end->format('Y-m-d H:i') . "\n" .
            "- Lama: " . $hours . " jam";

          $notifyRes = $notify_user($row['user_id'], $msg);
          $q = $notifyRes['ok'] ? 'sent' : ($notifyRes['reason'] ?? 'failed');

          header('Location: persetujuan.php?ok=approved&type=permission&notify=' . urlencode($q));
          exit;
        } else {
          header('Location: persetujuan.php?err=NotFoundOrNotPending&type=permission');
          exit;
        }
      } else { // leave (cuti)
        $st = $pdo->prepare("SELECT * FROM leave_requests WHERE id=? AND status='PENDING' LIMIT 1");
        $st->execute([$id]);
        if ($row = $st->fetch()) {
          $up = $pdo->prepare("UPDATE leave_requests SET status='APPROVED', approved_by=?, approved_at=NOW() WHERE id=? AND status='PENDING'");
          $up->execute([$_SESSION['user']['id'], $id]);

          $msg = "Pengajuan cuti Anda disetujui.\n" .
            "- Mulai: " . $row['start_date'] . "\n" .
            "- Selesai: " . $row['end_date'];

          $notifyRes = $notify_user($row['user_id'], $msg);
          $q = $notifyRes['ok'] ? 'sent' : ($notifyRes['reason'] ?? 'failed');

          header('Location: persetujuan.php?ok=approved&type=leave&notify=' . urlencode($q));
          exit;
        } else {
          header('Location: persetujuan.php?err=NotFoundOrNotPending&type=leave');
          exit;
        }
      }
    } else { // reject
      if ($type === 'overtime') {
        $up = $pdo->prepare("UPDATE overtime_requests SET status='REJECTED', approved_by=?, approved_at=NOW() WHERE id=? AND status='PENDING'");
        $up->execute([$_SESSION['user']['id'], $id]);
        $st = $pdo->prepare("SELECT orq.*, u.phone FROM overtime_requests orq JOIN users u ON u.id=orq.user_id WHERE orq.id=? LIMIT 1");
        $st->execute([$id]);
        if ($row = $st->fetch()) {
          $msg = "Pengajuan lembur Anda ditolak.\n- Mulai: {$row['start_time']}\n- Selesai: {$row['end_time']}";
          $notifyRes = $notify_user($row['user_id'], $msg);
          $q = $notifyRes['ok'] ? 'sent' : ($notifyRes['reason'] ?? 'failed');

          header('Location: persetujuan.php?ok=rejected&type=overtime&notify=' . urlencode($q));
          exit;
        }
        header('Location: persetujuan.php?ok=rejected&type=overtime');
        exit;
      } elseif ($type === 'permission') {
        $up = $pdo->prepare("UPDATE permission_requests SET status='REJECTED', approved_by=?, approved_at=NOW() WHERE id=? AND status='PENDING'");
        $up->execute([$_SESSION['user']['id'], $id]);
        $st = $pdo->prepare("SELECT pr.*, u.phone FROM permission_requests pr JOIN users u ON u.id=pr.user_id WHERE pr.id=? LIMIT 1");
        $st->execute([$id]);
        if ($row = $st->fetch()) {
          $msg = "Pengajuan ijin Anda ditolak.\n- Mulai: {$row['start_time']}\n- Selesai: {$row['end_time']}";
          $notifyRes = $notify_user($row['user_id'], $msg);
          $q = $notifyRes['ok'] ? 'sent' : ($notifyRes['reason'] ?? 'failed');

          header('Location: persetujuan.php?ok=rejected&type=permission&notify=' . urlencode($q));
          exit;
        }
        header('Location: persetujuan.php?ok=rejected&type=permission');
        exit;
      } else { // leave
        $up = $pdo->prepare("UPDATE leave_requests SET status='REJECTED', approved_by=?, approved_at=NOW() WHERE id=? AND status='PENDING'");
        $up->execute([$_SESSION['user']['id'], $id]);
        $st = $pdo->prepare("SELECT lr.*, u.phone FROM leave_requests lr JOIN users u ON u.id=lr.user_id WHERE lr.id=? LIMIT 1");
        $st->execute([$id]);
        if ($row = $st->fetch()) {
          $msg = "Pengajuan cuti Anda ditolak.\n- Mulai: {$row['start_date']}\n- Selesai: {$row['end_date']}";
          $notifyRes = $notify_user($row['user_id'], $msg);
          $q = $notifyRes['ok'] ? 'sent' : ($notifyRes['reason'] ?? 'failed');

          header('Location: persetujuan.php?ok=rejected&type=leave&notify=' . urlencode($q));
          exit;
        }
        header('Location: persetujuan.php?ok=rejected&type=leave');
        exit;
      }
    }
  }
  header('Location: persetujuan.php?err=BadRequest');
  exit;
}

// Ambil list pending dari tiga sumber dan gabungkan
$sql = "
  SELECT 'overtime' AS source_type, orq.id, orq.user_id, u.name AS uname, orq.start_time AS s_time, orq.end_time AS e_time, orq.reason AS reason, orq.created_at
  FROM overtime_requests orq
  JOIN users u ON u.id=orq.user_id
  WHERE orq.status='PENDING'
  UNION ALL
  SELECT 'permission' AS source_type, pr.id, pr.user_id, u2.name AS uname, pr.start_time AS s_time, pr.end_time AS e_time, pr.reason AS reason, pr.created_at
  FROM permission_requests pr
  JOIN users u2 ON u2.id=pr.user_id
  WHERE pr.status='PENDING'
  UNION ALL
  SELECT 'leave' AS source_type, lr.id, lr.user_id, u3.name AS uname, lr.start_date AS s_time, lr.end_date AS e_time, lr.notes AS reason, lr.created_at
  FROM leave_requests lr
  JOIN users u3 ON u3.id=lr.user_id
  WHERE lr.status='PENDING'
  ORDER BY created_at DESC
";
$rows = $pdo->query($sql)->fetchAll();

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';

// Notifikasi hasil aksi
if (!empty($_GET['ok'])) {
  $typeParam = $_GET['type'] ?? '';
  $notifyQ = $_GET['notify'] ?? '';
  $txt = $_GET['ok'] === 'approved' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.';
  if ($typeParam) $txt .= " (" . htmlspecialchars(strtoupper($typeParam)) . ")";
  if ($notifyQ) $txt .= " Notifikasi: " . htmlspecialchars($notifyQ);
  echo "<script>window.addEventListener('DOMContentLoaded',()=>{ Swal.fire('Sukses', " . json_encode($txt) . ", 'success'); });</script>";
} elseif (!empty($_GET['err'])) {
  echo "<script>window.addEventListener('DOMContentLoaded',()=>{ Swal.fire('Gagal', " . json_encode($_GET['err']) . ", 'error'); });</script>";
}
?>
<h4>Persetujuan Ijin & Lembur</h4>

<?php if (!$rows): ?>
  <div class="alert alert-info">Tidak ada pengajuan pending.</div>
<?php endif; ?>

<table class="table table-sm align-middle">
  <thead>
    <tr>
      <th>Jenis</th>
      <th>Karyawan</th>
      <th>Mulai</th>
      <th>Selesai</th>
      <th>Alasan</th>
      <th style="width:260px">Aksi</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td>
          <?php
          if ($r['source_type'] === 'overtime') echo 'Lembur';
          elseif ($r['source_type'] === 'permission') echo 'Ijin';
          else echo 'Cuti';
          ?>
        </td>
        <td><?= htmlspecialchars($r['uname']) ?></td>
        <td><?= htmlspecialchars($r['s_time']) ?></td>
        <td><?= htmlspecialchars($r['e_time']) ?></td>
        <td><?= htmlspecialchars($r['reason']) ?></td>
        <td>
          <form method="post" class="d-inline form-approve">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="type" value="<?= htmlspecialchars($r['source_type']) ?>">
            <input type="hidden" name="action" value="approve">
            <button type="submit" class="btn btn-success btn-sm">Setujui</button>
          </form>

          <form method="post" class="d-inline form-reject">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="type" value="<?= htmlspecialchars($r['source_type']) ?>">
            <input type="hidden" name="action" value="reject">
            <button type="submit" class="btn btn-danger btn-sm">Tolak</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<script>
  // Intersep submit form untuk SweetAlert konfirmasi
  function bindSwalConfirm(selector, opts) {
    document.querySelectorAll(selector).forEach(form => {
      form.addEventListener('submit', function(e) {
        e.preventDefault();
        Swal.fire({
          title: opts.title,
          text: opts.text || '',
          icon: opts.icon || 'question',
          showCancelButton: true,
          confirmButtonText: opts.confirmText || 'Ya',
          cancelButtonText: opts.cancelText || 'Batal',
          confirmButtonColor: opts.confirmColor || '#198754', // Bootstrap green
          cancelButtonColor: '#6c757d'
        }).then(res => {
          if (res.isConfirmed) {
            form.submit();
          }
        });
      });
    });
  }

  bindSwalConfirm('.form-approve', {
    title: 'Setujui pengajuan ini?',
    text: 'Tindakan ini akan menyetujui pengajuan dan mengirim notifikasi kepada karyawan.',
    icon: 'question',
    confirmText: 'Setujui',
    confirmColor: '#198754'
  });

  bindSwalConfirm('.form-reject', {
    title: 'Tolak pengajuan ini?',
    text: 'Tindakan ini akan menandai pengajuan sebagai ditolak dan mengirim notifikasi kepada karyawan.',
    icon: 'warning',
    confirmText: 'Tolak',
    confirmColor: '#d33'
  });
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>