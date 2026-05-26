<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';

$pdo = get_pdo();

$action = $_GET['action'] ?? '';
$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$msg    = '';
$err    = '';

// Handle POST actions (create/update/delete/reset)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();
  $do = $_POST['do'] ?? '';
  if ($do === 'create' || $do === 'update') {
    $name    = trim($_POST['name'] ?? '');
    $role    = $_POST['role'] ?? '';
    $jobdesk = trim($_POST['jobdesk'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $pass    = $_POST['password'] ?? '';

    if ($name === '' || !in_array($role, ['karyawan','supervisor','admin'], true) || $phone === '') {
      $err = 'Data tidak lengkap';
    } else {
      try {
        if ($do === 'create') {
          if ($pass === '') {
            $pass = substr(bin2hex(random_bytes(6)), 0, 10);
            $generated = true;
          }
          $hash = password_hash($pass, PASSWORD_BCRYPT);
          $stmt = $pdo->prepare("INSERT INTO users (name, role, jobdesk, phone, password_hash) VALUES (?,?,?,?,?)");
            $stmt->execute([$name, $role, $jobdesk, $phone, $hash]);
          $msg = 'User berhasil dibuat'.(!empty($generated) ? " (Password: $pass)" : '');
        } else {
          $uid = (int)($_POST['id'] ?? 0);
          if ($uid <= 0) throw new Exception('ID invalid');
          // Optional update password
            if ($pass !== '') {
              $hash = password_hash($pass, PASSWORD_BCRYPT);
              $stmt = $pdo->prepare("UPDATE users SET name=?, role=?, jobdesk=?, phone=?, password_hash=? WHERE id=?");
              $stmt->execute([$name,$role,$jobdesk,$phone,$hash,$uid]);
            } else {
              $stmt = $pdo->prepare("UPDATE users SET name=?, role=?, jobdesk=?, phone=? WHERE id=?");
              $stmt->execute([$name,$role,$jobdesk,$phone,$uid]);
            }
          $msg = 'User diperbarui';
        }
      } catch (Throwable $e) {
        $err = 'Gagal: '.$e->getMessage();
      }
    }
  } elseif ($do === 'delete') {
    $uid = (int)($_POST['id'] ?? 0);
    if ($uid > 0) {
      try {
        // Soft delete? Sekarang langsung hapus
        $pdo->prepare("DELETE FROM users WHERE id=? AND role!='admin'")->execute([$uid]);
        $msg = 'User dihapus';
      } catch (Throwable $e) {
        $err = 'Gagal hapus: '.$e->getMessage();
      }
    }
  } elseif ($do === 'resetpass') {
    $uid = (int)($_POST['id'] ?? 0);
    if ($uid > 0) {
      $newPass = substr(bin2hex(random_bytes(6)),0,10);
      $hash = password_hash($newPass, PASSWORD_BCRYPT);
      $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$hash,$uid]);
      $msg = 'Password baru: '.$newPass;
    }
  }

  // Redirect agar mencegah resubmit
  header('Location: karyawan.php?'.http_build_query(['msg'=>$msg,'err'=>$err]));
  exit;
}

