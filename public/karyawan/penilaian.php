<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['karyawan']);
require_once __DIR__ . '/../../lib/db.php';

$pdo   = get_pdo();
$user  = current_user();

// Ambil periode dari GET, default bulan ini
$period = $_GET['period'] ?? date('Y-m');

// Ambil hasil SAW final user
$stmt = $pdo->prepare("SELECT * FROM saw_results WHERE period=? AND employee_id=? LIMIT 1");
$stmt->execute([$period, $user['id']]);
$myResult = $stmt->fetch();

// Ambil ranking seluruh karyawan untuk periode ini, urut dari rank teratas
$rankStmt = $pdo->prepare("
    SELECT s.*, u.name
    FROM saw_results s
    JOIN users u ON u.id = s.employee_id
    WHERE s.period = ?
    ORDER BY s.rank ASC
");
$rankStmt->execute([$period]);
$rankRows = $rankStmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil kriteria aktif
$criteria = $pdo->query("SELECT * FROM criteria WHERE is_active=1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$critById = [];
$critByCode = [];
foreach ($criteria as $c) {
    $critById[$c['id']] = $c;
    $critByCode[$c['code']] = $c;
}

// Ambil nilai mentah (Xij) untuk semua karyawan
$X = [];
$employees = $pdo->query("SELECT id FROM users WHERE role='karyawan' AND is_active=1")->fetchAll(PDO::FETCH_ASSOC);

// Supervisor ratings
$supStmt = $pdo->prepare("
    SELECT employee_id, criterion_id, AVG(score) AS avg_score
    FROM supervisor_ratings
    WHERE period=?
    GROUP BY employee_id, criterion_id
");
$supStmt->execute([$period]);
$rawSupervisor = [];
foreach ($supStmt as $row) {
    $eid = (int)$row['employee_id'];
    $cid = (int)$row['criterion_id'];
    $rawSupervisor[$eid][$cid] = (float)$row['avg_score'];
}

// Auto (absensi & lembur)
$autoStmt = $pdo->prepare("
    SELECT u.id as employee_id,
        SUM(CASE WHEN a.checkin_status IN ('ONTIME','LATE') THEN 1 ELSE 0 END) as hadir_hari,
        SUM(CASE WHEN a.checkin_status='LATE' THEN 1 ELSE 0 END) as telat_hari,
        COALESCE((
            SELECT SUM(orq.total_hours) 
            FROM overtime_requests orq
            WHERE orq.user_id = u.id AND orq.status='APPROVED'
            AND DATE_FORMAT(orq.start_time, '%Y-%m') = :period
        ), 0) as lembur_jam
    FROM users u
    LEFT JOIN attendance a ON a.user_id = u.id AND DATE_FORMAT(a.tanggal, '%Y-%m') = :period
    WHERE u.role='karyawan' AND u.is_active=1
    GROUP BY u.id
");
$autoStmt->execute(['period' => $period]);
$autoAgg = [];
foreach ($autoStmt as $row) {
    $autoAgg[(int)$row['employee_id']] = [
        'KHD' => (float)$row['hadir_hari'],
        'TLT' => (float)$row['telat_hari'],
        'LBR' => (float)$row['lembur_jam'],
    ];
}

// Bentuk matriks X untuk semua karyawan
foreach ($employees as $e) {
    $eid = (int)$e['id'];
    $X[$eid] = [];
    // Supervisor
    if (isset($rawSupervisor[$eid])) {
        foreach ($rawSupervisor[$eid] as $cid => $val) {
            $X[$eid][$cid] = (float)$val;
        }
    }
    // Auto
    if (isset($autoAgg[$eid])) {
        foreach ($autoAgg[$eid] as $code => $val) {
            if (isset($critByCode[$code])) {
                $cid = (int)$critByCode[$code]['id'];
                $X[$eid][$cid] = (float)$val;
            }
        }
    }
    // Pastikan semua kriteria ada
    foreach ($criteria as $c) {
        $cid = (int)$c['id'];
        if (!isset($X[$eid][$cid])) $X[$eid][$cid] = 0.0;
    }
}

// Hitung normalisasi & kontribusi user
$R = [];
$W = [];
$totalVi = 0.0;
$breakdown = [];
foreach ($criteria as $c) {
    $cid = (int)$c['id'];
    $W[$cid] = (float)$c['weight'];

    // Ambil semua Xij untuk normalisasi
    $values = [];
    foreach ($X as $row) {
        $values[] = $row[$cid];
    }
    $maxv = max($values);
    $minv = min($values);

    // Normalisasi
    foreach ($X as $eid => $row) {
        $xij = $row[$cid] ?? 0.0;
        $R[$eid][$cid] = ($c['type'] === 'benefit') ? ($maxv ? $xij / $maxv : 0.0) : ($xij ? $minv / $xij : 0.0);
    }

    // Breakdown user login
    $x = $X[$user['id']][$cid] ?? 0.0;
    $r = $R[$user['id']][$cid] ?? 0.0;
    $w = $W[$cid];
    $contrib = $w * $r;
    $totalVi += $contrib;

    $breakdown[] = [
        'criterion' => $c,
        'xij' => $x,
        'rij' => $r,
        'weight' => $w,
        'contrib' => $contrib
    ];
}

// Ambil top 3 karyawan
$top3 = array_slice($rankRows, 0, 3);

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<div class="container mt-4">
    <h4>Periode: <?= htmlspecialchars($period) ?></h4>

    <div class="row g-4">
        <!-- Top 3 Karyawan -->
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Top 3 Karyawan Periode Ini</div>
                <div class="card-body table-responsive">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Nama</th>
                                <th>Skor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top3 as $r): ?>
                                <tr>
                                    <td><?= (int)$r['rank'] ?></td>
                                    <td><?= htmlspecialchars($r['name']) ?></td>
                                    <td><?= number_format((float)$r['score'], 4) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Skor User -->
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Skor & Ranking Anda</div>
                <div class="card-body">
                    <h5><?= htmlspecialchars($user['name']) ?></h5>
                    <?php if ($myResult): ?>
                        <p>Skor Akhir: <?= number_format((float)$myResult['score'], 4) ?></p>
                        <p>Ranking: <?= (int)$myResult['rank'] ?></p>
                    <?php else: ?>
                        <p class="text-muted">Belum dihitung oleh Admin</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Breakdown Kriteria -->
    <div class="card mt-4">
        <div class="card-header">Breakdown Kriteria</div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-hover align-middle">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Kriteria</th>
                        <th>Nilai X</th>
                        <th>r (Normalisasi)</th>
                        <th>w·r</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($breakdown as $b): ?>
                        <tr>
                            <td><?= htmlspecialchars($b['criterion']['code']) ?></td>
                            <td><?= htmlspecialchars($b['criterion']['name']) ?></td>
                            <td><?= number_format($b['xij'], 4) ?></td>
                            <td><?= number_format($b['rij'], 4) ?></td>
                            <td><?= number_format($b['contrib'], 4) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light">
                        <th colspan="4" class="text-end">Σ(w·r)</th>
                        <th><?= number_format($totalVi, 4) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php
include __DIR__ . '/../../includes/footer.php';
?>