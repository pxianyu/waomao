<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 渠道、经销商和商品的订货提成规则。 */
final class DealerCommissionRulesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_commission_rules';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('渠道、经销商和商品的订货提成规则');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('recipient_type', 12);
            $table->unsignedBigInteger('recipient_id');
            $table->unsignedBigInteger('customer_id')->default(0);
            $table->unsignedBigInteger('product_id')->default(0);
            $table->string('calculation', 24);
            $table->decimal('value', 18, 4);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');

            $table->index(['tenant_id', 'recipient_type', 'recipient_id', 'customer_id', 'product_id'], 'idx_dealer_commission_scope');
        });
    }
}
