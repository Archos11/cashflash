<?php
/**
 * View Shell Dashboard Aplikasi Utama (Single Page App Shell).
 * Variabel tersedia: array $config, string $csrf, string $v.
 */
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#0b1524"><meta name="csrf-token" content="<?= e($csrf) ?>">
  <title>CashFlash | Dashboard</title>
  <link rel="icon" type="image/png" href="assets/img/cashflash-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/app.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/finance-theme.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/cashflash-theme.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/layout.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/news.css?v=<?= e($v) ?>" rel="stylesheet">
  <link href="assets/css/mobile.css?v=<?= e($v) ?>" rel="stylesheet">
</head>
<body class="app-body">
  <a class="skip-link" href="#app-content">Lewati navigasi</a>
  <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
  <div class="app-shell">
    <aside class="app-sidebar" id="app-sidebar" aria-label="Sidebar navigasi">
      <div class="sidebar-top">
        <a class="cashflash-brand" href="#dashboard" data-page="dashboard" translate="no">
          <img src="assets/img/cashflash-logo.png" alt="Logo CashFlash" width="36" height="36" fetchpriority="high">
          <span><strong>CashFlash</strong><small>Finansial pribadi</small></span>
        </a>
      </div>
      <nav id="sidebar-nav" class="sidebar-nav" aria-label="Navigasi utama"></nav>
      <div class="sidebar-bottom">
        <div class="profile-mini" id="sidebar-profile">
          <span class="avatar avatar-small" id="profile-avatar">K</span>
          <div class="profile-copy">
            <strong id="profile-name">Pengguna</strong>
            <small id="profile-role">User</small>
          </div>
        </div>
        <a class="nav-link-app" href="mcp-tokens.php" style="display:block;margin-top:10px;text-align:center">
          <i class="bi bi-plug" aria-hidden="true"></i> <span>Token MCP</span>
        </a>
      </div>
    </aside>

    <div class="app-main-wrap">
      <header class="app-topbar" aria-label="Header aplikasi">
        <div class="topbar-left">
          <button class="icon-btn mobile-menu-btn" id="mobile-menu" type="button" aria-label="Buka menu navigasi" aria-controls="app-sidebar" aria-expanded="false" title="Menu">
            <i class="bi bi-list" aria-hidden="true"></i>
          </button>
          <div class="topbar-greeting-wrap">
            <span class="avatar avatar-small" id="topbar-avatar">K</span>
            <span class="topbar-greeting-text">Hello, <strong id="topbar-name">Pengguna</strong></span>
          </div>
        </div>
        <h1 id="page-heading" class="visually-hidden">Dashboard CashFlash</h1>
        <div class="breadcrumb-label visually-hidden" id="breadcrumb-label">Ruang keuangan</div>
        <div class="topbar-right">
          <button type="button" class="lang-switch-btn" id="lang-switch-btn" title="Ganti Bahasa / Switch Language" aria-label="Ganti Bahasa">
            <i class="bi bi-globe2" aria-hidden="true"></i>
            <span class="lang-opt active" id="lang-opt-id">ID</span>
            <span class="lang-sep">|</span>
            <span class="lang-opt" id="lang-opt-en">EN</span>
          </button>
          <span class="today-label" id="today-label"></span>
          <button class="icon-btn" id="logout-button" type="button" aria-label="Keluar dari CashFlash" title="Keluar">
            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
          </button>
        </div>
      </header>
      <main class="app-main">
        <section class="app-content" id="app-content" aria-live="polite">
          <div class="loading-state">
            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
            <span>Mempersiapkan ruang keuangan…</span>
          </div>
        </section>
      </main>
    </div>
  </div>
  <nav class="mobile-bottom-nav" id="mobile-bottom-nav" aria-label="Navigasi cepat"></nav>
  <div class="toast-stack" id="toast-stack" aria-live="polite" aria-atomic="true"></div>
  <div class="modal fade" id="app-modal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content" id="app-modal-content"></div></div></div>
  <script>window.CASHFLASH = { csrf: <?= json_encode($csrf) ?>, api: 'api.php' };</script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://s3.tradingview.com/tv.js"></script>
  <script src="assets/js/inti.js?v=<?= e($v) ?>"></script>
  <script src="assets/js/user.js?v=<?= e($v) ?>"></script>
  <script src="assets/js/news.js?v=<?= e($v) ?>"></script>
  <script src="assets/js/pemantau.js?v=<?= e($v) ?>"></script>
  <script src="assets/js/admin.js?v=<?= e($v) ?>"></script>
  <script src="assets/js/app-asisten.js?v=<?= e($v) ?>"></script>
  <script src="assets/js/app.js?v=<?= e($v) ?>"></script>
</body>
</html>
