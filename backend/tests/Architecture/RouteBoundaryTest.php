<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Tests\Support\TestCase;

final class RouteBoundaryTest extends TestCase
{
    public function testRouteListContainsHealthAndNoLegacyHtmlRoutes(): void
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::backendPath('webman')) . ' route:list 2>&1';
        exec($command, $output, $exitCode);
        $routes = implode("\n", $output);

        self::assertSame(0, $exitCode, $routes);
        self::assertStringContainsString('/health', $routes);
        self::assertStringNotContainsString('/admin/', $routes);
        self::assertStringNotContainsString('/app/admin', $routes);
    }
}
