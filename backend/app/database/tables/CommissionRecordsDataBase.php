<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 销售提成记录。 */
final class CommissionRecordsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'commission_records';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('销售提成记录');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('sales_order_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('commission_rate', 10, 4)->default(0.0000);
            $table->decimal('commission_amount', 18, 4)->default(0.0000);
            $table->string('status', 40)->default('PENDING');
            $table->dateTime('settled_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('other_name', 120)->nullable();
            $table->string('remark', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('sales_order_id', 'idx_commission_records_sales');
            $table->index('status', 'idx_commission_records_status');
            $table->index('tenant_id', 'idx_commission_records_tenant');
            $table->index('user_id', 'idx_commission_records_user');
        });
    }
}
