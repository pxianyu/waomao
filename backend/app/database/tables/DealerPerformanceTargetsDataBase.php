<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工及渠道的月度经营目标。 */
final class DealerPerformanceTargetsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_performance_targets';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工及渠道的月度经营目标');

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->char('period_month', 7);
            $table->decimal('sales_target', 18, 4)->nullable();
            $table->decimal('collection_target', 18, 4)->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->dateTime('updated_at');

            $table->primary(['tenant_id', 'user_id', 'accounting_store_id', 'period_month']);
        });
    }
}
