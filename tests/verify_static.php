<?php
declare(strict_types=1);

/**
 * Self-check struktural CashFlash.
 * Memastikan autoload MVC, route News, menu News, dan ekspor modul view tetap terhubung.
 * Menjalankan php -l untuk seluruh file PHP bila exec() tersedia.
 */

$root = dirname(__DIR__);
$failures = [];
$checks = 0;

function check(bool $condition, string $label, array &$failures): void
{
    global $checks;
    $checks++;
    if (!$condition) {
        $failures[] = $label;
        echo "FAIL: {$label}\n";
    } else {
        echo "OK: {$label}\n";
    }
}

require $root . '/app/bootstrap.php';

// 1. Seluruh kelas di namespace App\* dapat diautoload
foreach (['Core', 'Controllers', 'Models', 'Services'] as $folder) {
    foreach (glob($root . '/app/' . $folder . '/*.php') ?: [] as $file) {
        // Helpers.php berisi fungsi global, bukan kelas — diverifikasi terpisah di bawah.
        if (basename($file) === 'Helpers.php') {
            continue;
        }
        $class = 'App\\' . $folder . '\\' . basename($file, '.php');
        check(class_exists($class), "Autoload {$class}", $failures);
    }
}

// 1b. Seluruh kelas MCP (termasuk sub-namespace) dapat diautoload
$mcpIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/Mcp', FilesystemIterator::SKIP_DOTS));
foreach ($mcpIterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/app/')));
    $class = 'App\\' . str_replace('/', '\\', substr($relative, 0, -4));
    check(class_exists($class), "Autoload {$class}", $failures);
}

// 2. Helper global tetap tersedia setelah dipindah ke Core/Helpers.php
foreach (['db', 'e', 'money_idr', 'require_auth', 'csrf_token', 'audit_log'] as $helper) {
    check(function_exists($helper), "Helper global {$helper}()", $failures);
}

// 3. Endpoint News terdaftar di router API
$api = (string)file_get_contents($root . '/public/api.php');
check(str_contains($api, "'market.news'"), 'Route market.news terdaftar', $failures);
check(str_contains($api, '[NewsController::class, \'index\']'), 'NewsController@index dipetakan', $failures);
check(str_contains($api, "'mcp.tokens.create'") && str_contains($api, "'mcp.tokens.revoke'"), 'Route pengelolaan token MCP terdaftar', $failures);

// 3b. Endpoint & migrasi MCP tersedia
foreach (['public/mcp.php', 'public/mcp-tokens.php', 'public/oauth/authorize.php', 'public/oauth/token.php',
          'public/oauth/register.php', 'public/oauth/revoke.php', 'public/oauth/metadata.php',
          'app/Views/oauth/authorize.php', 'database/migrations/001_mcp.sql', 'bin/mcp-token.php',
          'bin/mcp-stdio.php', 'bin/mcp-http-bridge.php', 'bin/mcp-oauth-bridge.php', 'bin/migrate-mcp.php'] as $path) {
    check(is_file($root . '/' . $path), 'Berkas MCP ' . $path, $failures);
}
$mcpConfig = (string)file_get_contents($root . '/config/app.php');
check(str_contains($mcpConfig, "'mcp' =>"), 'Konfigurasi mcp.* terdaftar', $failures);
check(str_contains((string)file_get_contents($root . '/database/schema.sql'), 'mcp_personal_tokens'), 'Skema tabel MCP hadir', $failures);

// 4. Menu News terhubung di sidebar user
$inti = (string)file_get_contents($root . '/public/assets/js/inti.js');
check(str_contains($inti, "news: 'Berita'") && str_contains($inti, "news: 'News'"), 'Label i18n News (ID/EN)', $failures);
check(str_contains($inti, "['news', 'newspaper', t.news]"), 'Sub-menu News di Tools', $failures);
check(str_contains($inti, "news: 'Berita Pasar'"), 'Judul halaman news', $failures);
check(str_contains($inti, 'window.CashFlashNews?.renderNews'), 'Render map News', $failures);

// 5. Modul view & aset News tersedia dan dimuat shell dashboard
$newsJs = (string)file_get_contents($root . '/public/assets/js/news.js');
check(str_contains($newsJs, 'window.CashFlashNews = { renderNews'), 'Ekspor modul CashFlashNews', $failures);
check(is_file($root . '/public/assets/css/news.css'), 'File news.css ada', $failures);
$view = (string)file_get_contents($root . '/app/Views/dashboard/app.php');
check(str_contains($view, 'assets/css/news.css'), 'news.css dimuat di view dashboard', $failures);
check(str_contains($view, 'assets/js/news.js'), 'news.js dimuat di view dashboard', $failures);

// 6. Akses endpoint dibatasi role user
$newsController = (string)file_get_contents($root . '/app/Controllers/NewsController.php');
check(str_contains($newsController, "requireAuth('user')"), 'NewsController dibatasi role user', $failures);

// 7. Lint seluruh file PHP bila exec() diizinkan
if (function_exists('exec')) {
    $php = defined('PHP_BINARY') ? PHP_BINARY : 'php';
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $files[] = $file->getPathname();
        }
    }
    $bad = [];
    foreach ($files as $file) {
        $output = [];
        $code = 0;
        exec(escapeshellarg($php) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        if ($code !== 0) {
            $bad[] = basename($file);
        }
    }
    check($bad === [], 'Lint ' . count($files) . ' file PHP' . ($bad ? ' (' . implode(', ', $bad) . ')' : ''), $failures);
} else {
    echo "SKIP: Lint PHP (exec() tidak tersedia)\n";
}

echo "\n";
if ($failures) {
    echo 'GAGAL: ' . count($failures) . ' dari ' . $checks . ' pemeriksaan.' . PHP_EOL;
    exit(1);
}
echo "OK: Semua {$checks} pemeriksaan lulus.\n";
