<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 厂家门店、库存和结算归属配置。 */
final class SalesStoresDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_stores';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('厂家门店、库存和结算归属配置');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('name', 120);
            $table->string('mode', 16);
            $table->boolean('enabled');
            $table->string('address', 255);
            $table->string('contact', 120);
            $table->unsignedBigInteger('manager_id');
            $table->boolean('commission_enabled');
            $table->boolean('customer_pricing_enabled');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->json('receipt_account')->nullable();

            $table->index('tenant_id', 'idx_sales_stores_tenant');
            $table->unique(['tenant_id', 'name'], 'sales_stores_tenant_id_name_unique');
        });
    }
}
