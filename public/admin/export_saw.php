<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';

$pdo = get_pdo();
$period = $_GET['period'] ?? (new DateTime('now'))->format('Y-m');
$format = $_GET['format'] ?? 'csv';

// Ambil info periode
$stmtPeriod = $pdo->prepare("SELECT description, status, created_at, closed_at FROM evaluation_periods WHERE period=?");
$stmtPeriod->execute([$period]);
$periodInfo = $stmtPeriod->fetch();

if (!$periodInfo) {
  http_response_code(404);
  echo "Periode $period tidak ditemukan. Buat dulu di sistem.";
  exit;
}

// Ambil hasil SAW per karyawan
$stmt = $pdo->prepare("SELECT s.rank, u.name, u.jobdesk, s.score, s.is_best
  FROM saw_results s
  JOIN users u ON u.id=s.employee_id
  WHERE s.period=?
  ORDER BY s.rank ASC");
$stmt->execute([$period]);
$rows = $stmt->fetchAll();

if (!$rows) {
  http_response_code(404);
  echo "Data SAW untuk periode $period tidak ditemukan. Hitung dulu.";
  exit;
}

if ($format === 'csv') {
  $filename = "rekap_saw_$period.csv";
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $filename . '"');
  $out = fopen('php://output', 'w');

  // Info periode
  fputcsv($out, ['Periode', $period]);
  fputcsv($out, ['Deskripsi', $periodInfo['description'] ?: '-']);
  fputcsv($out, ['Status', $periodInfo['status']]);
  fputcsv($out, ['Dibuat', $periodInfo['created_at']]);
  fputcsv($out, ['Ditutup', $periodInfo['closed_at'] ?: '-']);
  fputcsv($out, []); // baris kosong

  // Header data karyawan
  fputcsv($out, ['Rank', 'Nama', 'Jobdesk', 'Skor', 'Terbaik']);

  // Data karyawan
  foreach ($rows as $r) {
    fputcsv($out, [
      $r['rank'],
      $r['name'],
      $r['jobdesk'],
      number_format((float)$r['score'], 4, '.', ''), // 4 desimal
      $r['is_best'] ? 'YA' : '-'
    ]);
  }
  fclose($out);
  exit;
} elseif ($format === 'xls') {
  $filename = "rekap_saw_$period.xls";
  header("Content-Type: application/vnd.ms-excel; charset=utf-8");
  header("Content-Disposition: attachment; filename=\"$filename\"");

  echo "<table border='1'>";
  echo "<tr><th colspan='5'>Rekap SAW Periode " . htmlspecialchars($period) . "</th></tr>";
  echo "<tr><th>Deskripsi</th><td colspan='4'>" . htmlspecialchars($periodInfo['description'] ?: '-') . "</td></tr>";
  echo "<tr><th>Status</th><td colspan='4'>" . htmlspecialchars($periodInfo['status']) . "</td></tr>";
  echo "<tr><th>Dibuat</th><td colspan='4'>" . htmlspecialchars($periodInfo['created_at']) . "</td></tr>";
  echo "<tr><th>Ditutup</th><td colspan='4'>" . htmlspecialchars($periodInfo['closed_at'] ?: '-') . "</td></tr>";
  echo "<tr></tr>"; // baris kosong

  // Header data karyawan
  echo "<tr><th>Rank</th><th>Nama</th><th>Jobdesk</th><th>Skor</th><th>Terbaik</th></tr>";

  // Data karyawan
  foreach ($rows as $r) {
    echo "<tr>";
    echo "<td>" . (int)$r['rank'] . "</td>";
    echo "<td>" . htmlspecialchars($r['name']) . "</td>";
    echo "<td>" . htmlspecialchars($r['jobdesk']) . "</td>";
    echo "<td>" . number_format((float)$r['score'], 4, '.', '') . "</td>";
    echo "<td>" . ($r['is_best'] ? 'YA' : '-') . "</td>";
    echo "</tr>";
  }

  echo "</table>";
  exit;
} else {
  http_response_code(400);
  echo "Format tidak didukung. Gunakan csv atau xls.";
  exit;
}
