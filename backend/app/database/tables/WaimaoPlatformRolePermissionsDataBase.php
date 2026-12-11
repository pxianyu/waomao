<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 平台角色授予的操作权限。 */
final class WaimaoPlatformRolePermissionsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_role_permissions';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('平台角色授予的操作权限');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('role_id');
            $table->string('permission_key', 160);
            $table->dateTime('created_at')->nullable();

            $table->index('permission_key', 'idx_waimao_platform_permission_key');
            $table->unique(['role_id', 'permission_key'], 'uk_waimao_platform_role_permission');
        });
    }
}
