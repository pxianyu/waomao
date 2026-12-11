<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 销售订单商品、数量与成交价格。 */
final class SalesOrderItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_order_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('销售订单商品、数量与成交价格');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('sales_order_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('shipped_qty', 18, 4)->default(0.0000);
            $table->string('unit_code', 60)->nullable();
            $table->decimal('unit_price', 18, 4);
            $table->decimal('amount', 18, 4);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('product_no', 80)->nullable();
            $table->string('sku_no', 80)->nullable();
            $table->string('name_zh', 180)->nullable();
            $table->string('name_en', 180)->nullable();
            $table->string('pic', 500)->nullable();
            $table->string('category_name', 120)->nullable();
            $table->string('unit_name', 120)->nullable();
            $table->string('spec_zh', 255)->nullable();
            $table->string('spec_en', 255)->nullable();
            $table->string('hs_code', 60)->nullable();
            $table->decimal('purchase_price', 18, 4)->default(0.0000);
            $table->decimal('sales_price', 18, 4)->default(0.0000);
            $table->string('package_unit', 120)->nullable();
            $table->decimal('inner_qty', 18, 4)->default(0.0000);
            $table->decimal('length_cm', 18, 4)->default(0.0000);
            $table->decimal('width_cm', 18, 4)->default(0.0000);
            $table->decimal('height_cm', 18, 4)->default(0.0000);
            $table->decimal('volume_m3', 18, 6)->default(0.000000);
            $table->decimal('gross_weight', 18, 4)->default(0.0000);
            $table->decimal('net_weight', 18, 4)->default(0.0000);
            $table->decimal('inventory_qty', 18, 4)->default(0.0000);
            $table->decimal('box_count', 18, 4)->default(0.0000);
            $table->decimal('total_net_weight', 18, 4)->default(0.0000);
            $table->decimal('total_gross_weight', 18, 4)->default(0.0000);
            $table->decimal('total_volume_m3', 18, 6)->default(0.000000);
            $table->string('remark', 255)->nullable();
            $table->string('attr1', 255)->nullable();
            $table->string('attr2', 255)->nullable();
            $table->string('attr3', 255)->nullable();
            $table->string('attr4', 255)->nullable();
            $table->string('attr5', 255)->nullable();
            $table->string('attr6', 255)->nullable();
            $table->string('attr7', 255)->nullable();
            $table->string('attr8', 255)->nullable();
            $table->string('attr9', 255)->nullable();
            $table->string('attr10', 255)->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('sales_order_id', 'idx_sales_order_items_order');
            $table->index('product_id', 'idx_sales_order_items_product');
            $table->index('tenant_id', 'idx_sales_order_items_tenant');
        });
        if (!$schema->hasColumn(self::TABLE, 'gift_quantity')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->unsignedInteger('gift_quantity')->default(0)->comment('该商品总数量中不计价的赠品数量');
            });
        }
    }
}
