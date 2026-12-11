<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户员工账号及个人信息。 */
final class UsersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'users';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户员工账号及个人信息');

            $table->bigIncrements('id');
            $table->string('username', 80);
            $table->string('password', 255);
            $table->string('nickname', 120)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->tinyInteger('is_super')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->dateTime('last_login_at')->nullable();
            $table->string('last_login_ip', 64)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->json('ext')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('department_id', 'idx_users_department');
            $table->index('tenant_id', 'idx_users_tenant');
            $table->unique('username', 'uk_users_username');
        });
    }
}
