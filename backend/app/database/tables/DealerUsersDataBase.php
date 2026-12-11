<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商主账号、员工子账号及授权。 */
final class DealerUsersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_users';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商主账号、员工子账号及授权');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('username', 64);
            $table->string('name', 80);
            $table->boolean('is_main');
            // 子账号不占用经销商主账号的唯一约束。
            $table->unsignedBigInteger('main_customer_id')->nullable()->virtualAs('IF(is_main = 1, customer_id, NULL)');
            $table->boolean('enabled')->default(1);
            $table->string('password_hash', 255)->nullable();
            $table->char('invitation_hash', 64)->nullable();
            $table->dateTime('invitation_expires_at')->nullable();
            $table->json('grants');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique('invitation_hash', 'dealer_users_invitation_hash_unique');
            $table->index(['tenant_id', 'customer_id'], 'dealer_users_tenant_id_customer_id_index');
            $table->unique('username', 'dealer_users_username_unique');
            $table->unique(['tenant_id', 'main_customer_id'], 'uq_dealer_main');
        });
    }
}
