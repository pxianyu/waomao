<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 业务单据派生的应收账款。 */
final class ReceivablesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'receivables';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('业务单据派生的应收账款');

            $table->bigIncrements('id');
            $table->string('receivable_no', 60);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('currency_code', 20);
            $table->decimal('total_amount', 18, 4);
            $table->decimal('received_amount', 18, 4)->default(0.0000);
            $table->string('status', 40)->default('UNRECEIVED');
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->unsignedBigInteger('accounting_store_id')->default(0);

            $table->index(['source_type', 'source_id'], 'idx_receivables_source');
            $table->index('status', 'idx_receivables_status');
            $table->index('tenant_id', 'idx_receivables_tenant');
            $table->unique('receivable_no', 'uk_receivables_no');
        });
    }
}
