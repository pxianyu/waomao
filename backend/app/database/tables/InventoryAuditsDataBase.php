<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 仓库库存盘点单。 */
final class InventoryAuditsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'inventory_audits';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('仓库库存盘点单');

            $table->bigIncrements('id');
            $table->string('audit_no', 60);
            $table->unsignedBigInteger('warehouse_id');
            $table->date('audit_date');
            $table->string('status', 40)->default('CREATED');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_inventory_audits_tenant');
            $table->index('warehouse_id', 'idx_inventory_audits_warehouse');
            $table->unique('audit_no', 'uk_inventory_audits_no');
        });
    }
}
