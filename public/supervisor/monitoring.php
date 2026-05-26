<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['supervisor', 'admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';
require_once __DIR__ . '/../../lib/notify.php';

$pdo = get_pdo();

$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

// Tabs
$tab = $_GET['tab'] ?? 'absensi';
if (!in_array($tab, ['absensi', 'lembur'], true)) $tab = 'absensi';

// Handle POST: Kirim WA
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $do = $_POST['do'] ?? '';
    try {
        if ($do === 'notify') {
            $uid     = (int)($_POST['user_id'] ?? 0);
            $message = trim($_POST['message'] ?? '');
            if ($uid <= 0 || $message === '') throw new Exception('Data tidak lengkap');

            $st = $pdo->prepare("SELECT name, phone FROM users WHERE id = ? AND is_active = 1");
            $st->execute([$uid]);
            $u = $st->fetch();

            if (!$u || empty($u['phone'])) throw new Exception('Nomor WA tidak ditemukan');

            $ok = send_whatsapp($u['phone'], $message);
            $msg = $ok ? "Notifikasi WA terkirim ke {$u['name']}" : "Gagal kirim WA (cek Fonnte)";
        }
    } catch (Throwable $e) {
        $err = 'Gagal: ' . $e->getMessage();
    }

    $qs = $_GET;
    if ($msg) $qs['msg'] = $msg;
    if ($err) $qs['err'] = $err;
    header('Location: monitoring.php?' . http_build_query($qs));
    exit;
}

