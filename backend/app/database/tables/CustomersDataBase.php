<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商和其他往来客户档案。 */
final class CustomersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'customers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商和其他往来客户档案');

            $table->bigIncrements('id');
            $table->string('customer_no', 50);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('name_zh', 180);
            $table->string('name_en', 180)->nullable();
            $table->string('country_code', 32)->nullable();
            $table->string('source_code', 80)->nullable();
            $table->string('follow_status_code', 80)->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('mobile', 50)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('address', 255)->nullable();
            $table->tinyInteger('is_public_pool')->default(0);
            $table->dateTime('last_follow_at')->nullable();
            $table->dateTime('next_follow_at')->nullable();
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->string('contact_name', 120)->nullable();
            $table->string('whatsapp', 60)->nullable();
            $table->string('folder_path', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('dealer_price_level_id')->nullable();
            $table->string('dealer_status', 20)->default('NONE');
            $table->string('dealer_sales_region', 24)->default('');

            $table->index('dealer_price_level_id', 'idx_customers_dealer_price_level');
            $table->index('follow_status_code', 'idx_customers_follow_status');
            $table->index('last_follow_at', 'idx_customers_last_follow_at');
            $table->index('owner_user_id', 'idx_customers_owner');
            $table->index('is_public_pool', 'idx_customers_public_pool');
            $table->index('tenant_id', 'idx_customers_tenant');
            $table->unique('customer_no', 'uk_customers_customer_no');
        });
    }
}
