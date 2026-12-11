<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 超管平台角色定义。 */
final class WaimaoPlatformRolesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_roles';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('超管平台角色定义');

            $table->bigIncrements('id');
            $table->string('code', 80);
            $table->string('name', 100);
            $table->tinyInteger('status')->default(1);
            $table->tinyInteger('is_system')->default(0);
            $table->dateTime('deleted_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index('status', 'idx_waimao_platform_roles_status');
            $table->unique('code', 'waimao_platform_roles_code_unique');
        });
    }
}
