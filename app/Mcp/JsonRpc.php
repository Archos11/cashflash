<?php
declare(strict_types=1);

namespace App\Mcp;

use App\Core\Auth;
use App\Mcp\Auth\TokenGuard;
use App\Mcp\Http\McpHttpException;
use App\Mcp\Http\SessionStore;
use Throwable;

/**
 * Dispatcher JSON-RPC untuk Streamable HTTP.
 * Mendukung era handshake (2025-03-26 … 2025-11-25) dan era stateless (2026-07-28).
 */
final class JsonRpc
{
    private const HANDSHAKE_VERSIONS = ['2025-03-26', '2025-06-18', '2025-11-25'];
    private const MODERN_VERSIONS = ['2026-07-28'];
    private const PARSE_ERROR = -32700;
    private const INVALID_REQUEST = -32600;
    private const METHOD_NOT_FOUND = -32601;
    private const INVALID_PARAMS = -32602;
    private const INTERNAL_ERROR = -32603;
    private const AUTH_ERROR = -32001;
    private const VERSION_MISMATCH = -32020;
    private const UNSUPPORTED_VERSION = -32022;

    public function __construct(
        private array $config,
        private TokenGuard $guard,
        private ToolRegistry $registry,
        private SessionStore $sessions
    ) {
    }

