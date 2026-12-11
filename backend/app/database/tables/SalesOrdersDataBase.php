<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 销售单、经销商订货单及订单历史快照。 */
final class SalesOrdersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_orders';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('销售单、经销商订货单及订单历史快照');

            $table->bigIncrements('id');
            $table->string('sales_no', 60);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quotation_id')->nullable();
            $table->date('order_date');
            $table->date('delivery_date')->nullable();
            $table->string('currency_code', 20);
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->string('sales_status_code', 80)->default('DRAFT');
            $table->string('shipping_status', 40)->default('NOT_SHIPPED');
            $table->string('receipt_status', 40)->default('UNRECEIVED');
            $table->string('payment_status', 40)->default('UNPAID');
            $table->decimal('total_amount', 18, 4)->default(0.0000);
            $table->decimal('final_amount', 18, 4)->default(0.0000);
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->string('procurement_status_override', 20)->nullable();
            $table->string('trade_term_code', 80)->nullable();
            $table->string('receipt_method_code', 80)->nullable();
            $table->string('loading_port_code', 80)->nullable();
            $table->string('destination_port_code', 80)->nullable();
            $table->string('transport_method_code', 80)->nullable();
            $table->decimal('discount_amount', 18, 4)->default(0.0000);
            $table->decimal('other_fee_amount', 18, 4)->default(0.0000);
            $table->text('maitou')->nullable();
            $table->string('folder_path', 500)->nullable();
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
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->decimal('tax_rebate_amount', 18, 4)->default(0.0000);
            $table->unsignedBigInteger('dealer_store_id')->nullable();
            $table->json('dealer_order_snapshot')->nullable();
            $table->char('dealer_request_key', 64)->nullable();

            $table->index(['tenant_id', 'customer_id', 'dealer_store_id'], 'idx_dealer_order_account');
            $table->index('customer_id', 'idx_sales_orders_customer');
            $table->index('sales_status_code', 'idx_sales_orders_status');
            $table->index('tenant_id', 'idx_sales_orders_tenant');
            $table->unique('sales_no', 'uk_sales_orders_no');
            $table->unique(['tenant_id', 'dealer_request_key'], 'uq_dealer_request');
        });
    }
}
