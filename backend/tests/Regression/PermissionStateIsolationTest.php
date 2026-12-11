<?php

declare(strict_types=1);

namespace Tests\Regression;

use app\merchant\service\menu\VueMenuService;
use Tests\Support\TestCase;

final class PermissionStateIsolationTest extends TestCase
{
    public function testSequentialPermissionBuildsDoNotLeakState(): void
    {
        $service = new VueMenuService();
        $fullBefore = $service->permissionPayload(['*']);
        $restricted = $service->permissionPayload([]);
        $fullAfter = $service->permissionPayload(['*']);

        self::assertLessThan(count($fullBefore['permissions']), count($restricted['permissions']));
        self::assertSame($fullBefore, $fullAfter);
    }
}
