<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 出运的销售订单商品。 */
final class ShippingOrderItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'shipping_order_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('出运的销售订单商品');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('shipping_order_id');
            $table->unsignedBigInteger('sales_order_item_id');
            $table->decimal('quantity', 18, 4);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('sales_order_item_id', 'idx_shipping_order_items_sales_item');
            $table->index('shipping_order_id', 'idx_shipping_order_items_shipping');
            $table->index('tenant_id', 'idx_shipping_order_items_tenant');
        });
    }
}
