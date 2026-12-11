<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 独立库存门店增减流水。 */
final class DealerStoreStockLedgersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_store_stock_ledgers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('独立库存门店增减流水');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('change_qty', 18, 4);
            $table->string('source_type', 24);
            $table->unsignedBigInteger('source_id');
            $table->dateTime('occurred_at');

            $table->unique(['tenant_id', 'store_id', 'product_id', 'source_type', 'source_id'], 'uq_dealer_stock_event');
        });
    }
}
