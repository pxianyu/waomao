<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 平台管理操作审计。 */
final class WaimaoPlatformOperationLogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_operation_logs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('平台管理操作审计');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('admin_id')->default(0);
            $table->unsignedBigInteger('tenant_id')->default(0);
            $table->string('action', 100);
            $table->string('target_type', 80)->default('');
            $table->unsignedBigInteger('target_id')->default(0);
            $table->text('payload')->nullable();
            $table->string('ip', 64)->default('');
            $table->string('user_agent', 500)->default('');
            $table->dateTime('created_at')->nullable();

            $table->index(['tenant_id', 'created_at'], 'idx_waimao_platform_logs_tenant');
        });
    }
}
