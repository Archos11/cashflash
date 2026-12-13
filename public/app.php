<?php
declare(strict_types=1);

/**
 * Front Controller Shell Dashboard Aplikasi Utama.
 */

use App\Controllers\PageController;
use App\Core\Request;

require dirname(__DIR__) . '/app/bootstrap.php';

(new PageController($config, new Request()))->dashboardPage();
