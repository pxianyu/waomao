<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 厂家与共享仓库的商品库存增减流水。 */
final class StockLedgersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'stock_ledgers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('厂家与共享仓库的商品库存增减流水');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->enum('change_type', ['IN', 'OUT', 'ADJUST']);
            $table->decimal('change_qty', 18, 4);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->dateTime('occurred_at');
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index(['source_type', 'source_id'], 'idx_stock_ledgers_source');
            $table->index('tenant_id', 'idx_stock_ledgers_tenant');
            $table->index(['warehouse_id', 'product_id'], 'idx_stock_ledgers_warehouse_product');
        });
    }
}