    /**
     * @param array<string, mixed> $server $_SERVER
     * @return array{status: int, headers: array<string, string>, body: array|null}
     */
    public function handle(array $server, string $rawBody): array
    {
        $method = strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET'));
        $headers = $this->corsHeaders($server);

        try {
            if ($method === 'OPTIONS') {
                return ['status' => 204, 'headers' => $headers, 'body' => null];
            }
            if ($method === 'GET') {
                // Server tidak menyediakan SSE stream; spesifikasi memperbolehkan 405.
                return ['status' => 405, 'headers' => $headers + ['Allow' => 'POST, DELETE'], 'body' => null];
            }
            if ($method === 'DELETE') {
                $principal = $this->guard->authenticate($this->authorization($server));
                $sessionId = (string)($server['HTTP_MCP_SESSION_ID'] ?? '');
                if ($sessionId !== '' && $this->sessions->validate($sessionId, (string)$principal['principal'])) {
                    $this->sessions->delete($sessionId);
                }
                return ['status' => 204, 'headers' => $headers, 'body' => null];
            }
            if ($method !== 'POST') {
                return $this->error(null, self::INVALID_REQUEST, 'Method not allowed.', 405, $headers);
            }

            $accept = strtolower((string)($server['HTTP_ACCEPT'] ?? ''));
            if ($accept !== '' && !str_contains($accept, '*/*')
                && !(str_contains($accept, 'application/json') && str_contains($accept, 'text/event-stream'))) {
                return $this->error(null, self::INVALID_REQUEST,
                    'Not Acceptable: client must accept application/json and text/event-stream.', 406, $headers);
            }
            if (!$this->originAllowed((string)($server['HTTP_ORIGIN'] ?? ''))) {
                return $this->error(null, self::INVALID_REQUEST, 'Origin tidak diizinkan.', 403, $headers);
            }
            if (strlen($rawBody) > (int)($this->config['mcp']['max_body_bytes'] ?? 1048576)) {
                return $this->error(null, self::INVALID_REQUEST, 'Request body terlalu besar.', 413, $headers);
            }

            $message = json_decode($rawBody, true);
            if (!is_array($message) || array_is_list($message)) {
                return $this->error(null, self::PARSE_ERROR, 'Invalid JSON-RPC message.', 400, $headers);
            }
            if (($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null)) {
                return $this->error(null, self::INVALID_REQUEST, 'Invalid JSON-RPC request.', 400, $headers);
            }

            $id = $message['id'] ?? null;
            $rpcMethod = $message['method'];
            $params = $message['params'] ?? [];
            if (!is_array($params)) {
                $params = [];
            }
            if ($rpcMethod === '') {
                return $this->error($id, self::INVALID_REQUEST, 'Method wajib diisi.', 400, $headers);
            }

            $principal = $this->guard->authenticate($this->authorization($server));
            $headerVersion = (string)($server['HTTP_MCP_PROTOCOL_VERSION'] ?? '');
            $modernVersion = $params['_meta']['io.modelcontextprotocol/protocolVersion'] ?? null;
            // Some clients/proxies preserve the version header but strip unknown
            // request metadata. Detect modern requests from either signal so they
            // fail clearly instead of being misclassified as a session handshake.
            $requestedVersion = is_string($modernVersion) && $modernVersion !== ''
                ? $modernVersion
                : $headerVersion;
            $modern = in_array($requestedVersion, self::MODERN_VERSIONS, true);

            if (is_string($modernVersion) && !in_array($modernVersion, array_merge(self::MODERN_VERSIONS, self::HANDSHAKE_VERSIONS), true)) {
                return $this->error($id, self::UNSUPPORTED_VERSION, 'Unsupported protocol version.', 400, $headers,
                    ['supported' => self::MODERN_VERSIONS]);
            }
            if ($headerVersion !== '' && !in_array($headerVersion, array_merge(self::HANDSHAKE_VERSIONS, self::MODERN_VERSIONS), true)) {
                return $this->error($id, self::INVALID_REQUEST, 'Unsupported MCP-Protocol-Version.', 400, $headers);
            }

            if ($modern) {
                if (!is_string($modernVersion) || $modernVersion !== $headerVersion) {
                    return $this->error($id, self::VERSION_MISMATCH,
                        'MCP-Protocol-Version header and request metadata are both required and must match.', 400, $headers);
                }
                $headerMethod = strtoupper((string)($server['HTTP_MCP_METHOD'] ?? ''));
                if ($headerMethod === '') {
                    return $this->error($id, self::INVALID_REQUEST, 'Mcp-Method header is required.', 400, $headers);
                }
                if ($headerMethod !== strtoupper($rpcMethod)) {
                    return $this->error($id, self::VERSION_MISMATCH, 'Mcp-Method does not match body.', 400, $headers);
                }
                if ($rpcMethod === 'tools/call') {
                    $headerName = (string)($server['HTTP_MCP_NAME'] ?? '');
                    if ($headerName === '') {
                        return $this->error($id, self::INVALID_REQUEST, 'Mcp-Name header is required for tools/call.', 400, $headers);
                    }
                    if (\App\Mcp\ToolRegistry::normalizeName($headerName)
                        !== \App\Mcp\ToolRegistry::normalizeName((string)($params['name'] ?? ''))) {
                        return $this->error($id, self::VERSION_MISMATCH, 'Mcp-Name does not match body.', 400, $headers);
                    }
                }
            } else {
                if ($rpcMethod === 'initialize') {
                    $negotiated = (string)($params['protocolVersion'] ?? '2025-11-25');
                    if (!in_array($negotiated, self::HANDSHAKE_VERSIONS, true)) {
                        $negotiated = '2025-11-25';
                    }
                    $sessionId = $this->sessions->create(
                        (int)$principal['user_id'],
                        $principal['client_id'] === null ? null : (string)$principal['client_id'],
                        (array)$principal['scopes'],
                        (string)$principal['principal']
                    );
                    return $this->result($id, [
                        'protocolVersion' => $negotiated,
                        'capabilities' => ['tools' => ['listChanged' => false]],
                        'serverInfo' => [
                            'name' => (string)($this->config['mcp']['name'] ?? 'CashFlash MCP'),
                            'version' => (string)($this->config['mcp']['version'] ?? '1.0.0'),
                        ],
                        'instructions' => 'Use list_accounts and list_categories before writing financial data. All amounts are IDR.',
                    ], 200, $headers + [
                        'Mcp-Session-Id' => $sessionId,
                        'MCP-Protocol-Version' => $negotiated,
                    ]);
                }

                $sessionId = (string)($server['HTTP_MCP_SESSION_ID'] ?? '');
                if ($sessionId === '') {
                    return $this->error($id, self::INVALID_REQUEST, 'Mcp-Session-Id header required.', 400, $headers);
                }
                if ($this->sessions->validate($sessionId, (string)$principal['principal']) === null) {
                    return $this->error($id, self::INVALID_REQUEST, 'Session not found.', 404, $headers);
                }
                $headers['Mcp-Session-Id'] = $sessionId;
            }

            return $this->dispatch($id, $rpcMethod, $params, $principal, $headers, $modern);
        } catch (McpHttpException $e) {
            return ['status' => $e->status, 'headers' => $headers + $e->headers, 'body' => $e->payload];
        } catch (Throwable $e) {
            error_log(sprintf('MCP uncaught at %s:%d: %s', $e->getFile(), $e->getLine(), $e->getMessage()));
            return $this->error($id ?? null, self::INTERNAL_ERROR, 'Internal error.', 500, $headers);
        }
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $principal
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: array|null}
     */
    private function dispatch(mixed $id, string $method, array $params, array $principal, array $headers, bool $modern): array
    {
        if (str_starts_with($method, 'notifications/')) {
            return ['status' => 202, 'headers' => $headers, 'body' => null];
        }
        if ($method === 'ping') {
            return $this->result($id, [], 200, $headers);
        }
        if ($method === 'server/discover') {
            if (!$modern) {
                return $this->error($id, self::METHOD_NOT_FOUND, 'Method not found.', 404, $headers);
            }
            return $this->result($id, [
                'supportedVersions' => self::MODERN_VERSIONS,
                'capabilities' => ['tools' => ['listChanged' => false]],
                '_meta' => ['io.modelcontextprotocol/serverInfo' => [
                    'name' => (string)($this->config['mcp']['name'] ?? 'CashFlash MCP'),
                    'version' => (string)($this->config['mcp']['version'] ?? '1.0.0'),
                ]],
                'instructions' => 'Use list_accounts and list_categories before writing financial data. All amounts are IDR.',
            ], 200, $headers);
        }
        if ($method === 'initialize') {
            return $this->error($id, self::METHOD_NOT_FOUND, 'initialize is not available in the stateless era.', 400, $headers);
        }
        if ($method === 'tools/list') {
            return $this->result($id, ['tools' => $this->registry->publicList($principal)], 200, $headers);
        }
        if ($method === 'tools/call') {
            return $this->callTool($id, $params, $principal, $headers);
        }
        return $this->error($id, self::METHOD_NOT_FOUND, 'Method not found: ' . $method, 404, $headers);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $principal
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: array}
     */
    private function callTool(mixed $id, array $params, array $principal, array $headers): array
    {
        $name = (string)($params['name'] ?? '');
        $args = $params['arguments'] ?? [];
        if (!is_array($args)) {
            return $this->error($id, self::INVALID_PARAMS, 'arguments must be an object.', 400, $headers);
        }
        $tool = $this->registry->find($name);
        if ($tool === null) {
            return $this->error($id, self::INVALID_PARAMS, 'Unknown tool: ' . $name, 404, $headers);
        }
        $this->guard->requireScope($principal, (string)$tool['scope']);

        $validationError = $this->validateArguments((array)$tool['inputSchema'], $args);
        if ($validationError !== null) {
            return $this->error($id, self::INVALID_PARAMS, $validationError, 400, $headers);
        }

        $dryRun = !empty($args['dry_run']);
        unset($args['dry_run']);
        $userId = (int)$principal['user_id'];
        $config = $this->config;

        if ($dryRun) {
            $data = [
                'dry_run' => true,
                'tool' => $name,
                'arguments' => $args,
                'message' => 'Arguments match the published input schema. Domain rules and database constraints are not checked until execution.',
            ];
            return $this->result($id, $this->toolContent($data, false), 200, $headers);
        }

        // Model-model CashFlash memakai Response::fail() yang exit; ubah ke exception
        // selama pemanggilan tool agar bisa dibungkus sebagai tool error.
        Auth::auditLog($userId, 'mcp.tool_call', 'mcp_tool', null, [
            'tool' => $name,
            'client' => $principal['client_id'],
            'kind' => $principal['kind'],
            'scopes' => $principal['scopes'],
        ]);
        \App\Core\Response::useToolMode(true);
        try {
            $data = $this->registry->invoke($tool, $userId, $args, $config);
            $isError = false;
        } catch (McpToolFailure $e) {
            $data = ['error' => $e->getMessage(), 'status' => $e->httpStatus];
            $isError = true;
        } catch (\PDOException $e) {
            error_log('MCP tool ' . $name . ': ' . $e->getMessage());
            $data = [
                'error' => $e->getCode() === '23505'
                    ? 'Data dengan nama tersebut sudah ada untuk akun Anda. Pilih nama lain.'
                    : 'Gagal menyimpan ke database. Periksa kembali data yang dikirim.',
                'status' => $e->getCode() === '23505' ? 409 : 500,
            ];
            $isError = true;
        } catch (Throwable $e) {
            error_log('MCP tool ' . $name . ': ' . $e->getMessage());
            $data = ['error' => 'Terjadi kesalahan saat menjalankan tool.'];
            $isError = true;
        } finally {
            \App\Core\Response::useToolMode(false);
        }

        return $this->result($id, $this->toolContent($data, $isError), 200, $headers);
    }

