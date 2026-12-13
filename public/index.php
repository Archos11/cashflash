<?php
declare(strict_types=1);

/**
 * Front Controller Halaman Masuk & Pendaftaran (Landing & Auth).
 */

use App\Controllers\PageController;
use App\Core\Request;

require dirname(__DIR__) . '/app/bootstrap.php';

(new PageController($config, new Request()))->authPage();
