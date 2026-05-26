<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['karyawan']);
require_once __DIR__ . '/../../lib/db.php';

$pdo = get_pdo();
$settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch();
$now = new DateTime('now');
$today = $now->format('Y-m-d');

$stmt = $pdo->prepare("SELECT * FROM attendance WHERE user_id = ? AND tanggal = ? LIMIT 1");
$stmt->execute([$_SESSION['user']['id'], $today]);
$att = $stmt->fetch();

// Tentukan status badge tanpa match()
$checkinStatus = $att['checkin_status'] ?? 'Belum Absen';
$checkoutStatus = $att['checkout_status'] ?? 'Belum Absen';

$ciBadge = $checkinStatus === 'ONTIME' ? 'success' : ($checkinStatus === 'LATE' ? 'warning text-dark' : ($checkinStatus === 'ALPA' ? 'danger' : ($checkinStatus === 'NA' ? 'secondary' : 'secondary')));

$coBadge = $checkoutStatus === 'OK' ? 'info' : ($checkoutStatus === 'FORGOT' ? 'danger' : ($checkoutStatus === 'NA' ? 'secondary' : 'secondary'));

// Cek apakah boleh checkout tanpa checkin hari ini
$allowCheckoutWithoutCheckin = empty($att['checkin_time']);

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<h4 class="mb-4">Absensi Harian</h4>

