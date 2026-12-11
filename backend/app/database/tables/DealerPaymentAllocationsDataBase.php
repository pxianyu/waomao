<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 订货收款核销明细。 */
final class DealerPaymentAllocationsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_payment_allocations';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('订货收款核销明细');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('voucher_id');
            $table->unsignedBigInteger('receivable_id');
            $table->unsignedBigInteger('operator_id');
            $table->decimal('amount', 18, 4);
            $table->char('request_id', 64);
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->dateTime('created_at');

            $table->unique(['tenant_id', 'voucher_id', 'request_id'], 'uq_dealer_payment_req');
            $table->unique(['tenant_id', 'reverses_id'], 'uq_dealer_payment_reversal');
        });
    }
}
