<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工底薪、薪资配置和生效时间。 */
final class EmployeeSalaryProfilesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'employee_salary_profiles';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工底薪、薪资配置和生效时间');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('basic_salary', 18, 4)->default(0.0000);
            $table->unsignedTinyInteger('payroll_day')->default(25);
            $table->tinyInteger('status')->default(1);
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->boolean('dealer_commission_enabled')->default(0);
            $table->unsignedBigInteger('accounting_store_id')->default(0);

            $table->index('status', 'idx_employee_salary_profiles_status');
            $table->index(['tenant_id', 'accounting_store_id'], 'idx_salary_profiles_tenant_store');
            $table->unique('user_id', 'uk_employee_salary_profiles_user');
        });
    }
}
