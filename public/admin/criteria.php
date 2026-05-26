<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';

$pdo = get_pdo();
$msg = '';
$err = '';

/* =========================
   HANDLE POST
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();
  $do = $_POST['do'] ?? '';

  try {
    if ($do === 'create' || $do === 'update') {

      $code   = strtoupper(trim($_POST['code'] ?? ''));
      $name   = trim($_POST['name'] ?? '');
      $type   = $_POST['type'] ?? '';
      $source = $_POST['source'] ?? '';
      $weight = (float)($_POST['weight'] ?? 0);
      $active = isset($_POST['is_active']) ? 1 : 0;
      $exclude_norm = isset($_POST['exclude_norm']) ? 1 : 0;

      if (!preg_match('/^[A-Z0-9]{2,8}$/', $code)) throw new Exception('Kode harus 2–8 huruf/angka uppercase');
      if ($name === '') throw new Exception('Nama kosong');
      if (!in_array($type, ['benefit', 'cost'], true)) throw new Exception('Type invalid');
      if (!in_array($source, ['supervisor', 'auto'], true)) throw new Exception('Source invalid');

      if ($do === 'create') {
        $stmt = $pdo->prepare("INSERT INTO criteria (code,name,type,source,weight,is_active,exclude_norm)
                               VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$code, $name, $type, $source, $weight, $active, $exclude_norm]);
        $msg = 'Kriteria berhasil dibuat';
      } else {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE criteria 
                               SET code=?, name=?, type=?, source=?, weight=?, is_active=?, exclude_norm=? 
                               WHERE id=?");
        $stmt->execute([$code, $name, $type, $source, $weight, $active, $exclude_norm, $id]);
        $msg = 'Kriteria berhasil diperbarui';
      }
    } elseif ($do === 'delete') {
      $id = (int)($_POST['id'] ?? 0);
      $pdo->prepare("DELETE FROM criteria WHERE id=?")->execute([$id]);
      $msg = 'Kriteria dihapus';
    } elseif ($do === 'normalize') {

      // Ambil bobot exclude
      $rows_ex = $pdo->query("SELECT weight FROM criteria WHERE is_active=1 AND exclude_norm=1")->fetchAll();
      $sum_ex = array_sum(array_column($rows_ex, 'weight')); // bobot tetap

      // Ambil bobot non exclude
      $rows = $pdo->query("SELECT id, weight FROM criteria WHERE is_active=1 AND exclude_norm=0")->fetchAll();
      $sum = array_sum(array_column($rows, 'weight'));

      if ($sum == 0) {
        throw new Exception("Tidak ada bobot yang dapat dinormalisasi");
      }

      // sisa = 1 - total exclude
      $remaining = 1 - $sum_ex;
      if ($remaining < 0) $remaining = 0;

      $upd = $pdo->prepare("UPDATE criteria SET weight=? WHERE id=?");

      // Normalisasi dan pembulatan
      $total = $sum_ex; // mulai dari bobot exclude
      foreach ($rows as $r) {
        $newW = round(($r['weight'] / $sum) * $remaining, 6); // bulatkan 6 desimal
        $upd->execute([$newW, $r['id']]);
        $total += $newW;
      }

      // Koreksi selisih kecil agar total tepat 1
      $diff = 1 - $total;
      if ($diff != 0 && !empty($rows)) {
        $firstId = $rows[0]['id'];
        $firstWeight = $pdo->query("SELECT weight FROM criteria WHERE id=$firstId")->fetchColumn();
        $upd->execute([$firstWeight + $diff, $firstId]);
      }

      $msg = 'Normalisasi selesai (mempertahankan bobot exclude)';
    }
  } catch (Throwable $e) {
    $err = 'Gagal: ' . $e->getMessage();
  }

  header("Location: criteria.php?" . http_build_query(['msg' => $msg, 'err' => $err]));
  exit;
}

/* =========================
   LOAD DATA
   ========================= */
$edit = null;
if (isset($_GET['edit'])) {
  $id = (int)$_GET['edit'];
  $st = $pdo->prepare("SELECT * FROM criteria WHERE id=?");
  $st->execute([$id]);
  $edit = $st->fetch();
}

$list = $pdo->query("SELECT * FROM criteria ORDER BY id ASC")->fetchAll();
$sumActive = $pdo->query("SELECT SUM(weight) AS s FROM criteria WHERE is_active=1")->fetch()['s'] ?? 0;

/* =========================
   VIEW
   ========================= */
include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<h4>Manajemen Kriteria & Bobot</h4>

