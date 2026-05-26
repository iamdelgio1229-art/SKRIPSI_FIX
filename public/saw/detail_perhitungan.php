<?php
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/saw.php';

$pdo = get_pdo();

// ==============================
// Ambil periode dari GET atau periode terakhir di DB
// ==============================
if (isset($_GET['period']) && $_GET['period'] !== '') {
    $period = $_GET['period'];
} else {
    $period = $pdo->query("
        SELECT period FROM evaluation_periods 
        ORDER BY period DESC LIMIT 1
    ")->fetchColumn();
    if (!$period) {
        $period = date('Y-m'); // fallback kalau DB kosong
    }
}

// ==============================
// Ambil data SAW untuk preview
// ==============================
$data = compute_preview($period);

// Ambil kembali variabel agar tidak undefined
$criteria  = $data['criteria'];
$employees = $data['employees'];
$X         = $data['X'];
$R         = $data['R'];
$ranked    = $data['ranked'];

function compute_preview($period)
{
    $pdo = get_pdo();

    // Ambil kriteria
    $criteria = $pdo->query("SELECT * FROM criteria WHERE is_active=1")->fetchAll(PDO::FETCH_ASSOC);

    // Ambil karyawan
    $employees = $pdo->query("SELECT id,name FROM users WHERE role='karyawan' AND is_active=1")->fetchAll(PDO::FETCH_ASSOC);

    // --- Ambil Xij supervisor
    $stmtSup = $pdo->prepare("
        SELECT employee_id, criterion_id, AVG(score) AS avg_score
        FROM supervisor_ratings
        WHERE period = ?
        GROUP BY employee_id, criterion_id
    ");
    $stmtSup->execute([$period]);

    $X = [];
    foreach ($employees as $e) {
        $X[$e['id']] = [];
    }

    foreach ($stmtSup as $row) {
        $X[$row['employee_id']][$row['criterion_id']] = (float)$row['avg_score'];
    }

    // --- Ambil Xij auto (KHD/TLT/LBR)
    $stmtAgg = $pdo->prepare("
      SELECT u.id as employee_id,
        SUM(CASE WHEN a.checkin_status IN ('ONTIME','LATE') THEN 1 ELSE 0 END) as hadir_hari,
        SUM(CASE WHEN a.checkin_status='LATE' THEN 1 ELSE 0 END) as telat_hari,
        COALESCE(( SELECT SUM(orq.total_hours)
                   FROM overtime_requests orq
                   WHERE orq.user_id=u.id AND orq.status='APPROVED'
                     AND DATE_FORMAT(orq.start_time, '%Y-%m') = :period
        ),0) as lembur_jam
      FROM users u
      LEFT JOIN attendance a ON a.user_id=u.id AND DATE_FORMAT(a.tanggal,'%Y-%m') = :period
      WHERE u.role='karyawan' AND u.is_active=1
      GROUP BY u.id
    ");
    $stmtAgg->execute(['period' => $period]);
    $agg = $stmtAgg->fetchAll(PDO::FETCH_ASSOC);

    // ---- Mapping criteria code -> id
    $critByCode = [];
    foreach ($criteria as $c) {
        $critByCode[$c['code']] = $c;
    }

    foreach ($agg as $a) {
        $eid = $a['employee_id'];

        // Mapping kolom database → kode kriteria
        $map = [
            'KHD' => 'hadir_hari',
            'TLT' => 'telat_hari',
            'LBR' => 'lembur_jam'
        ];

        foreach ($map as $code => $columnName) {
            if (isset($critByCode[$code])) {
                $cid = $critByCode[$code]['id'];
                $X[$eid][$cid] = isset($a[$columnName]) ? (float)$a[$columnName] : 0;
            }
        }
    }

    // ==============================
    // Hitung normalisasi R_ij
    // ==============================
    $R = [];
    foreach ($criteria as $c) {
        $cid = $c['id'];

        // ambil semua nilai kolom X untuk kriteria ini
        $col = [];
        foreach ($employees as $e) {
            $eid = $e['id'];
            if (isset($X[$eid][$cid])) {
                $col[] = $X[$eid][$cid];
            }
        }

        if (empty($col)) continue;

        $maxv = max($col);
        $minv = min($col);

        foreach ($employees as $e) {
            $eid = $e['id'];
            if (!isset($X[$eid][$cid])) continue;

            $x = $X[$eid][$cid];

            if ($c['type'] === 'benefit') {
                $R[$eid][$cid] = ($maxv > 0) ? ($x / $maxv) : 0;
            } else {
                $R[$eid][$cid] = ($x > 0) ? ($minv / $x) : 0;
            }
        }
    }

    // ==============================
    // Hitung V_i
    // ==============================
    $V = [];
    foreach ($employees as $e) {
        $eid = $e['id'];

        $total = 0;
        foreach ($criteria as $c) {
            $cid = $c['id'];
            $w   = (float)$c['weight'];
            $rij = $R[$eid][$cid] ?? 0;
            $total += $w * $rij;
        }
        $V[$eid] = $total;
    }

    // Ranking
    arsort($V);
    $ranked = [];
    $rank = 1;
    foreach ($V as $eid => $score) {
        $ranked[] = [
            'employee_id' => $eid,
            'score' => $score,
            'rank'  => $rank++
        ];
    }

    return [
        'criteria'  => $criteria,
        'employees' => $employees,
        'X'         => $X,
        'R'         => $R,
        'ranked'    => $ranked
    ];
}
// ==============================
// Daftar periode yang pernah ada
// ==============================
$periods = $pdo->query("
    SELECT period 
    FROM evaluation_periods 
    ORDER BY period DESC
")->fetchAll(PDO::FETCH_COLUMN);


// Pastikan periode ada di evaluation_periods
$exists = $pdo->prepare("SELECT 1 FROM evaluation_periods WHERE period=? LIMIT 1");
$exists->execute([$period]);
if (!$exists->fetchColumn()) {
    throw new Exception("Periode $period belum ada di sistem.");
}
// ==============================

// Ambil kembali variabel agar tidak undefined
$criteria  = $data['criteria'];
$employees = $data['employees'];
$X         = $data['X'];
$R         = $data['R'];
$ranked    = $data['ranked'];

?>
<!DOCTYPE html>
<html>

<head>
    <title>Detail Perhitungan SAW</title>
    <style>
        table {
            border-collapse: collapse;
            width: 100%;
            margin-bottom: 30px;
        }

        th,
        td {
            border: 1px solid #444;
            padding: 6px;
            text-align: center;
        }

        th {
            background: #eee;
        }
    </style>
</head>

<body>

    <h2>Detail Perhitungan SAW Periode: <?= htmlspecialchars($period) ?></h2>
    <form method="get" style="margin-bottom: 20px;">
        <label for="period">Pilih Periode:</label>
        <select name="period" id="period" onchange="this.form.submit()">
            <?php foreach ($periods as $p): ?>
                <option value="<?= $p ?>" <?= ($p == $period ? 'selected' : '') ?>>
                    <?= $p ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <h3>Kriteria Aktif</h3>
    <table>
        <tr>
            <th>Kode</th>
            <th>Nama</th>
            <th>Tipe</th>
            <th>Bobot</th>
        </tr>
        <?php foreach ($criteria as $c): ?>
            <tr>
                <td><?= $c['code'] ?></td>
                <td><?= $c['name'] ?></td>
                <td><?= $c['type'] ?></td>
                <td><?= $c['weight'] ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <h3>Nilai Awal (Xij)</h3>
    <table>
        <tr>
            <th>Karyawan</th>
            <?php foreach ($criteria as $c): ?>
                <th><?= $c['code'] ?></th>
            <?php endforeach; ?>
        </tr>
        <?php foreach ($employees as $e): ?>
            <tr>
                <td><?= $e['name'] ?></td>
                <?php foreach ($criteria as $c): ?>
                    <td><?= $X[$e['id']][$c['id']] ?? '-' ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </table>

    <h3>Normalisasi (Rij)</h3>
    <table>
        <tr>
            <th>Karyawan</th>
            <?php foreach ($criteria as $c): ?>
                <th><?= $c['code'] ?></th>
            <?php endforeach; ?>
        </tr>
        <?php foreach ($employees as $e): ?>
            <tr>
                <td><?= $e['name'] ?></td>
                <?php foreach ($criteria as $c): ?>
                    <td><?= number_format($R[$e['id']][$c['id']] ?? 0, 4) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </table>

    <h3>Skor Akhir (Vi)</h3>
    <table>
        <tr>
            <th>Karyawan</th>
            <th>Skor</th>
            <th>Rank</th>
        </tr>
        <?php foreach ($ranked as $r): ?>
            <?php
            $name = '';
            foreach ($employees as $e) if ($e['id'] == $r['employee_id']) $name = $e['name'];
            ?>
            <tr>
                <td><?= $name ?></td>
                <td><?= number_format($r['score'], 4) ?></td>
                <td><?= $r['rank'] ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

</body>

</html>