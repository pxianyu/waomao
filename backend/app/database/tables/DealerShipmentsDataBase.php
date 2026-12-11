<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 订货发货批次、物流及签收快照。 */
final class DealerShipmentsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_shipments';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('订货发货批次、物流及签收快照');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('operator_id');
            $table->string('request_id', 80);
            $table->string('carrier', 100);
            $table->string('tracking_no', 100);
            $table->decimal('amount', 18, 4);
            $table->json('items');
            $table->dateTime('created_at');
            $table->unsignedBigInteger('received_by')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->unsignedBigInteger('replacement_return_id')->nullable();

            $table->unique(['tenant_id', 'order_id', 'request_id'], 'uq_dealer_shipment_request');
        });
    }
}
