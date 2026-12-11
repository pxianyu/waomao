<?php

declare(strict_types=1);

namespace Tests\Security;

use RuntimeException;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

final class TestEnvironmentTest extends TestCase
{
    public function testAcceptsIsolatedEnvironment(): void
    {
        TestEnvironment::assertSafe([
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'waimao_test',
            'REDIS_DATABASE' => '15',
        ]);

        self::addToAssertionCount(1);
    }

    public function testBootstrapUsesDedicatedRedisConfiguration(): void
    {
        $keys = ['TEST_REDIS_HOST', 'TEST_REDIS_PORT', 'TEST_REDIS_PASSWORD', 'REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD'];
        $original = [];
        foreach ($keys as $key) {
            $original[$key] = getenv($key);
        }

        putenv('TEST_REDIS_HOST=127.0.0.2');
        putenv('TEST_REDIS_PORT=6380');
        putenv('TEST_REDIS_PASSWORD=isolated-secret');

        try {
            TestEnvironment::bootstrap();
            self::assertSame('127.0.0.2', getenv('REDIS_HOST'));
            self::assertSame('6380', getenv('REDIS_PORT'));
            self::assertSame('isolated-secret', getenv('REDIS_PASSWORD'));
        } finally {
            foreach ($original as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
        }
    }

    public function testRejectsNonTestingApplicationEnvironment(): void
    {
        $this->expectException(RuntimeException::class);
        TestEnvironment::assertSafe([
            'APP_ENV' => 'production',
            'DB_DATABASE' => 'waimao_test',
            'REDIS_DATABASE' => '15',
        ]);
    }

    public function testBootstrapRejectsExplicitNonTestingEnvironment(): void
    {
        $original = getenv('APP_ENV');
        putenv('APP_ENV=production');

        try {
            $this->expectException(RuntimeException::class);
            TestEnvironment::bootstrap();
        } finally {
            if ($original === false) {
                putenv('APP_ENV');
            } else {
                putenv('APP_ENV=' . $original);
            }
        }
    }

    public function testRejectsDatabaseWithoutTestSuffix(): void
    {
        $this->expectException(RuntimeException::class);
        TestEnvironment::assertSafe([
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'waimao',
            'REDIS_DATABASE' => '15',
        ]);
    }

    public function testRejectsSharedRedisDatabase(): void
    {
        $this->expectException(RuntimeException::class);
        TestEnvironment::assertSafe([
            'APP_ENV' => 'testing',
            'DB_DATABASE' => 'waimao_testing',
            'REDIS_DATABASE' => '0',
        ]);
    }

    public function testAllowsLocalAndExplicitlyConfirmedResetHosts(): void
    {
        foreach (['127.0.0.1', 'localhost', '::1'] as $host) {
            TestEnvironment::assertResetHostAllowed($host, '');
        }
        TestEnvironment::assertResetHostAllowed('mysql.test.internal', 'mysql.test.internal');

        self::addToAssertionCount(4);
    }

    public function testUsesTheNativeWebmanStartCommand(): void
    {
        self::assertSame(
            [PHP_BINARY, 'C:/waimao/backend/windows.php'],
            TestEnvironment::webmanStartCommand('C:/waimao/backend', 'Windows')
        );
        self::assertSame(
            [PHP_BINARY, '/srv/waimao/backend/start.php', 'start'],
            TestEnvironment::webmanStartCommand('/srv/waimao/backend', 'Linux')
        );
    }

    public function testRejectsUnconfirmedRemoteResetHost(): void
    {
        $this->expectException(RuntimeException::class);
        TestEnvironment::assertResetHostAllowed('mysql.test.internal', 'redis.test.internal');
    }
}
