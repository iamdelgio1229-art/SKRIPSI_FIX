<?php


// Cek jika user menekan tombol logout
if (isset($_GET['logout'])) {
  // Hapus semua data sesi
  $_SESSION = [];
  if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
      session_name(),
      '',
      time() - 42000,
      $params["path"],
      $params["domain"],
      $params["secure"],
      $params["httponly"]
    );
  }
  session_destroy();

  // Arahkan ke halaman login
  header("Location: ../../index.php");
  exit;
}

$user = $_SESSION['user'] ?? null;
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Sistem Penilaian Karyawan - SAW</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../../assets/css/assets_css_styles.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>
  <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
      <a class="navbar-brand" href="#">SPK SAW</a>
      <div class="d-flex">
        <?php if ($user): ?>
          <span class="navbar-text text-white me-3">
            <?= htmlspecialchars($user['name']) ?> (<?= htmlspecialchars($user['role']) ?>)
          </span>
          <button id="logoutBtn" class="btn btn-outline-light btn-sm">Logout</button>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <script>
    document.getElementById('logoutBtn')?.addEventListener('click', () => {
      Swal.fire({
        title: 'Yakin ingin logout?',
        text: 'Sesi Anda akan diakhiri.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, keluar',
        cancelButtonText: 'Batal'
      }).then(result => {
        if (result.isConfirmed) {
          window.location.href = '?logout=1';
        }
      });
    });

    // Hamburger menu functionality
    document.addEventListener('DOMContentLoaded', function() {
      const hamburgerBtn = document.getElementById('hamburgerBtn');
      const sidebar = document.getElementById('sidebar');
      const overlay = document.createElement('div');
      overlay.className = 'sidebar-overlay';

      if (hamburgerBtn && sidebar) {
        document.body.appendChild(overlay);

        hamburgerBtn.addEventListener('click', function() {
          sidebar.classList.toggle('show');
          overlay.classList.toggle('show');
        });

        overlay.addEventListener('click', function() {
          sidebar.classList.remove('show');
          overlay.classList.remove('show');
        });

        // Close sidebar when clicking on a nav link (mobile)
        const navLinks = sidebar.querySelectorAll('.nav-link');
        navLinks.forEach(link => {
          link.addEventListener('click', function() {
            if (window.innerWidth <= 768) {
              sidebar.classList.remove('show');
              overlay.classList.remove('show');
            }
          });
        });
      }
    });
  </script>

  <div class="container-fluid">
    <div class="row">