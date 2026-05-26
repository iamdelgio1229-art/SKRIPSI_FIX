<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['supervisor', 'admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';
require_once __DIR__ . '/../../lib/notify.php'; // send_whatsapp(string, string): bool

$pdo = get_pdo();

/**
 * Schema: jadwal lembur tanpa respons dari karyawan
 * - scheduled_overtime: master jadwal
 * - scheduled_overtime_assignments: daftar karyawan yang diikutsertakan (included=1) atau dihapus (included=0)
 */
$pdo->exec(
  <<<'SQL'
CREATE TABLE IF NOT EXISTS `scheduled_overtime` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `assigner_id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `start_time` datetime DEFAULT NULL,
  `end_time` datetime DEFAULT NULL,
  `hours` decimal(6,2) DEFAULT NULL,
  `immediate` tinyint(1) DEFAULT 0,
  `status` enum('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL
);

$pdo->exec(
  <<<'SQL'
CREATE TABLE IF NOT EXISTS `scheduled_overtime_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `schedule_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `included` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_schedule_user` (`schedule_id`,`user_id`),
  KEY `idx_schedule` (`schedule_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL
);

// Load active users for selection
$users = $pdo->query("SELECT id, name, phone, role, is_active FROM users WHERE is_active=1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$userPhones = [];
foreach ($users as $u) {
  $userPhones[(int)$u['id']] = $u['phone'];
}

$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

function app_base_url(): string
{
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
  $dir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
  return rtrim($scheme . '://' . $host . $dir, '/');
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();
  $action = $_POST['action'] ?? '';

  // Create a new schedule and include recipients. Send WA and insert overtime_requests rows.
  if ($action === 'create_schedule') {
    $title = trim($_POST['title'] ?? 'Jadwal Lembur');
    $customMessage = trim($_POST['message'] ?? '');
    $immediate = isset($_POST['immediate']) ? 1 : 0;

    // Date handling
    $start_time = null;
    $end_time = null;
    $hours = null;
    $hoursInput = isset($_POST['hours']) && $_POST['hours'] !== '' ? (float)$_POST['hours'] : null;

    if (!$immediate) {
      $start_raw = trim($_POST['start_time'] ?? '');
      $end_raw = trim($_POST['end_time'] ?? '');
      if ($start_raw === '' || $end_raw === '') {
        header('Location: jadwal_lembur.php?err=' . urlencode('Tanggal/waktu mulai/selesai wajib diisi jika bukan segera'));
        exit;
      }
      $startDt = DateTime::createFromFormat('Y-m-d\TH:i', $start_raw) ?: DateTime::createFromFormat('Y-m-d H:i:s', $start_raw);
      $endDt = DateTime::createFromFormat('Y-m-d\TH:i', $end_raw) ?: DateTime::createFromFormat('Y-m-d H:i:s', $end_raw);
      if (!$startDt || !$endDt || $endDt <= $startDt) {
        header('Location: jadwal_lembur.php?err=' . urlencode('Rentang waktu tidak valid'));
        exit;
      }
      $start_time = $startDt->format('Y-m-d H:i:s');
      $end_time = $endDt->format('Y-m-d H:i:s');
      $hours = $hoursInput !== null ? $hoursInput : round(($endDt->getTimestamp() - $startDt->getTimestamp()) / 3600, 2);
    } else {
      $now = new DateTime('now');
      $start_time = $now->format('Y-m-d H:i:s');
      $hours = $hoursInput ?? 0.0;
      if (!empty($hours) && $hours > 0) {
        $seconds = (int)round($hours * 3600);
        $end_time = (new DateTime())->add(new DateInterval('PT' . $seconds . 'S'))->format('Y-m-d H:i:s');
      } else {
        $end_time = null;
      }
    }

    // Recipients: all or selected
    $recipients = [];
    if (!empty($_POST['recipients_all'])) {
      $rows = $pdo->query("SELECT id FROM users WHERE role='karyawan' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);
      foreach ($rows as $r) $recipients[] = (int)$r;
    } else {
      $sel = $_POST['recipients'] ?? [];
      foreach ($sel as $s) $recipients[] = (int)$s;
    }

    if (empty($recipients)) {
      header('Location: jadwal_lembur.php?err=' . urlencode('Pilih minimal satu penerima'));
      exit;
    }

    // Insert schedule
    $assignerId = (int)($_SESSION['user']['id'] ?? 0);
    $stmt = $pdo->prepare("INSERT INTO scheduled_overtime (assigner_id, title, message, start_time, end_time, hours, immediate, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'OPEN', NOW())");
    $stmt->execute([$assignerId, $title, $customMessage, $start_time, $end_time, $hours, $immediate ? 1 : 0]);
    $schedule_id = (int)$pdo->lastInsertId();

    // Insert assignments, overtime_requests, and send WA
    $insAssign = $pdo->prepare("INSERT INTO scheduled_overtime_assignments (schedule_id, user_id, included) VALUES (?, ?, 1)");
    $insOver = $pdo->prepare("INSERT INTO overtime_requests (user_id, start_time, end_time, status, approved_by, approved_at, reason, total_hours, created_at) VALUES (?, ?, ?, 'APPROVED', ?, NOW(), ?, ?, NOW())");

    $assignerNameStmt = $pdo->prepare("SELECT name FROM users WHERE id=? LIMIT 1");
    $assignerNameStmt->execute([$assignerId]);
    $assignerName = $assignerNameStmt->fetchColumn() ?: 'Supervisor';

    $waBaseTextParts = [];
    if ($title !== '') $waBaseTextParts[] = $title;
    $waBaseTextParts[] = "- Dari: {$assignerName}";
    $waBaseTextParts[] = "- Waktu: " . ($start_time ?: 'Segera') . ($end_time ? " s/d {$end_time}" : '');
    if ($hours !== null) $waBaseTextParts[] = "- Est. jam: " . ($hours ?? 0) . " jam";
    if ($customMessage !== '') {
      $waBaseTextParts[] = "";
      $waBaseTextParts[] = $customMessage;
    }
    $waBaseTextParts[] = "";
    $waBaseTextParts[] = "Anda dijadwalkan lembur. Jika TIDAK BISA, hubungi supervisor Anda.";
    $waMessageBase = implode("\n", $waBaseTextParts);

    $sentCount = 0;
    $firstFailure = null;

    foreach ($recipients as $uid) {
      // assignment row
      try {
        $insAssign->execute([$schedule_id, (int)$uid]);
      } catch (Throwable $e) {
        // continue even if duplicate (unique constraint), we will ensure included later
      }

      // insert overtime_requests
      $reason = 'Jadwal lembur supervisor (schedule_id=' . $schedule_id . ')';
      try {
        $insOver->execute([(int)$uid, $start_time, $end_time, $assignerId, $reason, (float)($hours ?? 0)]);
      } catch (Throwable $e) {
        if ($firstFailure === null) $firstFailure = ['type' => 'db_insert_overtime', 'message' => $e->getMessage()];
      }

      // send WA
      $phone = $userPhones[(int)$uid] ?? null;
      $sendResult = null;
      if ($phone && function_exists('send_whatsapp')) {
        try {
          $sendResult = send_whatsapp((string)$phone, $waMessageBase);
        } catch (Throwable $e) {
          error_log("send_whatsapp error for user {$uid}: " . $e->getMessage());
          $sendResult = false;
        }
      } else {
        $sendResult = false;
      }
      $ok = ($sendResult === true) || (is_array($sendResult) && !empty($sendResult['ok']));
      if ($ok) $sentCount++;
      else if ($firstFailure === null) $firstFailure = ['type' => 'notify_failed', 'user_id' => $uid, 'phone' => $phone ?? null];
    }

    $msg = "Jadwal dibuat (#{$schedule_id}). WA terkirim ke {$sentCount} penerima.";
    if ($firstFailure) $msg .= " Beberapa kegagalan terjadi (cek log).";
    header('Location: jadwal_lembur.php?msg=' . urlencode($msg));
    exit;
  }

  // Remove a user from a schedule (supervisor unchecks a user); also remove their overtime_requests for that schedule
  if ($action === 'remove_user') {
    $schedule_id = (int)($_POST['schedule_id'] ?? 0);
    $user_id = (int)($_POST['user_id'] ?? 0);

    // Mark assignment as included=0
    $pdo->prepare("UPDATE scheduled_overtime_assignments SET included=0 WHERE schedule_id=? AND user_id=?")->execute([$schedule_id, $user_id]);
    // Delete overtime_requests created for this schedule and user
    $reasonPrefix = 'Jadwal lembur supervisor (schedule_id=' . $schedule_id . ')';
    $pdo->prepare("DELETE FROM overtime_requests WHERE user_id=? AND reason LIKE ?")->execute([$user_id, $reasonPrefix . '%']);

    header('Location: jadwal_lembur.php?msg=' . urlencode('Karyawan dihapus dari jadwal'));
    exit;
  }

  // Add a user to a schedule (if previously removed), include=1 and insert overtime_requests
  if ($action === 'add_user') {
    $schedule_id = (int)($_POST['schedule_id'] ?? 0);
    $user_id = (int)($_POST['user_id'] ?? 0);

    // Load schedule details
    $st = $pdo->prepare("SELECT * FROM scheduled_overtime WHERE id=? LIMIT 1");
    $st->execute([$schedule_id]);
    $sched = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sched) {
      header('Location: jadwal_lembur.php?err=' . urlencode('Jadwal tidak ditemukan'));
      exit;
    }

    // Upsert assignment included=1
    $exists = $pdo->prepare("SELECT id FROM scheduled_overtime_assignments WHERE schedule_id=? AND user_id=?");
    $exists->execute([$schedule_id, $user_id]);
    $aid = $exists->fetchColumn();
    if ($aid) {
      $pdo->prepare("UPDATE scheduled_overtime_assignments SET included=1 WHERE id=?")->execute([$aid]);
    } else {
      $pdo->prepare("INSERT INTO scheduled_overtime_assignments (schedule_id, user_id, included) VALUES (?, ?, 1)")->execute([$schedule_id, $user_id]);
    }

    // Insert overtime_requests
    $insOver = $pdo->prepare("INSERT INTO overtime_requests (user_id, start_time, end_time, status, approved_by, approved_at, reason, total_hours, created_at) VALUES (?, ?, ?, 'APPROVED', ?, NOW(), ?, ?, NOW())");
    $reason = 'Jadwal lembur supervisor (schedule_id=' . $schedule_id . ')';
    $hours = $sched['hours'] !== null ? (float)$sched['hours'] : 0.0;
    $insOver->execute([$user_id, $sched['start_time'], $sched['end_time'], (int)$sched['assigner_id'], $reason, $hours]);

    // Optionally re-send WA
    $phone = $userPhones[(int)$user_id] ?? null;
    if ($phone && function_exists('send_whatsapp')) {
      $parts = [];
      if (!empty($sched['title'])) $parts[] = $sched['title'];
      $assignerNameStmt = $pdo->prepare("SELECT name FROM users WHERE id=? LIMIT 1");
      $assignerNameStmt->execute([(int)$sched['assigner_id']]);
      $assignerName = $assignerNameStmt->fetchColumn() ?: 'Supervisor';
      $parts[] = "- Dari: {$assignerName}";
      $parts[] = "- Waktu: " . ($sched['start_time'] ?: 'Segera') . ($sched['end_time'] ? " s/d {$sched['end_time']}" : '');
      if ($sched['hours'] !== null) $parts[] = "- Est. jam: {$sched['hours']} jam";
      if (!empty($sched['message'])) {
        $parts[] = "";
        $parts[] = $sched['message'];
      }
      $parts[] = "";
      $parts[] = "Anda dijadwalkan lembur. Jika TIDAK BISA, hubungi supervisor Anda.";
      $waMessage = implode("\n", $parts);
      try {
        send_whatsapp((string)$phone, $waMessage);
      } catch (Throwable $e) { /* ignore */
      }
    }

    header('Location: jadwal_lembur.php?msg=' . urlencode('Karyawan ditambahkan ke jadwal'));
    exit;
  }

  // Update schedule times/hours; also update corresponding overtime_requests total_hours and start/end times
  if ($action === 'update_schedule') {
    $schedule_id = (int)($_POST['schedule_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $immediate = isset($_POST['immediate']) ? 1 : 0;
    $hours = isset($_POST['hours']) && $_POST['hours'] !== '' ? (float)$_POST['hours'] : null;

    $start_time = null;
    $end_time = null;
    if (!$immediate) {
      $start_raw = trim($_POST['start_time'] ?? '');
      $end_raw = trim($_POST['end_time'] ?? '');
      if ($start_raw === '' || $end_raw === '') {
        header('Location: jadwal_lembur.php?err=' . urlencode('Tanggal/waktu mulai/selesai wajib diisi'));
        exit;
      }
      $startDt = DateTime::createFromFormat('Y-m-d\TH:i', $start_raw) ?: DateTime::createFromFormat('Y-m-d H:i:s', $start_raw);
      $endDt = DateTime::createFromFormat('Y-m-d\TH:i', $end_raw) ?: DateTime::createFromFormat('Y-m-d H:i:s', $end_raw);
      if (!$startDt || !$endDt || $endDt <= $startDt) {
        header('Location: jadwal_lembur.php?err=' . urlencode('Rentang waktu tidak valid'));
        exit;
      }
      $start_time = $startDt->format('Y-m-d H:i:s');
      $end_time = $endDt->format('Y-m-d H:i:s');
      if ($hours === null) $hours = round(($endDt->getTimestamp() - $startDt->getTimestamp()) / 3600, 2);
    } else {
      $start_time = (new DateTime('now'))->format('Y-m-d H:i:s');
      if (!empty($hours) && $hours > 0) {
        $seconds = (int)round($hours * 3600);
        $end_time = (new DateTime())->add(new DateInterval('PT' . $seconds . 'S'))->format('Y-m-d H:i:s');
      } else {
        $end_time = null;
      }
    }

    // Update schedule
    $pdo->prepare("UPDATE scheduled_overtime SET title=?, message=?, start_time=?, end_time=?, hours=?, immediate=? WHERE id=?")
      ->execute([$title, $message, $start_time, $end_time, $hours, $immediate ? 1 : 0, $schedule_id]);

    // Update overtime_requests for included users
    $reasonPrefix = 'Jadwal lembur supervisor (schedule_id=' . $schedule_id . ')';
    $updOver = $pdo->prepare("UPDATE overtime_requests SET start_time=?, end_time=?, total_hours=? WHERE reason LIKE ?");
    $updOver->execute([$start_time, $end_time, (float)($hours ?? 0), $reasonPrefix . '%']);

    header('Location: jadwal_lembur.php?msg=' . urlencode('Jadwal diperbarui'));
    exit;
  }
}

// Fetch recent schedules and their assignments
$schedules = $pdo->query("SELECT s.*, u.name AS assigner FROM scheduled_overtime s JOIN users u ON u.id=s.assigner_id ORDER BY s.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<h4>Penjadwalan Lembur (Supervisor)</h4>
<small class="text-muted d-block mb-3">Karyawan tidak perlu merespons via sistem. Jika ada yang tidak bisa lembur, supervisor dapat menghapus (uncheck) dari daftar lembur. Jam lembur masuk perhitungan SAW.</small>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card mb-4">
  <div class="card-header">Buat Jadwal Baru</div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_schedule">

      <div class="mb-3">
        <label class="form-label">Judul</label>
        <input type="text" name="title" class="form-control" placeholder="Contoh: Lembur Pengemasan" value="Jadwal Lembur">
      </div>

      <div class="mb-3">
        <label class="form-label">Pesan (opsional)</label>
        <textarea name="message" class="form-control" rows="3" placeholder="Informasi tambahan untuk penerima"></textarea>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="immediate" name="immediate" value="1" checked>
            <label class="form-check-label" for="immediate">Lembur sekarang (immediate)</label>
          </div>
        </div>
        <div class="col-md-4">
          <label class="form-label">Mulai (jika bukan sekarang)</label>
          <input type="datetime-local" name="start_time" class="form-control" disabled>
        </div>
        <div class="col-md-4">
          <label class="form-label">Selesai (jika bukan sekarang)</label>
          <input type="datetime-local" name="end_time" class="form-control" disabled>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <label class="form-label">Estimasi jam lembur</label>
          <input type="number" step="0.25" name="hours" class="form-control" placeholder="0.00">
          <small class="text-muted">Jika diisi dan immediate, waktu selesai dihitung otomatis.</small>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="rec_all" name="recipients_all" value="1">
            <label class="form-check-label" for="rec_all">Kirim ke semua karyawan</label>
          </div>
        </div>
        <div class="col-md-9">
          <label class="form-label">Atau pilih karyawan</label>
          <select name="recipients[]" class="form-select" multiple size="8">
            <?php foreach ($users as $u): ?>
              <?php if ($u['role'] === 'karyawan' && $u['is_active']): ?>
                <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['name']) ?> <?= $u['phone'] ? '(' . htmlspecialchars($u['phone']) . ')' : '' ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
          <small class="text-muted d-block mt-1">Tekan Ctrl/Cmd untuk memilih beberapa. Jika memilih "Kirim ke semua karyawan", pilihan manual diabaikan.</small>
        </div>
      </div>

      <button class="btn btn-primary">Buat Jadwal & Kirim WA</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">Daftar Jadwal & Kelola Penerima</div>
  <div class="card-body">
    <?php if (!$schedules): ?>
      <p class="text-muted">Belum ada jadwal lembur.</p>
    <?php else: ?>
      <?php foreach ($schedules as $s): ?>
        <?php
        $assignments = $pdo->prepare("SELECT a.*, u.name, u.phone FROM scheduled_overtime_assignments a JOIN users u ON u.id=a.user_id WHERE a.schedule_id=? ORDER BY u.name ASC");
        $assignments->execute([(int)$s['id']]);
        $assRows = $assignments->fetchAll(PDO::FETCH_ASSOC);
        ?>
        <div class="border rounded p-3 mb-4">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div>
              <strong><?= htmlspecialchars($s['title'] ?: 'Jadwal Lembur') ?></strong><br>
              <small class="text-muted">
                Waktu: <?= $s['immediate'] ? 'Segera' : htmlspecialchars(($s['start_time'] ?? '') . ' s/d ' . ($s['end_time'] ?? '')) ?>
                <?php if ($s['hours'] !== null): ?> • Est. jam: <?= htmlspecialchars($s['hours']) ?><?php endif; ?>
              </small><br>
              <small class="text-muted">Dibuat oleh: <?= htmlspecialchars($s['assigner']) ?> • Status: <?= htmlspecialchars($s['status']) ?></small>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#editSched<?= (int)$s['id'] ?>">Edit Jadwal</button>
          </div>

          <div class="collapse" id="editSched<?= (int)$s['id'] ?>">
            <form method="post" class="border rounded p-3 mb-3">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update_schedule">
              <input type="hidden" name="schedule_id" value="<?= (int)$s['id'] ?>">
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Judul</label>
                  <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($s['title'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Mulai</label>
                  <input type="datetime-local" name="start_time" class="form-control" value="<?= $s['start_time'] ? date('Y-m-d\TH:i', strtotime($s['start_time'])) : '' ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Selesai</label>
                  <input type="datetime-local" name="end_time" class="form-control" value="<?= $s['end_time'] ? date('Y-m-d\TH:i', strtotime($s['end_time'])) : '' ?>">
                </div>
              </div>
              <div class="row g-3 mt-2">
                <div class="col-md-2">
                  <label class="form-label">Jam</label>
                  <input type="number" step="0.25" name="hours" class="form-control" value="<?= htmlspecialchars($s['hours'] ?? '') ?>">
                </div>
                <div class="col-md-8">
                  <label class="form-label">Pesan</label>
                  <input type="text" name="message" class="form-control" value="<?= htmlspecialchars($s['message'] ?? '') ?>">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                  <button class="btn btn-primary w-100">Simpan</button>
                </div>
              </div>
              <input type="hidden" name="immediate" value="<?= (int)$s['immediate'] ?>">
            </form>
          </div>

          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead>
                <tr>
                  <th>Nama</th>
                  <th>Phone</th>
                  <th>Termasuk</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($assRows as $a): ?>
                  <tr>
                    <td><?= htmlspecialchars($a['name']) ?></td>
                    <td><?= htmlspecialchars($a['phone'] ?? '-') ?></td>
                    <td><?= $a['included'] ? 'Ya' : 'Tidak' ?></td>
                    <td style="width:180px">
                      <?php if ($a['included']): ?>
                        <form method="post" class="d-inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="remove_user">
                          <input type="hidden" name="schedule_id" value="<?= (int)$s['id'] ?>">
                          <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                          <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus karyawan dari jadwal ini?')">Hapus dari Jadwal</button>
                        </form>
                      <?php else: ?>
                        <form method="post" class="d-inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="add_user">
                          <input type="hidden" name="schedule_id" value="<?= (int)$s['id'] ?>">
                          <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                          <button class="btn btn-sm btn-outline-success">Tambahkan Kembali</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <?php if (!$assRows): ?>
                  <tr>
                    <td colspan="4" class="text-muted text-center">Belum ada penerima untuk jadwal ini</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script>
  // UI helpers
  const recAllEl = document.getElementById('rec_all');
  const recipientsSel = document.querySelector('select[name="recipients[]"]');
  if (recAllEl && recipientsSel) {
    recAllEl.addEventListener('change', function() {
      recipientsSel.disabled = this.checked;
    });
  }
  const immediateEl = document.getElementById('immediate');
  const startInp = document.querySelector('input[name="start_time"]');
  const endInp = document.querySelector('input[name="end_time"]');
  if (immediateEl && startInp && endInp) {
    immediateEl.addEventListener('change', function() {
      const disabled = this.checked;
      startInp.disabled = disabled;
      endInp.disabled = disabled;
    });
  }
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>