<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商询价主单，保存渠道、状态及其关联报价和订单。 */
final class DealerRfqsDataBase
{
    /** 询价主表名称。 */
    public const string TABLE = 'dealer_rfqs';

    /** 安装询价主表及经销商幂等索引。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商询价主单，与正式报价和订货单分开管理');
            $table->bigIncrements('id')->comment('询价编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->unsignedBigInteger('customer_id')->comment('询价经销商');
            $table->unsignedBigInteger('store_id')->comment('接单渠道，0 表示厂家直营');
            $table->unsignedBigInteger('dealer_user_id')->comment('提交询价的经销商账号');
            $table->unsignedBigInteger('owner_user_id')->nullable()->comment('提交时冻结的客户负责人');
            $table->char('request_hash', 64)->comment('经销商提交幂等键');
            $table->string('status', 24)->default('PENDING')->comment('PENDING、QUOTED、NEGOTIATING、CONVERTED、CLOSED');
            $table->date('requested_date')->nullable()->comment('期望交货日期');
            $table->string('customer_po_no', 120)->nullable()->comment('客户采购单号');
            $table->string('delivery_location', 255)->nullable()->comment('交付地点');
            $table->text('requirement')->nullable()->comment('采购需求说明');
            $table->unsignedBigInteger('quote_id')->nullable()->comment('当前正式报价');
            $table->unsignedInteger('quote_version')->default(0)->comment('当前报价版本序号');
            $table->unsignedBigInteger('order_id')->nullable()->comment('由报价转换的正式订单');
            $table->unsignedBigInteger('closed_by')->nullable()->comment('关闭操作人');
            $table->dateTime('closed_at')->nullable()->comment('询价关闭时间');
            $table->dateTime('created_at')->comment('提交时间');
            $table->dateTime('updated_at')->comment('最近更新时间');
            $table->unique(['tenant_id', 'customer_id', 'store_id', 'dealer_user_id', 'request_hash'], 'uq_dealer_rfq_request');
            $table->index(['tenant_id', 'status', 'owner_user_id', 'id'], 'idx_dealer_rfq_owner_status');
            $table->index(['tenant_id', 'customer_id', 'store_id', 'id'], 'idx_dealer_rfq_customer_channel');
            $table->index(['tenant_id', 'quote_id'], 'idx_dealer_rfq_quote');
            $table->index(['tenant_id', 'order_id'], 'idx_dealer_rfq_order');
        });
    }
}
