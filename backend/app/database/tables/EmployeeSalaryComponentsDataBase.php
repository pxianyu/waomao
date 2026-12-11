<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工底薪之外的固定薪资项目。 */
final class EmployeeSalaryComponentsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'employee_salary_components';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工底薪之外的固定薪资项目');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('component_name', 120);
            $table->enum('component_type', ['EARNING', 'DEDUCTION']);
            $table->decimal('amount', 18, 4)->default(0.0000);
            $table->tinyInteger('is_manual')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->integer('sort')->default(0);
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index('status', 'idx_employee_salary_components_status');
            $table->index('user_id', 'idx_employee_salary_components_user');
        });
    }
}
