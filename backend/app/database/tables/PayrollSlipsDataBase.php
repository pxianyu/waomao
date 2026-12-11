<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工月度薪资结算单。 */
final class PayrollSlipsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'payroll_slips';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工月度薪资结算单');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->char('period_month', 7);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('settlement_date');
            $table->decimal('basic_salary', 18, 4)->default(0.0000);
            $table->decimal('commission_amount', 18, 4)->default(0.0000);
            $table->decimal('total_earning', 18, 4)->default(0.0000);
            $table->decimal('total_deduction', 18, 4)->default(0.0000);
            $table->decimal('net_salary', 18, 4)->default(0.0000);
            $table->enum('status', ['DRAFT', 'CONFIRMED'])->default('DRAFT');
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->json('dealer_payroll_snapshot')->nullable();
            $table->unsignedBigInteger('accounting_store_id')->default(0);

            $table->index('status', 'idx_payroll_slips_status');
            $table->index(['tenant_id', 'period_month'], 'idx_payroll_slips_tenant_month');
            $table->unique(['user_id', 'period_month'], 'uk_payroll_slips_user_month');
        });
    }
}
