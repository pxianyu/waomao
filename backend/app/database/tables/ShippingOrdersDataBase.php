<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户出运单和物流交付资料。 */
final class ShippingOrdersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'shipping_orders';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户出运单和物流交付资料');

            $table->bigIncrements('id');
            $table->string('shipping_no', 60);
            $table->unsignedBigInteger('sales_order_id');
            $table->unsignedBigInteger('service_provider_id')->nullable();
            $table->string('export_company', 180)->nullable();
            $table->string('consignee_company', 180)->nullable();
            $table->string('transport_mode_code', 80)->nullable();
            $table->string('loading_port_code', 80)->nullable();
            $table->string('destination_port_code', 80)->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->string('status', 40)->default('CREATED');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->date('order_date')->nullable();
            $table->string('export_company_contact', 120)->nullable();
            $table->string('export_company_phone', 60)->nullable();
            $table->string('export_company_email', 120)->nullable();
            $table->string('export_company_address', 255)->nullable();
            $table->string('consignee_contact', 120)->nullable();
            $table->string('consignee_phone', 60)->nullable();
            $table->string('consignee_email', 120)->nullable();
            $table->string('consignee_address', 255)->nullable();
            $table->string('ship_name', 120)->nullable();
            $table->string('voyage_no', 120)->nullable();
            $table->string('container_no', 120)->nullable();
            $table->string('seal_no', 120)->nullable();
            $table->string('customs_declaration_no', 120)->nullable();
            $table->string('bill_of_lading_no', 120)->nullable();
            $table->string('logistics_no', 120)->nullable();
            $table->string('remark', 255)->nullable();
            $table->date('inspection_date')->nullable();
            $table->date('consignment_date')->nullable();
            $table->date('container_loaded_at')->nullable();
            $table->date('actual_departure_date')->nullable();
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

            $table->index('sales_order_id', 'idx_shipping_orders_sales');
            $table->index('status', 'idx_shipping_orders_status');
            $table->index('tenant_id', 'idx_shipping_orders_tenant');
            $table->unique('shipping_no', 'uk_shipping_orders_no');
        });
    }
}
