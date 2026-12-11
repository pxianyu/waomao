<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class TestEnvironment
{
    private static bool $webmanBooted = false;

    public static function bootstrap(): void
    {
        $requestedEnvironment = getenv('APP_ENV');
        if ($requestedEnvironment !== false
            && $requestedEnvironment !== ''
            && strtolower((string)$requestedEnvironment) !== 'testing') {
            throw new RuntimeException('Tests require APP_ENV=testing.');
        }

        self::set('APP_ENV', 'testing');
        self::copyOrDefault('TEST_DB_HOST', 'DB_HOST', '127.0.0.1');
        self::copyOrDefault('TEST_DB_PORT', 'DB_PORT', '3306');
        self::copyOrDefault('TEST_DB_DATABASE', 'DB_DATABASE', 'waimao_testing');
        self::copyOrDefault('TEST_DB_USERNAME', 'DB_USERNAME', 'root');
        self::copyOrDefault('TEST_DB_PASSWORD', 'DB_PASSWORD', '');
        self::copyOrDefault('TEST_REDIS_HOST', 'REDIS_HOST', '127.0.0.1');
        self::copyOrDefault('TEST_REDIS_PORT', 'REDIS_PORT', '6379');
        self::copyOrDefault('TEST_REDIS_PASSWORD', 'REDIS_PASSWORD', '');
        self::copyOrDefault('TEST_REDIS_DATABASE', 'REDIS_DATABASE', '15');
        self::copyOrDefault('TEST_HTTP_PORT', 'TEST_HTTP_PORT', '18787');

        self::assertSafe(self::current());
    }

    public static function assertSafe(array $environment): void
    {
        if (($environment['APP_ENV'] ?? '') !== 'testing') {
            throw new RuntimeException('Tests require APP_ENV=testing.');
        }

        $database = strtolower(trim($environment['DB_DATABASE'] ?? ''));
        if ($database === '' || !preg_match('/_(?:test|testing)$/', $database)) {
            throw new RuntimeException('Test database must end with _test or _testing.');
        }

        $redisDatabase = filter_var($environment['REDIS_DATABASE'] ?? null, FILTER_VALIDATE_INT);
        if ($redisDatabase === false || $redisDatabase < 10) {
            throw new RuntimeException('Test Redis database must be 10 or greater.');
        }
    }

    public static function assertResetHostAllowed(string $host, string $confirmedHost): void
    {
        $host = strtolower(trim($host));
        if (in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return;
        }

        if ($host === '' || strtolower(trim($confirmedHost)) !== $host) {
            throw new RuntimeException("Remote reset host {$host} must be confirmed explicitly.");
        }
    }

    public static function webmanStartCommand(string $root, ?string $osFamily = null): array
    {
        return ($osFamily ?? PHP_OS_FAMILY) === 'Windows'
            ? [PHP_BINARY, $root . '/windows.php']
            : [PHP_BINARY, $root . '/start.php', 'start'];
    }

    public static function bootWebman(): void
    {
        if (self::$webmanBooted) {
            return;
        }

        require dirname(__DIR__, 2) . '/support/bootstrap.php';
        self::$webmanBooted = true;
    }

    public static function current(): array
    {
        return [
            'APP_ENV' => (string)getenv('APP_ENV'),
            'DB_DATABASE' => (string)getenv('DB_DATABASE'),
            'REDIS_DATABASE' => (string)getenv('REDIS_DATABASE'),
        ];
    }

    private static function copyOrDefault(string $source, string $target, string $default): void
    {
        $value = getenv($source);
        self::set($target, $value === false || $value === '' ? $default : (string)$value);
    }

    private static function set(string $key, string $value): void
    {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
