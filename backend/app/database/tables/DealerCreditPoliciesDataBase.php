<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 按经销商和实际应收账套维护授信政策。 */
final class DealerCreditPoliciesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_credit_policies';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商按经营账套维护的授信额度和账期政策');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('accounting_store_id')->default(0);
            $table->boolean('enabled')->default(false);
            $table->decimal('credit_limit', 18, 4)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->boolean('block_overdue')->default(false);
            $table->unsignedBigInteger('updated_by');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['tenant_id', 'customer_id', 'accounting_store_id'], 'uq_dealer_credit_book');
            $table->index(['tenant_id', 'accounting_store_id', 'enabled'], 'idx_dealer_credit_enabled');
        });
    }
}
