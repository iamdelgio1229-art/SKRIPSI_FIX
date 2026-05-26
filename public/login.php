<?php
require_once __DIR__ . '/../lib/auth.php';

// Jika sudah login, langsung arahkan ke dashboard sesuai role
if (!empty($_SESSION['user'])) {
  $role = $_SESSION['user']['role'] ?? '';
  if ($role === 'admin') {
    header('Location: admin/dashboard.php');
    exit;
  } elseif ($role === 'supervisor') {
    header('Location: supervisor/penilaian.php');
    exit;
  } else {
    header('Location: karyawan/absen.php');
    exit;
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $phone = trim($_POST['phone'] ?? '');
  $pass  = $_POST['password'] ?? '';
  if (login($phone, $pass)) {
    $role = $_SESSION['user']['role'];
    if ($role === 'admin') header('Location: admin/dashboard.php');
    elseif ($role === 'supervisor') header('Location: supervisor/penilaian.php');
    else header('Location: karyawan/absen.php');
    exit;
  } else {
    $error = "Login gagal. Periksa nomor telepon atau password.";
  }
}

// Branding (opsional: ganti sesuai aset Anda)
$brandName = 'SPK SAW';
$logoUrl = '../assets/img/Logo.png'; // gunakan file Logo.png dari assets/img
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Login - <?= htmlspecialchars($brandName) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

  <style>
    :root {
      --grad-1: linear-gradient(135deg, #6366f1, #8b5cf6);
      --grad-2: linear-gradient(135deg, #06b6d4, #3b82f6);
      --bg-deep: #0a1022;
      --glass-bg: rgba(255, 255, 255, 0.08);
      --glass-border: rgba(255, 255, 255, 0.18);
      --radius-xl: 24px;
    }

    html,
    body {
      height: 100%;
      background: var(--bg-deep);
      font-family: 'Poppins', system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color: #e5e7eb;
    }

    .bg-animated {
      position: fixed;
      inset: 0;
      z-index: -3;
      background:
        radial-gradient(1200px 600px at 10% 10%, rgba(99, 102, 241, .25), transparent 60%),
        radial-gradient(800px 600px at 90% 30%, rgba(6, 182, 212, .18), transparent 55%),
        radial-gradient(700px 700px at 50% 100%, rgba(139, 92, 246, .20), transparent 60%),
        #0b1024;
      filter: saturate(110%);
    }

    .float-shape {
      position: fixed;
      border-radius: 50%;
      opacity: .35;
      filter: blur(20px);
      animation: flo 14s ease-in-out infinite;
    }

    .shape-1 {
      width: 240px;
      height: 240px;
      background: #6366f1;
      top: -40px;
      left: -40px;
      animation-delay: 0s;
    }

    .shape-2 {
      width: 280px;
      height: 280px;
      background: #06b6d4;
      bottom: -60px;
      right: -30px;
      animation-delay: 2s;
    }

    .shape-3 {
      width: 180px;
      height: 180px;
      background: #8b5cf6;
      top: 30%;
      right: 10%;
      animation-delay: 4s;
    }

    @keyframes flo {

      0%,
      100% {
        transform: translateY(0)
      }

      50% {
        transform: translateY(-16px)
      }
    }

    .auth-wrapper {
      min-height: 100dvh;
      display: grid;
      place-items: center;
      padding: clamp(16px, 2.5vw, 32px);
    }

    .auth-card {
      width: 100%;
      max-width: 920px;
      background: rgba(255, 255, 255, 0.06);
      border: 1px solid var(--glass-border);
      border-radius: var(--radius-xl);
      box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .55);
      overflow: hidden;
      backdrop-filter: blur(10px);
    }

    .left-pane {
      background: linear-gradient(160deg, rgba(99, 102, 241, .15), rgba(6, 182, 212, .08));
      padding: clamp(22px, 3.5vw, 36px);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      height: 100%;
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .brand-logo {
      width: 54px;
      height: 54px;
      border-radius: 14px;
      background: var(--grad-1);
      display: grid;
      place-items: center;
      box-shadow: 0 10px 26px -10px rgba(99, 102, 241, .6);
      overflow: hidden;
    }

    .brand-logo img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .brand-initial {
      color: #fff;
      font-weight: 700;
      letter-spacing: 1px;
    }

    .headline {
      margin-top: 18px;
    }

    .headline h1 {
      font-weight: 700;
      font-size: clamp(1.6rem, 2.8vw, 2.1rem);
      line-height: 1.2;
      margin: 0;
    }

    .headline .accent {
      background: var(--grad-1);
      -webkit-background-clip: text;
      background-clip: text;
      color: transparent;
      text-shadow: 0 10px 30px rgba(99, 102, 241, .35);
    }

    .feature-list {
      margin-top: 18px;
      font-size: .95rem;
      opacity: .9;
    }

    .feature-list li {
      margin-bottom: 8px;
    }

    .right-pane {
      padding: clamp(22px, 3.5vw, 36px);
      background: rgba(17, 24, 39, .35);
    }

    .form-panel {
      background: rgba(255, 255, 255, 0.06);
      border: 1px solid var(--glass-border);
      border-radius: 18px;
      padding: clamp(18px, 2.6vw, 24px);
    }

    .form-title {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 14px;
    }

    .badge-soft {
      background: rgba(255, 255, 255, .12);
      border: 1px solid rgba(255, 255, 255, .18);
      color: #e5e7eb;
      font-size: .8rem;
      padding: 4px 10px;
      border-radius: 999px;
    }

    .input-group-text {
      background: rgba(255, 255, 255, .06);
      border-color: rgba(255, 255, 255, .18);
      color: #cbd5e1;
    }

    .form-control {
      background: rgba(255, 255, 255, .06);
      border-color: rgba(255, 255, 255, .18);
      color: #e5e7eb;
    }

    .form-control::placeholder {
      color: #94a3b8;
    }

    .form-control:focus {
      background: rgba(255, 255, 255, .08);
      color: #fff;
      border-color: #6ea8fe;
      box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .15)
    }

    .btn-glow {
      position: relative;
      overflow: hidden;
      background-image: var(--grad-2);
      border: none;
      color: #fff;
      box-shadow: 0 10px 30px -10px rgba(6, 182, 212, .4);
    }

    .btn-glow::before {
      content: "";
      position: absolute;
      inset: 0;
      background: linear-gradient(135deg, rgba(255, 255, 255, .25), rgba(255, 255, 255, 0));
      opacity: 0;
      transition: .35s;
    }

    .btn-glow:hover::before {
      opacity: .8;
    }

    .helper {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      align-items: center;
      margin-top: 10px;
      font-size: .9rem;
      color: #cbd5e1;
    }

    .link-light {
      color: #e5e7eb;
      text-decoration: none;
    }

    .link-light:hover {
      text-decoration: underline;
    }

    @media (max-width: 991.98px) {
      .left-pane {
        display: none;
      }

      .auth-card {
        max-width: 480px;
      }
    }
  </style>
</head>

<body>
  <div class="bg-animated"></div>
  <div class="float-shape shape-1"></div>
  <div class="float-shape shape-2"></div>
  <div class="float-shape shape-3"></div>

  <div class="auth-wrapper">
    <div class="auth-card row g-0">
      <!-- Left visual pane -->
      <div class="col-lg-6 left-pane">
        <div>
          <div class="brand">
            <div class="brand-logo">
              <?php if (!empty($logoUrl)): ?>
                <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo">
              <?php else: ?>
                <span class="brand-initial">SAW</span>
              <?php endif; ?>
            </div>
            <div>
              <div class="fw-bold" style="font-size:1.05rem">Penilaian Karyawan</div>
              <div class="text-white-50" style="font-size:.9rem"><?= htmlspecialchars($brandName) ?></div>
            </div>
          </div>

          <div class="headline">
            <h1>Selamat Datang di <span class="accent"><?= htmlspecialchars($brandName) ?></span></h1>
            <div class="text-white-50 mt-2">Sistem SPK berbasis SAW untuk penilaian objektif dan transparan.</div>
          </div>

      
        </div>

        <div class="text-white-50 small mt-3">
          <i class="bi bi-info-circle me-1"></i> Butuh akses? Hubungi Admin untuk pembuatan akun.
        </div>
      </div>

      <!-- Right form pane -->
      <div class="col-lg-6 right-pane">
        <div class="form-panel">
          <div class="form-title">
            <h5 class="mb-0">Masuk</h5>
            <span class="badge-soft">SPK SAW</span>
          </div>

          <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
          <?php endif; ?>

          <form method="post" id="loginForm" novalidate>
            <div class="mb-3">
              <label class="form-label">Nomor Telepon</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                <input type="text" name="phone" class="form-control" inputmode="numeric" placeholder="Contoh: 62xxxxxxxxxx" required>
              </div>
            </div>
            <div class="mb-2">
              <label class="form-label">Password</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" name="password" class="form-control" placeholder="Masukkan password" required id="pwdField">
                <button class="btn btn-outline-light" type="button" id="togglePwd" title="Tampilkan/sembunyikan">
                  <i class="bi bi-eye"></i>
                </button>
              </div>
            </div>

            <div class="helper">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="remember" disabled>
                <label class="form-check-label text-white-50" for="remember">Ingat saya (segera)</label>
              </div>
              <a class="link-light" href="javascript:void(0)" onclick="alert('Hubungi Admin untuk reset password.')">Lupa password?</a>
            </div>

            <div class="d-grid mt-3">
              <button class="btn btn-glow py-2" id="btnSubmit">
                <span class="me-2"><i class="bi bi-box-arrow-in-right"></i></span> Masuk
              </button>
            </div>
          </form>

          <div class="text-center mt-3">
            <a href="../index.php" class="link-light text-decoration-none">
              <i class="bi bi-chevron-left"></i> Kembali ke beranda
            </a>
          </div>
        </div>

        <div class="text-center text-white-50 small mt-3">
          &copy; <?= date('Y') ?> <?= htmlspecialchars($brandName) ?> • Semua hak dilindungi
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Toggle show/hide password
    const togglePwd = document.getElementById('togglePwd');
    const pwdField = document.getElementById('pwdField');
    togglePwd?.addEventListener('click', () => {
      if (!pwdField) return;
      const isText = pwdField.getAttribute('type') === 'text';
      pwdField.setAttribute('type', isText ? 'password' : 'text');
      togglePwd.innerHTML = isText ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
    });

    // Disable button while submitting + simple front validation
    const loginForm = document.getElementById('loginForm');
    const btnSubmit = document.getElementById('btnSubmit');
    loginForm?.addEventListener('submit', (e) => {
      if (!loginForm.checkValidity()) {
        e.preventDefault();
        e.stopPropagation();
        loginForm.classList.add('was-validated');
        return;
      }
      btnSubmit.setAttribute('disabled', 'disabled');
      btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Memproses...';
    });
  </script>
</body>

</html>