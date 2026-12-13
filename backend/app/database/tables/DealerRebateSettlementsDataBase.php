<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商返利实际冲账与兑付结算记录。 */
final class DealerRebateSettlementsDataBase
{
    /** 返利结算记录表。 */
    public const string TABLE = 'dealer_rebate_settlements';

    /** 安装返利结算表及防重复兑付唯一约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商返利冲账与兑付结算记录');
            $table->bigIncrements('id')->comment('结算编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->unsignedBigInteger('policy_id')->comment('返利政策编号');
            $table->unsignedBigInteger('customer_id')->comment('经销商编号');
            $table->unsignedBigInteger('accounting_store_id')->default(0)->comment('结算账套，0 为厂家统一账套');
            $table->decimal('net_amount', 18, 4)->comment('结算时核销净额');
            $table->decimal('rebate_amount', 18, 4)->comment('应结返利金额');
            $table->decimal('settled_amount', 18, 4)->comment('实际结算金额');
            $table->decimal('allocated_amount', 18, 4)->default(0.0000)->comment('自动冲减未清应收金额');
            $table->string('mode', 24)->comment('结算方式：CREDIT_OFFSET 冲减应收 / CASH_PAYOUT 线下兑付');
            $table->unsignedBigInteger('voucher_id')->nullable()->comment('冲减应收生成的付款凭证编号');
            $table->string('payout_reference', 120)->default('')->comment('打款流水号或冲账单号');
            $table->string('remark', 500)->default('')->comment('结算说明');
            $table->unsignedBigInteger('settled_by')->comment('结算操作人');
            $table->dateTime('settled_at')->comment('结算时间');

            $table->unique(['tenant_id', 'policy_id', 'customer_id', 'accounting_store_id'], 'uq_dealer_rebate_settlement_unique');
            $table->index(['tenant_id', 'policy_id'], 'idx_dealer_rebate_settlement_policy');
            $table->index(['tenant_id', 'customer_id'], 'idx_dealer_rebate_settlement_customer');
        });
    }
}
