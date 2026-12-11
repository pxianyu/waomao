<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 报价单及经销商分享、接受状态。 */
final class QuotationsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'quotations';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('报价单及经销商分享、接受状态');

            $table->bigIncrements('id');
            $table->string('quotation_no', 60);
            $table->unsignedBigInteger('customer_id');
            $table->date('quote_date');
            $table->date('valid_until')->nullable();
            $table->string('currency_code', 20);
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->string('trade_term_code', 80)->nullable();
            $table->string('loading_port_code', 80)->nullable();
            $table->string('destination_port_code', 80)->nullable();
            $table->string('receipt_method_code', 80)->nullable();
            $table->decimal('total_amount', 18, 4)->default(0.0000);
            $table->decimal('discount_amount', 18, 4)->default(0.0000);
            $table->decimal('final_amount', 18, 4)->default(0.0000);
            $table->string('status', 40)->default('DRAFT');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->decimal('other_fee_amount', 18, 4)->default(0.0000);
            $table->string('folder_path', 500)->nullable();
            $table->string('shuxing1', 255)->nullable();
            $table->string('shuxing2', 255)->nullable();
            $table->string('shuxing3', 255)->nullable();
            $table->string('shuxing4', 255)->nullable();
            $table->string('shuxing5', 255)->nullable();
            $table->string('shuxing6', 255)->nullable();
            $table->string('shuxing7', 255)->nullable();
            $table->string('shuxing8', 255)->nullable();
            $table->string('shuxing9', 255)->nullable();
            $table->string('shuxing10', 255)->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->unsignedBigInteger('dealer_store_id')->nullable();
            $table->json('dealer_quote_snapshot')->nullable();
            $table->char('dealer_share_hash', 64)->nullable();

            $table->index(['tenant_id', 'customer_id', 'dealer_store_id'], 'idx_dealer_quote_account');
            $table->index('customer_id', 'idx_quotations_customer');
            $table->index('status', 'idx_quotations_status');
            $table->index('tenant_id', 'idx_quotations_tenant');
            $table->unique('quotation_no', 'uk_quotations_no');
            $table->unique('dealer_share_hash', 'uq_dealer_quote_share');
        });
    }
}
