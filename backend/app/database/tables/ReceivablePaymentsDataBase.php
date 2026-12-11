<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 应收账款收款流水。 */
final class ReceivablePaymentsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'receivable_payments';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('应收账款收款流水');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('receivable_id');
            $table->unsignedBigInteger('settlement_account_id')->nullable();
            $table->string('receipt_type_code', 80)->nullable();
            $table->decimal('amount', 18, 4);
            $table->date('payment_date');
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->string('remark', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->string('voucher_image', 255)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('payment_date', 'idx_receivable_payments_payment_date');
            $table->index('receivable_id', 'idx_receivable_payments_receivable');
            $table->index('tenant_id', 'idx_receivable_payments_tenant');
        });
    }
}
