<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户可授权的页面及操作权限。 */
final class PermissionsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'permissions';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户可授权的页面及操作权限');

            $table->bigIncrements('id');
            $table->string('module', 80);
            $table->string('action_code', 120);
            $table->string('action_name', 120);
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->string('http_method', 16)->nullable();
            $table->string('route_path', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index('menu_id', 'idx_permissions_menu');
            $table->index('module', 'idx_permissions_module');
            $table->unique('action_code', 'uk_permissions_action_code');
        });
    }
}
