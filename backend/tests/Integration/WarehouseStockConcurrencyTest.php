<?php

declare(strict_types=1);

namespace Tests\Integration;

use app\exception\BusinessException;
use app\merchant\model\StockLedger;
use app\merchant\support\ContextKeys;
use Illuminate\Container\Container;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\QueryException;
use support\Context;
use support\Db;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

/** 使用独立 MySQL 会话验证仓库商品的互斥、并行和库存可见性。 */
final class WarehouseStockConcurrencyTest extends TestCase
{
    /** 覆盖首次锁定及已有锁记录，并验证事务内前后两次读取。 */
    public function testStockTransactionsLockOnlyAffectedProducts(): void
    {
        if (getenv('RUN_DB_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_DB_TESTS=1 with an isolated test database.');
        }

        TestEnvironment::assertSafe(TestEnvironment::current());
        TestEnvironment::bootWebman();
        $primary = Db::connection('mysql');
        $secondary = (new ConnectionFactory(new Container()))->make(config('database.connections.mysql'));
        $secondary->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $connectionKey = 'database.connections.mysql';
        $tenantId = random_int(10000000, 20000000);
        $warehouseId = $primary->table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_no' => 'STOCK-LOCK',
            'name' => '库存并发测试',
        ]);
        Context::set(ContextKeys::CURRENT_TENANT_ID, $tenantId);
        $warehouse = ['tenant_id' => $tenantId, 'warehouse_id' => $warehouseId];
        $movement = $warehouse + [
            'change_type' => 'IN', 'source_type' => 'TEST', 'source_id' => 1,
            'occurred_at' => date('Y-m-d H:i:s'),
        ];
        $reservation = $warehouse + ['accounting_store_id' => 0, 'quantity' => 3];

        try {
            $primary->table('stock_ledgers')->insert([
                $movement + ['product_id' => 101, 'change_qty' => 10],
                $movement + ['product_id' => 102, 'change_qty' => 10],
            ]);
            foreach ([0, 1] as $round) {
                $stockBefore = 10.0 + 4 * $round;
                $availableAfter = 11 + $round;
                $orderId = 2 * $round + 1;
                Context::set($connectionKey, $secondary);
                StockLedger::readCommittedForNextTransaction();
                $secondary->beginTransaction();
                self::assertSame($stockBefore, StockLedger::stockQtyMapByWarehouse($warehouseId, [101])[101]);

                Context::set($connectionKey, $primary);
                StockLedger::readCommittedForNextTransaction();
                $primary->beginTransaction();
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, [101]);
                StockLedger::assertSharedStock($tenantId, $warehouseId, [101 => '3']);
                $primary->table('dealer_stock_reservations')->insert($reservation + ['order_id' => $orderId, 'product_id' => 101]);
                $primary->table('stock_ledgers')->insert($movement + ['product_id' => 101, 'change_qty' => 4]);

                Context::set($connectionKey, $secondary);
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, [102]);
                StockLedger::assertSharedStock($tenantId, $warehouseId, [102 => '3']);
                $secondary->table('dealer_stock_reservations')->insert($reservation + ['order_id' => $orderId + 1, 'product_id' => 102]);
                $secondary->table('stock_ledgers')->insert($movement + ['product_id' => 102, 'change_qty' => 1]);
                try {
                    StockLedger::lockWarehouseProducts($tenantId, $warehouseId, [101]);
                    self::fail('Concurrent write to the same warehouse product must wait.');
                } catch (QueryException $exception) {
                    self::assertSame(1205, $exception->errorInfo[1]);
                }

                $primary->commit();
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, [101]);
                self::assertSame($stockBefore + 4, StockLedger::stockQtyMapByWarehouse($warehouseId, [101])[101]);
                StockLedger::assertSharedStock($tenantId, $warehouseId, [101 => (string)$availableAfter]);
                try {
                    StockLedger::assertSharedStock($tenantId, $warehouseId, [101 => (string)($availableAfter + 1)]);
                    self::fail('The availability check must see newly committed reservations.');
                } catch (BusinessException $exception) {
                    self::assertSame(409, $exception->getCode());
                }
                $secondary->commit();
            }
        } finally {
            $secondary->rollBack();
            $primary->rollBack();
            Context::set($connectionKey, $primary);
            foreach (['warehouse_stock_locks', 'dealer_stock_reservations', 'stock_ledgers'] as $table) {
                $primary->table($table)->where($warehouse)->delete();
            }
            $primary->table('warehouses')->where(['tenant_id' => $tenantId, 'id' => $warehouseId])->delete();
            Context::destroy();
        }
    }
}
