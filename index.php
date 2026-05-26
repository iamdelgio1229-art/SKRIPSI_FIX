<?php
// Jika user sudah login, langsung arahkan ke dashboard sesuai role
session_name('SAWAPPSESS');
session_start();
if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    if ($role === 'admin') {
        header('Location: /public/admin/settings.php');
        exit;
    } elseif ($role === 'supervisor') {
        header('Location: /public/supervisor/penilaian.php');
        exit;
    } else {
        header('Location: /public/karyawan/absen.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Sistem Penilaian Karyawan – Metode SAW</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/landing.css">
    <link rel="icon" type="image/png" href="/assets/img/favicon.png">
    <meta name="description" content="Sistem Penilaian Karyawan menggunakan Metode SAW (Simple Additive Weighting) dengan integrasi absensi lokasi dan lembur.">
</head>
<style>
    /* Landing Page Styles */
    :root {
        --clr-bg-dark: #0f172a;
        --clr-gradient-1: linear-gradient(135deg, #6366f1, #8b5cf6);
        --clr-gradient-2: linear-gradient(135deg, #06b6d4, #3b82f6);
        --clr-gradient-3: linear-gradient(135deg, #f59e0b, #f97316);
        --clr-gradient-4: linear-gradient(135deg, #10b981, #059669);
        --clr-gradient-5: linear-gradient(135deg, #ef4444, #dc2626);
        --clr-gradient-6: linear-gradient(135deg, #64748b, #334155);
        --radius-lg: 26px;
        --glass-bg: rgba(255, 255, 255, 0.08);
        --glass-border: rgba(255, 255, 255, 0.2);
        --purple: #7e22ce;
        font-family: 'Poppins', system-ui, sans-serif;
    }

    html,
    body {
        background: #0a0f1e;
        scroll-behavior: smooth;
    }

    .bg-gradient {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: radial-gradient(circle at 20% 20%, #1e3a8a 0%, #0a0f1e 60%) fixed;
        z-index: -3;
    }

    .navbar {
        background: rgba(15, 23, 42, 0.85);
        backdrop-filter: blur(8px);
        border-bottom: 1px solid #1e293b;
    }

    .logo-circle {
        display: inline-flex;
        width: 42px;
        height: 42px;
        background: var(--clr-gradient-1);
        color: #fff;
        font-weight: 700;
        font-size: 14px;
        border-radius: 50%;
        align-items: center;
        justify-content: center;
        letter-spacing: 1px;
        box-shadow: 0 4px 16px -4px rgba(99, 102, 241, .5);
    }

    .btn-glow {
        position: relative;
        overflow: hidden;
    }

    .btn-glow::before {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.3), rgba(255, 255, 255, 0));
        opacity: 0;
        transition: .4s;
    }

    .btn-glow:hover::before {
        opacity: .7;
    }

    .hero {
        padding-top: 70px;
        padding-bottom: 60px;
        color: #fff;
    }

    .hero-title {
        font-size: clamp(2rem, 4.5vw, 3.2rem);
        font-weight: 700;
        line-height: 1.15;
    }

    .hero-title .accent {
        background: var(--clr-gradient-1);
        -webkit-background-clip: text;
        color: transparent;
        text-shadow: 0 6px 24px rgba(99, 102, 241, .4);
    }

    .hero-sub {
        font-weight: 300;
        max-width: 560px;
    }

    .hero-art {
        position: relative;
        padding: 40px 10px;
    }

    .glass-card {
        width: 100%;
        max-width: 360px;
        margin: 0 auto;
        background: var(--glass-bg);
        backdrop-filter: blur(14px);
        border: 1px solid var(--glass-border);
        border-radius: var(--radius-lg);
        padding: 24px 26px 28px;
        box-shadow: 0 20px 40px -10px rgba(0, 0, 0, .4);
        color: #fff;
        animation: floatCard 6s ease-in-out infinite;
    }

    @keyframes floatCard {

        0%,
        100% {
            transform: translateY(0);
        }

        50% {
            transform: translateY(-14px);
        }
    }

    .progress-block {
        margin-bottom: 14px;
    }

    .progress-block span {
        display: block;
        font-size: 13px;
        letter-spacing: .5px;
        text-transform: uppercase;
        margin-bottom: 3px;
        opacity: .85;
    }

    .progress {
        height: 10px;
        background: #1e293b;
        border-radius: 30px;
        overflow: hidden;
    }

    .progress-bar {
        font-size: 10px;
        line-height: 10px;
        font-weight: 600;
    }

    .bg-purple {
        background: var(--purple) !important;
    }

    .mini-note {
        font-size: 12px;
        background: rgba(255, 255, 255, 0.07);
        padding: 10px 14px;
        border-radius: 14px;
    }

    .floating-circle {
        position: absolute;
        border-radius: 50%;
        backdrop-filter: blur(6px);
        background: radial-gradient(circle at 30% 30%, rgba(255, 255, 255, 0.35), rgba(255, 255, 255, 0.05));
        animation: pulse 10s linear infinite;
    }

    .circle-1 {
        width: 120px;
        height: 120px;
        top: -10px;
        right: 20px;
        animation-delay: 0s;
    }

    .circle-2 {
        width: 90px;
        height: 90px;
        bottom: 10px;
        left: 30px;
        animation-delay: 2s;
    }

    .circle-3 {
        width: 60px;
        height: 60px;
        top: 20px;
        left: 10%;
        animation-delay: 4s;
    }

    @keyframes pulse {
        0% {
            transform: scale(1) rotate(0deg);
            opacity: .65;
        }

        50% {
            transform: scale(1.25) rotate(180deg);
            opacity: .35;
        }

        100% {
            transform: scale(1) rotate(360deg);
            opacity: .65;
        }
    }

    .section-alt {
        background: #f8fafc;
        padding: 70px 0;
    }

    .section-dark {
        background: #111e35;
        padding: 70px 0;
    }

    .section-title {
        font-weight: 700;
        letter-spacing: .5px;
        margin-bottom: 20px;
    }

    .feature-box {
        background: #ffffff;
        border-radius: 22px;
        padding: 26px 22px 24px;
        box-shadow: 0 10px 28px -6px rgba(0, 0, 0, .12);
        transition: .35s;
        position: relative;
        overflow: hidden;
    }

    .feature-box:hover {
        transform: translateY(-6px);
        box-shadow: 0 20px 38px -8px rgba(0, 0, 0, .18);
    }

    .feature-box h5 {
        font-weight: 600;
        margin-top: 14px;
    }

    .feature-box p {
        font-size: 13.4px;
        line-height: 1.5;
        color: #444;
        margin-bottom: 0;
    }

    .icon-wrap {
        width: 56px;
        height: 56px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 26px;
        border-radius: 16px;
        box-shadow: 0 8px 20px -6px rgba(0, 0, 0, .3);
    }

    .bg-gradient-1 {
        background: var(--clr-gradient-1);
    }

    .bg-gradient-2 {
        background: var(--clr-gradient-2);
    }

    .bg-gradient-3 {
        background: var(--clr-gradient-3);
    }

    .bg-gradient-4 {
        background: var(--clr-gradient-4);
    }

    .bg-gradient-5 {
        background: var(--clr-gradient-5);
    }

    .bg-gradient-6 {
        background: var(--clr-gradient-6);
    }

    .method-box {
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.15);
        padding: 28px 24px;
        border-radius: 22px;
        height: 100%;
        box-shadow: 0 14px 32px -10px rgba(0, 0, 0, .5);
    }

    .method-box h5 {
        font-weight: 600;
        margin-bottom: 14px;
    }

    .method-box ol,
    .method-box ul {
        padding-left: 18px;
    }

    .role-card {
        background: #ffffff;
        border-radius: 24px;
        padding: 26px 22px;
        box-shadow: 0 10px 24px -8px rgba(0, 0, 0, .14);
        border: 2px solid transparent;
        transition: .4s;
    }

    .role-card.admin {
        border-color: #dc262622;
    }

    .role-card.supervisor {
        border-color: #2563eb22;
    }

    .role-card.karyawan {
        border-color: #10b98122;
    }

    .role-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 14px 34px -10px rgba(0, 0, 0, .2);
    }

    .section-cta {
        background: radial-gradient(circle at 30% 30%, #1e3a8a, #0f172a 70%);
        padding: 80px 0 90px;
        position: relative;
        overflow: hidden;
    }

    .section-cta::before {
        content: '';
        position: absolute;
        inset: 0;
        background:
            linear-gradient(135deg, rgba(99, 102, 241, .35), rgba(139, 92, 246, .35)),
            radial-gradient(circle at 70% 80%, rgba(255, 255, 255, 0.08), transparent 70%);
        mix-blend-mode: overlay;
    }

    .footer {
        background: #0f172a;
        padding: 60px 0 40px;
        font-size: 13px;
    }

    .footer a {
        color: #e2e8f0;
        text-decoration: none;
    }

    .footer a:hover {
        text-decoration: underline;
    }

    .text-light a {
        color: #fff;
    }

    @media (max-width: 991.98px) {
        .hero-art {
            margin-top: 20px;
        }

        .glass-card {
            animation: none;
        }

        .navbar .btn {
            margin-top: 12px;
        }
    }

    /* Custom Scrollbar (Webkit) */
    ::-webkit-scrollbar {
        width: 10px;
    }

    ::-webkit-scrollbar-track {
        background: #0a0f1e;
    }

    ::-webkit-scrollbar-thumb {
        background: #1e293b;
        border-radius: 40px;
    }

    ::-webkit-scrollbar-thumb:hover {
        background: #334155;
    }
</style>

<body>
    <!-- Animated Gradient Background -->
    <div class="bg-gradient"></div>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark px-3 py-2">
        <a class="navbar-brand fw-bold d-flex align-items-center" href="#">
            <span class="logo-circle me-2">SAW</span> Penilaian Karyawan
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="navMain">
            <ul class="navbar-nav mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link" href="#fitur">Fitur</a></li>
                <li class="nav-item"><a class="nav-link" href="#metode">Metode SAW</a></li>
                <li class="nav-item"><a class="nav-link" href="#roles">Roles</a></li>
                <li class="nav-item"><a class="nav-link" href="#kontak">Kontak</a></li>
            </ul>
            <div class="ms-lg-3">
                <a href="public/login.php" class="btn btn-light btn-glow fw-semibold">Login</a>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero container">
        <div class="row align-items-center">
            <div class="col-lg-6 order-lg-1 order-2 mt-4 mt-lg-0">
                <h1 class="hero-title">
                    Optimalkan <span class="accent">Kinerja</span> Tim dengan Penilaian Objektif
                </h1>
                <p class="lead hero-sub">
                    Sistem Penilaian Karyawan berbasis Metode <strong>SAW (Simple Additive Weighting)</strong>
                    yang terintegrasi dengan absensi lokasi real-time, lembur, dan evaluasi supervisor.
                </p>
                <div class="d-flex flex-wrap gap-3 mt-3">
                    <a href="/public/login.php" class="btn btn-primary btn-lg shadow-sm px-4">Mulai Sekarang</a>
                    <a href="#metode" class="btn btn-outline-light btn-lg px-4">Pelajari Metode</a>
                </div>
                <div class="mt-4 small text-light opacity-75">
                    Transparan • Akurat • Adaptif • Real-time
                </div>
            </div>
            <div class="col-lg-6 order-lg-2 order-1 text-center">
                <div class="hero-art">
                    <div class="glass-card">
                        <h5 class="mb-3">Contoh Skor Bulan Ini</h5>
                        <div class="progress-block">
                            <span>Disiplin</span>
                            <div class="progress">
                                <div class="progress-bar bg-success" style="width:85%">85%</div>
                            </div>
                        </div>
                        <div class="progress-block">
                            <span>Produktivitas</span>
                            <div class="progress">
                                <div class="progress-bar bg-info" style="width:78%">78%</div>
                            </div>
                        </div>
                        <div class="progress-block">
                            <span>Kehadiran</span>
                            <div class="progress">
                                <div class="progress-bar bg-warning" style="width:92%">92%</div>
                            </div>
                        </div>
                        <div class="progress-block">
                            <span>Lembur</span>
                            <div class="progress">
                                <div class="progress-bar bg-purple" style="width:40%">40%</div>
                            </div>
                        </div>
                        <div class="mini-note mt-3">
                            <span class="badge bg-primary rounded-pill me-2">SAW Engine</span>
                            Normalisasi otomatis + perangkingan objektif.
                        </div>
                    </div>
                    <div class="floating-circle circle-1"></div>
                    <div class="floating-circle circle-2"></div>
                    <div class="floating-circle circle-3"></div>
                </div>
            </div>
        </div>
    </section>

    <!-- Fitur -->
    <section id="fitur" class="section-alt">
        <div class="container">
            <h2 class="section-title text-center">Fitur Unggulan</h2>
            <p class="text-center text-muted mb-5">Dirancang untuk kebutuhan HR modern dan operasional lapangan.</p>
            <div class="row g-4">
                <div class="col-md-6 col-lg-4">
                    <div class="feature-box">
                        <div class="icon-wrap bg-gradient-1">
                            <i class="bi bi-graph-up"></i>
                        </div>
                        <h5>Metode SAW</h5>
                        <p>Perhitungan multi-kriteria dengan normalisasi otomatis, bobot fleksibel, dan tie-breaker deterministik.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-box">
                        <div class="icon-wrap bg-gradient-2">
                            <i class="bi bi-geo-alt"></i>
                        </div>
                        <h5>Absensi Lokasi</h5>
                        <p>Validasi radius kantor (Leaflet), status telat, otomatis alpa bila sisa waktu kerja minimal terlewati.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-box">
                        <div class="icon-wrap bg-gradient-3">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <h5>Lembur Terintegrasi</h5>
                        <p>Ajuan lembur, hitung jam efektif setelah jam pulang, bobot lembur opsional ke produktivitas.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-box">
                        <div class="icon-wrap bg-gradient-4">
                            <i class="bi bi-shield-check"></i>
                        </div>
                        <h5>Role-Based Access</h5>
                        <p>Admin, Supervisor, Karyawan dengan batasan fitur jelas & aman (password hash + CSRF).</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-box">
                        <div class="icon-wrap bg-gradient-5">
                            <i class="bi bi-megaphone"></i>
                        </div>
                        <h5>Notifikasi WA</h5>
                        <p>Integrasi Foonte (opsional) untuk peringatan telat, persetujuan lembur, reset password, dll.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-box">
                        <div class="icon-wrap bg-gradient-6">
                            <i class="bi bi-cloud-arrow-down"></i>
                        </div>
                        <h5>Export Rekap</h5>
                        <p>Unduh rekap penilaian dalam format CSV / Excel sederhana untuk pelaporan & arsip.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Metode SAW -->
    <section id="metode" class="section-dark text-light">
        <div class="container">
            <h2 class="section-title text-center text-white">Metode SAW</h2>
            <div class="row mt-4 g-4">
                <div class="col-lg-6">
                    <div class="method-box">
                        <h5>Langkah Inti</h5>
                        <ol class="small">
                            <li>Matriks keputusan dari supervisor & sistem otomatis (absensi / lembur).</li>
                            <li>Normalisasi: benefit (x / max), cost (min / x).</li>
                            <li>Preferensi: V<sub>i</sub> = Σ(w<sub>j</sub> · r<sub>ij</sub>).</li>
                            <li>Ranking + tie-breaker (Disiplin → Kehadiran → ID).</li>
                        </ol>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="method-box">
                        <h5>Kriteria Contoh</h5>
                        <ul class="small mb-2">
                            <li>DIS – Disiplin (benefit, supervisor)</li>
                            <li>PRD – Produktivitas (benefit, supervisor)</li>
                            <li>KHD – Kehadiran (benefit, otomatis)</li>
                            <li>TLT – Keterlambatan (cost, otomatis)</li>
                            <li>LBR – Lembur Jam (benefit, otomatis)</li>
                        </ul>
                        <div class="badge bg-info text-dark">Bobot Dinamis</div>
                        <div class="small mt-2 opacity-75">Admin bebas menambah/mengubah kriteria & bobot, lalu normalisasi agar total = 1.</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Roles -->
    <section id="roles" class="section-alt">
        <div class="container">
            <h2 class="section-title text-center">Roles & Akses</h2>
            <div class="row g-4 mt-1">
                <div class="col-md-4">
                    <div class="role-card admin">
                        <h5>Admin</h5>
                        <p class="small mb-2">Pengaturan global: lokasi, radius, jam kerja, bobot kriteria, manajemen user, export rekap.</p>
                        <ul class="small mb-0">
                            <li>CRUD User & Kriteria</li>
                            <li>Hitung SAW</li>
                            <li>Validasi lembur</li>
                        </ul>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="role-card supervisor">
                        <h5>Supervisor</h5>
                        <p class="small mb-2">Memberi penilaian langsung, verifikasi ijin, monitor absensi dan kirim peringatan.</p>
                        <ul class="small mb-0">
                            <li>Penilaian kategori → skor</li>
                            <li>Persetujuan lembur/ijin</li>
                            <li>Monitoring disiplin</li>
                        </ul>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="role-card karyawan">
                        <h5>Karyawan</h5>
                        <p class="small mb-2">Absensi lokasi, ajukan lembur & ijin, pantau riwayat dan hasil penilaian bulanan.</p>
                        <ul class="small mb-0">
                            <li>Absensi masuk/pulang</li>
                            <li>Ajuan lembur / ijin</li>
                            <li>Lihat ranking</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA -->
    <section class="section-cta text-center text-light">
        <div class="container">
            <h2 class="mb-3">Siap Meningkatkan Kinerja Tim?</h2>
            <p class="lead mb-4">Mulai implementasi sekarang dan dapatkan penilaian karyawan yang lebih objektif dan terukur.</p>
            <a href="public/login.php" class="btn btn-lg btn-glow btn-light px-5">Login & Mulai</a>
        </div>
    </section>

    <!-- Footer -->
    <footer id="kontak" class="footer text-light">
        <div class="container">
            <div class="row gy-4">
                <div class="col-md-6">
                    <h5 class="mb-3">Tentang Sistem</h5>
                    <p class="small opacity-75">
                        Aplikasi ini dikembangkan dengan PHP Native + Bootstrap 5 + Leaflet.js, fokus pada objektivitas penilaian
                        karyawan dan integrasi data operasional real-time.
                    </p>
                </div>
                <div class="col-md-3">
                    <h5 class="mb-3">Navigasi</h5>
                    <ul class="list-unstyled small">
                        <li><a href="#fitur">Fitur</a></li>
                        <li><a href="#metode">Metode SAW</a></li>
                        <li><a href="#roles">Roles</a></li>
                        <li><a href="/public/login.php">Login</a></li>
                    </ul>
                </div>
                <div class="col-md-3">
                    <h5 class="mb-3">Kontak</h5>
                    <p class="small mb-1">Email: support@perusahaan.com</p>
                    <p class="small mb-3">Telp: +62 812-0000-0000</p>
                    <div class="small opacity-50">
                        &copy; <?= date('Y') ?> Penilaian Karyawan SAW. All Rights Reserved.
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Smooth scroll untuk anchor
        document.querySelectorAll('a[href^="#"]').forEach(a => {
            a.addEventListener('click', e => {
                const target = document.querySelector(a.getAttribute('href'));
                if (target) {
                    e.preventDefault();
                    target.scrollIntoView({
                        behavior: 'smooth'
                    });
                }
            });
        });
    </script>
</body>

</html>