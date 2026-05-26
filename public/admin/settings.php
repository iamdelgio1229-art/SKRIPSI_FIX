<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';

$pdo = get_pdo();
$settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch();

$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();

  $office_lat = (float)($_POST['office_lat'] ?? 0);
  $office_lng = (float)($_POST['office_lng'] ?? 0);
  $radius     = (int)($_POST['attendance_radius_m'] ?? 100);

  $jam_masuk  = $_POST['jam_masuk'] ?? '08:00:00';
  $jam_pulang = $_POST['jam_pulang'] ?? '17:00:00';
  $batas_telat= (int)($_POST['batas_telat_menit'] ?? 15);
  $min_remain = (int)($_POST['min_remaining_minutes_for_checkin'] ?? 240);
  $lembur_min = (float)($_POST['lembur_min_jam'] ?? 1);
  $lembur_bobot = (float)($_POST['lembur_bobot_per_jam'] ?? 0);

  try {
    if ($settings) {
      $stmt = $pdo->prepare("UPDATE settings SET office_lat=?, office_lng=?, attendance_radius_m=?, jam_masuk=?, jam_pulang=?, batas_telat_menit=?, min_remaining_minutes_for_checkin=?, lembur_min_jam=?, lembur_bobot_per_jam=? WHERE id=?");
      $stmt->execute([$office_lat,$office_lng,$radius,$jam_masuk,$jam_pulang,$batas_telat,$min_remain,$lembur_min,$lembur_bobot,$settings['id']]);
    } else {
      $stmt = $pdo->prepare("INSERT INTO settings (office_lat, office_lng, attendance_radius_m, jam_masuk, jam_pulang, batas_telat_menit, min_remaining_minutes_for_checkin, lembur_min_jam, lembur_bobot_per_jam) VALUES (?,?,?,?,?,?,?,?,?)");
      $stmt->execute([$office_lat,$office_lng,$radius,$jam_masuk,$jam_pulang,$batas_telat,$min_remain,$lembur_min,$lembur_bobot]);
    }
    header('Location: settings.php?msg=Simpan+berhasil');
    exit;
  } catch (Throwable $e) {
    header('Location: settings.php?err='.urlencode($e->getMessage()));
    exit;
  }
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<h4>Pengaturan Lokasi & Jam Kerja</h4>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<form method="post" class="row g-3" id="settingsForm">
  <?= csrf_field() ?>
  <div class="col-12">
    <label class="form-label">Pilih Lokasi Kantor pada Peta</label>
    <div id="map" style="height: 380px; border:1px solid #ccc; border-radius:8px;"></div>
    <small class="text-muted d-block mt-2">
      Geser marker atau klik di area peta untuk menentukan posisi kantor. Gunakan slider untuk mengatur radius.
    </small>
  </div>

  <input type="hidden" name="office_lat" id="office_lat" value="<?= htmlspecialchars($settings['office_lat'] ?? '-6.2') ?>">
  <input type="hidden" name="office_lng" id="office_lng" value="<?= htmlspecialchars($settings['office_lng'] ?? '106.8167') ?>">

  <div class="col-md-4">
    <label class="form-label">Radius Absensi (meter)</label>
    <div class="d-flex align-items-center gap-2">
      <input type="range" min="20" max="1000" step="5" id="radiusSlider" class="form-range flex-grow-1" value="<?= (int)($settings['attendance_radius_m'] ?? 100) ?>">
      <input type="number" name="attendance_radius_m" id="attendance_radius_m" class="form-control" style="max-width:120px"
             value="<?= (int)($settings['attendance_radius_m'] ?? 100) ?>">
    </div>
    <small class="text-muted">Geser slider atau ubah angka (20–1000 m).</small>
  </div>

  <div class="col-md-4">
    <label class="form-label">Jam Masuk</label>
    <input type="time" name="jam_masuk" class="form-control" value="<?= htmlspecialchars($settings['jam_masuk'] ?? '08:00:00') ?>" required>
  </div>
  <div class="col-md-4">
    <label class="form-label">Jam Pulang</label>
    <input type="time" name="jam_pulang" class="form-control" value="<?= htmlspecialchars($settings['jam_pulang'] ?? '17:00:00') ?>" required>
  </div>

  <div class="col-md-3">
    <label class="form-label">Batas Telat (menit)</label>
    <input type="number" name="batas_telat_menit" class="form-control" value="<?= (int)($settings['batas_telat_menit'] ?? 15) ?>" required>
  </div>
  <div class="col-md-3">
    <label class="form-label">Min Sisa Waktu Check-In (menit)</label>
    <input type="number" name="min_remaining_minutes_for_checkin" class="form-control" value="<?= (int)($settings['min_remaining_minutes_for_checkin'] ?? 240) ?>" required>
  </div>
  <div class="col-md-3">
    <label class="form-label">Minimal Lembur (jam)</label>
    <input type="number" step="0.25" name="lembur_min_jam" class="form-control" value="<?= htmlspecialchars($settings['lembur_min_jam'] ?? 1) ?>" required>
  </div>
  <div class="col-md-3">
    <label class="form-label">Bobot Nilai Lembur / Jam (opsional)</label>
    <input type="number" step="0.0001" name="lembur_bobot_per_jam" class="form-control" value="<?= htmlspecialchars($settings['lembur_bobot_per_jam'] ?? 0) ?>">
  </div>

  <div class="col-12 d-flex flex-wrap gap-2 mt-2">
    <button type="button" id="btnMyLocation" class="btn btn-outline-info btn-sm">Gunakan Lokasi Saya</button>
    <button class="btn btn-primary">Simpan Pengaturan</button>
  </div>
