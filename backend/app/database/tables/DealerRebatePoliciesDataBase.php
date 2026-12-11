<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商返利测算政策。 */
final class DealerRebatePoliciesDataBase
{
    /** 返利政策表。 */
    public const string TABLE = 'dealer_rebate_policies';

    /** 安装返利政策的期间、等级和金额规则。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商返利测算政策');
            $table->bigIncrements('id')->comment('政策编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->string('name', 120)->comment('政策名称');
            $table->unsignedBigInteger('level_id')->nullable()->comment('匹配的客户等级，空表示全部等级');
            $table->date('start_date')->comment('订单日期起始日');
            $table->date('end_date')->comment('订单日期结束日');
            $table->decimal('minimum_amount', 18, 4)->comment('同一经销商和账套的核销净额门槛');
            $table->decimal('rate', 7, 4)->comment('返利百分比');
            $table->unsignedBigInteger('updated_by')->comment('最近修改员工');
            $table->dateTime('updated_at')->comment('最近修改时间');
            $table->index(['tenant_id', 'id'], 'idx_dealer_rebate_policy_tenant');
        });
    }
}
