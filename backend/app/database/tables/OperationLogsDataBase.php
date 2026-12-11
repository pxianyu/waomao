<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户操作审计。 */
final class OperationLogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'operation_logs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户操作审计');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('username', 80)->nullable();
            $table->string('module', 80);
            $table->string('action_code', 120);
            $table->string('target_type', 80)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('request_ip', 64)->nullable();
            $table->longText('request_payload')->nullable();
            $table->longText('response_payload')->nullable();
            $table->enum('result', ['SUCCESS', 'FAIL'])->default('SUCCESS');
            $table->string('error_message', 1000)->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index(['module', 'action_code'], 'idx_operation_logs_module_action');
            $table->index(['target_type', 'target_id'], 'idx_operation_logs_target');
            $table->index('user_id', 'idx_operation_logs_user');
        });
    }
}
