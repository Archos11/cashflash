<?php
/**
 * View Halaman Masuk & Pendaftaran Pengguna (Landing & Auth Page).
 * Variabel tersedia: array $config, string $csrf, bool $register, string $v, string $jsV.
 */
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#4aa31f"><meta name="csrf-token" content="<?= e($csrf) ?>">
  <title><?= e($config['name']) ?> | <?= $register ? 'Daftar Akun' : 'Masuk' ?></title>
  <link rel="icon" type="image/png" href="assets/img/cashflash-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/app.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/finance-theme.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/cashflash-theme.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/layout.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/mobile.css?v=<?= e($v) ?>" rel="stylesheet">
</head>
<body class="auth-body">
  <video class="auth-bg-video" autoplay muted loop playsinline preload="auto">
    <source src="assets/vid/auth-bg.mp4" type="video/mp4">
  </video>
  <div class="auth-bg-overlay"></div>
  <a class="skip-link" href="#auth-form">Lewati pengantar</a>
  
  <header class="auth-header-bar">
    <a class="cashflash-brand" href="index.php" translate="no" aria-label="Beranda CashFlash">
      <img src="assets/img/cashflash-logo.png" alt="Logo CashFlash" width="34" height="34" fetchpriority="high">
      <span><strong>CashFlash</strong></span>
    </a>
  </header>

  <main class="auth-layout">
    <section class="auth-story" aria-labelledby="auth-story-title">
      <div class="auth-story-inner">
        <h1 id="auth-story-title" class="auth-hero-heading">
          Kelola Keuangan Anda<br>Dengan <span class="text-brand-green">Lebih Mudah</span>
        </h1>
        <p class="auth-hero-sub">
          Pantau pengeluaran, atur pemasukan, dan capai tujuan finansial Anda.
        </p>
        <div class="auth-hero-features" aria-label="Keunggulan CashFlash">
          <span class="hero-feature-badge">
            <i class="bi bi-shield-check" aria-hidden="true"></i> Keamanan Data
          </span>
          <span class="hero-feature-badge">
            <i class="bi bi-cpu" aria-hidden="true"></i> Asisten AI Cerdas
          </span>
          <span class="hero-feature-badge">
            <i class="bi bi-graph-up-arrow" aria-hidden="true"></i> Saham &amp; Kripto
          </span>
        </div>
        <div class="auth-hero-media">
          <img src="assets/img/login-hero-card.svg" alt="Ilustrasi Pertumbuhan Finansial CashFlash" class="auth-hero-vector" width="400" height="295" fetchpriority="high">
        </div>
      </div>
    </section>

    <section class="auth-panel" aria-labelledby="auth-title">
      <div class="auth-card">
        <div class="auth-card-top">
          <img src="assets/img/cashflash-logo.png" alt="CashFlash" width="46" height="46" class="auth-card-logo">
          <h2 id="auth-title"><?= $register ? 'Daftar Akun CashFlash' : 'Selamat Datang di CashFlash' ?></h2>
          <p class="auth-subtitle"><?= $register ? 'Lengkapi data untuk memulai ruang keuangan Anda.' : 'Masuk untuk melanjutkan ke akun Anda' ?></p>
        </div>

        <div id="auth-alert" class="alert d-none" role="alert" aria-live="polite"></div>

        <form id="auth-form" data-mode="<?= $register ? 'register' : 'login' ?>" novalidate>
          <?php if ($register): ?>
          <div class="auth-input-group">
            <span class="auth-input-icon"><i class="bi bi-person" aria-hidden="true"></i></span>
            <input class="form-control" id="auth-name" name="name" autocomplete="name" maxlength="120" required placeholder="Nama lengkap…" aria-label="Nama lengkap">
          </div>
          <?php endif; ?>

          <div class="auth-input-group">
            <span class="auth-input-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span>
            <input class="form-control" id="auth-email" name="email" type="email" autocomplete="email" spellcheck="false" required placeholder="nama@email.com…" aria-label="Email">
          </div>

          <div class="auth-input-group">
            <span class="auth-input-icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
            <input class="form-control" id="auth-password" name="password" type="password" minlength="10" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>" required placeholder="<?= $register ? 'Password (min. 10 karakter)…' : 'Password…' ?>" aria-label="Password">
            <button type="button" class="password-toggle" aria-label="Tampilkan atau sembunyikan password">
              <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
          </div>

          <?php if ($register): ?>
          <div class="auth-input-group">
            <span class="auth-input-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
            <select class="form-select" id="auth-role" name="role" aria-label="Daftar sebagai peran akun">
              <option value="user">User (mengelola keuangan pribadi)</option>
              <option value="monitor">Pemantau (melihat laporan finansial)</option>
            </select>
          </div>
          <?php endif; ?>

          <button class="btn btn-brand auth-btn-submit" type="submit">
            <span><?= $register ? 'Daftar sekarang' : 'Masuk' ?></span>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
          </button>
        </form>

        <?php if (!$register): ?>
        <div class="auth-divider"><span>atau</span></div>
        <div class="auth-help-row">
          <a href="#modal-forgot" class="auth-help-link" id="auth-help-link" data-bs-toggle="modal" data-bs-target="#modal-forgot">
            <i class="bi bi-question-circle" aria-hidden="true"></i> Lupa password?
          </a>
        </div>
        <?php endif; ?>

        <div class="auth-switch">
          <?= $register ? 'Sudah memiliki akun?' : 'Belum punya akun?' ?> 
          <a href="<?= $register ? 'index.php' : 'index.php?mode=register' ?>">
            <?= $register ? 'Masuk sekarang' : 'Daftar sekarang' ?>
          </a>
        </div>
      </div>
    </section>
  </main>

  <!-- Modal Lupa Password -->
  <div class="modal fade" id="modal-forgot" tabindex="-1" aria-labelledby="modal-forgot-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden; background: #ffffff;">
        <div class="modal-header border-bottom-0 pb-0">
          <h5 class="modal-title fw-bold" id="modal-forgot-title">Reset Kata Sandi</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body p-4">
          <div id="forgot-alert" class="alert d-none small py-2 mb-3" role="alert"></div>

          <!-- Step 1: Minta Kode -->
          <form id="form-forgot-step1" action="javascript:void(0);" novalidate>
            <p class="text-muted small mb-3">Masukkan email akun Anda. Kami akan mengirimkan 6 digit kode verifikasi ke Gmail tersebut.</p>
            <div class="mb-3">
              <label class="form-label small fw-semibold text-secondary" for="forgot-email">Alamat Email</label>
              <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-envelope"></i></span>
                <input type="email" class="form-control border-start-0 ps-0" id="forgot-email" name="email" placeholder="nama@email.com" required spellcheck="false">
              </div>
            </div>
            <button type="submit" class="btn btn-brand w-100 py-2">
              <span>Kirim Kode Verifikasi</span>
              <i class="bi bi-send ms-1" aria-hidden="true"></i>
            </button>
          </form>

          <!-- Step 2: Masukkan Kode & Password Baru -->
          <form id="form-forgot-step2" class="d-none" action="javascript:void(0);" novalidate>
            <p class="text-muted small mb-3">Kode verifikasi telah dikirim. Masukkan kode 6 digit dan buat password baru Anda.</p>
            <div class="mb-3">
              <label class="form-label small fw-semibold text-secondary" for="reset-code">Kode Verifikasi (OTP)</label>
              <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-key"></i></span>
                <input type="text" class="form-control border-start-0 ps-0 text-center fw-bold fs-5" id="reset-code" name="code" placeholder="6 Digit Kode" maxlength="6" pattern="[0-9]{6}" required autocomplete="one-time-code">
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold text-secondary" for="reset-password">Password Baru</label>
              <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-lock"></i></span>
                <input type="password" class="form-control border-start-0 border-end-0 ps-0" id="reset-password" name="password" minlength="10" placeholder="Minimal 10 karakter" required autocomplete="new-password">
                <button type="button" class="btn btn-light border border-start-0 text-muted reset-pwd-toggle" aria-label="Toggle password">
                  <i class="bi bi-eye"></i>
                </button>
              </div>
            </div>
            <button type="submit" class="btn btn-brand w-100 py-2 mb-2">
              <span>Simpan Kata Sandi Baru</span>
              <i class="bi bi-check-lg ms-1" aria-hidden="true"></i>
            </button>
            <div class="text-center">
              <button type="button" class="btn btn-link btn-sm text-decoration-none text-muted" id="btn-back-to-step1">
                <i class="bi bi-arrow-left"></i> Kirim ulang kode / ganti email
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <footer class="auth-footer-bar">
    <div class="auth-footer-inner">
      <div class="auth-copyright">
        &copy; <?= date('Y') ?> CashFlash. Hak cipta dilindungi.
      </div>
      <div class="auth-socials" aria-label="Media sosial CashFlash">
        <a href="https://instagram.com" target="_blank" rel="noopener noreferrer" class="auth-social-icon" aria-label="Instagram CashFlash">
          <i class="bi bi-instagram" aria-hidden="true"></i>
        </a>
        <a href="https://x.com" target="_blank" rel="noopener noreferrer" class="auth-social-icon" aria-label="X (Twitter) CashFlash">
          <i class="bi bi-twitter-x" aria-hidden="true"></i>
        </a>
        <a href="https://tiktok.com" target="_blank" rel="noopener noreferrer" class="auth-social-icon" aria-label="TikTok CashFlash">
          <i class="bi bi-tiktok" aria-hidden="true"></i>
        </a>
      </div>
    </div>
  </footer>
  
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/auth.js?v=<?= e($jsV) ?>"></script>
</body>
</html>
