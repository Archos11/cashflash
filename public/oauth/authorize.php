<?php
declare(strict_types=1);

/** OAuth 2.1 authorization endpoint: login + consent untuk koneksi MCP. */

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Controllers\OAuthController;
use App\Core\Request;

(new OAuthController($config, new Request()))->handle();
