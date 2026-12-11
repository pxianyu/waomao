<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 销售订单沟通及跟进记录。 */
final class SalesOrderFollowLogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_order_follow_logs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('销售订单沟通及跟进记录');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('sales_order_id');
            $table->dateTime('follow_at');
            $table->string('follow_method', 80)->default('系统记录');
            $table->text('content');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('follow_at', 'idx_sales_order_follow_logs_follow_at');
            $table->index('sales_order_id', 'idx_sales_order_follow_logs_order');
            $table->index('tenant_id', 'idx_sales_order_follow_logs_tenant');
        });
    }
}
