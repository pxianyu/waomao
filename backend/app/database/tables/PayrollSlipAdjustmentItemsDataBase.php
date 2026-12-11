<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 薪资单已计入的调整项快照。 */
final class PayrollSlipAdjustmentItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'payroll_slip_adjustment_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('薪资单已计入的调整项快照');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('payroll_slip_id');
            $table->string('component_name', 120);
            $table->enum('component_type', ['EARNING', 'DEDUCTION']);
            $table->decimal('amount', 18, 4)->default(0.0000);
            $table->enum('source', ['PRESET', 'MANUAL'])->default('MANUAL');
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index('payroll_slip_id', 'idx_payroll_slip_adjustment_items_slip');
            $table->index('source', 'idx_payroll_slip_adjustment_items_source');
        });
    }
}
