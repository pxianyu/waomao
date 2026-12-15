<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 客户拜访和跟进记录。 */
final class CustomerFollowLogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'customer_follow_logs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('客户拜访和跟进记录');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_id');
            $table->string('follow_method_code', 80)->nullable();
            $table->text('content');
            $table->json('care_plan')->nullable();
            $table->dateTime('remind_at')->nullable();
            $table->dateTime('follow_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('customer_id', 'idx_customer_follow_logs_customer');
            $table->index('follow_at', 'idx_customer_follow_logs_follow_at');
            $table->index('tenant_id', 'idx_customer_follow_logs_tenant');
        });
        if (!$schema->hasColumn(self::TABLE, 'care_plan')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->json('care_plan')->nullable();
            });
        }
    }
}
