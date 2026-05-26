<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';

$pdo = get_pdo();
$msg = $err = '';

// ============== HANDLE POST ==============
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $do = $_POST['do'] ?? '';

    try {
        if ($do === 'update') {
            $id     = (int)($_POST['id'] ?? 0);
            $status = $_POST['checkin_status'] ?? '';
            if (!in_array($status, ['ONTIME', 'LATE', 'ALPA', 'NA'], true)) {
                throw new Exception('Status tidak valid');
            }
            $pdo->prepare("UPDATE attendance SET checkin_status = ? WHERE id = ?")
                ->execute([$status, $id]);
            $msg = "Status berhasil diperbarui";
        }

        if ($do === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM attendance WHERE id = ?")->execute([$id]);
            $msg = "Data absensi telah dihapus";
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }

    $query = $_GET;
    if ($msg) $query['msg'] = $msg;
    if ($err) $query['err'] = $err;
    header('Location: absensi.php?' . http_build_query($query));
    exit;
}

// ============== FILTER ==============
$period      = $_GET['period'] ?? '';
$start_date  = $_GET['start_date'] ?? '';
$end_date    = $_GET['end_date'] ?? '';
$employee_id = !empty($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$status_ci   = $_GET['status_ci'] ?? '';

// Auto-fill dari periode
if ($period && (!$start_date || !$end_date)) {
    $dt = DateTime::createFromFormat('Y-m', $period);
    if ($dt) {
        $start_date = $dt->format('Y-m-01');
        $end_date   = $dt->format('Y-m-t');
    }
}

// Default bulan ini
if (!$start_date && !$end_date && !$period) {
    $now        = new DateTime();
    $period     = $now->format('Y-m');
    $start_date = $now->format('Y-m-01');
    $end_date   = $now->format('Y-m-t');
}

// ============== QUERY ==============
$where  = [];
$params = [];

if ($start_date && $end_date) {
    $where[]  = "a.tanggal BETWEEN ? AND ?";
    $params[] = $start_date;
    $params[] = $end_date;
}
if ($employee_id > 0) {
    $where[]  = "a.user_id = ?";
    $params[] = $employee_id;
}
if (in_array($status_ci, ['ONTIME','LATE','ALPA','NA'], true)) {
    $where[]  = "a.checkin_status = ?";
    $params[] = $status_ci;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT a.*, u.name, u.jobdesk 
        FROM attendance a 
        JOIN users u ON u.id = a.user_id 
        $whereClause 
        ORDER BY a.tanggal DESC, u.name ASC 
        LIMIT 500";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ============== SUMMARY ==============
$summary = ['total'=>0, 'hadir'=>0, 'telat'=>0, 'alpa'=>0, 'belum'=>0];
foreach ($rows as $r) {
    $summary['total']++;
    $st = $r['checkin_status'] ?? 'NA';
    if ($st === 'ONTIME' || $st === 'LATE') $summary['hadir']++;
    if ($st === 'LATE')  $summary['telat']++;
    if ($st === 'ALPA')  $summary['alpa']++;
    if ($st === 'NA')    $summary['belum']++;
}

$users_list = $pdo->query("SELECT id, name FROM users WHERE role='karyawan' AND is_active=1 ORDER BY name")->fetchAll();

// ============== EXPORT CSV ==============
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = "absensi_" . ($period ?: $start_date . "_sd_" . $end_date) . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Periode', $period ?: "$start_date s/d $end_date"]);
    fputcsv($out, []);
    fputcsv($out, ['Tanggal','Nama','Checkin','Status CI','Checkout','Status CO','Lat In','Lng In','Lat Out','Lng Out']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['tanggal'],
            $r['name'],
            $r['checkin_time'] ?? '',
            $r['checkin_status'] ?? '',
            $r['checkout_time'] ?? '',
            $r['checkout_status'] ?? '',
            $r['checkin_lat'] ?? '',
            $r['checkin_lng'] ?? '',
            $r['checkout_lat'] ?? '',
            $r['checkout_lng'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<h4 class="mb-4">Monitoring Absensi Karyawan</h4>

<?php if ($msg): ?>
<div class="alert alert-success alert-dismissible fade show">
    <?= htmlspecialchars($msg) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if ($err): ?>
<div class="alert alert-danger alert-dismissible fade show">
    <?= htmlspecialchars($err) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Filter -->
<div class="card mb-4">
    <div class="card-header">Filter Data</div>
    <div class="card-body">
        <form class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Periode</label>
                <input type="month" name="period" value="<?= htmlspecialchars($period) ?>" class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Tanggal Mulai</label>
                <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Tanggal Akhir</label>
                <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Karyawan</label>
                <select name="employee_id" class="form-select">
                    <option value="">Semua Karyawan</option>
                    <?php foreach ($users_list as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $employee_id === $u['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($u['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Status Check-in</label>
                <select name="status_ci" class="form-select">
                    <option value="">Semua</option>
                    <option value="ONTIME" <?= $status_ci === 'ONTIME' ? 'selected' : '' ?>>ONTIME</option>
                    <option value="LATE"   <?= $status_ci === 'LATE' ? 'selected' : '' ?>>LATE</option>
                    <option value="ALPA"   <?= $status_ci === 'ALPA' ? 'selected' : '' ?>>ALPA</option>
                    <option value="NA"     <?= $status_ci === 'NA' ? 'selected' : '' ?>>NA</option>
                </select>
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Terapkan Filter</button>
                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-success">Export CSV</a>
                <a href="absensi.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-2">
        <div class="p-3 bg-primary text-white rounded text-center">
            <div class="small">Total</div>
            <div class="fs-4 fw-bold"><?= $summary['total'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="p-3 bg-success text-white rounded text-center">
            <div class="small">Hadir</div>
            <div class="fs-4 fw-bold"><?= $summary['hadir'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="p-3 bg-warning text-dark rounded text-center">
            <div class="small">Telat</div>
            <div class="fs-4 fw-bold"><?= $summary['telat'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="p-3 bg-danger text-white rounded text-center">
            <div class="small">Alpa</div>
            <div class="fs-4 fw-bold"><?= $summary['alpa'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="p-3 bg-secondary text-white rounded text-center">
            <div class="small">Belum CI</div>
            <div class="fs-4 fw-bold"><?= $summary['belum'] ?></div>
        </div>
    </div>
</div>

<!-- Tabel -->
<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-sm table-striped table-hover align-middle">
            <thead class="table-dark">
                <tr>
                    <th>Tanggal</th>
                    <th>Nama</th>
                    <th>Check-in</th>
                    <th>Status CI</th>
                    <th>Check-out</th>
                    <th>Status CO</th>
                    <th>Lokasi In</th>
                    <th>Lokasi Out</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $ci = $r['checkin_status'] ?? 'NA';
                    $co = $r['checkout_status'] ?? 'NA';

                    $badgeCI = $ci === 'ONTIME' ? 'bg-success' :
                               ($ci === 'LATE' ? 'bg-warning text-dark' :
                               ($ci === 'ALPA' ? 'bg-danger' :
                               ($ci === 'NA' ? 'bg-secondary' : 'bg-light text-dark')));

                    $badgeCO = $co === 'OK' ? 'bg-info' :
                               ($co === 'FORGOT' ? 'bg-danger' :
                               ($co === 'NA' ? 'bg-secondary' : 'bg-light text-dark'));
                ?>
                <tr>
                    <td><?= htmlspecialchars($r['tanggal']) ?></td>
                    <td>
                        <?= htmlspecialchars($r['name']) ?>
                        <div class="small text-muted"><?= htmlspecialchars($r['jobdesk']) ?></div>
                    </td>
                    <td><?= htmlspecialchars($r['checkin_time'] ?? '-') ?></td>
                    <td><span class="badge <?= $badgeCI ?>"><?= htmlspecialchars($ci) ?></span></td>
                    <td><?= htmlspecialchars($r['checkout_time'] ?? '-') ?></td>
                    <td><span class="badge <?= $badgeCO ?>"><?= htmlspecialchars($co) ?></span></td>
                    <td><?= $r['checkin_lat'] ? round($r['checkin_lat'],5) . ',' . round($r['checkin_lng'],5) : '-' ?></td>
                    <td><?= $r['checkout_lat'] ? round($r['checkout_lat'],5) . ',' . round($r['checkout_lng'],5) : '-' ?></td>
                    <td class="text-nowrap">
                        <button class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#edit<?= $r['id'] ?>">Edit</button>

                        <form method="post" class="d-inline" onsubmit="return confirm('Yakin hapus data ini?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="do" value="delete">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button class="btn btn-sm btn-danger">Hapus</button>
                        </form>

                        <div class="collapse mt-2" id="edit<?= $r['id'] ?>">
                            <form method="post" class="p-2 bg-light border rounded">
                                <?= csrf_field() ?>
                                <input type="hidden" name="do" value="update">
                                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                <select name="checkin_status" class="form-select form-select-sm mb-2">
                                    <option value="ONTIME" <?= $ci === 'ONTIME' ? 'selected' : '' ?>>ONTIME</option>
                                    <option value="LATE"   <?= $ci === 'LATE' ? 'selected' : '' ?>>LATE</option>
                                    <option value="ALPA"   <?= $ci === 'ALPA' ? 'selected' : '' ?>>ALPA</option>
                                    <option value="NA"     <?= $ci === 'NA' ? 'selected' : '' ?>>NA</option>
                                </select>
                                <button class="btn btn-sm btn-success w-100">Simpan</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">Tidak ada data untuk filter ini</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>