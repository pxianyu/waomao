<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 保存已签发的订货商务单据。 */
final class DealerTradeDocumentsDataBase
{
    /** 形式发票、商业发票和装箱单共用的表。 */
    public const string TABLE = 'dealer_trade_documents';

    /** 同一订单及发货批次各只能签发一份同类型单据。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->comment('订货商务单据签发快照');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->comment('商户租户');
            $table->unsignedBigInteger('order_id')->comment('来源订货单');
            $table->unsignedBigInteger('shipment_id')->default(0)->comment('来源发货批次，形式发票为 0');
            $table->string('number', 32)->comment('单据编号');
            $table->string('type', 3)->comment('PI 形式发票、INV 商业发票、PL 装箱单');
            $table->string('order_no', 64)->comment('订单编号快照');
            $table->string('customer', 255)->comment('客户名称快照');
            $table->string('currency', 3)->comment('单据币种');
            $table->unsignedBigInteger('created_by')->comment('签发人');
            $table->dateTime('created_at')->comment('制单时间');
            $table->json('snapshot')->comment('签发时固定的货品及商务信息');
            $table->unique(['tenant_id', 'order_id', 'shipment_id', 'type'], 'uq_dealer_trade_document_source');
            $table->unique(['tenant_id', 'number'], 'uq_dealer_trade_document_number');
        });
    }
}
