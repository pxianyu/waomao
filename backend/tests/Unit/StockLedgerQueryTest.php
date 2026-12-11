<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\merchant\model\StockLedger;
use app\merchant\support\ContextKeys;
use support\Context;
use support\Db;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

final class StockLedgerQueryTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        TestEnvironment::bootWebman();
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testStockAggregationJoinsAreBoundToCurrentTenant(): void
    {
        Context::set(ContextKeys::CURRENT_TENANT_ID, 42);

        $query = StockLedger::queryStockList();
        $sql = $query->toSql();

        self::assertStringContainsString('`p`.`tenant_id` = ?', $sql);
        self::assertStringContainsString('`pc`.`tenant_id` = ?', $sql);
        self::assertStringContainsString('`u`.`tenant_id` = ?', $sql);
        self::assertStringContainsString('`w`.`tenant_id` = ?', $sql);
        self::assertStringContainsString('pu.tenant_id = ?', $sql);
        self::assertStringNotContainsString('left join `units` as `pu`', $sql);
        self::assertSame([42, 42, 42, 42, 42, 42], $query->getBindings());
    }

    public function testPostWriteStockCheckReadsOnlyReservationsForChangedProducts(): void
    {
        $queries = Db::connection()->pretend(static function (): void {
            StockLedger::assertSharedStock(42, 7, [101 => null, 102 => null]);
        });

        self::assertCount(1, $queries);
        self::assertStringContainsString('`product_id` in (101, 102)', $queries[0]['query']);
        self::assertStringNotContainsString('for update', $queries[0]['query']);
        self::assertSame([42, 0, 7, 101, 102], $queries[0]['bindings']);
    }
}
