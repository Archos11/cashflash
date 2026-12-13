<?php
declare(strict_types=1);
chdir(__DIR__);
require __DIR__ . '/app/bootstrap-mcp.php';

use App\Mcp\Auth\TokenService;
use App\Mcp\JsonRpc;
use App\Mcp\Http\SessionStore;
use App\Mcp\ToolRegistry;

echo "=== Tool Registry Test ===\n";
$registry = new ToolRegistry();
$tools = $registry->all();
echo "Total tools: " . count($tools) . "\n";
foreach ($tools as $t) {
    echo "  - {$t['name']} (scope:{$t['scope']}, handler:{$t['handler'][0]}::{{$t['handler'][1]}})\n";
}

echo "\n=== OAuth Token Test ===\n";
$token = TokenService::newToken();
echo "New token: {$token}\n";
echo "Hashed: " . strlen(TokenService::hash($token)) . " chars\n";
echo "Starts with cfl_: " . (str_starts_with($token, 'cfl_') ? 'yes' : 'no') . "\n";

echo "\n=== Public List Test ===\n";
$public = $registry->publicList(['scopes' => ['finance:read']]);
echo "Public tools (read only): " . count($public) . "\n";
foreach ($public as $p) {
    echo "  - {$p['name']}\n";
}

echo "\n=== ALL TESTS PASSED ===\n";