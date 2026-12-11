<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 平台及商户 PC 动态路由菜单定义。 */
final class VueMenusDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'vue_menus';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('平台及商户 PC 动态路由菜单定义');

            $table->unsignedBigInteger('id');
            $table->unsignedBigInteger('parent_id');
            $table->string('application', 16);
            $table->string('name', 100);
            $table->string('path', 180);
            $table->string('component', 180);
            $table->string('title', 80);
            $table->string('icon', 100)->default('');
            $table->string('permission', 120)->default('');
            $table->json('required_actions')->nullable();

            $table->primary('id');
            $table->index(['application', 'id'], 'vue_menus_application_id_index');
        });
    }
}
