<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 平台代管商户的审计会话。 */
final class WaimaoImpersonationTokensDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_impersonation_tokens';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('平台代管商户的审计会话');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('platform_admin_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('merchant_user_id')->default(0);
            $table->string('access_token_hash', 64);
            $table->string('refresh_token_hash', 64)->nullable();
            $table->dateTime('access_expires_at');
            $table->dateTime('refresh_expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->string('reason', 500)->default('');
            $table->string('login_ip', 64)->default('');
            $table->string('user_agent', 500)->default('');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index(['tenant_id', 'platform_admin_id'], 'idx_waimao_impersonation_tenant');
            $table->unique('access_token_hash', 'waimao_impersonation_tokens_access_token_hash_unique');
        });
    }
}
