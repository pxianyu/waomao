<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店向厂家申请补货及履约状态。 */
final class DealerStoreReplenishmentsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_store_replenishments';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店向厂家申请补货及履约状态');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('sales_order_id')->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->char('request_id', 36);
            $table->string('store_name', 120);
            $table->string('status', 20);
            $table->json('items');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique(['tenant_id', 'store_id', 'request_id'], 'uq_store_supply_request');
        });
    }
}