// Filter
$period      = $_GET['period'] ?? '';
$start_date  = $_GET['start_date'] ?? '';
$end_date    = $_GET['end_date'] ?? '';
$employee_id = !empty($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$status_ci   = $_GET['status_ci'] ?? '';
$map_date    = $_GET['map_date'] ?? date('Y-m-d');

// Auto-fill dari periode
if ($period && (!$start_date || !$end_date)) {
    $dt = DateTime::createFromFormat('Y-m', $period);
    if ($dt) {
        $start_date = $dt->format('Y-m-01');
        $end_date   = $dt->format('Y-m-t');
    }
}
if (!$start_date && !$end_date && !$period) {
    $now        = new DateTime();
    $period     = $now->format('Y-m');
    $start_date = $now->format('Y-m-01');
    $end_date   = $now->format('Y-m-t');
}

// Validate
$start_valid = $start_date && DateTime::createFromFormat('Y-m-d', $start_date);
$end_valid   = $end_date && DateTime::createFromFormat('Y-m-d', $end_date);

// Query Absensi
$where = [];
$params = [];
if ($start_valid && $end_valid) {
    $where[] = "a.tanggal BETWEEN ? AND ?";
    $params[] = $start_date;
    $params[] = $end_date;
}
if ($employee_id > 0) {
    $where[] = "a.user_id = ?";
    $params[] = $employee_id;
}
if (in_array($status_ci, ['ONTIME', 'LATE', 'ALPA', 'NA'])) {
    $where[] = "a.checkin_status = ?";
    $params[] = $status_ci;
}
$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT a.*, u.name, u.jobdesk FROM attendance a JOIN users u ON u.id = a.user_id $whereClause ORDER BY a.tanggal DESC, u.name LIMIT 500";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Summary
$summary = ['total' => 0, 'hadir' => 0, 'telat' => 0, 'alpa' => 0, 'belum' => 0];
foreach ($rows as $r) {
    $summary['total']++;
    $s = $r['checkin_status'] ?? 'NA';
    if ($s === 'ONTIME' || $s === 'LATE') $summary['hadir']++;
    if ($s === 'LATE') $summary['telat']++;
    if ($s === 'ALPA') $summary['alpa']++;
    if ($s === 'NA')   $summary['belum']++;
}

// Users list
$users_list = $pdo->query("SELECT id, name FROM users WHERE role='karyawan' AND is_active=1 ORDER BY name")->fetchAll();

// Settings
$settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch();

// Map data
$mapCond = "a.tanggal = ?";
$mapParams = [$map_date];
if ($employee_id > 0) {
    $mapCond .= " AND a.user_id = ?";
    $mapParams[] = $employee_id;
}
$mapStmt = $pdo->prepare("SELECT a.*, u.name, u.jobdesk FROM attendance a JOIN users u ON u.id=a.user_id WHERE $mapCond");
$mapStmt->execute($mapParams);
$mapRows = $mapStmt->fetchAll();

$mapPoints = [];
foreach ($mapRows as $r) {
    if ($r['checkin_lat'] !== null && $r['checkin_lng'] !== null) {
        $mapPoints[] = [
            'name' => $r['name'],
            'jobdesk' => $r['jobdesk'],
            'lat' => (float)$r['checkin_lat'],
            'lng' => (float)$r['checkin_lng'],
            'status' => $r['checkin_status'] ?? 'NA',
            'checkin_time' => $r['checkin_time'] ?? '',
            'tanggal' => $r['tanggal']
        ];
    }
}

// Lembur
$ovRows = [];
$ovPending = 0;
$ovApprovedHours = 0.0;
if ($start_valid && $end_valid) {
    $ovCond = "DATE(orq.start_time) BETWEEN ? AND ?";
    $ovParams = [$start_date, $end_date];
    if ($employee_id > 0) {
        $ovCond .= " AND orq.user_id = ?";
        $ovParams[] = $employee_id;
    }
    $ovStmt = $pdo->prepare("SELECT orq.*, u.name, u.jobdesk FROM overtime_requests orq JOIN users u ON u.id=orq.user_id WHERE $ovCond ORDER BY orq.start_time DESC LIMIT 500");
    $ovStmt->execute($ovParams);
    $ovRows = $ovStmt->fetchAll();
    foreach ($ovRows as $ov) {
        if ($ov['status'] === 'PENDING') $ovPending++;
        if ($ov['status'] === 'APPROVED') $ovApprovedHours += (float)($ov['total_hours'] ?? 0);
    }
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<h4 class="mb-4">Monitoring Supervisor</h4>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab === 'absensi' ? 'active' : '' ?>" href="?tab=absensi">Absensi</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'lembur' ? 'active' : '' ?>" href="?tab=lembur">Lembur</a></li>
</ul>

<!-- Filter -->
<div class="card mb-4">
    <div class="card-header">Filter Data</div>
    <div class="card-body">
        <form class="row g-3">
            <input type="hidden" name="tab" value="<?= $tab ?>">
            <div class="col-md-3"><input type="month" name="period" class="form-control" value="<?= htmlspecialchars($period) ?>"></div>
            <div class="col-md-3"><input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($start_date) ?>"></div>
            <div class="col-md-3"><input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($end_date) ?>"></div>
            <div class="col-md-3">
                <select name="employee_id" class="form-select">
                    <option value="">Semua Karyawan</option>
                    <?php foreach ($users_list as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $employee_id == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($tab === 'absensi'): ?>
                <div class="col-md-3">
                    <select name="status_ci" class="form-select">
                        <option value="">Semua Status CI</option>
                        <?php foreach (['ONTIME', 'LATE', 'ALPA', 'NA'] as $s): ?>
                            <option value="<?= $s ?>" <?= $status_ci === $s ? 'selected' : '' ?>><?= $s ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-12 d-flex gap-2">
                <button class="btn btn-primary">Terapkan</button>
                <a href="monitoring.php?tab=<?= $tab ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<?php if ($tab === 'absensi'): ?>
    <!-- Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-2">
            <div class="p-3 bg-primary text-white rounded text-center"><small>Total</small>
                <div class="fs-4"><?= $summary['total'] ?></div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="p-3 bg-success text-white rounded text-center"><small>Hadir</small>
                <div class="fs-4"><?= $summary['hadir'] ?></div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="p-3 bg-warning text-dark rounded text-center"><small>Telat</small>
                <div class="fs-4"><?= $summary['telat'] ?></div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="p-3 bg-danger text-white rounded text-center"><small>Alpa</small>
                <div class="fs-4"><?= $summary['alpa'] ?></div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="p-3 bg-secondary text-white rounded text-center"><small>Belum CI</small>
                <div class="fs-4"><?= $summary['belum'] ?></div>
            </div>
        </div>
    </div>

    <!-- Peta -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>Peta Check-in: <input type="date" name="map_date" value="<?= $map_date ?>" onchange="location.href='?tab=absensi&map_date='+this.value+'&<?= http_build_query(['period' => $period, 'start_date' => $start_date, 'end_date' => $end_date, 'employee_id' => $employee_id, 'status_ci' => $status_ci]) ?>"></div>
            <small class="text-muted">Hijau=ONTIME | Kuning=LATE | Merah=ALPA | Abu=NA</small>
        </div>
        <div class="card-body">
            <div id="map" style="height:400px;"></div>
        </div>
    </div>

    <!-- Tabel Absensi -->
    <div class="card">
        <div class="card-header">Daftar Absensi</div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>Tanggal</th>
                        <th>Nama</th>
                        <th>Check-in</th>
                        <th>Status CI</th>
                        <th>Check-out</th>
                        <th>Status CO</th>
                        <th>Koordinat</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r):
                        $ciStatus = $r['checkin_status'] ?? 'NA';
                        $coStatus = $r['checkout_status'] ?? 'NA';

                        $ciBadge = $ciStatus === 'ONTIME' ? 'bg-success' : ($ciStatus === 'LATE' ? 'bg-warning text-dark' : ($ciStatus === 'ALPA' ? 'bg-danger' : ($ciStatus === 'NA' ? 'bg-secondary' : 'bg-light text-dark')));
                        $coBadge = $coStatus === 'OK' ? 'bg-info' : ($coStatus === 'FORGOT' ? 'bg-danger' : ($coStatus === 'NA' ? 'bg-secondary' : 'bg-light text-dark'));
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($r['tanggal']) ?></td>
                            <td><?= htmlspecialchars($r['name']) ?><br><small class="text-muted"><?= htmlspecialchars($r['jobdesk']) ?></small></td>
                            <td><?= htmlspecialchars($r['checkin_time'] ?? '-') ?></td>
                            <td><span class="badge <?= $ciBadge ?>"><?= htmlspecialchars($ciStatus) ?></span></td>
                            <td><?= htmlspecialchars($r['checkout_time'] ?? '-') ?></td>
                            <td><span class="badge <?= $coBadge ?>"><?= htmlspecialchars($coStatus) ?></span></td>
                            <td><?= $r['checkin_lat'] ? round($r['checkin_lat'], 5) . ',' . round($r['checkin_lng'], 5) : '-' ?></td>
                            <td>
                                <button class="btn btn-sm btn-outline-success" data-bs-toggle="collapse" data-bs-target="#wa<?= $r['id'] ?>">WA</button>
                                <div class="collapse mt-2" id="wa<?= $r['id'] ?>">
                                    <form method="post" class="p-2 bg-light border rounded">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="do" value="notify">
                                        <input type="hidden" name="user_id" value="<?= $r['user_id'] ?>">
                                        <textarea name="message" class="form-control form-control-sm mb-2" rows="2">Halo <?= htmlspecialchars($r['name']) ?>, status absensi <?= $ciStatus ?> pada <?= $r['tanggal'] ?>.</textarea>
                                        <button class="btn btn-sm btn-success w-100">Kirim WA</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted">Tidak ada data</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script>
        const officeLat = <?= json_encode((float)($settings['office_lat'] ?? 0)) ?>;
        const officeLng = <?= json_encode((float)($settings['office_lng'] ?? 0)) ?>;
        const radius = <?= json_encode((int)($settings['attendance_radius_m'] ?? 100)) ?>;
        const points = <?= json_encode($mapPoints) ?>;

        const map = L.map('map').setView([officeLat || -6.2, officeLng || 106.8], officeLat ? 16 : 3);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(map);

        if (officeLat && officeLng) {
            L.marker([officeLat, officeLng]).addTo(map).bindPopup('Kantor');
            L.circle([officeLat, officeLng], {
                radius,
                color: 'green',
                fillOpacity: 0.1
            }).addTo(map);
        }

        points.forEach(p => {
            const color = p.status === 'ONTIME' ? '#16a34a' : (p.status === 'LATE' ? '#f59e0b' : (p.status === 'ALPA' ? '#dc2626' : '#64748b'));
            L.circleMarker([p.lat, p.lng], {
                    radius: 8,
                    color,
                    fillColor: color,
                    fillOpacity: 0.9
                })
                .bindPopup(`<b>${p.name}</b><br>${p.jobdesk}<br>${p.tanggal} ${p.checkin_time}<br>Status: <b>${p.status}</b>`)
                .addTo(map);
        });

        if (points.length > 0) {
            const group = new L.featureGroup(points.map(p => L.marker([p.lat, p.lng])));
            map.fitBounds(group.getBounds().pad(0.3));
        }
    </script>

<?php else: // TAB LEMBUR 
?>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="p-3 bg-info text-white rounded text-center"><small>Total Ajuan</small>
                <div class="fs-4"><?= count($ovRows) ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-3 bg-warning text-dark rounded text-center"><small>Pending</small>
                <div class="fs-4"><?= $ovPending ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-3 bg-success text-white rounded text-center"><small>Jam Disetujui</small>
                <div class="fs-4"><?= number_format($ovApprovedHours, 2) ?></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Daftar Lembur</div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>Karyawan</th>
                        <th>Mulai</th>
                        <th>Selesai</th>
                        <th>Status</th>
                        <th>Jam</th>
                        <th>Alasan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ovRows as $o):
                        $st = $o['status'] ?? 'PENDING';
                        $badge = $st === 'APPROVED' ? 'bg-success' : ($st === 'PENDING' ? 'bg-warning text-dark' : ($st === 'REJECTED' ? 'bg-danger' : 'bg-secondary'));
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($o['name']) ?><br><small class="text-muted"><?= htmlspecialchars($o['jobdesk']) ?></small></td>
                            <td><?= htmlspecialchars($o['start_time']) ?></td>
                            <td><?= htmlspecialchars($o['end_time']) ?></td>
                            <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($st) ?></span></td>
                            <td><?= number_format((float)($o['total_hours'] ?? 0), 2) ?></td>
                            <td><?= htmlspecialchars($o['reason'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($ovRows)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">Tidak ada data lembur</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>