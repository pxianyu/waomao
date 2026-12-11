<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 超管平台访问和刷新会话令牌。 */
final class WaimaoPlatformTokensDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_tokens';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('超管平台访问和刷新会话令牌');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('admin_id');
            $table->string('access_token_hash', 64);
            $table->string('refresh_token_hash', 64);
            $table->dateTime('access_expires_at');
            $table->dateTime('refresh_expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->string('login_ip', 64)->default('');
            $table->string('user_agent', 500)->default('');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique('access_token_hash', 'waimao_platform_tokens_access_token_hash_unique');
            $table->unique('refresh_token_hash', 'waimao_platform_tokens_refresh_token_hash_unique');
        });
    }
}
