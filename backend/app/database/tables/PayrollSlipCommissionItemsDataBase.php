<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 薪资单已计入的提成明细。 */
final class PayrollSlipCommissionItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'payroll_slip_commission_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('薪资单已计入的提成明细');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('payroll_slip_id');
            $table->unsignedBigInteger('sales_order_id');
            $table->unsignedBigInteger('sales_order_item_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('commission_rule_id');
            $table->enum('rule_type', ['RATE', 'FIXED']);
            $table->decimal('rule_value', 18, 4)->default(0.0000);
            $table->string('source_currency_code', 20);
            $table->decimal('source_amount', 18, 4)->default(0.0000);
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->decimal('commission_cny', 18, 4)->default(0.0000);
            $table->dateTime('created_at')->nullable();

            $table->index('sales_order_id', 'idx_payroll_slip_commission_items_order');
            $table->index('product_id', 'idx_payroll_slip_commission_items_product');
            $table->index('payroll_slip_id', 'idx_payroll_slip_commission_items_slip');
        });
    }
}
