<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 销售订单收入、成本与利润快照。 */
final class OrderProfitSnapshotsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'order_profit_snapshots';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('销售订单收入、成本与利润快照');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('sales_order_id');
            $table->string('currency_code', 20);
            $table->decimal('sales_amount', 18, 4)->default(0.0000);
            $table->decimal('purchase_amount', 18, 4)->default(0.0000);
            $table->decimal('logistics_amount', 18, 4)->default(0.0000);
            $table->decimal('other_cost_amount', 18, 4)->default(0.0000);
            $table->decimal('gross_profit', 18, 4)->default(0.0000);
            $table->decimal('gross_profit_rate', 10, 4)->default(0.0000);
            $table->dateTime('snapshot_at');
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_order_profit_snapshots_tenant');
            $table->unique(['sales_order_id', 'snapshot_at'], 'uk_order_profit_sales_snapshot');
        });
    }
}
