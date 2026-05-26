<?php
declare(strict_types=1);

// Helper library: penjadwalan lembur + acceptance
// - Membuat skema DB
// - Membuat jadwal lembur dan penerima (token per user untuk accept/decline)
// - Memproses respons (accept/decline) dan memasukkan lembur ke overtime_requests (APPROVED) agar masuk SAW
// - Mengirim WA notifikasi dengan tautan accept/decline

function ensure_lembur_schema(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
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

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS `scheduled_overtime_acceptances` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `schedule_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `status` enum('PENDING','ACCEPTED','DECLINED') NOT NULL DEFAULT 'PENDING',
  `notified_at` datetime DEFAULT NULL,
  `responded_at` datetime DEFAULT NULL,
  UNIQUE KEY `uniq_token` (`token`),
  KEY `idx_schedule` (`schedule_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL
    );
}

/**
 * Create schedule and acceptance rows (token per recipient).
 * Returns: ['schedule_id'=>int, 'tokens'=>[userId => token]]
 */
function create_lembur_with_acceptances(
    PDO $pdo,
    int $assignerId,
    ?string $title,
    ?string $message,
    ?string $start_time,
    ?string $end_time,
    ?float $hours,
    bool $immediate,
    array $recipientIds
): array {
    $stmt = $pdo->prepare("INSERT INTO scheduled_overtime (assigner_id, title, message, start_time, end_time, hours, immediate) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$assignerId, $title, $message, $start_time, $end_time, $hours, $immediate ? 1 : 0]);
    $scheduleId = (int)$pdo->lastInsertId();

    $tokens = [];
    $ins = $pdo->prepare("INSERT INTO scheduled_overtime_acceptances (schedule_id, user_id, token, notified_at) VALUES (?, ?, ?, NOW())");
    foreach ($recipientIds as $uid) {
        $uid = (int)$uid;
        $token = bin2hex(random_bytes(16));
        $ins->execute([$scheduleId, $uid, $token]);
        $tokens[$uid] = $token;
    }

    return ['schedule_id' => $scheduleId, 'tokens' => $tokens];
}

/**
 * Respond scheduled overtime by token with 'accept' or 'decline'.
 * If accepted: insert APPROVED overtime_requests to count in SAW.
 */
function respond_lembur_by_token(PDO $pdo, string $token, string $response, ?int $sessionUserId = null): array
{
    $resp = strtolower($response) === 'accept' ? 'ACCEPTED' : 'DECLINED';
    if (!in_array($resp, ['ACCEPTED', 'DECLINED'], true)) {
        return ['ok' => false, 'message' => 'Response invalid'];
    }

    $st = $pdo->prepare("SELECT a.*, s.assigner_id, s.start_time, s.end_time, s.hours, s.id AS schedule_id FROM scheduled_overtime_acceptances a JOIN scheduled_overtime s ON s.id=a.schedule_id WHERE a.token=? LIMIT 1");
    $st->execute([$token]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'message' => 'Token tidak valid'];

    if ($sessionUserId !== null && (int)$row['user_id'] !== (int)$sessionUserId) {
        return ['ok' => false, 'message' => 'Tidak berwenang'];
    }

    if ($row['status'] !== 'PENDING') {
        return ['ok' => false, 'message' => 'Sudah merespons: ' . $row['status'], 'status' => $row['status']];
    }

    $upd = $pdo->prepare("UPDATE scheduled_overtime_acceptances SET status=?, responded_at=NOW() WHERE id=? AND status='PENDING'");
    $upd->execute([$resp, (int)$row['id']]);
    if ($upd->rowCount() !== 1) {
        return ['ok' => false, 'message' => 'Gagal menyimpan respons'];
    }

    if ($resp === 'ACCEPTED') {
        $start_time = $row['start_time'] ?: null;
        $end_time = $row['end_time'] ?: null;
        $hours = $row['hours'] !== null ? (float)$row['hours'] : null;
        if (($hours === null || $hours <= 0) && $start_time && $end_time) {
            try {
                $s = new DateTime($start_time);
                $e = new DateTime($end_time);
                $diff = ($e->getTimestamp() - $s->getTimestamp()) / 3600;
                $hours = round(max(0, $diff), 2);
            } catch (Throwable $e) {
                $hours = 0.0;
            }
        }
        if ($hours === null) $hours = 0.0;

        $ins = $pdo->prepare("INSERT INTO overtime_requests (user_id, start_time, end_time, status, approved_by, approved_at, reason, total_hours, created_at) VALUES (?, ?, ?, 'APPROVED', ?, NOW(), ?, ?, NOW())");
        $reason = 'Jadwal lembur supervisor (schedule_id=' . (int)$row['schedule_id'] . ')';
        $ins->execute([(int)$row['user_id'], $start_time, $end_time, (int)$row['assigner_id'], $reason, (float)$hours]);
    }

    return ['ok' => true, 'message' => 'Respons disimpan', 'status' => $resp];
}

/**
 * Kirim WA notifikasi berisi link accept/decline ke user tertentu
 */
function send_schedule_whatsapp(PDO $pdo, int $userId, string $token, array $schedule, string $baseUrl): bool
{
    // Ambil nomor
    $st = $pdo->prepare("SELECT name, phone FROM users WHERE id=? LIMIT 1");
    $st->execute([$userId]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$u || empty($u['phone'])) return false;

    $title = $schedule['title'] ?? 'Jadwal Lembur';
    $assigner = $schedule['assigner_name'] ?? 'Supervisor';
    $start = !empty($schedule['start_time']) ? (new DateTime($schedule['start_time']))->format('Y-m-d H:i') : 'Segera';
    $end = !empty($schedule['end_time']) ? (new DateTime($schedule['end_time']))->format('Y-m-d H:i') : '';
    $hours = isset($schedule['hours']) ? $schedule['hours'] : '';
    $acceptUrl = rtrim($baseUrl, '/') . '/karyawan/respond_lembur.php?token=' . urlencode($token) . '&action=accept';
    $declineUrl = rtrim($baseUrl, '/') . '/karyawan/respond_lembur.php?token=' . urlencode($token) . '&action=decline';

    $parts = [];
    $parts[] = $title;
    $parts[] = "- Dari: {$assigner}";
    $parts[] = "- Waktu: {$start}" . ($end ? " s/d {$end}" : '');
    if ($hours !== '') $parts[] = "- Est. jam: {$hours} jam";
    $parts[] = "";
    $parts[] = "Jika Anda TIDAK BISA lembur, klik: {$declineUrl}";
    $parts[] = "Jika Anda BISA lembur, klik: {$acceptUrl}";
    $message = implode("\n", $parts);

    // Gunakan fungsi notify Anda (boolean)
    try {
        $ok = send_whatsapp((string)$u['phone'], $message);
        return $ok === true;
    } catch (Throwable $e) {
        error_log("send_whatsapp failed: " . $e->getMessage());
        return false;
    }
}