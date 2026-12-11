<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店员工及职责授权。 */
final class SalesStoreUsersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_store_users';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店员工及职责授权');

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');

            $table->primary(['tenant_id', 'store_id', 'user_id']);
            $table->index(['tenant_id', 'user_id', 'store_id'], 'sales_store_users_tenant_id_user_id_store_id_index');
        });
    }
}