    /** @return array<string, mixed> */
    private function toolContent(array $data, bool $isError): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return [
            'content' => [['type' => 'text', 'text' => $json !== false ? $json : '{}']],
            'structuredContent' => $data,
            'isError' => $isError,
        ];
    }

    /**
     * Validate the common JSON Schema constraints published by ToolRegistry.
     * This keeps direct/raw clients safe even when their MCP SDK ignores schemas.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $args
     */
    private function validateArguments(array $schema, array $args): ?string
    {
        $properties = (array)($schema['properties'] ?? []);
        foreach ((array)($schema['required'] ?? []) as $key) {
            if (!array_key_exists((string)$key, $args)) {
                return 'Missing required argument: ' . (string)$key;
            }
        }
        foreach ($args as $key => $value) {
            $key = (string)$key;
            if (!isset($properties[$key])) {
                if (($schema['additionalProperties'] ?? true) === false) {
                    return 'Unknown argument: ' . $key;
                }
                continue;
            }
            $rule = (array)$properties[$key];
            $type = (string)($rule['type'] ?? '');
            $validType = match ($type) {
                'string' => is_string($value),
                'boolean' => is_bool($value),
                'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
                'number' => (is_int($value) || is_float($value)) && is_finite((float)$value),
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value) && (!array_is_list($value) || $value === []),
                default => true,
            };
            if (!$validType) {
                return 'Argument ' . $key . ' must be ' . ($type ?: 'valid') . '.';
            }
            if (isset($rule['enum']) && !in_array($value, (array)$rule['enum'], true)) {
                return 'Argument ' . $key . ' has an unsupported value.';
            }
            if (is_string($value)) {
                $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
                if (isset($rule['minLength']) && $length < (int)$rule['minLength']) {
                    return 'Argument ' . $key . ' is too short.';
                }
                if (isset($rule['maxLength']) && $length > (int)$rule['maxLength']) {
                    return 'Argument ' . $key . ' is too long.';
                }
                if (isset($rule['pattern']) && preg_match('/' . str_replace('/', '\\/', (string)$rule['pattern']) . '/', $value) !== 1) {
                    return 'Argument ' . $key . ' has an invalid format.';
                }
            }
            if (is_int($value) || is_float($value)) {
                if (isset($rule['minimum']) && $value < (float)$rule['minimum']) {
                    return 'Argument ' . $key . ' is below its minimum.';
                }
                if (isset($rule['maximum']) && $value > (float)$rule['maximum']) {
                    return 'Argument ' . $key . ' exceeds its maximum.';
                }
                if (isset($rule['exclusiveMinimum']) && $value <= (float)$rule['exclusiveMinimum']) {
                    return 'Argument ' . $key . ' must be greater than its minimum.';
                }
            }
        }
        return null;
    }

    /** @param array<string, string> $headers @return array{status: int, headers: array<string, string>, body: array} */
    private function result(mixed $id, array $result, int $status, array $headers): array
    {
        return [
            'status' => $status,
            'headers' => $headers,
            'body' => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result],
        ];
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: array}
     */
    private function error(mixed $id, int $code, string $message, int $status, array $headers, array $data = []): array
    {
        $error = ['code' => $code, 'message' => $message];
        if ($data !== []) {
            $error['data'] = $data;
        }
        return [
            'status' => $status,
            'headers' => $headers,
            'body' => ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error],
        ];
    }

    /** @param array<string, mixed> $server */
    private function authorization(array $server): ?string
    {
        $value = $server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        return is_string($value) ? $value : null;
    }

    /** @param array<string, mixed> $server @return array<string, string> */
    private function corsHeaders(array $server): array
    {
        $headers = [
            'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Accept, Authorization, Content-Type, Last-Event-ID, MCP-Protocol-Version, Mcp-Method, Mcp-Name, Mcp-Session-Id',
            'Access-Control-Expose-Headers' => 'Mcp-Session-Id, WWW-Authenticate, Retry-After',
            'Vary' => 'Origin',
        ];
        $origin = (string)($server['HTTP_ORIGIN'] ?? '');
        if ($origin !== '') {
            $allowed = $this->allowedOrigins();
            if (in_array(strtolower(rtrim($origin, '/')), $allowed, true)) {
                $headers['Access-Control-Allow-Origin'] = $origin;
                // Modern MCP routing can add one header per tool argument. Reflect
                // only syntactically valid MCP-Param-* headers on approved origins.
                $requested = array_filter(array_map('trim', explode(',', (string)($server['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? ''))));
                $allowedRequested = [];
                foreach ($requested as $name) {
                    if (preg_match('/^(?:accept|authorization|content-type|last-event-id|mcp-protocol-version|mcp-method|mcp-name|mcp-session-id|mcp-param-[a-z0-9_-]+)$/i', $name)) {
                        $allowedRequested[] = $name;
                    }
                }
                if ($allowedRequested !== []) {
                    $headers['Access-Control-Allow-Headers'] = implode(', ', array_unique(array_merge(
                        explode(', ', $headers['Access-Control-Allow-Headers']), $allowedRequested
                    )));
                }
            }
        }
        return $headers;
    }

    /** @return string[] */
    private function allowedOrigins(): array
    {
        $url = (string)($this->config['url'] ?? '');
        $parts = parse_url($url);
        $own = '';
        if ($parts && !empty($parts['scheme']) && !empty($parts['host'])) {
            $own = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
            if (!empty($parts['port'])) {
                $own .= ':' . $parts['port'];
            }
        }
        $list = array_map(static fn(string $o): string => strtolower(rtrim(trim($o), '/')),
            (array)($this->config['mcp']['allowed_origins'] ?? []));
        if ($own !== '') {
            $list[] = $own;
        }
        return array_values(array_unique($list));
    }

    private function originAllowed(string $origin): bool
    {
        if ($origin === '') {
            return true;
        }
        return in_array(strtolower(rtrim($origin, '/')), $this->allowedOrigins(), true);
    }
}
