<?php
require_once __DIR__ . '/lib/db.php';

$pdo = get_pdo();

/*
|-------------------------------------------------
| AMBIL ADMIN / SUPERVISOR SEBAGAI PEMBUAT
|-------------------------------------------------
*/
$assignerId = $pdo->query("
  SELECT id FROM users
  WHERE role IN ('admin','supervisor')
  ORDER BY id ASC LIMIT 1
")->fetchColumn();

if (!$assignerId) {
  die('❌ Tidak ada admin / supervisor');
}

/*
|-------------------------------------------------
| AMBIL KARYAWAN
|-------------------------------------------------
*/
$karyawan = $pdo->query("
  SELECT id FROM users
  WHERE role='karyawan' AND is_active=1
")->fetchAll(PDO::FETCH_COLUMN);

if (count($karyawan) < 1) {
  die('❌ Tidak ada karyawan');
}

/*
|-------------------------------------------------
| PREPARED STATEMENTS
|-------------------------------------------------
*/
$insSchedule = $pdo->prepare("
  INSERT INTO scheduled_overtime
  (assigner_id, title, message, start_time, end_time, hours, immediate, status, created_at)
  VALUES (?, ?, ?, ?, ?, ?, 0, 'OPEN', ?)
");

$insAssign = $pdo->prepare("
  INSERT INTO scheduled_overtime_assignments
  (schedule_id, user_id, included, created_at)
  VALUES (?, ?, ?, ?)
");

$insOver = $pdo->prepare("
  INSERT INTO overtime_requests
  (user_id, start_time, end_time, status, approved_by, approved_at, reason, total_hours, created_at)
  VALUES (?, ?, ?, 'APPROVED', ?, ?, ?, ?, ?)
");

/*
|-------------------------------------------------
| BUAT JADWAL LEMBUR (±12 JADWAL)
|-------------------------------------------------
*/
$totalSchedule = 0;
$totalAssign   = 0;

for ($i = 1; $i <= 12; $i++) {

  // tanggal acak November
  $day = rand(1, 30);
  $date = sprintf('2025-11-%02d', $day);

  // jam lembur
  $startHour = rand(17, 19);
  $hours = rand(1, 4);
  $start = "$date $startHour:00:00";
  $end   = date('Y-m-d H:i:s', strtotime("$start +$hours hours"));

  $createdAt = "$date " . rand(9,16) . ":" . rand(0,59) . ":00";

  $title = "Lembur Operasional #$i";
  $msg   = "Kegiatan lembur operasional tanggal $date";

  // insert scheduled_overtime
  $insSchedule->execute([
    $assignerId,
    $title,
    $msg,
    $start,
    $end,
    $hours,
    $createdAt
  ]);

  $scheduleId = (int)$pdo->lastInsertId();
  $totalSchedule++;

  // tentukan peserta (60% – 100%)
  shuffle($karyawan);
  $take = rand(
    (int)(count($karyawan) * 0.6),
    count($karyawan)
  );
  $participants = array_slice($karyawan, 0, $take);

  foreach ($participants as $uid) {
    // 10% dikeluarkan dari jadwal
    $included = (rand(1,100) <= 90) ? 1 : 0;

    $insAssign->execute([
      $scheduleId,
      $uid,
      $included,
      $createdAt
    ]);
    $totalAssign++;

    // hanya buat overtime_requests jika included=1
    if ($included) {
      $reason = "Jadwal lembur supervisor (schedule_id=$scheduleId)";
      $insOver->execute([
        $uid,
        $start,
        $end,
        $assignerId,
        $createdAt,
        $reason,
        $hours,
        $createdAt
      ]);
    }
  }
}

echo "<h3>✅ Seeder lembur November selesai</h3>";
echo "<ul>";
echo "<li>Jadwal lembur dibuat: <b>$totalSchedule</b></li>";
echo "<li>Assignment karyawan: <b>$totalAssign</b></li>";
echo "</ul>";
