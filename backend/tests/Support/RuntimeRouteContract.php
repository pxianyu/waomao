<?php

declare(strict_types=1);

namespace Tests\Support;

use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\merchant\middleware\TokenAuthMiddleware;
use app\platform\middleware\PlatformTokenAuthMiddleware;
use RuntimeException;
use Webman\Http\Request;

final class RuntimeRouteContract
{
    private static ?array $routes = null;

    public static function all(): array
    {
        if (self::$routes !== null) {
            return self::$routes;
        }

        $webman = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'webman';
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($webman) . ' route:list 2>&1';
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Unable to list runtime routes: ' . implode("\n", $output));
        }

        $plain = preg_replace('/\x1B\[[0-9;]*m/', '', implode("\n", $output));
        if (!is_string($plain)) {
            throw new RuntimeException('Unable to normalize runtime route output.');
        }

        $routes = [];
        foreach (explode("\n", $plain) as $line) {
            $columns = array_map('trim', explode('|', $line));
            $uri = (string)($columns[1] ?? '');
            $method = strtoupper((string)($columns[2] ?? ''));
            $middlewareValue = json_decode((string)($columns[4] ?? ''), true);
            $middleware = is_array($middlewareValue)
                ? implode(',', array_map('strval', $middlewareValue))
                : '';
            if (!str_starts_with($uri, '/') || !in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                continue;
            }

            $routes[$method . ' ' . $uri] = [
                'method' => $method,
                'uri' => $uri,
                'middleware' => $middleware,
            ];
        }

        if ($routes === []) {
            throw new RuntimeException('Runtime route inventory is empty.');
        }

        ksort($routes);
        return self::$routes = array_values($routes);
    }

    public static function merchantProtected(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $route): bool => str_contains(
                (string)$route['middleware'],
                TokenAuthMiddleware::class
            )
        ));
    }

    public static function platformProtected(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $route): bool => str_contains(
                (string)$route['middleware'],
                PlatformTokenAuthMiddleware::class
            )
        ));
    }

    public static function publicRoutes(): array
    {
        $protected = [];
        foreach (array_merge(self::merchantProtected(), self::platformProtected(), self::dealerProtected()) as $route) {
            $protected[$route['method'] . ' ' . $route['uri']] = true;
        }

        return array_values(array_filter(
            self::all(),
            static fn (array $route): bool => !isset($protected[$route['method'] . ' ' . $route['uri']])
        ));
    }

    public static function dealerProtected(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $route): bool => str_contains(
                (string)$route['middleware'],
                DealerTokenAuthMiddleware::class
            )
        ));
    }

    public static function concretePath(string $uri): string
    {
        $path = preg_replace('/\{[^}]+\}/', '1', $uri);
        if (!is_string($path)) {
            throw new RuntimeException('Unable to materialize runtime route: ' . $uri);
        }

        return $path;
    }

    public static function requestBody(string $method, string $uri): ?array
    {
        if ($method !== 'POST') {
            return null;
        }

        return match ($uri) {
            '/api/finance/export' => ['scene' => 'purchase-payables'],
            '/api/recycle/restore', '/api/recycle/hard-delete' => ['entityType' => 'customer'],
            default => [],
        };
    }

    public static function policyRequest(string $method, string $uri): Request
    {
        $path = self::concretePath($uri);
        $post = self::requestBody($method, $uri) ?? [];
        $body = http_build_query($post);

        return new Request($method . ' ' . $path . " HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "Content-Type: application/x-www-form-urlencoded\r\n"
            . 'Content-Length: ' . strlen($body) . "\r\n\r\n"
            . $body);
    }
}
