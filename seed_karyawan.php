<?php
require_once __DIR__ . '/lib/db.php';

$pdo = get_pdo();

/*
|-------------------------------------------------
| JOBDESK KHUSUS KARYAWAN (SESUI DATA ANDA)
|-------------------------------------------------
*/
$jobdeskList = [
  'Sortir'                 => 18,
  'Timbang'                => 9,
  'Size'                   => 8,
  'Pembekuan - Erbal'      => 3,
  'Pembekuan - Eblas'      => 9,
  'Packing (Tanpa)'        => 3,
];

/*
|-------------------------------------------------
| NAMA KARYAWAN (50 ORANG)
|-------------------------------------------------
*/
$names = [
  'Andi','Budi','Citra','Dewi','Eko','Fajar','Gilang','Hani','Indra','Joko',
  'Kartika','Lukman','Maya','Nina','Oki','Putri','Rizky','Sari','Taufik','Umar',
  'Vina','Wahyu','Yani','Zaki','Aisyah','Bagus','Cahya','Dian','Evi','Farhan',
  'Galih','Hendra','Intan','Jihan','Kevin','Lia','Miko','Naufal','Olin','Pandu',
  'Qori','Rama','Sinta','Tika','Udin','Vito','Wulan','Xenia','Yoga','Zahra'
];

$insert = $pdo->prepare("
  INSERT INTO users (name, role, jobdesk, phone, password_hash)
  VALUES (?, 'karyawan', ?, ?, ?)
");

/*
|-------------------------------------------------
| PASSWORD DEFAULT
|-------------------------------------------------
*/
$plainPassword = '12345';
$passwordHash = password_hash($plainPassword, PASSWORD_BCRYPT);

$indexName = 0;
$totalInsert = 0;

/*
|-------------------------------------------------
| INSERT DATA
|-------------------------------------------------
*/
foreach ($jobdeskList as $jobdesk => $jumlah) {
  for ($i = 0; $i < $jumlah; $i++) {
    $name  = $names[$indexName];
    $phone = '08' . rand(1111111111, 9999999999);

    $insert->execute([
      $name,
      $jobdesk,
      $phone,
      $passwordHash
    ]);

    $indexName++;
    $totalInsert++;
  }
}

echo "<h3>✅ Berhasil insert $totalInsert karyawan</h3>";
echo "<p>Password semua karyawan: <b>12345</b></p>";
