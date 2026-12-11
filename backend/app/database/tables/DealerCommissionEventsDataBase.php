<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 订货提成计提、冲回及结算流水。 */
final class DealerCommissionEventsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_commission_events';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('订货提成计提、冲回及结算流水');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shipment_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->string('recipient_type', 12);
            $table->unsignedBigInteger('recipient_id');
            $table->unsignedBigInteger('rule_id');
            $table->string('calculation', 24);
            $table->decimal('rule_value', 18, 4);
            $table->decimal('calculation_base', 18, 4)->nullable()->comment('按比例为发货金额，按件为数量，按单为单数，冲减为负数');
            $table->decimal('amount', 18, 4);
            $table->char('event_key', 64);
            $table->dateTime('created_at');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->unsignedBigInteger('store_settlement_id')->nullable();

            $table->index(['tenant_id', 'recipient_type', 'recipient_id', 'created_at'], 'idx_dealer_commission_payroll');
            $table->unique(['tenant_id', 'event_key'], 'uq_dealer_commission_event');
        });
        if (!$schema->hasColumn(self::TABLE, 'calculation_base')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->decimal('calculation_base', 18, 4)->nullable()->comment('按比例为发货金额，按件为数量，按单为单数，冲减为负数');
            });
        }
    }
}
