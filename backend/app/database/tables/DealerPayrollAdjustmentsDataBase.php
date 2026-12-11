<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工月度薪资人工调整。 */
final class DealerPayrollAdjustmentsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_payroll_adjustments';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工月度薪资人工调整');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->unsignedBigInteger('source_slip_id');
            $table->char('target_month', 7);
            $table->decimal('amount', 18, 4);
            $table->string('reason', 255);
            $table->char('request_id', 36);
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');

            $table->index(['tenant_id', 'user_id', 'target_month'], 'idx_dealer_salary_adjustments');
            $table->unique(['tenant_id', 'source_slip_id', 'request_id'], 'uq_dealer_salary_adjustment');
        });
    }
}
