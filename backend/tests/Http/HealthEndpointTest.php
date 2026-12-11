<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\HttpTestCase;

final class HealthEndpointTest extends HttpTestCase
{
    public function testHealthEndpointReturnsJson(): void
    {
        [$status, $body] = $this->get('/health');
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $status);
        self::assertSame(0, $payload['code']);
        self::assertSame('waimao-backend', $payload['data']['service']);
    }

    public function testLegacyHtmlRoutesAreGone(): void
    {
        foreach (['/admin/health', '/admin/system/db_ops/page', '/app/admin/', '/app/admin/database/status'] as $path) {
            [$status] = $this->get($path);
            self::assertSame(404, $status, $path);
        }
    }
}
