<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店所属经销商及定价关联。 */
final class SalesStoreCustomersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_store_customers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店所属经销商及定价关联');

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('level_id')->nullable();
            $table->boolean('commission_enabled');

            $table->primary(['tenant_id', 'store_id', 'customer_id']);
            $table->index(['tenant_id', 'customer_id', 'store_id'], 'sales_store_customers_tenant_id_customer_id_store_id_index');
        });
    }
}
