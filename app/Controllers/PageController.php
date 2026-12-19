<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use App\Core\View;

/**
 * Controller halaman web utama (Landing/Auth & Dashboard SPA Shell).
 */
final class PageController extends BaseController
{
    public function authPage(): void
    {
        if (Auth::currentUser()) {
            Response::redirect('app.php');
        }

        $publicDir = dirname(__DIR__, 2) . '/public';
        $cssPath = $publicDir . '/assets/css/layout.css';
        $jsPath = $publicDir . '/assets/js/auth.js';

        View::render('auth/index', [
            'config' => $this->config,
            'csrf' => Auth::csrfToken(),
            'register' => ($this->request->query('mode', '') === 'register'),
            'v' => (string)(@filemtime($cssPath) ?: time()),
            'jsV' => (string)(@filemtime($jsPath) ?: time()),
        ]);
    }

    public function dashboardPage(): void
    {
        if (!Auth::currentUser()) {
            Response::redirect('index.php');
        }

        $publicDir = dirname(__DIR__, 2) . '/public';
        $v = (string)max(
            (int)@filemtime($publicDir . '/assets/css/app.css'),
            (int)@filemtime($publicDir . '/assets/css/finance-theme.css'),
            (int)@filemtime($publicDir . '/assets/css/cashflash-theme.css'),
            (int)@filemtime($publicDir . '/assets/css/layout.css'),
            (int)@filemtime($publicDir . '/assets/css/mobile.css'),
            (int)@filemtime($publicDir . '/assets/css/news.css'),
            (int)@filemtime($publicDir . '/assets/js/inti.js'),
            (int)@filemtime($publicDir . '/assets/js/app.js'),
            (int)@filemtime($publicDir . '/assets/js/app-asisten.js'),
            (int)@filemtime($publicDir . '/assets/js/user.js'),
            (int)@filemtime($publicDir . '/assets/js/news.js')
        );

        View::render('dashboard/app', [
            'config' => $this->config,
            'csrf' => Auth::csrfToken(),
            'v' => $v,
        ]);
    }
}
