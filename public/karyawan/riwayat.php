<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['karyawan']);
require_once __DIR__ . '/../../lib/db.php';

$pdo = get_pdo();
$user = current_user();

$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

// Filter
$period     = $_GET['period'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date   = $_GET['end_date'] ?? '';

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
    $now        = new DateTime('now');
    $period     = $now->format('Y-m');
    $start_date = $now->format('Y-m-01');
    $end_date   = $now->format('Y-m-t');
}

$start_valid = DateTime::createFromFormat('Y-m-d', $start_date) !== false;
$end_valid   = DateTime::createFromFormat('Y-m-d', $end_date) !== false;

$attRows = [];
$ovRows  = [];
$lvRows  = [];

if ($start_valid && $end_valid) {
    // Absensi
    $stmt = $pdo->prepare("
        SELECT * FROM attendance
        WHERE user_id = ? AND tanggal BETWEEN ? AND ?
        ORDER BY tanggal DESC
        LIMIT 400
    ");
    $stmt->execute([$user['id'], $start_date, $end_date]);
    $attRows = $stmt->fetchAll();

    // Lembur
    $stmt = $pdo->prepare("
        SELECT * FROM overtime_requests
        WHERE user_id = ? AND DATE(start_time) BETWEEN ? AND ?
        ORDER BY start_time DESC
        LIMIT 300
    ");
    $stmt->execute([$user['id'], $start_date, $end_date]);
    $ovRows = $stmt->fetchAll();

    // Ijin / Cuti
    $stmt = $pdo->prepare("
        SELECT * FROM leave_requests
        WHERE user_id = ? AND start_date BETWEEN ? AND ?
        ORDER BY start_date DESC
        LIMIT 300
    ");
    try {
        $stmt->execute([$user['id'], $start_date, $end_date]);
        $lvRows = $stmt->fetchAll();
    } catch (Throwable $e) {
        $lvRows = []; // Tabel belum ada
    }
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<h4 class="mb-4">Riwayat Pribadi</h4>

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
    <div class="card-header">Filter Periode</div>
    <div class="card-body">
        <form class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Periode (YYYY-MM)</label>
                <input type="month" name="period" class="form-control" value="<?= htmlspecialchars($period) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Tanggal Mulai</label>
                <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($start_date) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Tanggal Akhir</label>
                <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($end_date) ?>">
            </div>
            <div class="col-md-3 d-flex align-items-end gap-2">
                <button class="btn btn-primary">Terapkan</button>
                <a href="riwayat.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
        <small class="text-muted d-block mt-2">
            Pilih periode atau rentang tanggal untuk melihat riwayat absensi, lembur, dan ijin/cuti.
        </small>
    </div>
</div>

<div class="row g-4">
    <!-- Absensi -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                Riwayat Absensi (<?= htmlspecialchars($start_date) ?> — <?= htmlspecialchars($end_date) ?>)
            </div>
            <div class="card-body table-responsive">
                <table class="table table-sm table-striped align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Tanggal</th>
                            <th>Check-in</th>
                            <th>Status CI</th>
                            <th>Check-out</th>
                            <th>Status CO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attRows as $r):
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
                            <td><?= htmlspecialchars($r['checkin_time'] ?? '-') ?></td>
                            <td><span class="badge <?= $badgeCI ?>"><?= htmlspecialchars($ci) ?></span></td>
                            <td><?= htmlspecialchars($r['checkout_time'] ?? '-') ?></td>
                            <td><span class="badge <?= $badgeCO ?>"><?= htmlspecialchars($co) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($attRows)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Tidak ada data absensi</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <small class="text-muted">Status ALPA = tidak absen atau terlambat ekstrem.</small>
            </div>
        </div>
    </div>

    <!-- Lembur & Ijin/Cuti -->
    <div class="col-lg-6">
        <!-- Lembur -->
        <div class="card mb-4">
            <div class="card-header">Riwayat Lembur</div>
            <div class="card-body table-responsive">
                <table class="table table-sm table-striped align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Mulai</th>
                            <th>Selesai</th>
                            <th>Status</th>
                            <th>Jam</th>
                            <th>Alasan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ovRows as $o):
                            $status = $o['status'] ?? 'PENDING';
                            $badge = $status === 'APPROVED' ? 'bg-success' :
                                     ($status === 'PENDING' ? 'bg-warning text-dark' :
                                     ($status === 'REJECTED' ? 'bg-danger' : 'bg-secondary'));
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($o['start_time']) ?></td>
                            <td><?= htmlspecialchars($o['end_time']) ?></td>
                            <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($status) ?></span></td>
                            <td><?= number_format((float)($o['total_hours'] ?? 0), 2) ?></td>
                            <td class="text-truncate" style="max-width:150px" title="<?= htmlspecialchars($o['reason'] ?? '') ?>">
                                <?= htmlspecialchars($o['reason'] ?? '-') ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($ovRows)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Belum ada ajuan lembur</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Ijin / Cuti -->
        <div class="card">
            <div class="card-header">Riwayat Ijin / Cuti</div>
            <div class="card-body table-responsive">
                <table class="table table-sm table-striped align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Mulai</th>
                            <th>Akhir</th>
                            <th>Jenis</th>
                            <th>Status</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lvRows as $l):
                            $status = $l['status'] ?? 'PENDING';
                            $badge = $status === 'APPROVED' ? 'bg-success' :
                                     ($status === 'PENDING' ? 'bg-warning text-dark' :
                                     ($status === 'REJECTED' ? 'bg-danger' : 'bg-secondary'));
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($l['start_date']) ?></td>
                            <td><?= htmlspecialchars($l['end_date'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($l['type'] ?? '-') ?></td>
                            <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($status) ?></span></td>
                            <td class="text-truncate" style="max-width:150px" title="<?= htmlspecialchars($l['notes'] ?? '') ?>">
                                <?= htmlspecialchars($l['notes'] ?? '-') ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($lvRows)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Belum ada ijin/cuti</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>