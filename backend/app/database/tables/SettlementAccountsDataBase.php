<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户业务收付款结算账号。 */
final class SettlementAccountsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'settlement_accounts';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户业务收付款结算账号');

            $table->bigIncrements('id');
            $table->string('account_no', 80);
            $table->string('account_name', 180);
            $table->string('bank_name', 180)->nullable();
            $table->string('currency_code', 20)->nullable()->default('CNY');
            $table->string('account_type', 40)->nullable()->default('BANK');
            $table->tinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->json('ext')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_settlement_accounts_tenant');
            $table->unique('account_no', 'uk_settlement_accounts_no');
        });
    }
}
