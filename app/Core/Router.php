<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Router aksi API berbasis peta controller dan metode.
 */
final class Router
{
    /** @var array<string, array{0: class-string, 1: string}> */
    private array $routes = [];

    /** @param array<string, array{0: class-string, 1: string}> $routes */
    public function registerMap(array $routes): void
    {
        foreach ($routes as $action => $handler) {
            $this->routes[$action] = $handler;
        }
    }

    public function dispatch(string $action, Request $request, array $config): void
    {
        if (!isset($this->routes[$action])) {
            Response::json(['ok' => false, 'message' => 'Endpoint tidak ditemukan.'], 404);
        }

        [$controllerClass, $method] = $this->routes[$action];
        $controller = new $controllerClass($config, $request);
        $controller->{$method}();
    }
}
