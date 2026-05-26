<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';

$pdo = get_pdo();

// Ambil periode dari form, default bulan ini
$currentPeriod = $_GET['month'] ?? date('Y-m');

// Ambil kriteria aktif
$criteria = $pdo->query("SELECT id, code, name, type, weight FROM criteria WHERE is_active=1")->fetchAll(PDO::FETCH_ASSOC);
$critById = [];
$critByCode = [];
foreach ($criteria as $c) {
    $critById[(int)$c['id']] = $c;
    $critByCode[$c['code']] = $c;
}

// Ambil semua karyawan aktif
$employees = $pdo->query("SELECT id, name FROM users WHERE role='karyawan' AND is_active=1")->fetchAll(PDO::FETCH_ASSOC);

// Siapkan array Xij
$X = [];
foreach ($employees as $e) {
    $X[(int)$e['id']] = [];
}

// Supervisor ratings
$stmtSup = $pdo->prepare("
    SELECT employee_id, criterion_id, AVG(score) as avg_score
    FROM supervisor_ratings
    WHERE period = :period
    GROUP BY employee_id, criterion_id
");
$stmtSup->execute(['period' => $currentPeriod]);
foreach ($stmtSup as $row) {
    $eid = (int)$row['employee_id'];
    $cid = (int)$row['criterion_id'];
    $X[$eid][$cid] = (float)$row['avg_score'];
}

// Auto source (absensi & lembur)
$stmtAgg = $pdo->prepare("
    SELECT u.id as employee_id,
        SUM(CASE WHEN a.checkin_status IN ('ONTIME','LATE') THEN 1 ELSE 0 END) as hadir_hari,
        SUM(CASE WHEN a.checkin_status='LATE' THEN 1 ELSE 0 END) as telat_hari,
        COALESCE((
            SELECT SUM(orq.total_hours) 
            FROM overtime_requests orq
            WHERE orq.user_id=u.id AND orq.status='APPROVED'
            AND DATE_FORMAT(orq.start_time, '%Y-%m') = :period
        ),0) as lembur_jam
    FROM users u
    LEFT JOIN attendance a ON a.user_id=u.id AND DATE_FORMAT(a.tanggal, '%Y-%m') = :period
    WHERE u.role='karyawan' AND u.is_active=1
    GROUP BY u.id
");
$stmtAgg->execute(['period' => $currentPeriod]);
$agg = [];
foreach ($stmtAgg as $row) {
    $agg[(int)$row['employee_id']] = [
        'KHD' => (float)$row['hadir_hari'],
        'TLT' => (float)$row['telat_hari'],
        'LBR' => (float)$row['lembur_jam'],
    ];
}

// Map ke X
foreach ($employees as $e) {
    $eid = (int)$e['id'];
    if (!isset($agg[$eid])) continue;
    foreach (['KHD', 'TLT', 'LBR'] as $code) {
        if (!isset($critByCode[$code])) continue;
        $cid = (int)$critByCode[$code]['id'];
        $X[$eid][$cid] = $agg[$eid][$code];
    }
}

// Xij
$initialScores = [];
foreach ($employees as $e) {
    $eid = (int)$e['id'];
    $row = ['employee' => $e['name']];
    foreach ($criteria as $c) {
        $cid = (int)$c['id'];
        $row[$c['code']] = $X[$eid][$cid] ?? 0;
    }
    $initialScores[] = $row;
}

// Normalisasi Rij dengan nama karyawan
$normalizedScores = [];
foreach ($initialScores as $i => $row) {
    $normalizedScores[$i]['employee'] = $row['employee']; // nama karyawan
    foreach ($criteria as $c) {
        if ($c['type'] === 'benefit') {
            $max = max(array_column($initialScores, $c['code']));
            $normalizedScores[$i][$c['code']] = $max ? $row[$c['code']] / $max : 0;
        } else { // cost
            $min = min(array_column($initialScores, $c['code']));
            $normalizedScores[$i][$c['code']] = $row[$c['code']] ? $min / $row[$c['code']] : 0;
        }
    }
}


// Skor akhir Vi
$finalScores = [];
foreach ($initialScores as $i => $row) {
    $vi = 0;
    foreach ($criteria as $c) {
        $vi += $normalizedScores[$i][$c['code']] * $c['weight'];
    }
    $finalScores[] = [
        'employee' => $row['employee'],
        'score' => $vi
    ];
}

// Urutkan & rank
usort($finalScores, fn($a, $b) => $b['score'] <=> $a['score']);
foreach ($finalScores as $i => &$row) {
    $row['rank'] = $i + 1;
}
unset($row);

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<!-- DataTables CSS & JS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<div class="container mt-4">
    <h2>Detail Perhitungan SAW Periode: <?= htmlspecialchars($currentPeriod) ?></h2>

    <!-- Filter Periode -->
    <form class="row g-3 my-3" method="get">
        <div class="col-auto">
            <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($currentPeriod) ?>">
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-primary">Tampilkan</button>
            <a href="rekap_saw.php" class="btn btn-secondary">Kembali</a>
        </div>
    </form>


    <?php
    $tables = [
        'Kriteria Aktif' => $criteria,
        'Nilai Awal (Xij)' => $initialScores,
        'Normalisasi (Rij)' => $normalizedScores,
        'Skor Akhir (Vi)' => $finalScores
    ];
    ?>

    <?php foreach ($tables as $title => $data): ?>
        <div class="card my-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><?= $title ?></h5>
                <button class="btn btn-sm btn-secondary toggle-table">Tampilkan/Sembunyikan</button>
            </div>
            <div class="card-body table-responsive" style="display:block;">
                <table class="table table-bordered table-sm table-striped dt-table">
                    <thead class="table-light">
                        <tr>
                            <?php
                            if ($title === 'Kriteria Aktif') echo '<th>Kode</th><th>Nama</th><th>Tipe</th><th>Bobot</th>';
                            elseif ($title === 'Nilai Awal (Xij)' || $title === 'Normalisasi (Rij)') {
                                echo '<th>Karyawan</th>';
                                foreach ($criteria as $c) echo "<th>{$c['code']}</th>";
                            } elseif ($title === 'Skor Akhir (Vi)') echo '<th>Karyawan</th><th>Skor</th><th>Rank</th>';
                            ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($data as $i => $row) {
                            echo '<tr';
                            if ($title === 'Skor Akhir (Vi)' && $row['rank'] === 1) echo ' class="table-success fw-bold"';
                            echo '>';

                            if ($title === 'Kriteria Aktif') {
                                echo "<td>{$row['code']}</td><td>{$row['name']}</td><td>{$row['type']}</td><td>" . number_format($row['weight'], 4) . "</td>";
                            } elseif ($title === 'Nilai Awal (Xij)' || $title === 'Normalisasi (Rij)') {
                                echo "<td>" . htmlspecialchars($row['employee'] ?? '-') . "</td>";
                                foreach ($criteria as $c) {
                                    $val = $row[$c['code']] ?? 0;
                                    echo '<td>';
                                    echo is_float($val) ? number_format($val, 4) : $val;
                                    echo '</td>';
                                }
                            } elseif ($title === 'Skor Akhir (Vi)') {
                                echo "<td>" . htmlspecialchars($row['employee'] ?? '-') . "</td><td>" . number_format($row['score'], 4) . "</td><td>{$row['rank']}</td>";
                            }

                            echo '</tr>';
                        }
                        ?>
                    </tbody>

                </table>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
    $(document).ready(function() {
        $('.dt-table').DataTable({
            paging: true,
            searching: true,
            ordering: true,
            info: true
        });

        $('.toggle-table').click(function() {
            $(this).closest('.card').find('.card-body').slideToggle();
        });
    });
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>