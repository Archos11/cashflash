<?php
declare(strict_types=1);

/** Halaman pengelola Personal Access Token MCP (session + CSRF aplikasi). */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;
use App\Mcp\Auth\TokenService;

$me = Auth::currentUser();
if ($me === null) {
    Response::redirect((string)($config['url'] ?? '') . '/index.php');
}
if (($me['role'] ?? '') !== 'user' || empty($config['mcp']['pat_enabled'])) {
    Response::fail('Akses tidak diizinkan.', 403);
}

$userId = (int)$me['id'];
$notice = '';
$noticeTone = 'success';
$newToken = '';
$csrf = Auth::csrfToken();

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $postedCsrf = (string)($_POST['csrf'] ?? '');
    if ($postedCsrf === '' || !hash_equals($csrf, $postedCsrf)) {
        $notice = 'Token keamanan tidak valid.';
        $noticeTone = 'error';
    } elseif ((string)($_POST['action'] ?? '') === 'create') {
        $label = trim((string)($_POST['label'] ?? 'Token MCP'));
        $scopes = TokenService::filterScopes(
            is_array($_POST['scopes'] ?? null) ? array_map('strval', $_POST['scopes']) : [],
            (array)($config['mcp']['scopes'] ?? [])
        );
        if ($label === '' || strlen($label) > 120) {
            $notice = 'Nama token wajib diisi (maksimal 120 karakter).';
            $noticeTone = 'error';
        } elseif ($scopes === []) {
            $notice = 'Pilih minimal satu scope.';
            $noticeTone = 'error';
        } else {
            $token = TokenService::newToken();
            $days = max(0, min(365, (int)($_POST['ttl_days'] ?? 0)));
            Database::connection()->prepare(
                'INSERT INTO mcp_personal_tokens (token_hash, token_prefix, label, id_pengguna, scopes, expires_at)
                 VALUES (:hash, :prefix, :label, :user, :scopes,
                         CASE WHEN :days > 0 THEN NOW() + ((CAST(:days AS TEXT) || \' days\')::interval) ELSE NULL END)'
            )->execute([
                'hash' => TokenService::hash($token),
                'prefix' => substr($token, 0, 12),
                'label' => $label,
                'user' => $userId,
                'scopes' => implode(' ', $scopes),
                'days' => $days,
            ]);
            Auth::auditLog($userId, 'mcp.pat_created', 'mcp_token', null, ['label' => $label, 'scopes' => $scopes]);
            $newToken = $token;
            $notice = 'Token dibuat. Simpan sekarang — tidak ditampilkan lagi.';
            $noticeTone = 'success';
        }
    } elseif ((string)($_POST['action'] ?? '') === 'revoke') {
        $prefix = trim((string)($_POST['prefix'] ?? ''));
        Database::connection()->prepare(
            'UPDATE mcp_personal_tokens SET revoked_at = NOW()
             WHERE token_prefix = :prefix AND id_pengguna = :user AND revoked_at IS NULL'
        )->execute(['prefix' => $prefix, 'user' => $userId]);
        Auth::auditLog($userId, 'mcp.pat_revoked', 'mcp_token', null, ['prefix' => $prefix]);
        $notice = 'Token berhasil dicabut.';
        $noticeTone = 'success';
    }
}

$stmt = Database::connection()->prepare(
    'SELECT token_prefix AS prefix, label, scopes, created_at, expires_at, last_used_at, revoked_at
     FROM mcp_personal_tokens WHERE id_pengguna = :user ORDER BY created_at DESC'
);
$stmt->execute(['user' => $userId]);
$tokens = $stmt->fetchAll();
$esc = static fn($v): string => e((string)$v);
$v = (string)(@filemtime(__DIR__ . '/assets/css/layout.css') ?: time());
$fmtDate = static function ($value): string {
    if ($value === null || $value === '') {
        return '—';
    }
    $ts = strtotime((string)$value);
    return $ts ? date('d M Y, H:i', $ts) : (string)$value;
};
$scopeDescriptions = [
    'finance:read' => 'Membaca akun, transaksi, anggaran, tabungan, hutang, dan investasi',
    'finance:write' => 'Mencatat serta memperbarui transaksi, anggaran, tabungan, dan portofolio',
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#4aa31f">
  <title>Token MCP — CashFlash</title>
  <link rel="icon" type="image/png" href="assets/img/cashflash-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/app.css?v=<?= $esc($v) ?>" rel="stylesheet">
  <link href="assets/css/finance-theme.css?v=<?= $esc($v) ?>" rel="stylesheet">
  <link href="assets/css/cashflash-theme.css?v=<?= $esc($v) ?>" rel="stylesheet">
  <link href="assets/css/layout.css?v=<?= $esc($v) ?>" rel="stylesheet">
  <link href="assets/css/mobile.css?v=<?= $esc($v) ?>" rel="stylesheet">
  <style>
    .mcp-page-shell {
      width: min(1080px, 100%);
      margin: 0 auto;
      background: var(--kf-paper);
      border: 1px solid rgba(255, 255, 255, .85);
      border-radius: var(--kf-radius-xl);
      box-shadow: 0 24px 64px rgba(28, 40, 29, .10);
      overflow: hidden;
    }
    .mcp-topbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
      padding: 18px clamp(18px, 3vw, 32px);
      background: #ffffff;
      border-bottom: 1px solid var(--kf-line);
    }
    .mcp-main {
      padding: clamp(20px, 3vw, 32px);
      display: flex;
      flex-direction: column;
      gap: 20px;
    }
    .mcp-main .content-card {
      margin-bottom: 0;
    }
    .mcp-notice {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 12px 16px;
      border-radius: var(--kf-radius-md);
      font-size: 13px;
      font-weight: 600;
    }
    .mcp-notice.success {
      background: var(--kf-lime-soft);
      border: 1px solid #cce7ad;
      color: var(--kf-lime-deep);
    }
    .mcp-notice.error {
      background: var(--kf-red-soft);
      border: 1px solid #f4c6be;
      color: #a13a2d;
    }
    .mcp-token-reveal {
      background: linear-gradient(135deg, #f5fce9 0%, #ffffff 100%) !important;
      border: 1px solid #b6e086 !important;
    }
    .mcp-token-box {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      padding: 12px 14px;
      border-radius: 12px;
      background: #ffffff;
      border: 1px solid #d5e8be;
    }
    .mcp-token-box code {
      color: #1f5c3b;
      font-size: 13px;
      font-weight: 700;
      word-break: break-all;
    }
    .mcp-scope-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
    }
    .mcp-scope-item {
      display: flex;
      align-items: flex-start;
      gap: 10px;
      padding: 12px 14px;
      border-radius: 12px;
      border: 1px solid #dbe2d7;
      background: #fbfdf9;
      transition: border-color .15s ease, background-color .15s ease;
    }
    .mcp-scope-item:has(input:checked) {
      background: var(--kf-lime-soft);
      border-color: #9ed95c;
    }
    .mcp-scope-item input {
      margin-top: 3px;
      accent-color: #1f5c3b;
    }
    .mcp-scope-item strong {
      display: block;
      font-size: 12px;
      color: var(--kf-ink);
    }
    .mcp-scope-item small {
      display: block;
      font-size: 11px;
      color: var(--kf-muted);
      line-height: 1.4;
      margin-top: 2px;
    }
    .mcp-prefix-code {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 8px;
      background: var(--kf-lime-soft);
      color: #1f5c3b;
      font-weight: 700;
      font-size: 12px;
    }
    .mcp-badge-green {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 12px;
      border-radius: 999px;
      background: var(--kf-lime-soft);
      color: var(--kf-lime-deep);
      border: 1px solid #cce7ad;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: .04em;
      white-space: nowrap;
    }
    .btn-revoke-soft {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 12px;
      border-radius: 10px;
      border: 1px solid #f0c2ba;
      background: var(--kf-red-soft);
      color: #b44234;
      font-size: 12px;
      font-weight: 700;
      transition: all .15s ease;
    }
    .btn-revoke-soft:hover {
      background: #fbe1db;
      border-color: #e4a397;
      color: #932e22;
    }
    .mcp-mobile-list {
      display: none;
      gap: 10px;
    }
    .mcp-mobile-card {
      padding: 14px;
      border-radius: 14px;
      border: 1px solid var(--kf-line);
      background: #fbfdf9;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    @media (max-width: 720px) {
      .mcp-topbar {
        flex-wrap: wrap;
      }
      .mcp-scope-grid {
        grid-template-columns: 1fr;
      }
      .mcp-table-desktop {
        display: none;
      }
      .mcp-mobile-list {
        display: flex;
        flex-direction: column;
      }
    }
  </style>
</head>
<body class="app-body">
  <div class="mcp-page-shell">
    <header class="mcp-topbar">
      <a class="cashflash-brand" href="./app.php" translate="no">
        <img src="assets/img/cashflash-logo.png" alt="Logo CashFlash" width="36" height="36">
        <span><strong>CashFlash</strong><small>Pengaturan Konektor MCP</small></span>
      </a>
      <a class="btn-outline-soft d-inline-flex align-items-center gap-2 px-3 text-decoration-none" href="./app.php">
        <i class="bi bi-arrow-left" aria-hidden="true"></i>
        <span>Kembali ke Dashboard</span>
      </a>
    </header>

    <main class="mcp-main">
      <div class="page-intro mb-0">
        <div>
          <div class="eyebrow-line">KONEKSI MCP</div>
          <h2>Token Akses Pribadi</h2>
          <p>Buat dan kelola Personal Access Token (PAT) untuk menghubungkan klien MCP seperti Claude Code atau Cursor ke akun CashFlash Anda.</p>
        </div>
        <span class="mcp-badge-green"><i class="bi bi-plug" aria-hidden="true"></i> <?= count(array_filter($tokens, static fn(array $t): bool => empty($t['revoked_at']))) ?> TOKEN AKTIF</span>
      </div>

      <?php if ($notice !== ''): ?>
        <div class="mcp-notice <?= $noticeTone ?>" role="status">
          <i class="bi bi-<?= $noticeTone === 'error' ? 'exclamation-triangle-fill' : 'check-circle-fill' ?>" aria-hidden="true"></i>
          <span><?= $esc($notice) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($newToken !== ''): ?>
        <section class="content-card mcp-token-reveal" aria-label="Token baru Anda">
          <div class="content-card-head mb-2">
            <div>
              <h3><i class="bi bi-key-fill text-success me-1" aria-hidden="true"></i> Token Baru Anda</h3>
              <p>Salin token ini sekarang. Demi keamanan, nilai penuh token tidak akan ditampilkan kembali setelah halaman dimuat ulang.</p>
            </div>
          </div>
          <div class="mcp-token-box">
            <code id="new-mcp-token"><?= $esc($newToken) ?></code>
            <button type="button" class="btn-primary-soft btn-sm d-inline-flex align-items-center gap-2" id="copy-mcp-token">
              <i class="bi bi-clipboard" aria-hidden="true"></i>
              <span>Salin Token</span>
            </button>
          </div>
        </section>
      <?php endif; ?>

      <section class="content-card">
        <div class="content-card-head">
          <div>
            <h3>Buat Token MCP Baru</h3>
            <p>Tentukan label pengenal, izin akses (scope), dan masa berlaku token.</p>
          </div>
          <span class="mcp-badge-green"><i class="bi bi-shield-lock" aria-hidden="true"></i> PAT</span>
        </div>

        <form method="post">
          <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
          <input type="hidden" name="action" value="create">
          <div class="form-grid">
            <div class="form-field">
              <label class="form-label" for="mcp-label">Nama Token</label>
              <input class="form-control" id="mcp-label" type="text" name="label" value="Token MCP" maxlength="120" required placeholder="Contoh: Claude Desktop / Cursor">
            </div>
            <div class="form-field">
              <label class="form-label" for="mcp-ttl">Masa Berlaku (Hari)</label>
              <input class="form-control" id="mcp-ttl" type="number" name="ttl_days" min="0" max="365" value="0">
              <div class="form-hint">Isi 0 jika token tidak memiliki batas kedaluwarsa (maksimal 365 hari).</div>
            </div>
            <div class="form-field full">
              <label class="form-label">Scope Izin Akses</label>
              <div class="mcp-scope-grid">
                <?php foreach ((array)($config['mcp']['scopes'] ?? []) as $scope): ?>
                  <label class="mcp-scope-item">
                    <input type="checkbox" name="scopes[]" value="<?= $esc($scope) ?>" checked>
                    <span>
                      <strong><?= $esc($scope) ?></strong>
                      <small><?= $esc($scopeDescriptions[(string)$scope] ?? 'Akses ke fitur MCP CashFlash') ?></small>
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="form-actions">
            <button class="btn-primary-soft d-inline-flex align-items-center gap-2" type="submit">
              <i class="bi bi-plus-lg" aria-hidden="true"></i>
              <span>Buat Token</span>
            </button>
          </div>
        </form>
      </section>

      <section class="content-card">
        <div class="content-card-head">
          <div>
            <h3>Daftar Token Pribadi</h3>
            <p>Pantau aktivitas pemakaian terakhir dan cabut token yang sudah tidak digunakan.</p>
          </div>
          <span class="status-pill"><?= count($tokens) ?> Total</span>
        </div>

        <?php if ($tokens === []): ?>
          <div class="empty-state">
            <i class="bi bi-key" aria-hidden="true"></i>
            <strong>Belum ada token MCP</strong>
            <span>Buat token baru di atas untuk mulai menghubungkan aplikasi eksternal.</span>
          </div>
        <?php else: ?>
          <div class="table-wrap mcp-table-desktop">
            <table class="table">
              <thead>
                <tr>
                  <th>Prefix</th>
                  <th>Nama</th>
                  <th>Scope</th>
                  <th>Dibuat</th>
                  <th>Kedaluwarsa</th>
                  <th>Terakhir Dipakai</th>
                  <th>Status</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($tokens as $token): ?>
                  <?php $isRevoked = !empty($token['revoked_at']); ?>
                  <tr>
                    <td><code class="mcp-prefix-code"><?= $esc($token['prefix']) ?></code></td>
                    <td><div class="primary-cell"><?= $esc($token['label']) ?></div></td>
                    <td>
                      <div class="d-flex flex-wrap gap-1">
                        <?php foreach (preg_split('/\s+/', trim((string)$token['scopes'])) ?: [] as $s): ?>
                          <?php if ($s !== ''): ?><span class="status-pill neutral"><?= $esc($s) ?></span><?php endif; ?>
                        <?php endforeach; ?>
                      </div>
                    </td>
                    <td><?= $esc($fmtDate($token['created_at'] ?? null)) ?></td>
                    <td><?= !empty($token['expires_at']) ? $esc($fmtDate($token['expires_at'])) : 'Tanpa batas' ?></td>
                    <td><?= $esc($fmtDate($token['last_used_at'] ?? null)) ?></td>
                    <td>
                      <span class="status-pill <?= $isRevoked ? 'danger' : '' ?>">
                        <?= $isRevoked ? 'Dicabut' : 'Aktif' ?>
                      </span>
                    </td>
                    <td>
                      <?php if (!$isRevoked): ?>
                        <form method="post" onsubmit="return confirm('Cabut token ini? Klien yang memakai token ini tidak dapat mengakses data lagi.');">
                          <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
                          <input type="hidden" name="action" value="revoke">
                          <input type="hidden" name="prefix" value="<?= $esc($token['prefix']) ?>">
                          <button class="btn-revoke-soft" type="submit">
                            <i class="bi bi-slash-circle" aria-hidden="true"></i> Cabut
                          </button>
                        </form>
                      <?php else: ?>
                        <span class="secondary-cell">—</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div class="mcp-mobile-list">
            <?php foreach ($tokens as $token): ?>
              <?php $isRevoked = !empty($token['revoked_at']); ?>
              <article class="mcp-mobile-card">
                <div class="d-flex justify-content-between align-items-start gap-2">
                  <div>
                    <div class="primary-cell"><?= $esc($token['label']) ?></div>
                    <code class="mcp-prefix-code mt-1"><?= $esc($token['prefix']) ?></code>
                  </div>
                  <span class="status-pill <?= $isRevoked ? 'danger' : '' ?>"><?= $isRevoked ? 'Dicabut' : 'Aktif' ?></span>
                </div>
                <div class="secondary-cell">Scope: <?= $esc($token['scopes']) ?></div>
                <div class="secondary-cell">Dibuat: <?= $esc($fmtDate($token['created_at'] ?? null)) ?> · Terakhir dipakai: <?= $esc($fmtDate($token['last_used_at'] ?? null)) ?></div>
                <?php if (!$isRevoked): ?>
                  <form method="post" onsubmit="return confirm('Cabut token ini?');">
                    <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
                    <input type="hidden" name="action" value="revoke">
                    <input type="hidden" name="prefix" value="<?= $esc($token['prefix']) ?>">
                    <button class="btn-revoke-soft w-100 justify-content-center" type="submit">
                      <i class="bi bi-slash-circle" aria-hidden="true"></i> Cabut Token
                    </button>
                  </form>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    </main>
  </div>

  <?php if ($newToken !== ''): ?>
  <script>
    (() => {
      const btn = document.getElementById('copy-mcp-token');
      const code = document.getElementById('new-mcp-token');
      if (!btn || !code) return;
      btn.addEventListener('click', async () => {
        try {
          await navigator.clipboard.writeText(code.textContent || '');
          btn.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i><span>Tersalin</span>';
          setTimeout(() => {
            btn.innerHTML = '<i class="bi bi-clipboard" aria-hidden="true"></i><span>Salin Token</span>';
          }, 2200);
        } catch (_) {}
      });
    })();
  </script>
  <?php endif; ?>
</body>
</html>
