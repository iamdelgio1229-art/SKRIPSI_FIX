<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['karyawan']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/geo.php';

header('Content-Type: application/json');

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$type = $data['type'] ?? '';
$lat = isset($data['lat']) ? (float)$data['lat'] : null;
$lng = isset($data['lng']) ? (float)$data['lng'] : null;

if (!in_array($type, ['checkin', 'checkout'], true) || $lat === null || $lng === null) {
  echo json_encode(['ok' => false, 'message' => 'Bad request']);
  exit;
}

$pdo = get_pdo();
$settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch();
if (!$settings || !$settings['office_lat'] || !$settings['office_lng']) {
  echo json_encode(['ok' => false, 'message' => 'Pengaturan lokasi belum diisi']);
  exit;
}

$officeLat = (float)$settings['office_lat'];
$officeLng = (float)$settings['office_lng'];
$radiusM   = (int)$settings['attendance_radius_m'];

$dist = haversine_distance_m($lat, $lng, $officeLat, $officeLng);
if ($dist > $radiusM) {
  echo json_encode([
    'ok' => false,
    'message' => 'Anda berada di luar radius absensi',
    'distance_m' => round($dist, 2),
    'radius_m' => $radiusM
  ]);
  exit;
}

$user = $_SESSION['user'];
$now = new DateTime('now');                 // timezone sudah di-set di lib/db.php
$todayStr = $now->format('Y-m-d');

// Helper untuk hitung selisih menit total dengan tanda
$diffMinutes = function (DateTime $a, DateTime $b): int {
  return (int) floor(($a->getTimestamp() - $b->getTimestamp()) / 60);
};

// Buat anchor jam masuk/pulang pada tanggal hari ini
$jamMasukToday  = DateTime::createFromFormat('Y-m-d H:i:s', $todayStr . ' ' . ($settings['jam_masuk'] ?? '08:00:00'));
$jamPulangToday = DateTime::createFromFormat('Y-m-d H:i:s', $todayStr . ' ' . ($settings['jam_pulang'] ?? '17:00:00'));

$batasTelat = (int)$settings['batas_telat_menit'];
$minRemain  = (int)$settings['min_remaining_minutes_for_checkin'];

$attSel = $pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND tanggal=? LIMIT 1");
$attSel->execute([$user['id'], $todayStr]);
$rowToday = $attSel->fetch();

if ($type === 'checkin') {
  if ($rowToday && $rowToday['checkin_time']) {
    echo json_encode(['ok' => false, 'message' => 'Sudah check-in']);
    exit;
  }

  // Status check-in: ONTIME/LATE/ALPA
  $status = 'ONTIME';
  if ($now > $jamMasukToday) {
    $lateMin = $diffMinutes($now, $jamMasukToday); // menit keterlambatan total
    $status = ($lateMin > $batasTelat) ? 'LATE' : 'ONTIME';
  }
  // ALPA jika sisa ke jam pulang terlalu singkat
  $remainMin = $diffMinutes($jamPulangToday, $now); // positif jika jam_pulang di depan
  if ($remainMin < $minRemain) {
    $status = 'ALPA';
  }

  if ($rowToday) {
    $upd = $pdo->prepare("UPDATE attendance SET checkin_time=NOW(), checkin_lat=?, checkin_lng=?, checkin_status=? WHERE id=?");
    $upd->execute([$lat, $lng, $status, $rowToday['id']]);
  } else {
    $ins = $pdo->prepare("INSERT INTO attendance (user_id, tanggal, checkin_time, checkin_lat, checkin_lng, checkin_status) VALUES (?,?,?,?,?,?)");
    $ins->execute([$user['id'], $todayStr, $now->format('Y-m-d H:i:s'), $lat, $lng, $status]);
  }

  echo json_encode([
    'ok' => true,
    'message' => "Check-in $status",
    'distance_m' => round($dist, 2),
    'radius_m' => $radiusM
  ]);
  exit;
}

// type === 'checkout'
if ($type === 'checkout') {
  // Checkout boleh maksimal H+1 dari tanggal target record
  // Urutan target: 1) record hari ini jika ada, 2) record kemarin jika tidak ada
  $targetRow = null;
  $targetDateStr = $todayStr;

  if ($rowToday) {
    $targetRow = $rowToday;
    $targetDateStr = $todayStr;
  } else {
    $yesterday = (clone $now)->modify('-1 day');
    $yesterdayStr = $yesterday->format('Y-m-d');
    $attSel->execute([$user['id'], $yesterdayStr]);
    $rowYesterday = $attSel->fetch();
    if ($rowYesterday) {
      $targetRow = $rowYesterday;
      $targetDateStr = $yesterdayStr;
    }
  }

  if (!$targetRow) {
    // Kebijakan sebelumnya membuat baris baru saat checkout; namun lebih aman menolak jika tidak ada record yang wajar ditutup.
    echo json_encode(['ok' => false, 'message' => 'Tidak ditemukan absensi yang bisa di-checkout (hari ini/kemarin).']);
    exit;
  }

  // Batasi H+1: now <= (targetDate + 1 hari)
  $targetDateObj = DateTime::createFromFormat('Y-m-d', $targetDateStr);
  $lastAllowed = (clone $targetDateObj)->modify('+1 day');
  if ($now > $lastAllowed) {
    echo json_encode(['ok' => false, 'message' => 'Batas waktu check-out terlewati untuk tanggal ' . $targetDateStr]);
    exit;
  }

  if (!empty($targetRow['checkout_time'])) {
    echo json_encode(['ok' => false, 'message' => 'Sudah check-out untuk tanggal ' . $targetDateStr]);
    exit;
  }

  // Tentukan status checkout: OK jika sama tanggal, FORGOT jika menutup record bukan di hari yang sama
  $checkoutStatus = ($targetDateStr === $todayStr) ? 'OK' : 'FORGOT';

  $upd = $pdo->prepare("UPDATE attendance SET checkout_time=NOW(), checkout_lat=?, checkout_lng=?, checkout_status=? WHERE id=?");
  $upd->execute([$lat, $lng, $checkoutStatus, $targetRow['id']]);

  echo json_encode([
    'ok' => true,
    'message' => 'Check-out ' . $checkoutStatus . ' untuk tanggal ' . $targetDateStr,
    'distance_m' => round($dist, 2),
    'radius_m' => $radiusM
  ]);
  exit;
}
