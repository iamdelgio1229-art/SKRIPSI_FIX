<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';
require_once __DIR__ . '/../../lib/saw.php';

$pdo = get_pdo();

// Ambil semua periode, urut dari terbaru
$periods = $pdo->query("
    SELECT ep.*,
           COUNT(sr.id) as evaluation_count,
           MAX(sr.score) as max_score,
           AVG(sr.score) as avg_score
    FROM evaluation_periods ep
    LEFT JOIN saw_results sr ON ep.period = sr.period
    GROUP BY ep.id
    ORDER BY ep.period DESC
")->fetchAll();

// Tentukan periode yang dipilih
$selected_period = $_GET['period'] ?? ($periods[0]['period'] ?? null);

// Pesan notifikasi
$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

// Handle form submissions untuk create, close, delete period
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();
  $action = $_POST['action'] ?? '';

  if ($action === 'create_period') {
    $period_new = $_POST['period'] ?? '';
    $description = $_POST['description'] ?? '';

    if (empty($period_new)) {
      header('Location: rekap_saw.php?err=Periode+wajib+diisi');
      exit;
    }

    if (!preg_match('/^\d{4}-\d{2}$/', $period_new)) {
      header('Location: rekap_saw.php?err=Format+periode+harus+YYYY-MM');
      exit;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM evaluation_periods WHERE period = ?");
    $stmt->execute([$period_new]);
    if ($stmt->fetchColumn() > 0) {
      header('Location: rekap_saw.php?err=Periode+sudah+ada');
      exit;
    }

    try {
      $stmt = $pdo->prepare("INSERT INTO evaluation_periods (period, description, status) VALUES (?, ?, 'ACTIVE')");
      $stmt->execute([$period_new, $description]);
      header('Location: rekap_saw.php?msg=Periode+berhasil+dibuat');
      exit;
    } catch (Throwable $e) {
      header('Location: rekap_saw.php?err=' . urlencode($e->getMessage()));
      exit;
    }
  } elseif ($action === 'close_period') {
    $period_id = (int)($_POST['period_id'] ?? 0);

    try {
      $stmt = $pdo->prepare("UPDATE evaluation_periods SET status = 'CLOSED', closed_at = NOW() WHERE id = ?");
      $stmt->execute([$period_id]);

      $stmt = $pdo->prepare("SELECT period FROM evaluation_periods WHERE id = ?");
      $stmt->execute([$period_id]);
      $period_str = $stmt->fetchColumn();

      compute_monthly_saw($period_str);

      header('Location: rekap_saw.php?period=' . urlencode($period_str) . '&msg=Periode+berhasil+ditutup+dan+penilaian+SAW+dihitung');
      exit;
    } catch (Throwable $e) {
      header('Location: rekap_saw.php?err=' . urlencode($e->getMessage()));
      exit;
    }
  } elseif ($action === 'delete_period') {
    $period_id = (int)($_POST['period_id'] ?? 0);

    try {
      $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM saw_results sr
                JOIN evaluation_periods ep ON sr.period = ep.period
                WHERE ep.id = ?
            ");
      $stmt->execute([$period_id]);
      $has_results = $stmt->fetchColumn() > 0;

      if ($has_results) {
        header('Location: rekap_saw.php?err=Tidak+dapat+menghapus+periode+yang+sudah+memiliki+hasil+penilaian');
        exit;
      }

      $stmt = $pdo->prepare("DELETE FROM evaluation_periods WHERE id = ?");
      $stmt->execute([$period_id]);

      header('Location: rekap_saw.php?msg=Periode+berhasil+dihapus');
      exit;
    } catch (Throwable $e) {
      header('Location: rekap_saw.php?err=' . urlencode($e->getMessage()));
      exit;
    }
  }
}

// Jika klik "Hitung Ulang SAW"
if (isset($_GET['hitung']) && $selected_period) {
  compute_monthly_saw($selected_period);
  header("Location: rekap_saw.php?period=" . urlencode($selected_period));
  exit;
}

// Ambil hasil SAW untuk periode yang dipilih
$rows = [];
if ($selected_period) {
  $stmt = $pdo->prepare("
        SELECT s.*, u.name 
        FROM saw_results s 
        JOIN users u ON u.id=s.employee_id 
        WHERE s.period=? 
        ORDER BY s.rank ASC
    ");
  $stmt->execute([$selected_period]);
  $rows = $stmt->fetchAll();
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<!-- Konten -->
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="mb-0">Rekap SAW</h4>
    <small class="text-muted">Hasil penilaian karyawan dengan metode SAW</small>
  </div>
  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createPeriodModal">
    <i class="fas fa-plus me-1"></i> Buat Periode Baru
  </button>
</div>

<?php if ($msg): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <?= htmlspecialchars($msg) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<?php if ($err): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <?= htmlspecialchars($err) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<!-- Pilih Periode -->
<div class="card mb-4">
  <div class="card-header">
    <h5 class="card-title mb-0">Pilih Periode</h5>
  </div>
  <div class="card-body">
    <form method="get" class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Periode</label>
        <select name="period" class="form-select" onchange="this.form.submit()">
          <?php foreach ($periods as $p): ?>
            <option value="<?= htmlspecialchars($p['period']) ?>" <?= $p['period'] === $selected_period ? 'selected' : '' ?>>
              <?= htmlspecialchars($p['period']) ?> - <?= htmlspecialchars($p['description'] ?: 'Tanpa deskripsi') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-label">&nbsp;</label>
        <a href="?period=<?= urlencode($selected_period) ?>&hitung=1" class="btn btn-primary d-block">Hitung Ulang SAW</a>
      </div>

      <div class="col-md-4">
        <label class="form-label">&nbsp;</label>
        <div class="d-flex gap-2">
          <?php if ($selected_period): ?>
            <a href="export_saw.php?period=<?= urlencode($selected_period) ?>&format=xls" target="_blank"
              class="btn btn-success d-block">
              <i class="fas fa-file-excel me-1"></i> Export Excel
            </a>

            <!-- Tombol ke detail SAW -->
            <a href="detail_saw.php?month=<?= urlencode($selected_period) ?>"
              class="btn btn-primary d-block">
              <i class="fas fa-eye me-1"></i> Lihat Detail
            </a>
          <?php else: ?>
            <button class="btn btn-success d-block" disabled>
              <i class="fas fa-file-excel me-1"></i> Export Excel
            </button>
            <button class="btn btn-primary d-block" disabled>
              <i class="fas fa-eye me-1"></i> Lihat Detail
            </button>
          <?php endif; ?>
        </div>
      </div>

    </form>
  </div>
</div>

<!-- Hasil SAW -->
<div class="card mb-4">
  <div class="card-header">
    <h5 class="card-title mb-0">Hasil SAW (Periode <?= htmlspecialchars($selected_period) ?>)</h5>
  </div>
  <div class="card-body table-responsive">
    <?php if ($rows): ?>
      <table class="table table-striped">
        <thead>
          <tr>
            <th>Rank</th>
            <th>Nama</th>
            <th>Skor</th>
            <th>Terbaik</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= (int)$r['rank'] ?></td>
              <td><?= htmlspecialchars($r['name']) ?></td>
              <td><?= number_format((float)$r['score'], 4) ?></td>
              <td><?= $r['is_best'] ? 'Ya' : '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="text-center py-3 text-muted">
        Hasil SAW untuk periode ini belum dihitung.
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Tabel Daftar Periode -->
<div class="card">
  <div class="card-header">
    <h5 class="card-title mb-0">Daftar Periode Penilaian</h5>
  </div>
  <div class="card-body">
    <?php if (empty($periods)): ?>
      <div class="text-center py-5">
        <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
        <h5 class="text-muted">Belum ada periode penilaian</h5>
        <p class="text-muted">Buat periode baru untuk memulai penilaian karyawan</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover">
          <thead class="table-light">
            <tr>
              <th>Periode</th>
              <th>Deskripsi</th>
              <th>Status</th>
              <th>Evaluasi</th>
              <th>Skor Rata-rata</th>
              <th>Skor Tertinggi</th>
              <th>Dibuat</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($periods as $p): ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($p['period']) ?></strong>
                  <?php if ($p['status'] === 'CLOSED'): ?>
                    <br><small class="text-muted">Ditutup: <?= date('d/m/Y H:i', strtotime($p['closed_at'])) ?></small>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($p['description'] ?: '-') ?></td>
                <td>
                  <span class="badge bg-<?= $p['status'] === 'ACTIVE' ? 'success' : 'secondary' ?>">
                    <?= $p['status'] === 'ACTIVE' ? 'Aktif' : 'Ditutup' ?>
                  </span>
                </td>
                <td>
                  <span class="badge bg-info"><?= number_format($p['evaluation_count']) ?> Karyawan</span>
                </td>
                <td><?= $p['avg_score'] !== null ? number_format((float)$p['avg_score'], 4) : '-' ?></td>
                <td><?= $p['max_score'] !== null ? number_format((float)$p['max_score'], 4) : '-' ?></td>
                <td><?= date('d/m/Y', strtotime($p['created_at'])) ?></td>
                <td>
                  <div class="btn-group" role="group">
                    <?php if ($p['status'] === 'ACTIVE'): ?>
                      <button type="button" class="btn btn-sm btn-warning"
                        onclick="closePeriod(<?= $p['id'] ?>, '<?= htmlspecialchars($p['period']) ?>')">
                        <i class="fas fa-lock"></i> Tutup
                      </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-danger"
                      onclick="deletePeriod(<?= $p['id'] ?>, '<?= htmlspecialchars($p['period']) ?>')">
                      <i class="fas fa-trash"></i> Hapus
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Buat Periode -->
<div class="modal fade" id="createPeriodModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fas fa-plus me-2"></i>Buat Periode Penilaian Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="post">
        <div class="modal-body">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_period">
          <div class="mb-3">
            <label class="form-label">Periode <span class="text-danger">*</span></label>
            <input type="month" name="period" class="form-control" required
              value="<?= date('Y-m', strtotime('-1 month')) ?>" max="<?= date('Y-m') ?>">
            <small class="text-muted">Format: YYYY-MM</small>
          </div>
          <div class="mb-3">
            <label class="form-label">Deskripsi</label>
            <textarea name="description" class="form-control" rows="3" placeholder="Opsional"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Buat Periode</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  function closePeriod(periodId, periodName) {
    Swal.fire({
      title: 'Tutup Periode?',
      html: `Apakah Anda yakin ingin menutup periode <strong>${periodName}</strong>?<br><small class="text-muted">Penilaian SAW akan dihitung otomatis setelah periode ditutup.</small>`,
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Ya, Tutup',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#ffc107',
      cancelButtonColor: '#6c757d'
    }).then(result => {
      if (result.isConfirmed) {
        const form = document.createElement('form');
        form.method = 'post';
        form.innerHTML = `
            <input type="hidden" name="action" value="close_period">
            <input type="hidden" name="period_id" value="${periodId}">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            `;
        document.body.appendChild(form);
        form.submit();
      }
    });
  }

  function deletePeriod(periodId, periodName) {
    Swal.fire({
      title: 'Hapus Periode?',
      html: `Apakah Anda yakin ingin menghapus periode <strong>${periodName}</strong>?<br><small class="text-danger">Periode yang sudah memiliki hasil penilaian tidak dapat dihapus.</small>`,
      icon: 'error',
      showCancelButton: true,
      confirmButtonText: 'Ya, Hapus',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#dc3545',
      cancelButtonColor: '#6c757d'
    }).then(result => {
      if (result.isConfirmed) {
        const form = document.createElement('form');
        form.method = 'post';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_period">
            <input type="hidden" name="period_id" value="${periodId}">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            `;
        document.body.appendChild(form);
        form.submit();
      }
    });
  }
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>