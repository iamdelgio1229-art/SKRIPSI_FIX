<?php
require_once __DIR__ . '/../../lib/auth.php';
require_role(['admin']);
require_once __DIR__ . '/../../lib/db.php';

$pdo = get_pdo();

// Get current month and year for period
// Ambil bulan & tahun dari user jika ada, jika tidak gunakan default
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$currentPeriod = $currentYear . '-' . str_pad($currentMonth, 2, '0', STR_PAD_LEFT);



// Statistics queries
$totalEmployees = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'karyawan' AND is_active = 1")->fetch()['count'];
$totalSupervisors = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'supervisor' AND is_active = 1")->fetch()['count'];

// Attendance statistics for current month
$stmt = $pdo->prepare("
  SELECT
    COUNT(CASE WHEN checkin_status = 'ONTIME' THEN 1 END) as ontime_count,
    COUNT(CASE WHEN checkin_status = 'LATE' THEN 1 END) as late_count,
    COUNT(CASE WHEN checkin_status = 'ALPA' THEN 1 END) as absent_count,
    COUNT(*) as total_attendance
  FROM attendance
  WHERE MONTH(tanggal) = :month AND YEAR(tanggal) = :year
");
$stmt->execute(['month' => $currentMonth, 'year' => $currentYear]);
$attendanceStats = $stmt->fetch();


// Overtime requests statistics
$stmt = $pdo->prepare("
  SELECT
    COUNT(CASE WHEN status = 'PENDING' THEN 1 END) as pending_count,
    COUNT(CASE WHEN status = 'APPROVED' THEN 1 END) as approved_count,
    COUNT(CASE WHEN status = 'REJECTED' THEN 1 END) as rejected_count
  FROM overtime_requests
  WHERE MONTH(created_at) = :month AND YEAR(created_at) = :year
");
$stmt->execute(['month' => $currentMonth, 'year' => $currentYear]);
$overtimeStats = $stmt->fetch();


// Leave requests statistics
$stmt = $pdo->prepare("
  SELECT
    COUNT(CASE WHEN status = 'PENDING' THEN 1 END) as pending_count,
    COUNT(CASE WHEN status = 'APPROVED' THEN 1 END) as approved_count,
    COUNT(CASE WHEN status = 'REJECTED' THEN 1 END) as rejected_count
  FROM leave_requests
  WHERE MONTH(created_at) = :month AND YEAR(created_at) = :year
");
$stmt->execute(['month' => $currentMonth, 'year' => $currentYear]);
$leaveStats = $stmt->fetch();


// SAW Results for current period
$sawResults = $pdo->query("
  SELECT COUNT(*) as total_evaluations,
         AVG(score) as avg_score,
         MAX(score) as max_score,
         MIN(score) as min_score
  FROM saw_results
  WHERE period = '$currentPeriod'
")->fetch();

$topEmployees = $pdo->query("
  SELECT sr.employee_id, u.name, sr.score, sr.rank,
         CASE WHEN sr.is_best = 1 THEN 'Best Performer' ELSE 'Top Performer' END as status
  FROM saw_results sr
  JOIN users u ON sr.employee_id = u.id
  WHERE sr.period = '$currentPeriod'
  ORDER BY sr.rank ASC
  LIMIT 5
")->fetchAll();

// Recent activities (last 10)
$recentActivities = $pdo->query("
  (SELECT 'attendance' as type, CONCAT(u.name, ' melakukan check-in') as description,
          a.created_at as timestamp, u.name as user_name
   FROM attendance a
   JOIN users u ON a.user_id = u.id
   ORDER BY a.created_at DESC LIMIT 5)
  UNION ALL
  (SELECT 'overtime' as type, CONCAT(u.name, ' mengajukan lembur') as description,
          o.created_at as timestamp, u.name as user_name
   FROM overtime_requests o
   JOIN users u ON o.user_id = u.id
   ORDER BY o.created_at DESC LIMIT 5)
  ORDER BY timestamp DESC LIMIT 10
")->fetchAll();

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<form method="GET" class="mb-4 d-flex align-items-center gap-2">
  <label for="month">Bulan:</label>
  <select name="month" id="month" class="form-select">
    <?php
    for ($m = 1; $m <= 12; $m++) {
      $selected = (isset($_GET['month']) && $_GET['month'] == $m) ? 'selected' : '';
      echo "<option value='$m' $selected>" . date('F', mktime(0, 0, 0, $m, 1)) . "</option>";
    }
    ?>
  </select>

  <label for="year">Tahun:</label>
  <select name="year" id="year" class="form-select">
    <?php
    $currentYearDefault = date('Y');
    for ($y = $currentYearDefault - 5; $y <= $currentYearDefault + 1; $y++) {
      $selected = (isset($_GET['year']) && $_GET['year'] == $y) ? 'selected' : '';
      echo "<option value='$y' $selected>$y</option>";
    }
    ?>
  </select>

  <button type="submit" class="btn btn-primary">Tampilkan</button>
</form>

<div class="dashboard-header mb-4">
  <h2 class="mb-0">
    <i class="fas fa-tachometer-alt me-2"></i>
    Dashboard Admin
  </h2>
  <small class="text-muted">
    Ringkasan sistem bulan <?= date('F', mktime(0, 0, 0, $currentMonth, 1)) . ' ' . $currentYear ?>
  </small>
</div>


<!-- Statistics Cards -->
<div class="row g-4 mb-4">
  <!-- Employee Stats -->
  <div class="col-xl-3 col-md-6">
    <div class="card stats-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center">
        <div class="stats-icon bg-primary bg-opacity-10 text-primary me-3">
          <i class="fas fa-users fa-2x"></i>
        </div>
        <div class="flex-grow-1">
          <h3 class="card-title mb-1 text-primary"><?= number_format($totalEmployees) ?></h3>
          <p class="card-text text-muted mb-0">Total Karyawan</p>
        </div>
      </div>
    </div>
  </div>

  <div class="col-xl-3 col-md-6">
    <div class="card stats-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center">
        <div class="stats-icon bg-success bg-opacity-10 text-success me-3">
          <i class="fas fa-user-tie fa-2x"></i>
        </div>
        <div class="flex-grow-1">
          <h3 class="card-title mb-1 text-success"><?= number_format($totalSupervisors) ?></h3>
          <p class="card-text text-muted mb-0">Total Supervisor</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Attendance Stats -->
  <div class="col-xl-3 col-md-6">
    <div class="card stats-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center">
        <div class="stats-icon bg-info bg-opacity-10 text-info me-3">
          <i class="fas fa-clock fa-2x"></i>
        </div>
        <div class="flex-grow-1">
          <h3 class="card-title mb-1 text-info"><?= number_format($attendanceStats['total_attendance']) ?></h3>
          <p class="card-text text-muted mb-0">Total Absensi Bulan Ini</p>
          <small class="text-success">
            <i class="fas fa-check-circle me-1"></i>
            <?= $attendanceStats['ontime_count'] ?> Tepat Waktu
          </small>
        </div>
      </div>
    </div>
  </div>

  <!-- SAW Results -->
  <div class="col-xl-3 col-md-6">
    <div class="card stats-card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center">
        <div class="stats-icon bg-warning bg-opacity-10 text-warning me-3">
          <i class="fas fa-chart-line fa-2x"></i>
        </div>
        <div class="flex-grow-1">
          <h3 class="card-title mb-1 text-warning">
            <?= $sawResults['total_evaluations'] ? number_format($sawResults['avg_score'], 3) : '0.000' ?>
          </h3>
          <p class="card-text text-muted mb-0">Rata-rata SAW Score</p>
          <small class="text-muted">
            <?= $sawResults['total_evaluations'] ?> Evaluasi
          </small>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Top Performers and Charts -->
<div class="row g-4 mb-4">
  <!-- Top Performing Employees -->
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-light">
        <h5 class="card-title mb-0">
          <i class="fas fa-trophy me-2"></i>
          Karyawan Terbaik Bulan Ini
        </h5>
      </div>
      <div class="card-body">
        <?php if (empty($topEmployees)): ?>
          <div class="text-center text-muted py-4">
            <i class="fas fa-users fa-3x mb-3"></i>
            <p>Belum ada data penilaian untuk periode ini</p>
          </div>
        <?php else: ?>
          <div class="top-performers-list">
            <?php foreach ($topEmployees as $index => $employee): ?>
              <div class="performer-item d-flex align-items-center justify-content-between p-3 mb-2 rounded
              <?= $employee['status'] === 'Best Performer' ? 'bg-warning bg-opacity-10 border border-warning' : 'bg-light' ?>">
                <div class="d-flex align-items-center">
                  <div class="rank-badge me-3">
                    <?php if ($index === 0): ?>
                      <i class="fas fa-crown text-warning fa-lg"></i>
                    <?php elseif ($index === 1): ?>
                      <i class="fas fa-medal text-secondary fa-lg"></i>
                    <?php elseif ($index === 2): ?>
                      <i class="fas fa-award text-danger fa-lg"></i>
                    <?php else: ?>
                      <span class="badge bg-primary rounded-circle" style="width: 30px; height: 30px; display: flex; align-items: center; justify-content: center;">
                        <?= $index + 1 ?>
                      </span>
                    <?php endif; ?>
                  </div>
                  <div>
                    <h6 class="mb-1">
                      <strong><?= htmlspecialchars($employee['name']) ?></strong>
                      <?php if ($employee['status'] === 'Best Performer'): ?>
                        <span class="badge bg-warning text-dark ms-2">
                          <i class="fas fa-star"></i> Best Performer
                        </span>
                      <?php endif; ?>
                    </h6>
                    <small class="text-muted">
                      Rank #<?= $employee['rank'] ?> • Score: <?= number_format((float)$employee['score'], 4) ?>
                    </small>
                  </div>
                </div>
                <div class="score-display">
                  <span class="h4 mb-0 text-primary fw-bold">
                    <?= number_format((float)$employee['score'], 4) ?>
                  </span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Attendance Breakdown -->
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-light">
        <h5 class="card-title mb-0">
          <i class="fas fa-chart-pie me-2"></i>
          Breakdown Absensi Bulan Ini
        </h5>
      </div>
      <div class="card-body">
        <canvas id="attendanceChart" width="400" height="300"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Requests Overview -->
<div class="row g-4 mb-4">
  <div class="col-12">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-light">
        <h5 class="card-title mb-0">
          <i class="fas fa-tasks me-2"></i>
          Status Permintaan Bulan Ini
        </h5>
      </div>
      <div class="card-body">
        <div class="row g-3">
          <!-- Overtime Requests -->
          <div class="col-md-6">
            <div class="text-center p-4 bg-light rounded">
              <h4 class="text-primary mb-1">
                <i class="fas fa-moon fa-2x me-2"></i>
                <?= $overtimeStats['pending_count'] + $overtimeStats['approved_count'] + $overtimeStats['rejected_count'] ?>
              </h4>
              <p class="text-muted mb-2">Pengajuan Lembur</p>
              <div class="d-flex justify-content-center gap-2">
                <span class="badge bg-warning px-3 py-2">
                  <i class="fas fa-clock me-1"></i> Pending: <?= $overtimeStats['pending_count'] ?>
                </span>
                <span class="badge bg-success px-3 py-2">
                  <i class="fas fa-check me-1"></i> Approved: <?= $overtimeStats['approved_count'] ?>
                </span>
                <span class="badge bg-danger px-3 py-2">
                  <i class="fas fa-times me-1"></i> Rejected: <?= $overtimeStats['rejected_count'] ?>
                </span>
              </div>
            </div>
          </div>

          <!-- Leave Requests -->
          <div class="col-md-6">
            <div class="text-center p-4 bg-light rounded">
              <h4 class="text-danger mb-1">
                <i class="fas fa-calendar-times fa-2x me-2"></i>
                <?= $leaveStats['pending_count'] + $leaveStats['approved_count'] + $leaveStats['rejected_count'] ?>
              </h4>
              <p class="text-muted mb-2">Pengajuan Cuti/Ijin</p>
              <div class="d-flex justify-content-center gap-2">
                <span class="badge bg-warning px-3 py-2">
                  <i class="fas fa-clock me-1"></i> Pending: <?= $leaveStats['pending_count'] ?>
                </span>
                <span class="badge bg-success px-3 py-2">
                  <i class="fas fa-check me-1"></i> Approved: <?= $leaveStats['approved_count'] ?>
                </span>
                <span class="badge bg-danger px-3 py-2">
                  <i class="fas fa-times me-1"></i> Rejected: <?= $leaveStats['rejected_count'] ?>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Recent Activities -->
<div class="row">
  <div class="col-12">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-light">
        <h5 class="card-title mb-0">
          <i class="fas fa-history me-2"></i>
          Aktivitas Terbaru
        </h5>
      </div>
      <div class="card-body">
        <?php if (empty($recentActivities)): ?>
          <div class="text-center text-muted py-4">
            <i class="fas fa-inbox fa-3x mb-3"></i>
            <p>Belum ada aktivitas terbaru</p>
          </div>
        <?php else: ?>
          <div class="timeline">
            <?php foreach ($recentActivities as $activity): ?>
              <div class="timeline-item">
                <div class="timeline-marker bg-primary"></div>
                <div class="timeline-content">
                  <div class="d-flex justify-content-between align-items-start">
                    <div>
                      <p class="mb-1">
                        <strong><?= htmlspecialchars($activity['user_name']) ?></strong>
                        <?= htmlspecialchars($activity['description']) ?>
                      </p>
                      <small class="text-muted">
                        <i class="fas fa-clock me-1"></i>
                        <?= date('d M Y H:i', strtotime($activity['timestamp'])) ?>
                      </small>
                    </div>
                    <span class="badge bg-<?= $activity['type'] === 'attendance' ? 'info' : 'secondary' ?>">
                      <?= ucfirst($activity['type']) ?>
                    </span>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Chart.js Script -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', function() {
    // Attendance Chart
    const attendanceCtx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(attendanceCtx, {
      type: 'doughnut',
      data: {
        labels: ['Tepat Waktu', 'Terlambat', 'Alpa'],
        datasets: [{
          data: [
            <?= $attendanceStats['ontime_count'] ?>,
            <?= $attendanceStats['late_count'] ?>,
            <?= $attendanceStats['absent_count'] ?>
          ],
          backgroundColor: [
            '#28a745',
            '#ffc107',
            '#dc3545'
          ],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        plugins: {
          legend: {
            position: 'bottom'
          }
        }
      }
    });
  });
</script>

<style>
  .stats-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
  }

  .stats-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1) !important;
  }

  .stats-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .timeline {
    position: relative;
    padding-left: 30px;
  }

  .timeline::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #e9ecef;
  }

  .timeline-item {
    position: relative;
    margin-bottom: 20px;
  }

  .timeline-marker {
    position: absolute;
    left: -22px;
    top: 6px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    border: 2px solid #fff;
    box-shadow: 0 0 0 2px #e9ecef;
  }

  .timeline-content {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 8px;
    border-left: 4px solid #007bff;
  }

  .dashboard-header {
    border-bottom: 2px solid #e9ecef;
    padding-bottom: 1rem;
  }
</style>

<?php
include __DIR__ . '/../../includes/footer.php';
?>