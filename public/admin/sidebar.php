<?php $role = $_SESSION['user']['role'] ?? null; ?>
<div class="col-12 col-md-3 col-lg-2 bg-light sidebar py-3">
    <ul class="nav flex-column">
        <?php if ($role === 'admin'): ?>
            <li class="nav-item"><a href="/public/admin/settings.php" class="nav-link">Pengaturan</a></li>
            <li class="nav-item"><a href="karyawan.php" class="nav-link">Data Karyawan & Supervisor</a></li>
            <li class="nav-item"><a href="/admin/criteria.php" class="nav-link">Bobot Kriteria</a></li>
            <li class="nav-item"><a href="/public/admin/rekap_saw.php" class="nav-link">Rekap Penilaian</a></li>
            <li class="nav-item"><a href="/public/admin/absensi.php" class="nav-link">Absensi & Lembur</a></li>
        <?php elseif ($role === 'supervisor'): ?>
            <li class="nav-item"><a href="/public/supervisor/penilaian.php" class="nav-link">Penilaian Karyawan</a></li>
            <li class="nav-item"><a href="/public/supervisor/persetujuan.php" class="nav-link">Verifikasi Ijin & Lembur</a></li>
            <li class="nav-item"><a href="/public/supervisor/monitoring.php" class="nav-link">Monitoring Absensi</a></li>
        <?php elseif ($role === 'karyawan'): ?>
            <li class="nav-item"><a href="/public/karyawan/absen.php" class="nav-link">Absensi</a></li>
            <li class="nav-item"><a href="/public/karyawan/lembur.php" class="nav-link">Pengajuan Lembur</a></li>
            <li class="nav-item"><a href="/public/karyawan/riwayat.php" class="nav-link">Riwayat</a></li>
            <li class="nav-item"><a href="/public/karyawan/penilaian.php" class="nav-link">Hasil Penilaian</a></li>
        <?php endif; ?>
    </ul>
</div>
<div class="col-12 col-md-9 col-lg-10 py-4"></div>