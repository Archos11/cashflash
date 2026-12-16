<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Response;
use App\Mcp\Auth\OAuthServer;
use App\Mcp\Auth\TokenService;
use App\Mcp\Http\Responder;
use App\Models\UserModel;
use Throwable;

/**
 * Halaman authorization OAuth 2.1: login CashFlash + persetujuan (consent) untuk klien MCP.
 */
final class OAuthController extends BaseController
{
    private const PARAMS = [
        'client_id', 'redirect_uri', 'response_type', 'scope', 'state',
        'code_challenge', 'code_challenge_method', 'resource',
    ];

    public function handle(): void
    {
        $p = [];
        foreach (self::PARAMS as $key) {
            $value = $_GET[$key] ?? $_POST[$key] ?? '';
            $p[$key] = is_string($value) ? $value : '';
        }

        $oauth = new OAuthServer($this->config);
        try {
            $client = $p['client_id'] !== '' ? $oauth->resolveClient($p['client_id']) : null;
            $this->validateRequest($p, $client);
        } catch (Throwable $e) {
            $this->render(['mode' => 'error', 'params' => $p, 'client' => null, 'error' => $e->getMessage()]);
            return;
        }

        $me = Auth::currentUser();
        if ($me === null) {
            if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST'
                && (string)($_POST['step'] ?? '') === 'login') {
                $error = $this->login();
                if ($error !== null) {
                    $this->render(['mode' => 'login', 'params' => $p, 'client' => $client, 'error' => $error]);
                    return;
                }
                Response::redirect($this->selfUrl($p));
            }
            $this->render(['mode' => 'login', 'params' => $p, 'client' => $client, 'error' => null]);
            return;
        }

        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST'
            && (string)($_POST['step'] ?? '') === 'consent') {
            $csrf = (string)($_POST['csrf'] ?? '');
            if ($csrf === '' || !hash_equals(Auth::csrfToken(), $csrf)) {
                $this->render(['mode' => 'consent', 'params' => $p, 'client' => $client, 'error' => 'Token keamanan tidak valid.']);
                return;
            }
            if ((string)($_POST['decision'] ?? '') !== 'approve') {
                $this->redirectToClient($p, [
                    'error' => 'access_denied',
                    'error_description' => 'Persetujuan ditolak oleh pengguna.',
                ]);
            }
            try {
                $code = $oauth->createAuthorizationCode($p, (int)$me['id'], $client);
                $extra = ['code' => $code, 'iss' => rtrim((string)($this->config['mcp']['issuer'] ?? $this->config['url'] ?? ''), '/')];
                if ($p['state'] !== '') {
                    $extra['state'] = $p['state'];
                }
                Auth::auditLog((int)$me['id'], 'mcp.oauth_consent', 'oauth_client', null, [
                    'client_id' => $p['client_id'],
                    'scopes' => $p['scope'],
                ]);
                $this->redirectToClient($p, $extra);
            } catch (Throwable $e) {
                $this->render(['mode' => 'consent', 'params' => $p, 'client' => $client, 'error' => $e->getMessage()]);
            }
            return;
        }

        $this->render(['mode' => 'consent', 'params' => $p, 'client' => $client, 'error' => null]);
    }

    /** @param array<string, string> $p @param array<string, mixed>|null $client */
    private function validateRequest(array $p, ?array $client): void
    {
        if ($client === null) {
            throw new \RuntimeException('Klien OAuth tidak dikenal.', 400);
        }
        if (($p['response_type'] ?? '') !== 'code') {
            throw new \RuntimeException('response_type harus code.', 400);
        }
        if (strlen($p['state'] ?? '') < 8 || strlen($p['state'] ?? '') > 512) {
            throw new \RuntimeException('Parameter state wajib diisi (minimal 8 karakter).', 400);
        }
        $uris = TokenService::redirectUrisFromJson((string)($client['redirect_uris'] ?? '[]'));
        if (!in_array($p['redirect_uri'] ?? '', $uris, true)) {
            throw new \RuntimeException('redirect_uri tidak terdaftar untuk klien ini.', 400);
        }
        if (($p['code_challenge_method'] ?? '') !== 'S256'
            || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', (string)($p['code_challenge'] ?? ''))) {
            throw new \RuntimeException('PKCE S256 wajib digunakan.', 400);
        }
        if (($p['resource'] ?? '') !== ''
            && TokenService::normalizeResource((string)$p['resource']) !== TokenService::normalizeResource((string)($this->config['mcp']['base_url'] ?? ''))) {
            throw new \RuntimeException('Parameter resource tidak sesuai MCP server ini.', 400);
        }
    }

    private function login(): ?string
    {
        $csrf = (string)($_POST['csrf'] ?? '');
        if ($csrf === '' || !hash_equals(Auth::csrfToken(), $csrf)) {
            return 'Token keamanan tidak valid.';
        }
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($email === '' || $password === '') {
            return 'Email dan kata sandi wajib diisi.';
        }
        if (!RateLimiter::hit('oauth:ip:' . RateLimiter::clientIp(), 20, 600)
            || !RateLimiter::hit('oauth:email:' . strtolower($email), 8, 600)) {
            return 'Terlalu banyak percobaan masuk. Coba lagi dalam 10 menit.';
        }

        $user = (new UserModel())->findByEmailForAuth($email);
        if ($user === null || !password_verify($password, (string)$user['password_hash'])) {
            Auth::auditLog($user ? (int)$user['id'] : null, 'mcp.oauth_login_failed', 'oauth', null, ['email' => $email]);
            return 'Email atau kata sandi salah.';
        }
        if (($user['status'] ?? '') !== 'active') {
            return 'Akun sedang ditangguhkan.';
        }
        if (!empty($user['locked_until']) && strtotime((string)$user['locked_until']) > time()) {
            return 'Akun sedang terkunci sementara.';
        }
        $id = (int)$user['id'];
        Auth::loginUser($id);
        Auth::rotateCsrf();
        (new UserModel())->recordLogin($id);
        Auth::auditLog($id, 'mcp.oauth_login', 'oauth', null);
        return null;
    }

    /** @param array<string, string> $p */
    private function selfUrl(array $p): string
    {
        $path = (string)($_SERVER['SCRIPT_NAME'] ?? '/oauth/authorize.php');
        return $path . '?' . http_build_query(array_filter($p, static fn(string $v): bool => $v !== ''));
    }

    /** @param array<string, string> $p @param array<string, string> $extra */
    private function redirectToClient(array $p, array $extra): never
    {
        $uri = $p['redirect_uri'];
        $separator = str_contains($uri, '?') ? '&' : '?';
        Response::redirect($uri . $separator . http_build_query($extra));
    }

    /** @param array<string, mixed> $data */
    private function render(array $data): never
    {
        $mode = (string)$data['mode'];
        $params = (array)$data['params'];
        $client = $data['client'];
        $error = $data['error'];
        $csrf = Auth::csrfToken();
        $appName = (string)($this->config['name'] ?? 'CashFlash');
        $scopes = TokenService::parseScopes((string)($params['scope'] ?? ''));

        ob_start();
        require dirname(__DIR__) . '/Views/oauth/authorize.php';
        $html = (string)ob_get_clean();
        Responder::html($html);
    }
}
