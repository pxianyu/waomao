<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户寄样订单。 */
final class SampleOrdersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sample_orders';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户寄样订单');

            $table->bigIncrements('id');
            $table->string('sample_no', 60);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quotation_id')->nullable();
            $table->string('logistics_company', 180)->nullable();
            $table->string('logistics_no', 120)->nullable();
            $table->string('receiver_name', 120)->nullable();
            $table->string('receiver_phone', 60)->nullable();
            $table->string('receiver_address', 255)->nullable();
            $table->decimal('shipping_fee', 18, 4)->nullable()->default(0.0000);
            $table->string('status', 40)->default('CREATED');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->date('sample_date')->nullable();
            $table->unsignedBigInteger('service_provider_id')->nullable();
            $table->string('receiver_country', 120)->nullable();
            $table->string('receiver_zip_code', 80)->nullable();
            $table->decimal('customer_fee', 18, 4)->default(0.0000);
            $table->decimal('exchange_rate', 18, 4)->default(0.0000);
            $table->decimal('rmb_amount', 18, 4)->default(0.0000);
            $table->decimal('sample_fee_amount', 18, 4)->default(0.0000);
            $table->decimal('self_shipping_fee', 18, 4)->default(0.0000);
            $table->text('remark')->nullable();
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

            $table->index('customer_id', 'idx_sample_orders_customer');
            $table->index('tenant_id', 'idx_sample_orders_tenant');
            $table->unique('sample_no', 'uk_sample_orders_no');
        });
    }
}
