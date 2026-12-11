<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 为尚无库存流水的仓库商品也提供可锁定的记录。 */
final class WarehouseStockLocksDataBase
{
    /** 仓库商品写入协调表。 */
    public const string TABLE = 'warehouse_stock_locks';

    /** 每个商户、仓库及商品组合使用一条记录。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->comment('共享仓库商品库存写入锁');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->primary(['tenant_id', 'warehouse_id', 'product_id']);
        });
    }
}
