<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户异步数据导出任务及文件元数据。 */
final class ReportExportTasksDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'report_export_tasks';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户异步数据导出任务及文件元数据');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('dataset', 40);
            $table->text('selected_ids')->nullable();
            $table->text('filter_params')->nullable();
            $table->string('status', 20)->default('PENDING');
            $table->string('file_name', 255)->nullable();
            $table->string('file_path', 512)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->string('error_message', 500)->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('dataset', 'idx_report_export_tasks_dataset');
            $table->index('status', 'idx_report_export_tasks_status');
            $table->index('tenant_id', 'idx_report_export_tasks_tenant');
            $table->index('user_id', 'idx_report_export_tasks_user');
        });
    }
}
