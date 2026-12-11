<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工工作任务、分派及完成状态。 */
final class WorkTasksDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'work_tasks';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工工作任务、分派及完成状态');

            $table->bigIncrements('id');
            $table->string('title', 180);
            $table->text('content')->nullable();
            $table->unsignedBigInteger('assign_user_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->enum('status', ['TODO', 'DOING', 'DONE', 'CLOSED'])->default('TODO');
            $table->tinyInteger('priority')->default(2);
            $table->dateTime('due_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('assign_user_id', 'idx_work_tasks_assign_user');
            $table->index('status', 'idx_work_tasks_status');
            $table->index('tenant_id', 'idx_work_tasks_tenant');
        });
    }
}
