<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 盘点商品及盘盈盘亏明细。 */
final class InventoryAuditItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'inventory_audit_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('盘点商品及盘盈盘亏明细');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('inventory_audit_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('system_qty', 18, 4)->default(0.0000);
            $table->decimal('actual_qty', 18, 4)->default(0.0000);
            $table->decimal('diff_qty', 18, 4)->default(0.0000);
            $table->dateTime('created_at')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('inventory_audit_id', 'idx_inventory_audit_items_audit');
            $table->index('product_id', 'idx_inventory_audit_items_product');
            $table->index('tenant_id', 'idx_inventory_audit_items_tenant');
        });
    }
}
