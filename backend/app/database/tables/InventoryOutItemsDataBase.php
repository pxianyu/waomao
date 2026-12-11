<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 库存出库单商品明细。 */
final class InventoryOutItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'inventory_out_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('库存出库单商品明细');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('inventory_out_order_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->string('unit_code', 60)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('sales_order_item_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('inventory_out_order_id', 'idx_inventory_out_items_order');
            $table->index('product_id', 'idx_inventory_out_items_product');
            $table->index('tenant_id', 'idx_inventory_out_items_tenant');
        });
    }
}