// Ambil data list
$filter_role = $_GET['role'] ?? '';
$sql = "SELECT id,name,role,jobdesk,phone,is_active,created_at FROM users WHERE 1=1";
$params = [];
if ($filter_role && in_array($filter_role, ['karyawan','supervisor','admin'], true)) {
  $sql .= " AND role=?";
  $params[] = $filter_role;
}
$sql .= " ORDER BY role, name";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Ambil data edit
$editData = null;
if ($action === 'edit' && $id > 0) {
  $st = $pdo->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $editData = $st->fetch();
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<h4>Data Karyawan & Supervisor</h4>

<?php if ($msg): ?>
  <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
<?php endif; ?>

<div class="row">
  <div class="col-lg-4">
    <div class="card mb-4">
      <div class="card-header"><?= $editData ? 'Edit User' : 'Tambah User' ?></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="<?= $editData ? 'update' : 'create' ?>">
          <?php if ($editData): ?>
            <input type="hidden" name="id" value="<?= (int)$editData['id'] ?>">
          <?php endif; ?>
          <div class="mb-3">
            <label class="form-label">Nama</label>
            <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($editData['name'] ?? '') ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Role</label>
            <select name="role" class="form-select" required>
              <option value="">-Pilih-</option>
              <?php foreach (['karyawan','supervisor','admin'] as $r): ?>
                <option value="<?= $r ?>" <?= (isset($editData['role']) && $editData['role']===$r)?'selected':'' ?>><?= ucfirst($r) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Jobdesk</label>
            <input type="text" name="jobdesk" class="form-control" value="<?= htmlspecialchars($editData['jobdesk'] ?? '') ?>">
          </div>
            <div class="mb-3">
              <label class="form-label">Nomor Telepon</label>
              <input type="text" name="phone" class="form-control" required value="<?= htmlspecialchars($editData['phone'] ?? '') ?>">
            </div>
          <div class="mb-3">
            <label class="form-label">Password <?= $editData ? '(kosongkan jika tidak diubah)' : '' ?></label>
            <input type="password" name="password" class="form-control" <?= $editData ? '' : 'required' ?>>
          </div>
          <button class="btn btn-primary"><?= $editData ? 'Update' : 'Simpan' ?></button>
          <?php if ($editData): ?>
            <a href="karyawan.php" class="btn btn-secondary">Batal</a>
          <?php endif; ?>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header">Daftar User</div>
      <div class="card-body">
        <form class="row g-2 mb-3">
          <div class="col-auto">
            <select name="role" class="form-select">
              <option value="">Semua Role</option>
              <option value="karyawan" <?= $filter_role==='karyawan'?'selected':'' ?>>Karyawan</option>
              <option value="supervisor" <?= $filter_role==='supervisor'?'selected':'' ?>>Supervisor</option>
              <option value="admin" <?= $filter_role==='admin'?'selected':'' ?>>Admin</option>
            </select>
          </div>
          <div class="col-auto">
            <button class="btn btn-outline-primary">Filter</button>
          </div>
          <div class="col-auto">
            <a href="karyawan.php" class="btn btn-outline-secondary">Reset</a>
          </div>
        </form>
        <div class="table-responsive">
          <table class="table table-sm table-striped align-middle">
            <thead>
              <tr>
                <th>ID</th><th>Nama</th><th>Role</th><th>Jobdesk</th><th>Telepon</th><th>Dibuat</th><th>Aksi</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
              <tr>
                <td><?= (int)$u['id'] ?></td>
                <td><?= htmlspecialchars($u['name']) ?></td>
                <td><span class="badge bg-<?= $u['role']==='admin'?'danger':($u['role']==='supervisor'?'info':'secondary') ?>">
                  <?= htmlspecialchars($u['role']) ?></span></td>
                <td><?= htmlspecialchars($u['jobdesk']) ?></td>
                <td><?= htmlspecialchars($u['phone']) ?></td>
                <td><?= htmlspecialchars($u['created_at']) ?></td>
                <td style="width:190px">
                  <a class="btn btn-sm btn-primary" href="karyawan.php?action=edit&id=<?= $u['id'] ?>">Edit</a>
                  <?php if ($u['role']!=='admin'): ?>
                  <form class="d-inline" method="post" onsubmit="return confirm('Hapus user ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="delete">
                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <button class="btn btn-sm btn-danger">Hapus</button>
                  </form>
                  <?php endif; ?>
                  <form class="d-inline" method="post" onsubmit="return confirm('Reset password user ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="resetpass">
                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <button class="btn btn-sm btn-warning">Reset</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$users): ?>
              <tr><td colspan="7" class="text-center text-muted">Tidak ada data</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
        <small class="text-muted">Hapus langsung menghilangkan data user (tidak soft-delete). Sesuaikan jika ingin riwayat tetap tersimpan.</small>
      </div>
    </div>
  </div>
</div>
<?php
include __DIR__ . '/../../includes/footer.php';