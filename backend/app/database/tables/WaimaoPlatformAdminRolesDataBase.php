<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 超管管理员角色分配。 */
final class WaimaoPlatformAdminRolesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_admin_roles';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('超管管理员角色分配');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('role_id');
            $table->dateTime('created_at')->nullable();

            $table->unique(['admin_id', 'role_id'], 'uk_waimao_platform_admin_role');
        });
    }
}
