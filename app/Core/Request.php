<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Representasi permintaan HTTP masuk untuk Front Controller dan Router API.
 */
final class Request
{
    private ?array $cachedBody = null;

    public function method(): string
    {
        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public function action(): string
    {
        return (string)($_GET['action'] ?? '');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    public function file(string $key): ?array
    {
        return $_FILES[$key] ?? null;
    }

    public function json(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            Response::json(['ok' => false, 'message' => 'Format JSON tidak valid.'], 400);
        }
        return $data;
    }

    public function body(): array
    {
        if ($this->cachedBody !== null) {
            return $this->cachedBody;
        }
        if (isset($_POST['payload'])) {
            $parsed = json_decode((string)$_POST['payload'], true);
            $this->cachedBody = is_array($parsed) ? $parsed : [];
            return $this->cachedBody;
        }
        $this->cachedBody = $this->json();
        return $this->cachedBody;
    }

    public function ip(): ?string
    {
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }

    public function userAgent(): string
    {
        return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    }
}
