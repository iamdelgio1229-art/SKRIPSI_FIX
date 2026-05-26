<?php
require_once __DIR__ . '/lib/db.php';

$pdo = get_pdo();

/*
|-------------------------------------------------
| KONFIGURASI
|-------------------------------------------------
*/
$officeLat = 1.427680;
$officeLng = 125.125732;

$jamMasuk  = '08:00:00';
$jamPulang = '17:00:00';

$startDate = new DateTime('2025-11-01');
$endDate   = new DateTime('2025-11-30');

/*
|-------------------------------------------------
| AMBIL SETTING ABSENSI
|-------------------------------------------------
*/
$settings = $pdo->query("SELECT * FROM settings LIMIT 1")->fetch();
$batasTelat = (int)$settings['batas_telat_menit'];
$minRemain  = (int)$settings['min_remaining_minutes_for_checkin'];

/*
|-------------------------------------------------
| AMBIL SEMUA KARYAWAN
|-------------------------------------------------
*/
$users = $pdo->query("SELECT id FROM users WHERE role='karyawan'")
             ->fetchAll(PDO::FETCH_COLUMN);

$insert = $pdo->prepare("
  INSERT INTO attendance
  (user_id, tanggal, checkin_time, checkin_lat, checkin_lng, checkin_status,
   checkout_time, checkout_lat, checkout_lng, checkout_status)
  VALUES (?,?,?,?,?,?,?,?,?,?)
");

$total = 0;

/*
|-------------------------------------------------
| LOOP TANGGAL & USER
|-------------------------------------------------
*/
for ($date = clone $startDate; $date <= $endDate; $date->modify('+1 day')) {
  $tanggal = $date->format('Y-m-d');

  foreach ($users as $uid) {

    // RANDOM KONDISI
    $rand = rand(1, 100);

    // 10% ALPA (datang terlalu siang)
    if ($rand <= 10) {
      $checkinTime = "$tanggal 15:" . rand(0,59) . ":" . rand(0,59);
      $statusIn = 'ALPA';
      $checkoutTime = null;
      $checkoutStatus = null;
    }
    // 30% TERLAMBAT
    elseif ($rand <= 40) {
      $lateMin = rand($batasTelat + 1, $batasTelat + 60);
      $checkinTime = date(
        'Y-m-d H:i:s',
        strtotime("$tanggal $jamMasuk +$lateMin minutes")
      );
      $statusIn = 'LATE';

      $checkoutTime = "$tanggal 17:" . rand(0,30) . ":" . rand(0,59);
      $checkoutStatus = 'OK';
    }
    // 60% ONTIME
    else {
      $earlyMin = rand(0, 10);
      $checkinTime = date(
        'Y-m-d H:i:s',
        strtotime("$tanggal $jamMasuk -$earlyMin minutes")
      );
      $statusIn = 'ONTIME';

      // 15% lupa checkout
      if (rand(1,100) <= 15) {
        $checkoutTime = null;
        $checkoutStatus = null;
      } else {
        $checkoutTime = "$tanggal 17:" . rand(0,15) . ":" . rand(0,59);
        $checkoutStatus = 'OK';
      }
    }

    $insert->execute([
      $uid,
      $tanggal,
      $checkinTime,
      $officeLat,
      $officeLng,
      $statusIn,
      $checkoutTime,
      $checkoutTime ? $officeLat : null,
      $checkoutTime ? $officeLng : null,
      $checkoutStatus
    ]);

    $total++;
  }
}

echo "<h3>✅ Seeder absensi November selesai</h3>";
echo "<p>Total record: <b>$total</b></p>";
