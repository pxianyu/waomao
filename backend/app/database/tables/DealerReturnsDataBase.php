<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商退货和补发申请。 */
final class DealerReturnsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_returns';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商退货和补发申请');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shipment_id');
            $table->unsignedBigInteger('dealer_user_id');
            $table->unsignedBigInteger('accounting_store_id');
            $table->string('request_id', 80);
            $table->string('reason', 500);
            $table->string('status', 20);
            $table->json('items');
            $table->json('history');
            $table->decimal('amount', 18, 4)->default(0.0000);
            $table->decimal('refund_amount', 18, 4)->default(0.0000);
            $table->timestamp('received_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->mediumText('attachment')->nullable();
            $table->string('kind', 16)->default('RETURN');
            $table->unsignedBigInteger('billing_shipment_id')->nullable();
            $table->unsignedBigInteger('exchange_order_id')->nullable()->comment('当前换出订货单编号');

            $table->index(['tenant_id', 'shipment_id', 'status'], 'idx_dealer_return_shipment');
            $table->unique(['tenant_id', 'order_id', 'request_id'], 'uq_dealer_return_request');
        });
        if (!$schema->hasColumn(self::TABLE, 'exchange_order_id')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->unsignedBigInteger('exchange_order_id')->nullable()->comment('当前换出订货单编号');
            });
        }
    }
}
