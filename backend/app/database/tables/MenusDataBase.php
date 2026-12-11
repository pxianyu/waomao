<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户角色授权的功能菜单节点。 */
final class MenusDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'menus';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户角色授权的功能菜单节点');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->string('name', 120);
            $table->string('menu_key', 120);
            $table->string('path', 255)->nullable();
            $table->string('component', 255)->nullable();
            $table->string('icon', 100)->nullable();
            $table->enum('type', ['DIR', 'MENU', 'BUTTON'])->default('MENU');
            $table->tinyInteger('visible')->default(1);
            $table->integer('sort')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index('parent_id', 'idx_menus_parent');
            $table->unique('menu_key', 'uk_menus_menu_key');
        });
    }
}
