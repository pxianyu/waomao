<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户采购单及履约状态。 */
final class PurchaseOrdersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'purchase_orders';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户采购单及履约状态');

            $table->bigIncrements('id');
            $table->string('purchase_no', 60);
            $table->unsignedBigInteger('sales_order_id')->nullable();
            $table->unsignedBigInteger('supplier_id');
            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            $table->string('purchase_status_code', 80)->default('PENDING');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->decimal('total_amount', 18, 4)->default(0.0000);
            $table->decimal('paid_amount', 18, 4)->default(0.0000);
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->decimal('other_fee_amount', 18, 4)->default(0.0000);
            $table->decimal('discount_amount', 18, 4)->default(0.0000);
            $table->string('folder_path', 255)->nullable();
            $table->string('shuxing1', 255)->nullable();
            $table->string('shuxing2', 255)->nullable();
            $table->string('shuxing3', 255)->nullable();
            $table->string('shuxing4', 255)->nullable();
            $table->string('shuxing5', 255)->nullable();
            $table->string('shuxing6', 255)->nullable();
            $table->string('shuxing7', 255)->nullable();
            $table->string('shuxing8', 255)->nullable();
            $table->string('shuxing9', 255)->nullable();
            $table->string('shuxing10', 255)->nullable();
            $table->unsignedBigInteger('accounting_store_id')->default(0);

            $table->index('sales_order_id', 'idx_purchase_orders_sales');
            $table->index('purchase_status_code', 'idx_purchase_orders_status');
            $table->index('supplier_id', 'idx_purchase_orders_supplier');
            $table->index('tenant_id', 'idx_purchase_orders_tenant');
            $table->unique('purchase_no', 'uk_purchase_orders_no');
        });
    }
}
