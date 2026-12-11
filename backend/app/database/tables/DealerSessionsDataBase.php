<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商登录会话及令牌摘要。 */
final class DealerSessionsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_sessions';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商登录会话及令牌摘要');

            $table->char('token_hash', 64);
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dealer_user_id');
            $table->dateTime('expires_at');

            $table->index(['tenant_id', 'dealer_user_id'], 'dealer_sessions_tenant_id_dealer_user_id_index');
            $table->primary('token_hash');
        });
    }
}
