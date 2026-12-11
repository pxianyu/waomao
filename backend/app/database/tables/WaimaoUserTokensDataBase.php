<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户员工访问和刷新会话令牌。 */
final class WaimaoUserTokensDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_user_tokens';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户员工访问和刷新会话令牌');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('merchant_id')->default(0);
            $table->unsignedBigInteger('tenant_id')->default(0);
            $table->string('token_type', 40)->default('merchant_user');
            $table->unsignedBigInteger('platform_admin_id')->default(0);
            $table->string('access_token_hash', 64);
            $table->string('refresh_token_hash', 64);
            $table->dateTime('access_expires_at');
            $table->dateTime('refresh_expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->string('login_ip', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index('access_expires_at', 'idx_waimao_user_tokens_access_expire');
            $table->index('refresh_expires_at', 'idx_waimao_user_tokens_refresh_expire');
            $table->index('revoked_at', 'idx_waimao_user_tokens_revoked');
            $table->index('tenant_id', 'idx_waimao_user_tokens_tenant');
            $table->index('user_id', 'idx_waimao_user_tokens_user');
            $table->unique('access_token_hash', 'uk_waimao_user_tokens_access');
            $table->unique('refresh_token_hash', 'uk_waimao_user_tokens_refresh');
        });
    }
}
