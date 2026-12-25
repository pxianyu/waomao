<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商付款凭证及审核结果。 */
final class DealerPaymentVouchersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_payment_vouchers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商付款凭证及审核结果');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->unsignedBigInteger('dealer_user_id');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->decimal('amount', 18, 4);
            $table->decimal('allocated', 18, 4)->default(0.0000);
            $table->date('payment_date');
            $table->string('reference', 120);
            $table->unsignedBigInteger('replaces_id')->default(0)->comment('更正前的凭证编号，首次登记为 0');
            $table->mediumText('attachment')->nullable();
            $table->string('status', 16);
            $table->string('reason', 500)->default('');
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('created_at');
            $table->json('receipt_account')->nullable();

            $table->unique(['tenant_id', 'customer_id', 'accounting_store_id', 'reference', 'replaces_id'], 'uq_dealer_voucher_revision');
        });
        $builder = $schema->schema();
        if (!$schema->hasColumn(self::TABLE, 'replaces_id')) {
            $builder->table(self::TABLE, static function (Blueprint $table): void {
                $table->unsignedBigInteger('replaces_id')->default(0)->comment('更正前的凭证编号，首次登记为 0');
            });
        }
        if (!$builder->hasIndex(self::TABLE, 'uq_dealer_voucher_revision')) {
            $builder->table(self::TABLE, static function (Blueprint $table): void {
                $table->unique(['tenant_id', 'customer_id', 'accounting_store_id', 'reference', 'replaces_id'], 'uq_dealer_voucher_revision');
            });
        }
        if ($builder->hasIndex(self::TABLE, 'uq_dealer_voucher_reference')) {
            $builder->table(self::TABLE, static function (Blueprint $table): void {
                $table->dropUnique('uq_dealer_voucher_reference');
            });
        }
    }
}
