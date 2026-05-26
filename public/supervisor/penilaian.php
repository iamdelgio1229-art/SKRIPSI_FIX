<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['supervisor']);
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/csrf.php';

$pdo = get_pdo();

/* =======================
   MODE (INPUT / EDIT)
======================= */
$mode = $_GET['mode'] ?? 'input'; // input | edit
$isInput = $mode === 'input';
$isEdit  = $mode === 'edit';

/* =======================
   PERIODE AKTIF
======================= */
$activePeriods = $pdo->query("
  SELECT period, description
  FROM evaluation_periods
  WHERE status='ACTIVE'
  ORDER BY period DESC
")->fetchAll(PDO::FETCH_ASSOC);

$selectedPeriod = $_GET['period'] ?? ($activePeriods[0]['period'] ?? '');

/* =======================
   USER
======================= */
$supervisorId = (int)($_SESSION['user']['id'] ?? 0);
$selectedEmployeeId = (int)($_GET['employee_id'] ?? 0);

/* =======================
   DATA KARYAWAN
======================= */

// EDIT → hanya yang sudah dinilai
$st = $pdo->prepare("
  SELECT DISTINCT u.id, u.name
  FROM users u
  JOIN supervisor_ratings sr ON sr.employee_id = u.id
  WHERE sr.period=? AND sr.supervisor_id=? AND u.is_active=1
  ORDER BY u.name
");
$st->execute([$selectedPeriod, $supervisorId]);
$karyawanEdit = $st->fetchAll(PDO::FETCH_ASSOC);

// INPUT → yang belum dinilai
$st = $pdo->prepare("
  SELECT u.id, u.name
  FROM users u
  WHERE u.role='karyawan' AND u.is_active=1
    AND u.id NOT IN (
      SELECT employee_id FROM supervisor_ratings
      WHERE period=? AND supervisor_id=?
    )
  ORDER BY u.name
");
$st->execute([$selectedPeriod, $supervisorId]);
$karyawanInput = $st->fetchAll(PDO::FETCH_ASSOC);

/* =======================
   KRITERIA & SKALA
======================= */
$criteria = $pdo->query("
  SELECT * FROM criteria
  WHERE source='supervisor' AND is_active=1
  ORDER BY id
")->fetchAll(PDO::FETCH_ASSOC);

$scale = $pdo->query("
  SELECT * FROM rating_scale
  ORDER BY score DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =======================
   PREFILL NILAI (EDIT)
======================= */
$existingRatings = [];
if ($isEdit && $selectedEmployeeId > 0) {
  $st = $pdo->prepare("
    SELECT criterion_id, score
    FROM supervisor_ratings
    WHERE period=? AND employee_id=? AND supervisor_id=?
  ");
  $st->execute([$selectedPeriod, $selectedEmployeeId, $supervisorId]);
  foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $existingRatings[(int)$r['criterion_id']] = (int)$r['score'];
  }
}

/* =======================
   SIMPAN DATA
======================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die();

  $period = $_POST['period'];
  $employeeId = $isEdit ? $selectedEmployeeId : (int)$_POST['employee_id'];

  if ($employeeId <= 0) {
    header("Location: penilaian.php?mode=$mode&period=$period&err=Pilih karyawan");
    exit;
  }

  try {
    $pdo->beginTransaction();

    $ins = $pdo->prepare("
      REPLACE INTO supervisor_ratings
      (period, employee_id, supervisor_id, criterion_id, score)
      VALUES (?,?,?,?,?)
    ");

    foreach ($criteria as $c) {
      $cid = (int)$c['id'];
      if (!isset($_POST["crit_$cid"])) continue;
      $ins->execute([
        $period,
        $employeeId,
        $supervisorId,
        $cid,
        (int)$_POST["crit_$cid"]
      ]);
    }

    $pdo->commit();
    header("Location: penilaian.php?mode=edit&period=$period&employee_id=$employeeId&ok=1");
    exit;
  } catch (Throwable $e) {
    $pdo->rollBack();
    header("Location: penilaian.php?mode=$mode&period=$period&err=Gagal menyimpan");
    exit;
  }
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<div class="container-fluid">

  <h4 class="mb-3">Penilaian Karyawan</h4>

  <!-- SWITCH MODE -->
  <div class="mb-3">
    <a href="?mode=input&period=<?= $selectedPeriod ?>" class="btn btn-sm btn-outline-success">+ Input Baru</a>
    <a href="?mode=edit&period=<?= $selectedPeriod ?>" class="btn btn-sm btn-outline-primary">✏️ Edit Penilaian</a>
    <a href="detail.php" class="btn btn-sm btn-outline-info">Detail</a>
  </div>

  <form method="get" class="mb-3 row g-3">
    <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">

    <div class="col-md-4">
      <label class="form-label">Periode Aktif</label>
      <select name="period" class="form-select" onchange="this.form.submit()">
        <?php foreach ($activePeriods as $p): ?>
          <option value="<?= htmlspecialchars($p['period']) ?>"
            <?= $p['period'] === $selectedPeriod ? 'selected' : '' ?>>
            <?= htmlspecialchars($p['period']) ?>
            <?= $p['description'] ? ' - ' . htmlspecialchars($p['description']) : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
  </form>


  <!-- SELECT EDIT -->
  <?php if ($isEdit): ?>
    <form method="get" class="mb-4">
      <input type="hidden" name="mode" value="edit">
      <input type="hidden" name="period" value="<?= $selectedPeriod ?>">
      <label class="form-label">Pilih Karyawan (Edit)</label>
      <select name="employee_id" class="form-select" onchange="this.form.submit()" required>
        <option value="">- Pilih -</option>
        <?php foreach ($karyawanEdit as $k): ?>
          <option value="<?= $k['id'] ?>" <?= $k['id'] == $selectedEmployeeId ? 'selected' : '' ?>>
            <?= htmlspecialchars($k['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
  <?php endif; ?>

  <!-- FORM NILAI -->
  <form method="post" class="card p-3">
    <?= csrf_field() ?>
    <input type="hidden" name="period" value="<?= $selectedPeriod ?>">

    <?php if ($isInput): ?>
      <label class="form-label">Karyawan (Input Baru)</label>
      <select name="employee_id" class="form-select mb-3" required>
        <option value="">- Pilih -</option>
        <?php foreach ($karyawanInput as $k): ?>
          <option value="<?= $k['id'] ?>"><?= htmlspecialchars($k['name']) ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>

    <div class="row">
      <?php foreach ($criteria as $c):
        $cid = (int)$c['id'];
        $old = $existingRatings[$cid] ?? '';
      ?>
        <div class="col-md-4 mb-3">
          <label class="form-label"><?= htmlspecialchars($c['name']) ?></label>
          <select name="crit_<?= $cid ?>" class="form-select" required>
            <option value="">- Pilih -</option>
            <?php foreach ($scale as $s): ?>
              <option value="<?= $s['score'] ?>" <?= $old == $s['score'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($s['label']) ?> (<?= $s['score'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>
    </div>

    <button class="btn btn-primary">Simpan Penilaian</button>
  </form>
</div>

<!-- SWEETALERT2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<?php if (isset($_GET['ok'])): ?>
  <script>
    Swal.fire({
      icon: 'success',
      title: 'Berhasil',
      text: 'Penilaian berhasil disimpan',
      timer: 1800,
      showConfirmButton: false
    });
  </script>
<?php endif; ?>

<?php if (isset($_GET['err'])): ?>
  <script>
    Swal.fire({
      icon: 'error',
      title: 'Gagal',
      text: '<?= htmlspecialchars($_GET['err']) ?>'
    });
  </script>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>