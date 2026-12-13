<?php
declare(strict_types=1);

/**
 * Menjalankan semua migrasi database/migrations/*.sql secara berurutan dan idempoten.
 * Penggunaan: php bin/migrate-mcp.php
 *
 * Docker hanya mengimpor database/schema.sql saat volume pertama dibuat,
 * sehingga skrip ini diperlukan pada instalasi existing.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

/** Pisahkan pernyataan SQL dengan memperhatikan kutipan dan komentar. */
function splitSql(string $sql): array
{
    $statements = [];
    $buffer = '';
    $quote = null;
    $dollarTag = null;
    $lineComment = false;
    $blockComment = false;
    $length = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';

        if ($lineComment) {
            if ($char === "\n") {
                $lineComment = false;
                $buffer .= "\n";
            }
            continue;
        }
        if ($blockComment) {
            if ($char === '*' && $next === '/') {
                $blockComment = false;
                $i++;
            }
            continue;
        }
        if ($dollarTag !== null) {
            $buffer .= $char;
            if (substr($buffer, -strlen($dollarTag)) === $dollarTag) {
                $dollarTag = null;
            }
            continue;
        }
        if ($char === '$' && preg_match('/^\$[A-Za-z0-9_]*\$/', substr($sql, $i), $m) === 1) {
            $dollarTag = $m[0];
            $buffer .= $dollarTag;
            $i += strlen($dollarTag) - 1;
            continue;
        }
        if ($quote !== null) {
            $buffer .= $char;
            if ($char === '\\' && $next !== '') {
                $buffer .= $next;
                $i++;
            } elseif ($char === $quote) {
                if ($next === $quote) {
                    $buffer .= $next;
                    $i++;
                } else {
                    $quote = null;
                }
            }
            continue;
        }
        if ($char === '-' && $next === '-') {
            $lineComment = true;
            $i++;
            continue;
        }
        if ($char === '/' && $next === '*') {
            $blockComment = true;
            $i++;
            continue;
        }
        if ($char === "'" || $char === '"') {
            $quote = $char;
            $buffer .= $char;
            continue;
        }
        if ($char === ';') {
            $statement = trim($buffer);
            if ($statement !== '') {
                $statements[] = $statement;
            }
            $buffer = '';
            continue;
        }
        $buffer .= $char;
    }
    $statement = trim($buffer);
    if ($statement !== '') {
        $statements[] = $statement;
    }
    return $statements;
}

$dir = dirname(__DIR__) . '/database/migrations';
$files = glob($dir . '/*.sql') ?: [];
sort($files, SORT_STRING);
if ($files === []) {
    fwrite(STDERR, "Tidak ada file migrasi di {$dir}\n");
    exit(1);
}

$pdo = Database::connection();
foreach ($files as $file) {
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Gagal membaca {$file}\n");
        exit(1);
    }
    $pdo->beginTransaction();
    try {
        foreach (splitSql($sql) as $statement) {
            $pdo->exec($statement);
        }
        $pdo->commit();
        echo 'OK: ' . basename($file) . "\n";
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, 'Gagal pada ' . basename($file) . ': ' . $e->getMessage() . "\n");
        exit(1);
    }
}
echo "Semua migrasi berhasil.\n";
