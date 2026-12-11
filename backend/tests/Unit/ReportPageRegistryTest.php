<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\merchant\support\report\ReportPageRegistry;
use Tests\Support\TestCase;

final class ReportPageRegistryTest extends TestCase
{
    public function testSalesDetailsUsesSalesOrderRemarkLabel(): void
    {
        $meta = ReportPageRegistry::metaBySlug('sales-details');
        $remarkFilter = collect($meta['filters'] ?? [])->firstWhere('key', 'remark');

        self::assertSame('订单备注', $remarkFilter['label'] ?? null);
    }
}
