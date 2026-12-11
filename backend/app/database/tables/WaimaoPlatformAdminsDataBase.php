<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 超管平台管理员账号。 */
final class WaimaoPlatformAdminsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_admins';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('超管平台管理员账号');

            $table->bigIncrements('id');
            $table->string('username', 64);
            $table->string('password', 255);
            $table->string('nickname', 64)->default('');
            $table->string('email', 128)->default('');
            $table->string('mobile', 32)->default('');
            $table->string('avatar', 500)->default('');
            $table->tinyInteger('status')->default(1);
            $table->tinyInteger('is_super')->default(0);
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index('status', 'idx_waimao_platform_admins_status');
            $table->unique('username', 'waimao_platform_admins_username_unique');
        });
    }
}