<div class="row">
  <div class="col-lg-6 mb-4">
    <div id="map" style="height: 380px; border:1px solid #ddd; border-radius:8px;"></div>
    <div class="mt-3 p-3 bg-light border rounded">
      <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
        <div><span class="fw-semibold">Status Lokasi:</span> <span id="locStatus" class="badge bg-secondary">Menunggu...</span></div>
        <div><span class="fw-semibold">Jarak:</span> <span id="locDistance">- m</span></div>
        <div><span class="fw-semibold">Akurasi:</span> <span id="locAccuracy">- m</span></div>
        <div><span class="fw-semibold">Radius Kantor:</span> <span><?= (int)$settings['attendance_radius_m'] ?> m</span></div>
      </div>
      <div class="d-flex gap-2">
        <button type="button" id="btnRefreshLoc" class="btn btn-outline-info btn-sm">Refresh Lokasi</button>
        <button type="button" id="btnStopTrack" class="btn btn-outline-secondary btn-sm" style="display:none;">Hentikan</button>
      </div>
      <small class="text-muted d-block mt-2" id="locHint">
        Izinkan akses lokasi. Akurasi terbaik < 50 m.
          </small>
    </div>
  </div>

  <div class="col-lg-6">
    <!-- Check-in -->
    <div class="card mb-3">
      <div class="card-body">
        <h5 class="mb-3">Check-in</h5>
        <p class="mb-2">
          Status: <span class="badge bg-<?= $ciBadge ?>"><?= htmlspecialchars($checkinStatus) ?></span>
        </p>
        <?php if (!empty($att['checkin_time'])): ?>
          <small class="text-muted d-block mb-3">
            Waktu: <?= htmlspecialchars($att['checkin_time']) ?>
            <?php if ($att['checkin_lat'] !== null): ?>
              (<?= htmlspecialchars($att['checkin_lat']) ?>, <?= htmlspecialchars($att['checkin_lng']) ?>)
            <?php endif; ?>
          </small>
        <?php endif; ?>
        <button id="btnCheckin" class="btn btn-success btn-lg w-100" <?= !empty($att['checkin_time']) ? 'disabled' : '' ?>>
          Absen Masuk
        </button>
      </div>
    </div>

    <!-- Check-out -->
    <div class="card mb-3">
      <div class="card-body">
        <h5 class="mb-3">Check-out</h5>
        <p class="mb-2">
          Status: <span class="badge bg-<?= $coBadge ?>"><?= htmlspecialchars($checkoutStatus) ?></span>
        </p>
        <?php if (!empty($att['checkout_time'])): ?>
          <small class="text-muted d-block mb-3">
            Waktu: <?= htmlspecialchars($att['checkout_time']) ?>
            <?php if ($att['checkout_lat'] !== null): ?>
              (<?= htmlspecialchars($att['checkout_lat']) ?>, <?= htmlspecialchars($att['checkout_lng']) ?>)
            <?php endif; ?>
          </small>
        <?php endif; ?>
        <button id="btnCheckout"
          class="btn btn-warning btn-lg w-100"
          <?= !empty($att['checkout_time']) ? 'disabled' : '' ?>
          data-allow-without-checkin="<?= $allowCheckoutWithoutCheckin ? '1' : '0' ?>">
          Absen Pulang
        </button>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5>Informasi</h5>
        <ul class="small text-muted mb-0">
          <li>GPS harus aktif dan akurasi < 100 m untuk absen.</li>
          <li>Check-out tanpa check-in akan menutup absensi kemarin (jika ada).</li>
          <li>Pastikan berada di dalam radius kantor sebelum absen.</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
  const officeLat = <?= json_encode((float)$settings['office_lat']) ?>;
  const officeLng = <?= json_encode((float)$settings['office_lng']) ?>;
  const radius = <?= json_encode((int)$settings['attendance_radius_m']) ?>;
  const SUBMIT_URL = 'submit_absen.php';

  const map = L.map('map').setView([officeLat, officeLng], 17);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19
  }).addTo(map);
  L.marker([officeLat, officeLng]).addTo(map).bindPopup('Kantor');
  L.circle([officeLat, officeLng], {
    radius,
    color: 'green',
    fillOpacity: 0.08
  }).addTo(map);

  let userMarker = null,
    userCircle = null,
    watchId = null,
    lastPos = null,
    submitting = false;

  const els = {
    status: document.getElementById('locStatus'),
    dist: document.getElementById('locDistance'),
    acc: document.getElementById('locAccuracy'),
    hint: document.getElementById('locHint'),
    btnIn: document.getElementById('btnCheckin'),
    btnOut: document.getElementById('btnCheckout'),
    btnRefresh: document.getElementById('btnRefreshLoc'),
    btnStop: document.getElementById('btnStopTrack')
  };

  function setStatus(text, type = 'secondary') {
    els.status.className = 'badge bg-' + type;
    els.status.textContent = text;
  }

  function insideRadius(lat, lng) {
    return L.latLng(officeLat, officeLng).distanceTo(L.latLng(lat, lng)) <= radius;
  }

  function updatePosition(pos) {
    const {
      latitude: lat,
      longitude: lng,
      accuracy
    } = pos.coords;
    lastPos = {
      lat,
      lng,
      accuracy
    };

    const dist = L.latLng(officeLat, officeLng).distanceTo(L.latLng(lat, lng));
    const inRad = dist <= radius;

    if (!userMarker) {
      userMarker = L.marker([lat, lng]).addTo(map).bindPopup('Anda di sini');
      userCircle = L.circle([lat, lng], {
        radius: accuracy,
        color: '#3b82f6',
        fillOpacity: 0.2
      }).addTo(map);
    } else {
      userMarker.setLatLng([lat, lng]);
      userCircle.setLatLng([lat, lng]).setRadius(accuracy);
    }

    els.dist.textContent = dist.toFixed(1) + ' m';
    els.acc.textContent = accuracy.toFixed(0) + ' m';
    setStatus(inRad ? 'Di Dalam Radius' : 'Di Luar Radius', inRad ? 'success' : 'danger');

    if (accuracy > 100) els.hint.textContent = 'Akurasi buruk (>100m). Pindah ke area terbuka.';
    else if (accuracy > 50) els.hint.textContent = 'Akurasi sedang. Tunggu sinyal lebih baik.';
    else els.hint.textContent = 'Akurasi baik — Anda bisa absen!';

    const canAbsen = inRad && accuracy <= 150 && !submitting;
    if (els.btnIn) els.btnIn.disabled = !canAbsen || els.btnIn.disabled;
    if (els.btnOut) els.btnOut.disabled = !canAbsen || els.btnOut.disabled;
  }

  function geoError(err) {
    let msg = 'Lokasi tidak dapat diakses.';
    if (err.code === 1) msg = 'Akses lokasi ditolak. Izinkan di browser.';
    else if (err.code === 3) msg = 'Timeout. Coba refresh lokasi.';
    setStatus('Error', 'danger');
    els.hint.textContent = msg;
    els.btnIn.disabled = true;
    els.btnOut.disabled = true;
    Swal.fire('Lokasi', msg, 'error');
  }

  function startTracking() {
    if (!navigator.geolocation) return setStatus('Tidak didukung', 'danger');
    watchId = navigator.geolocation.watchPosition(updatePosition, geoError, {
      enableHighAccuracy: true,
      maximumAge: 5000,
      timeout: 15000
    });
    els.btnStop.style.display = 'inline-block';
  }

  function stopTracking() {
    if (watchId) navigator.geolocation.clearWatch(watchId);
    watchId = null;
    els.btnStop.style.display = 'none';
  }

  function submitAbsen(type) {
    if (!lastPos) return Swal.fire('Lokasi belum siap', 'Tunggu atau refresh lokasi', 'warning');

    const {
      lat,
      lng,
      accuracy
    } = lastPos;
    if (!insideRadius(lat, lng)) return Swal.fire('Di luar radius', 'Anda harus berada di dalam area kantor', 'warning');
    if (accuracy > 150) {
      return Swal.fire({
        title: 'Akurasi buruk (>150m)',
        text: 'Tetap lanjutkan absen?',
        icon: 'warning',
        showCancelButton: true
      }).then(r => r.isConfirmed && doSubmit(type, lat, lng));
    }

    // Checkout tanpa checkin hari ini → konfirmasi
    if (type === 'checkout' && els.btnOut.dataset.allowWithoutCheckin === '1') {
      Swal.fire({
        title: 'Checkout tanpa Check-in',
        text: 'Anda belum check-in hari ini. Checkout akan menutup absensi kemarin (jika ada). Lanjutkan?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, lanjutkan'
      }).then(r => r.isConfirmed && doSubmit(type, lat, lng));
    } else {
      doSubmit(type, lat, lng);
    }
  }

  function doSubmit(type, lat, lng) {
    submitting = true;
    els.btnIn.disabled = true;
    els.btnOut.disabled = true;
    els.btnIn.textContent = 'Memproses...';
    els.btnOut.textContent = 'Memproses...';

    fetch(SUBMIT_URL, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          type,
          lat,
          lng
        })
      })
      .then(r => r.json())
      .then(res => {
        if (res.ok) {
          Swal.fire('Sukses!', res.message || 'Absen berhasil!', 'success')
            .then(() => location.reload());
        } else {
          Swal.fire('Gagal', res.message || 'Terjadi kesalahan', 'error');
        }
      })
      .catch(() => Swal.fire('Error', 'Koneksi gagal', 'error'))
      .finally(() => {
        submitting = false;
        els.btnIn.textContent = 'Absen Masuk';
        els.btnOut.textContent = 'Absen Pulang';
      });
  }

  els.btnIn?.addEventListener('click', () => submitAbsen('checkin'));
  els.btnOut?.addEventListener('click', () => submitAbsen('checkout'));
  els.btnRefresh.addEventListener('click', () => navigator.geolocation.getCurrentPosition(updatePosition, geoError, {
    enableHighAccuracy: true
  }));
  els.btnStop.addEventListener('click', stopTracking);

  // Start
  startTracking();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>