<?php
$role = $_SESSION['user']['role'] ?? null;
$current_page = basename($_SERVER['PHP_SELF']);
?>
<div class="col-12 col-md-3 col-lg-2 sidebar" id="sidebar">
  <!-- Hamburger Menu Button -->
  <button class="hamburger-btn d-md-none" id="hamburgerBtn">
    <i class="fas fa-bars"></i>
  </button>

  <div class="sidebar-content">
    <div class="text-center py-3">
      <h5 class="text-white mb-4">
        <i class="fas fa-chart-line me-2"></i>
        SPK SAW
      </h5>
      <div class="user-role-badge">
        <span class="badge bg-light text-dark">
          <i class="fas fa-user-circle me-1"></i>
          <?= ucfirst($role) ?>
        </span>
      </div>
    </div>

  <ul class="nav flex-column">
    <?php if ($role === 'admin'): ?>
      <li class="nav-item">
        <a href="dashboard.php" class="nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
          <i class="fas fa-tachometer-alt"></i>
          <span>Dashboard</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="settings.php" class="nav-link <?= $current_page === 'settings.php' ? 'active' : '' ?>">
          <i class="fas fa-cog"></i>
          <span>Pengaturan</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="karyawan.php" class="nav-link <?= $current_page === 'karyawan.php' ? 'active' : '' ?>">
          <i class="fas fa-users"></i>
          <span>Data Karyawan</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="criteria.php" class="nav-link <?= $current_page === 'criteria.php' ? 'active' : '' ?>">
          <i class="fas fa-balance-scale"></i>
          <span>Bobot Kriteria</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="rekap_saw.php" class="nav-link <?= $current_page === 'rekap_saw.php' ? 'active' : '' ?>">
          <i class="fas fa-chart-bar"></i>
          <span>Rekap Penilaian</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="absensi.php" class="nav-link <?= $current_page === 'absensi.php' ? 'active' : '' ?>">
          <i class="fas fa-calendar-check"></i>
          <span>Absensi & Lembur</span>
        </a>
      </li>
    <?php elseif ($role === 'supervisor'): ?>
      <li class="nav-item">
        <a href="penilaian.php" class="nav-link <?= $current_page === 'penilaian.php' ? 'active' : '' ?>">
          <i class="fas fa-star"></i>
          <span>Penilaian Karyawan</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="persetujuan.php" class="nav-link <?= $current_page === 'persetujuan.php' ? 'active' : '' ?>">
          <i class="fas fa-check-circle"></i>
          <span>Verifikasi Ijin</span>
        </a>
      </li>
      <li>
        <a href="jadwal_lembur.php" class="nav-link <?= $current_page === 'jadwal_lembur.php' ? 'active' : '' ?>">
          <i class="fas fa-file-alt"></i>
          <span>Lembur</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="monitoring.php" class="nav-link <?= $current_page === 'monitoring.php' ? 'active' : '' ?>">
          <i class="fas fa-eye"></i>
          <span>Monitoring Absensi</span>
        </a>
      </li>
    <?php elseif ($role === 'karyawan'): ?>
      <li class="nav-item">
        <a href="absen.php" class="nav-link <?= $current_page === 'absen.php' ? 'active' : '' ?>">
          <i class="fas fa-clock"></i>
          <span>Absensi</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="lembur.php" class="nav-link <?= $current_page === 'lembur.php' ? 'active' : '' ?>">
          <i class="fas fa-moon"></i>
          <span>Pengajuan Lembur</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="riwayat.php" class="nav-link <?= $current_page === 'riwayat.php' ? 'active' : '' ?>">
          <i class="fas fa-history"></i>
          <span>Riwayat</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="penilaian.php" class="nav-link <?= $current_page === 'penilaian.php' ? 'active' : '' ?>">
          <i class="fas fa-trophy"></i>
          <span>Hasil Penilaian</span>
        </a>
      </li>
    <?php endif; ?>
  </ul>

    <div class="mt-auto p-3">
      <div class="text-center">
        <small class="text-white-50">
          <i class="fas fa-copyright me-1"></i>
          2024 SPK SAW
        </small>
      </div>
    </div>
  </div>
</div>
<div class="col-12 col-md-9 col-lg-10 py-4">