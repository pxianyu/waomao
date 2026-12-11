<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 库存出库单及业务来源。 */
final class InventoryOutOrdersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'inventory_out_orders';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('库存出库单及业务来源');

            $table->bigIncrements('id');
            $table->string('out_no', 60);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->date('out_date');
            $table->string('status', 40)->default('CREATED');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->text('remark')->nullable();
            $table->string('customer_name', 255)->nullable();
            $table->string('attr1', 255)->nullable();
            $table->string('attr2', 255)->nullable();
            $table->string('attr3', 255)->nullable();
            $table->string('attr4', 255)->nullable();
            $table->string('attr5', 255)->nullable();
            $table->string('attr6', 255)->nullable();
            $table->string('attr7', 255)->nullable();
            $table->string('attr8', 255)->nullable();
            $table->string('attr9', 255)->nullable();
            $table->string('attr10', 255)->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index(['source_type', 'source_id'], 'idx_inventory_out_orders_source');
            $table->index('tenant_id', 'idx_inventory_out_orders_tenant');
            $table->unique('out_no', 'uk_inventory_out_orders_no');
        });
    }
}
