<?php
require_once __DIR__ . '/db.php';

/**
 * Konversi kategori ke skor supervisor (fallback jika UI kirim label)
 */
function label_to_score(PDO $pdo, string $label): int
{
  $stmt = $pdo->prepare("SELECT score FROM rating_scale WHERE label = ? LIMIT 1");
  $stmt->execute([$label]);
  $row = $stmt->fetch();
  return $row ? (int)$row['score'] : 0;
}

/**
 * Hitung SAW bulanan untuk semua karyawan aktif.
 * - period format: 'YYYY-MM'
 * - Normalisasi:
 *   - benefit: r_ij = x_ij / max(x_j)
 *   - cost:    r_ij = min(x_j) / x_ij
 * - Skor akhir V_i = sum(w_j * r_ij)
 * - Simpan ke saw_results & tentukan 1 terbaik (tie-breaker).
 */
function compute_monthly_saw(string $period): void
{
  $pdo = get_pdo();
  $pdo->beginTransaction();
  try {
    // Ambil karyawan aktif
    $employees = $pdo->query("SELECT id FROM users WHERE role='karyawan' AND is_active=1")->fetchAll();
    if (!$employees) {
      $pdo->commit();
      return;
    }

    // Ambil kriteria aktif
    $criteria = $pdo->query("SELECT * FROM criteria WHERE is_active=1")->fetchAll();
    if (!$criteria) {
      $pdo->commit();
      return;
    }

    // Kumpulkan x_ij per karyawan per kriteria
    // hasil: [employee_id][criterion_id] = xij (float/int)
    $X = [];
    foreach ($employees as $e) {
      $eid = (int)$e['id'];
      $X[$eid] = [];
    }

    // 1) Supervisor source
    $stmtSup = $pdo->prepare("
      SELECT employee_id, criterion_id, AVG(score) as avg_score
      FROM supervisor_ratings
      WHERE period = ?
      GROUP BY employee_id, criterion_id
    ");
    $stmtSup->execute([$period]);
    foreach ($stmtSup as $row) {
      $eid = (int)$row['employee_id'];
      $cid = (int)$row['criterion_id'];
      $X[$eid][$cid] = (float)$row['avg_score'];
    }

    // 2) Auto source (absensi & lembur)
    // Siapkan agregat per karyawan per periode
    $stmtAgg = $pdo->prepare("
      SELECT u.id as employee_id,
        SUM(CASE WHEN a.checkin_status IN ('ONTIME','LATE') THEN 1 ELSE 0 END) as hadir_hari,
        SUM(CASE WHEN a.checkin_status='LATE' THEN 1 ELSE 0 END) as telat_hari,
        COALESCE((
          SELECT SUM(orq.total_hours) FROM overtime_requests orq
          WHERE orq.user_id=u.id AND orq.status='APPROVED'
            AND DATE_FORMAT(orq.start_time, '%Y-%m') = :period
        ),0) as lembur_jam
      FROM users u
      LEFT JOIN attendance a ON a.user_id=u.id AND DATE_FORMAT(a.tanggal, '%Y-%m') = :period
      WHERE u.role='karyawan' AND u.is_active=1
      GROUP BY u.id
    ");
    $stmtAgg->execute(['period' => $period]);
    $agg = [];
    foreach ($stmtAgg as $row) {
      $agg[(int)$row['employee_id']] = [
        'KHD' => (float)$row['hadir_hari'],
        'TLT' => (float)$row['telat_hari'],
        'LBR' => (float)$row['lembur_jam'],
      ];
    }

    // Petakan criteria code -> id, type, weight
    $critById = [];
    $critByCode = [];
    foreach ($criteria as $c) {
      $critById[(int)$c['id']] = $c;
      $critByCode[$c['code']] = $c;
    }

    // Isi X untuk auto criteria
    foreach ($employees as $e) {
      $eid = (int)$e['id'];
      if (!isset($agg[$eid])) continue;
      foreach (['KHD', 'TLT', 'LBR'] as $code) {
        if (!isset($critByCode[$code])) continue;
        $cid = (int)$critByCode[$code]['id'];
        $X[$eid][$cid] = $agg[$eid][$code];
      }
    }

    // Hitung normalisasi per kriteria
    // Kumpulkan kolom X untuk masing-masing criterion
    $R = []; // normalized
    foreach ($criteria as $c) {
      $cid = (int)$c['id'];
      // ambil semua xij untuk kriteria ini
      $values = [];
      foreach ($employees as $e) {
        $eid = (int)$e['id'];
        if (isset($X[$eid][$cid])) {
          $values[] = (float)$X[$eid][$cid];
        }
      }
      if (empty($values)) continue;
      $maxv = max($values);
      $minv = min($values);
      foreach ($employees as $e) {
        $eid = (int)$e['id'];
        $xij = $X[$eid][$cid] ?? null;
        if ($xij === null) continue;
        if ($c['type'] === 'benefit') {
          $rij = ($maxv > 0) ? ($xij / $maxv) : 0.0;
        } else { // cost
          $rij = ($xij > 0) ? ($minv / $xij) : 0.0;
        }
        $R[$eid][$cid] = $rij;
      }
    }

    // Hitung Vi = sum(wj * rij)
    $V = [];
    foreach ($employees as $e) {
      $eid = (int)$e['id'];
      $sum = 0.0;
      foreach ($criteria as $c) {
        $cid = (int)$c['id'];
        $w = (float)$c['weight'];
        $rij = $R[$eid][$cid] ?? 0.0;
        $sum += $w * $rij;
      }
      $V[$eid] = $sum;
    }

    // Ranking
    arsort($V); // desc
    // Tie-breaker: jika ada nilai sama, prioritaskan Disiplin (DIS) lalu Kehadiran (KHD)
    $get_x = function (int $eid, string $code) use ($X, $critByCode): float {
      if (!isset($critByCode[$code])) return -INF;
      $cid = (int)$critByCode[$code]['id'];
      return isset($X[$eid][$cid]) ? (float)$X[$eid][$cid] : -INF;
    };

    // Susun array dengan tie-breaker
    $sorted = array_keys($V);
    usort($sorted, function ($a, $b) use ($V, $get_x) {
      if ($V[$a] === $V[$b]) {
        $dA = $get_x($a, 'DIS');
        $dB = $get_x($b, 'DIS');
        if ($dA === $dB) {
          $kA = $get_x($a, 'KHD');
          $kB = $get_x($b, 'KHD');
          if ($kA === $kB) return $a <=> $b; // deterministik
          return ($kA > $kB) ? -1 : 1;
        }
        return ($dA > $dB) ? -1 : 1;
      }
      return ($V[$a] > $V[$b]) ? -1 : 1;
    });

    // Simpan hasil
    $pdo->prepare("DELETE FROM saw_results WHERE period = ?")->execute([$period]);
    $ins = $pdo->prepare("INSERT INTO saw_results (period, employee_id, score, rank, is_best) VALUES (?,?,?,?,?)");
    $rank = 1;
    foreach ($sorted as $eid) {
      $is_best = ($rank === 1) ? 1 : 0;
      $ins->execute([$period, $eid, $V[$eid], $rank, $is_best]);
      $rank++;
    }

    $pdo->commit();
  } catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
  }
}
