<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 采购订单沟通及跟进记录。 */
final class PurchaseOrderFollowLogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'purchase_order_follow_logs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->comment('采购订单沟通及跟进记录');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->dateTime('follow_at');
            $table->text('content');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('follow_at', 'idx_purchase_order_follow_logs_follow_at');
            $table->index('purchase_order_id', 'idx_purchase_order_follow_logs_purchase_order_id');
            $table->index('tenant_id', 'idx_purchase_order_follow_logs_tenant');
        });
    }
}
