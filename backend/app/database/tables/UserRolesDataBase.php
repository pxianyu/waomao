<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户员工角色分配。 */
final class UserRolesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'user_roles';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户员工角色分配');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('role_id', 'idx_user_roles_role');
            $table->index('tenant_id', 'idx_user_roles_tenant');
            $table->unique(['user_id', 'role_id'], 'uk_user_roles_user_role');
        });
    }
}
