<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['karyawan']);
require_once __DIR__ . '/../../lib/db.php';

// include your existing notifier (lib/notify.php) which returns array details
require_once __DIR__ . '/../../lib/notify.php';

$pdo = get_pdo();

// CSRF token
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}

/**
 * Ensure permission_requests table exists (for "ijin" per-jam).
 */
$createPermissionSql = <<<SQL
CREATE TABLE IF NOT EXISTS `permission_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL;
$pdo->exec($createPermissionSql);

/**
 * Small normalizer for phone numbers (so supervisors numbers look consistent)
 */
function normalize_phone($phone, $defaultCountry = '62')
{
  $digits = preg_replace('/\D+/', '', (string)$phone);
  if ($digits === '') return '';
  if (strncmp($digits, $defaultCountry, strlen($defaultCountry)) === 0) return $digits;
  if (isset($digits[0]) && $digits[0] === '0') return $defaultCountry . substr($digits, 1);
  return $digits;
}

/**
 * Wrapper to adapt lib/notify.php send_whatsapp to a normalized array.
 * - If send_whatsapp returns array (new notify.php), pass it through (with some normalization).
 * - If it returns bool (older notify.php), translate to an array with limited info.
 */
function send_whatsapp_wrapper(string $phone, string $message): array
{
  // prefer calling send_whatsapp (expected in lib/notify.php)
  if (function_exists('send_whatsapp')) {
    try {
      $res = send_whatsapp($phone, $message);
    } catch (Throwable $e) {
      error_log("send_whatsapp threw: " . $e->getMessage());
      $res = ['ok' => false, 'http' => 0, 'error' => $e->getMessage(), 'response' => '', 'mode' => 'notify', 'reason' => 'exception'];
    }

    // If notify returns bool, normalize
    if (is_bool($res)) {
      return [
        'ok' => $res,
        'http' => 0,
        'error' => $res ? '' : 'failed',
        'response' => '',
        'mode' => 'notify',
        'reason' => $res ? 'ok' : 'failed_bool'
      ];
    }

    // If it's an array, ensure keys exist
    if (is_array($res)) {
      return [
        'ok' => !empty($res['ok']),
        'http' => isset($res['http']) ? (int)$res['http'] : 0,
        'error' => $res['error'] ?? ($res['err'] ?? ''),
        'response' => $res['response'] ?? '',
        'mode' => $res['mode'] ?? 'notify',
        'reason' => $res['reason'] ?? null,
      ];
    }

    // Unknown return type
    return [
      'ok' => false,
      'http' => 0,
      'error' => 'invalid_response_type',
      'response' => '',
      'mode' => 'notify',
      'reason' => 'invalid_return'
    ];
  }

  // Fallback: no send_whatsapp available
  return [
    'ok' => false,
    'http' => 0,
    'error' => 'no_notify_function',
    'response' => '',
    'mode' => '',
    'reason' => 'no_function'
  ];
}

/**
 * Parse flexible date/time inputs
 */
function parse_date_str($s)
{
  if ($s === '') return false;
  $dt = DateTime::createFromFormat('Y-m-d', $s);
  if ($dt) return $dt;
  $dt = DateTime::createFromFormat('Y-m-d\TH:i', $s);
  if ($dt) return $dt;
  $dt = DateTime::createFromFormat('Y-m-d H:i:s', $s);
  if ($dt) return $dt;
  return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // CSRF
  $token = $_POST['csrf_token'] ?? '';
  if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    header('Location: lembur.php?error=Invalid CSRF token');
    exit;
  }

  $type = trim($_POST['request_type'] ?? 'cuti'); // 'cuti' or 'ijin'
  $reason = trim($_POST['reason'] ?? '');

  if ($type === 'cuti') {
    // Use existing leave_requests table (columns: type, start_date, end_date, notes)
    $startDate = trim($_POST['start_date'] ?? '');
    $endDate   = trim($_POST['end_date'] ?? '');
    if ($startDate === '' || $endDate === '') {
      header('Location: lembur.php?error=Form tidak lengkap');
      exit;
    }
    $startDt = parse_date_str($startDate);
    $endDt   = parse_date_str($endDate);
    if (!$startDt || !$endDt || $endDt < $startDt) {
      header('Location: lembur.php?error=Rentang tanggal cuti tidak valid');
      exit;
    }

    // Insert into existing leave_requests table (uses columns from your DB)
    $stmt = $pdo->prepare("INSERT INTO leave_requests (`user_id`, `type`, `start_date`, `end_date`, `notes`) VALUES (?, 'CUTI', ?, ?, ?)");
    $stmt->execute([
      $_SESSION['user']['id'],
      $startDt->format('Y-m-d'),
      $endDt->format('Y-m-d'),
      $reason !== '' ? $reason : null
    ]);

    $rangeText = $startDt->format('Y-m-d') . " s/d " . $endDt->format('Y-m-d');
    $meta = "Cuti";
  } else {
    // ijin -> store in permission_requests (per-jam)
    $start = trim($_POST['start_time'] ?? '');
    $end   = trim($_POST['end_time'] ?? '');
    if ($start === '' || $end === '') {
      header('Location: lembur.php?error=Form tidak lengkap');
      exit;
    }
    $startDt = parse_date_str($start);
    $endDt   = parse_date_str($end);
    if (!$startDt || !$endDt || $endDt <= $startDt) {
      header('Location: lembur.php?error=Rentang waktu ijin tidak valid');
      exit;
    }

    $stmt = $pdo->prepare("INSERT INTO permission_requests (`user_id`, `start_time`, `end_time`, `reason`) VALUES (?, ?, ?, ?)");
    $stmt->execute([
      $_SESSION['user']['id'],
      $startDt->format('Y-m-d H:i:s'),
      $endDt->format('Y-m-d H:i:s'),
      $reason !== '' ? $reason : null
    ]);

    $seconds = $endDt->getTimestamp() - $startDt->getTimestamp();
    $hours = round($seconds / 3600, 2);
    $rangeText = $startDt->format('Y-m-d H:i') . " sampai " . $endDt->format('Y-m-d H:i');
    $meta = "Ijin ({$hours} jam)";
  }

  // Notify supervisors/admins
  $userName = $_SESSION['user']['name'] ?? 'Karyawan';
  $message = "Pengajuan {$meta} baru:\n- Nama: {$userName}\n- Jenis: {$meta}\n- Rentang: {$rangeText}\n" .
    ($reason !== '' ? "- Alasan: {$reason}\n" : "") . "Mohon ditinjau di menu Persetujuan.";

  // Prepare WA result variables (detailed)
  $cfg = (require __DIR__ . '/../../config/config.php')['foonte'] ?? [];
  $wa_status = 'failed';
  $wa_http = 0;
  $wa_err = '';
  $wa_resp = '';
  $wa_mode = '';
  $wa_reason = '';

  if (empty($cfg['enabled'])) {
    $wa_status = 'disabled';
  } else {
    $recipients = $pdo->query("SELECT id, name, phone FROM users WHERE role IN ('supervisor','admin') AND is_active=1 AND phone IS NOT NULL AND phone <> ''")->fetchAll();
    if (!$recipients) {
      $wa_status = 'no_recipients';
    } else {
      $sentAny = false;
      foreach ($recipients as $rcp) {
        $to = normalize_phone($rcp['phone'], '62');
        if ($to === '') continue;

        // call wrapper which now returns normalized array
        $res = send_whatsapp_wrapper($to, $message);

        if (!empty($res['ok'])) {
          $sentAny = true;
        } else {
          // record first failure details for debugging
          if ($wa_err === '') {
            $wa_http = $res['http'] ?? 0;
            $wa_err  = $res['error'] ?? '';
            $wa_resp = substr($res['response'] ?? '', 0, 160);
            $wa_mode = $res['mode'] ?? '';
            $wa_reason = $res['reason'] ?? '';
          }
          // continue trying other recipients
        }
      }
      $wa_status = $sentAny ? 'sent' : 'failed';
    }
  }

  $qs = ['ok' => 1, 'wa_status' => $wa_status];
  if ($wa_status === 'failed') {
    $qs['http'] = $wa_http;
    $qs['curl'] = $wa_err;
    $qs['mode'] = $wa_mode;
    if ($wa_reason) $qs['reason'] = $wa_reason;
    $qs['resp'] = $wa_resp;
  }
  header('Location: lembur.php?' . http_build_query($qs));
  exit;
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';

$ok        = isset($_GET['ok']) ? (int)$_GET['ok'] : 0;
$wa_status = $_GET['wa_status'] ?? '';
$err       = $_GET['error'] ?? '';

if ($ok === 1) {
  $title = 'Info';
  $msg   = 'Pengajuan berhasil dikirim.';
  if ($wa_status === 'sent')          $msg .= ' Notifikasi WhatsApp terkirim ke Supervisor/Admin.';
  elseif ($wa_status === 'disabled')  $msg .= ' Fitur WhatsApp dimatikan di config.';
  elseif ($wa_status === 'no_recipients') $msg .= ' Tidak ada Supervisor/Admin dengan nomor telepon.';
  else {
    $curl = $_GET['curl'] ?? '';
    $mode = $_GET['mode'] ?? '';
    $resp = $_GET['resp'] ?? '';
    $reason = $_GET['reason'] ?? '';
    $msg .= ' Notifikasi WhatsApp gagal. ';
    if ($reason !== '') $msg .= "Reason=" . htmlspecialchars($reason) . ". ";
    if ($curl !== '') $msg .= "cURL='$curl'. ";
    if ($mode !== '') $msg .= "Mode=$mode. ";
    if ($resp !== '') $msg .= "Resp: " . htmlspecialchars($resp) . " ";
  }
  echo "<script>window.addEventListener('DOMContentLoaded',function(){ Swal.fire(" . json_encode($title) . ", " . json_encode($msg) . ", 'info'); });</script>";
} elseif ($err !== '') {
  echo "<script>window.addEventListener('DOMContentLoaded',function(){ Swal.fire('Gagal', " . json_encode($err) . ", 'error'); });</script>";
}
?>
<h4>Pengajuan Cuti & Ijin</h4>

<form method="post" class="row g-3" id="requestForm">
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
  <div class="col-md-4">
    <label class="form-label">Jenis Pengajuan</label>
    <select name="request_type" id="request_type" class="form-select" required>
      <option value="cuti">Cuti (hari penuh)</option>
      <option value="ijin">Ijin (jam)</option>
    </select>
  </div>

  <div id="cutiFields" class="w-100">
    <div class="col-md-6">
      <label class="form-label">Mulai (tanggal)</label>
      <input type="date" name="start_date" class="form-control">
    </div>
    <div class="col-md-6">
      <label class="form-label">Selesai (tanggal)</label>
      <input type="date" name="end_date" class="form-control">
    </div>
  </div>

  <div id="ijinFields" class="w-100" style="display:none;">
    <div class="col-md-6">
      <label class="form-label">Mulai (waktu)</label>
      <input type="datetime-local" name="start_time" class="form-control">
    </div>
    <div class="col-md-6">
      <label class="form-label">Selesai (waktu)</label>
      <input type="datetime-local" name="end_time" class="form-control">
    </div>
  </div>

  <div class="col-12">
    <label class="form-label">Keterangan / Alasan</label>
    <input type="text" name="reason" class="form-control" placeholder="Opsional">
  </div>

  <div class="col-12">
    <button class="btn btn-primary">Ajukan</button>
  </div>
</form>

<hr>
<h5>Riwayat Pengajuan</h5>
<?php
// fetch cuti (leave_requests) and ijin (permission_requests) to display together
$cutiStmt = $pdo->prepare("SELECT id, 'CUTI' AS jenis, start_date AS start_time, end_date AS end_time, notes AS reason, status, created_at FROM leave_requests WHERE user_id = ? ORDER BY id DESC");
$cutiStmt->execute([$_SESSION['user']['id']]);
$cutis = $cutiStmt->fetchAll();

$ijinStmt = $pdo->prepare("SELECT id, 'IJIN' AS jenis, start_time, end_time, reason, status, created_at FROM permission_requests WHERE user_id = ? ORDER BY id DESC");
$ijinStmt->execute([$_SESSION['user']['id']]);
$ijins = $ijinStmt->fetchAll();
?>
<table class="table table-sm">
  <thead>
    <tr>
      <th>Jenis</th>
      <th>Mulai</th>
      <th>Selesai</th>
      <th>Keterangan</th>
      <th>Status</th>
      <th>Dibuat</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($cutis as $r): ?>
      <tr>
        <td><?= htmlspecialchars($r['jenis']) ?></td>
        <td><?= htmlspecialchars($r['start_time']) ?></td>
        <td><?= htmlspecialchars($r['end_time']) ?></td>
        <td><?= htmlspecialchars($r['reason']) ?></td>
        <td><?= htmlspecialchars($r['status']) ?></td>
        <td><?= htmlspecialchars($r['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>

    <?php foreach ($ijins as $r): ?>
      <tr>
        <td><?= htmlspecialchars($r['jenis']) ?></td>
        <td><?= htmlspecialchars($r['start_time']) ?></td>
        <td><?= htmlspecialchars($r['end_time']) ?></td>
        <td><?= htmlspecialchars($r['reason']) ?></td>
        <td><?= htmlspecialchars($r['status']) ?></td>
        <td><?= htmlspecialchars($r['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<script>
  (function() {
    const sel = document.getElementById('request_type');
    const cuti = document.getElementById('cutiFields');
    const ijin = document.getElementById('ijinFields');

    function toggle() {
      if (sel.value === 'cuti') {
        cuti.style.display = '';
        ijin.style.display = 'none';
        cuti.querySelectorAll('input').forEach(i => i.required = true);
        ijin.querySelectorAll('input').forEach(i => i.required = false);
      } else {
        cuti.style.display = 'none';
        ijin.style.display = '';
        cuti.querySelectorAll('input').forEach(i => i.required = false);
        ijin.querySelectorAll('input').forEach(i => i.required = true);
      }
    }
    sel.addEventListener('change', toggle);
    toggle();
  })();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>