</form>

<script>
const initLat = parseFloat(document.getElementById('office_lat').value) || -6.2;
const initLng = parseFloat(document.getElementById('office_lng').value) || 106.8167;
let radiusVal = parseInt(document.getElementById('attendance_radius_m').value) || 100;

const map = L.map('map').setView([initLat, initLng], 16);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 20 }).addTo(map);

// Marker & Circle
let marker = L.marker([initLat, initLng], { draggable: true }).addTo(map).bindPopup('Lokasi Kantor').openPopup();
let circle = L.circle([initLat, initLng], {
  radius: radiusVal,
  color: 'blue',
  weight: 1,
  fillColor: '#4f8bff',
  fillOpacity: 0.15
}).addTo(map);

// Update hidden inputs
function updatePosition(lat, lng) {
  document.getElementById('office_lat').value = lat.toFixed(7);
  document.getElementById('office_lng').value = lng.toFixed(7);
  marker.setLatLng([lat, lng]);
  circle.setLatLng([lat, lng]);
}

// Update radius
function updateRadius(r) {
  radiusVal = r;
  circle.setRadius(radiusVal);
  document.getElementById('attendance_radius_m').value = radiusVal;
  document.getElementById('radiusSlider').value = radiusVal;
}

// Listener marker drag
marker.on('dragend', e => {
  const { lat, lng } = e.target.getLatLng();
  updatePosition(lat, lng);
});

// Klik peta untuk pindah marker
map.on('click', e => {
  updatePosition(e.latlng.lat, e.latlng.lng);
});

// Sinkron slider <-> input number
document.getElementById('radiusSlider').addEventListener('input', e => {
  updateRadius(parseInt(e.target.value));
});
document.getElementById('attendance_radius_m').addEventListener('input', e => {
  let val = parseInt(e.target.value);
  if (isNaN(val)) return;
  if (val < 20) val = 20;
  if (val > 1000) val = 1000;
  updateRadius(val);
});

// Geolocation
document.getElementById('btnMyLocation').addEventListener('click', () => {
  if (!navigator.geolocation) {
    Swal.fire('Error','Browser tidak mendukung geolocation','error');
    return;
  }
  navigator.geolocation.getCurrentPosition(pos => {
    updatePosition(pos.coords.latitude, pos.coords.longitude);
    map.setView([pos.coords.latitude, pos.coords.longitude], 17);
    Swal.fire('Berhasil','Lokasi kantor diset ke posisi Anda saat ini','success');
  }, err => {
    Swal.fire('Gagal','Tidak bisa memperoleh lokasi: '+ err.message,'error');
  }, { enableHighAccuracy: true, timeout: 10000 });
});
</script>

<?php
include __DIR__ . '/../../includes/footer.php';