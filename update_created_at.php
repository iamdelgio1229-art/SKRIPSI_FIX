<?php
require_once __DIR__ . '/lib/db.php';

$pdo = get_pdo();

/*
|-------------------------------------------------
| SET TANGGAL DASAR: 30 NOVEMBER (TAHUN INI)
|-------------------------------------------------
*/
$year = date('Y'); // tahun sekarang
$baseDate = "$year-10-30";

/*
|-------------------------------------------------
| AMBIL SEMUA ID KARYAWAN
|-------------------------------------------------
*/
$stmt = $pdo->query("SELECT id FROM users WHERE role = 'karyawan'");
$userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

$update = $pdo->prepare("UPDATE users SET created_at = ? WHERE id = ?");

$count = 0;

/*
|-------------------------------------------------
| UPDATE JAM ACAK (07:00 - 17:59)
|-------------------------------------------------
*/
foreach ($userIds as $id) {
    $hour   = rand(7, 17);   // jam kerja
    $minute = rand(0, 59);
    $second = rand(0, 59);

    $createdAt = sprintf(
        '%s %02d:%02d:%02d',
        $baseDate,
        $hour,
        $minute,
        $second
    );

    $update->execute([$createdAt, $id]);
    $count++;
}

echo "<h3>✅ created_at berhasil diubah</h3>";
echo "<p>Total karyawan diupdate: <b>$count</b></p>";
echo "<p>Tanggal: <b>30 November</b>, jam acak</p>";
