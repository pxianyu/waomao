<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 待发商品的库存预占明细。 */
final class DealerStockReservationsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_stock_reservations';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('待发商品的库存预占明细');

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);

            $table->index(['tenant_id', 'accounting_store_id', 'warehouse_id', 'product_id'], 'idx_dealer_stock_scope');
            $table->primary(['tenant_id', 'order_id', 'product_id']);
        });
    }
}
