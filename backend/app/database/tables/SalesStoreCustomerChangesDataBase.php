<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店经销商关系变更审计。 */
final class SalesStoreCustomerChangesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_store_customer_changes';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店经销商关系变更审计');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('user_id');
            $table->json('before');
            $table->json('after');
            $table->string('reason', 255);
            $table->dateTime('created_at');

            $table->index(['tenant_id', 'store_id', 'customer_id'], 'idx_store_customer_changes');
        });
    }
}
