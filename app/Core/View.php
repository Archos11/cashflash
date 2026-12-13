<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Renderer template View PHP native dari direktori app/Views/.
 */
final class View
{
    public static function render(string $template, array $data = []): void
    {
        $cleanName = ltrim(str_replace(['..', '\\'], ['', '/'], $template), '/');
        $viewPath = dirname(__DIR__) . '/Views/' . $cleanName . '.php';
        if (!is_file($viewPath)) {
            throw new RuntimeException('View tidak ditemukan: ' . $cleanName);
        }
        extract($data, EXTR_SKIP);
        require $viewPath;
    }

    public static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
