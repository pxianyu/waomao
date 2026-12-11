<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户角色授予的页面及操作权限。 */
final class RolePermissionsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'role_permissions';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户角色授予的页面及操作权限');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('permission_id', 'idx_role_permissions_permission');
            $table->index('tenant_id', 'idx_role_permissions_tenant');
            $table->unique(['role_id', 'permission_id'], 'uk_role_permissions_role_perm');
        });
    }
}
