<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 采购订单商品和价格明细。 */
final class PurchaseOrderItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'purchase_order_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('采购订单商品和价格明细');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('received_qty', 18, 4)->default(0.0000);
            $table->string('unit_code', 60)->nullable();
            $table->decimal('unit_price', 18, 4);
            $table->decimal('amount', 18, 4);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('purchase_order_id', 'idx_purchase_order_items_order');
            $table->index('product_id', 'idx_purchase_order_items_product');
            $table->index('tenant_id', 'idx_purchase_order_items_tenant');
        });
    }
}
