<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店提成结算批次。 */
final class DealerStoreCommissionSettlementsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_store_commission_settlements';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店提成结算批次');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->char('period_month', 7);
            $table->decimal('amount', 18, 4);
            $table->string('reference', 120);
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');

            $table->unique(['tenant_id', 'store_id', 'accounting_store_id', 'period_month'], 'uq_dealer_store_commission_month');
        });
    }
}
