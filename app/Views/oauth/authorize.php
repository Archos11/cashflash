<?php
/**
 * Halaman OAuth 2.1 (login + consent) untuk konektor MCP.
 * Memakai kelas tema yang sama dengan halaman masuk CashFlash agar serasi.
 *
 * @var string $mode @var array<string, string> $params @var array<string, mixed>|null $client
 * @var string|null $error @var string $csrf @var string $appName @var string[] $scopes
 */
$hidden = '';
foreach ($params as $key => $value) {
    if ($value !== '') {
        $hidden .= '<input type="hidden" name="' . e($key) . '" value="' . e($value) . '">';
    }
}
$action = e((string)($_SERVER['SCRIPT_NAME'] ?? '/oauth/authorize.php'));
$clientName = $client ? (string)($client['client_name'] ?? 'Aplikasi MCP') : 'Aplikasi MCP';
$redirectHost = $client ? (string)(parse_url((string)($client['metadata_url'] ?? ''), PHP_URL_HOST) ?: '') : '';
$scopeLabels = [
    'finance:read' => 'melihat rekening, transaksi, anggaran, tabungan, hutang/piutang, dan investasi',
    'finance:write' => 'mencatat serta mengubah data keuangan',
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#4aa31f">
  <meta name="robots" content="noindex,nofollow">
  <title><?= e($appName) ?> | <?= $mode === 'login' ? 'Masuk' : ($mode === 'error' ? 'Permintaan Tidak Valid' : 'Izinkan Akses') ?></title>
  <link rel="icon" type="image/png" href="../assets/img/cashflash-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="../assets/css/app.css" rel="stylesheet">
  <link href="../assets/css/finance-theme.css" rel="stylesheet">
  <link href="../assets/css/cashflash-theme.css" rel="stylesheet">
  <link href="../assets/css/layout.css" rel="stylesheet">
  <style>
    .oauth-card-top{text-align:center;margin-bottom:4px}
    .oauth-card-top img{margin-bottom:10px}
    .oauth-scopes{background:#f8fafc;border:1px solid rgba(212,175,55,.28);border-radius:14px;padding:14px 16px;margin:18px 0}
    .oauth-scopes div{font-size:13px;line-height:1.7;color:#334155}
    .oauth-scopes code{font-weight:700;color:#876510;background:rgba(212,175,55,.12);padding:1px 6px;border-radius:6px}
    .oauth-icon{display:inline-flex;width:34px;height:34px;align-items:center;justify-content:center;border-radius:10px;
      background:linear-gradient(135deg,#fbf7eb 0%,#f6eacb 100%);color:#876510;margin-bottom:10px}
    .oauth-card .btn-brand{margin-top:6px}
    body.oauth-body{background:linear-gradient(180deg,#f8fafc 0%,#eef2f7 100%);min-height:100vh}
    .oauth-panel{background:radial-gradient(circle at 85% 15%,rgba(212,175,55,.10) 0%,transparent 45%) !important;
      padding:32px 20px !important;margin-top:0 !important;min-height:100vh}
  </style>
</head>
<body class="auth-body oauth-body">
  <main class="auth-panel oauth-panel">
    <div class="auth-card oauth-card">
      <div class="oauth-card-top">
        <img src="../assets/img/cashflash-logo.png" alt="CashFlash" width="46" height="46">
        <div><span class="eyebrow">KONEKSI MCP</span></div>
        <h2><?= $mode === 'login' ? 'Masuk ke CashFlash' : ($mode === 'error' ? 'Permintaan Tidak Valid' : 'Izinkan Akses') ?></h2>
        <p class="auth-subtitle">
          <?php if ($mode === 'login'): ?>
            Masuk untuk menghubungkan <strong><?= e($clientName) ?></strong> ke ruang keuangan CashFlash Anda.
          <?php elseif ($mode === 'error'): ?>
            Permintaan OAuth tidak dapat diproses.
          <?php else: ?>
            <strong><?= e($clientName) ?></strong> meminta akses ke data keuangan CashFlash Anda.
          <?php endif; ?>
        </p>
      </div>

      <?php if ($mode === 'error'): ?>
        <div class="alert alert-danger py-2 small mb-0"><?= e((string)$error) ?></div>

      <?php elseif ($mode === 'login'): ?>
        <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= $action ?>" novalidate>
          <?= $hidden ?>
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="step" value="login">
          <div class="mb-3">
            <label class="form-label" for="oauth-email">Email</label>
            <div class="auth-input-group">
              <span class="auth-input-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span>
              <input class="form-control" id="oauth-email" name="email" type="email" autocomplete="username" spellcheck="false" required placeholder="nama@email.com…">
            </div>
          </div>
          <div class="mb-4">
            <label class="form-label" for="oauth-password">Kata sandi</label>
            <div class="auth-input-group">
              <span class="auth-input-icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
              <input class="form-control" id="oauth-password" name="password" type="password" autocomplete="current-password" required placeholder="Password…">
            </div>
          </div>
          <button class="btn btn-brand w-100" type="submit">
            <span>Masuk &amp; lanjutkan</span><i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
          </button>
        </form>

      <?php else: ?>
        <div class="oauth-scopes">
          <?php if ($redirectHost !== ''): ?>
            <div class="mb-2"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i> Redirect ke <strong><?= e($redirectHost) ?></strong></div>
          <?php endif; ?>
          <?php foreach ($scopes as $scope): ?>
            <div><code><?= e($scope) ?></code> — <?= e($scopeLabels[$scope] ?? 'akses ke data CashFlash') ?></div>
          <?php endforeach; ?>
        </div>
        <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= $action ?>">
          <?= $hidden ?>
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="step" value="consent">
          <button class="btn btn-brand w-100" type="submit" name="decision" value="approve">
            <span>Izinkan akses</span><i class="bi bi-check2 ms-1" aria-hidden="true"></i>
          </button>
          <button class="btn btn-light w-100 mt-2" type="submit" name="decision" value="cancel">Tolak</button>
        </form>
      <?php endif; ?>

      <div class="auth-legal text-center">
        <i class="bi bi-shield-lock" aria-hidden="true"></i> Akses dapat dicabut kapan saja dari pengelolaan token CashFlash.
      </div>
    </div>
  </main>
</body>
</html>