<?php if (!empty($_GET['msg'])): ?>
  <div class="alert alert-success"><?= htmlspecialchars($_GET['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($_GET['err'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_GET['err']) ?></div>
<?php endif; ?>

<div class="row">
  <div class="col-lg-4">

    <!-- FORM -->
    <div class="card mb-4">
      <div class="card-header"><?= $edit ? 'Edit Kriteria' : 'Tambah Kriteria' ?></div>
      <div class="card-body">

        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="<?= $edit ? 'update' : 'create' ?>">
          <?php if ($edit): ?>
            <input type="hidden" name="id" value="<?= $edit['id'] ?>">
          <?php endif; ?>

          <div class="mb-3">
            <label>Kode</label>
            <input type="text" name="code" class="form-control" maxlength="8" required value="<?= htmlspecialchars($edit['code'] ?? '') ?>">
          </div>

          <div class="mb-3">
            <label>Nama Kriteria</label>
            <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($edit['name'] ?? '') ?>">
          </div>

          <div class="mb-3">
            <label>Tipe</label>
            <select name="type" class="form-select">
              <option value="benefit" <?= isset($edit['type']) && $edit['type'] == 'benefit' ? 'selected' : '' ?>>Benefit</option>
              <option value="cost" <?= isset($edit['type']) && $edit['type'] == 'cost' ? 'selected' : '' ?>>Cost</option>
            </select>
          </div>

          <div class="mb-3">
            <label>Sumber Nilai</label>
            <select name="source" class="form-select">
              <option value="supervisor" <?= isset($edit['source']) && $edit['source'] == 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
              <option value="auto" <?= isset($edit['source']) && $edit['source'] == 'auto' ? 'selected' : '' ?>>Auto</option>
            </select>
          </div>

          <div class="mb-3">
            <label>Bobot</label>
            <input type="number" name="weight" step="0.0001" class="form-control" value="<?= $edit['weight'] ?? '0' ?>">
            <small class="text-muted">Ditampilkan otomatis sebagai % di tabel</small>
          </div>

          <div class="form-check mb-2">
            <input type="checkbox" name="is_active" class="form-check-input" id="act" <?= empty($edit) || $edit['is_active'] ? 'checked' : '' ?>>
            <label for="act">Aktif</label>
          </div>

          <div class="form-check mb-3">
            <input type="checkbox" name="exclude_norm" class="form-check-input" id="exn" <?= !empty($edit['exclude_norm']) ? 'checked' : '' ?>>
            <label for="exn">Jangan ikut normalisasi</label>
          </div>

          <button class="btn btn-primary"><?= $edit ? 'Update' : 'Simpan' ?></button>
          <?php if ($edit): ?>
            <a href="criteria.php" class="btn btn-secondary">Batal</a>
          <?php endif; ?>

        </form>

      </div>
    </div>

    <!-- Aksi -->
    <div class="card">
      <div class="card-header">Aksi Bobot</div>
      <div class="card-body">

        <p>Total bobot aktif: <strong><?= number_format($sumActive, 4) ?></strong></p>

        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="normalize">
          <button class="btn btn-success btn-sm">Normalisasi (Total = 1)</button>
        </form>

        <small class="text-muted">Kriteria dengan "Exclude" akan mempertahankan bobotnya.</small>

      </div>
    </div>

  </div>

  <div class="col-lg-8">

    <div class="card">
      <div class="card-header">Daftar Kriteria</div>
      <div class="card-body table-responsive">

        <table class="table table-striped table-sm">
          <thead>
            <tr>
              <th>ID</th>
              <th>Kode</th>
              <th>Nama</th>
              <th>Tipe</th>
              <th>Sumber</th>
              <th>Bobot</th>
              <th>%</th>
              <th>Exclude</th>
              <th>Aktif</th>
              <th>Aksi</th>
            </tr>
          </thead>

          <tbody>
            <?php foreach ($list as $c): ?>
              <tr>
                <td><?= $c['id'] ?></td>
                <td><?= htmlspecialchars($c['code']) ?></td>
                <td><?= htmlspecialchars($c['name']) ?></td>
                <td><?= $c['type'] ?></td>
                <td><?= $c['source'] ?></td>
                <td><?= number_format($c['weight'], 4) ?></td>
                <td><?= number_format($c['weight'] * 100, 2) ?>%</td>
                <td><?= $c['exclude_norm'] ? '✔' : '-' ?></td>
                <td><?= $c['is_active'] ? 'Ya' : '-' ?></td>
                <td>
                  <a class="btn btn-primary btn-sm" href="criteria.php?edit=<?= $c['id'] ?>">Edit</a>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="delete">
                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

      </div>
    </div>

  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>