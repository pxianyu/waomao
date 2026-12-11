<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店补货审批、收发和结算记录。 */
final class DealerStoreReplenishmentEventsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_store_replenishment_events';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店补货审批、收发和结算记录');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('replenishment_id');
            $table->unsignedBigInteger('operator_id');
            $table->char('request_id', 36);
            $table->string('action', 12);
            $table->unsignedBigInteger('shipment_id')->nullable();
            $table->json('items');
            $table->decimal('amount', 18, 4);
            $table->dateTime('created_at');
            $table->string('reason', 255)->default('');
            $table->json('refund')->nullable();

            $table->unique(['tenant_id', 'replenishment_id', 'request_id'], 'uq_store_supply_event');
        });
    }
}
