<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户仓库基础资料。 */
final class WarehousesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'warehouses';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户仓库基础资料');

            $table->bigIncrements('id');
            $table->string('warehouse_no', 60);
            $table->string('name', 180);
            $table->string('address', 255)->nullable();
            $table->unsignedBigInteger('manager_user_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('zip_code', 60)->nullable();
            $table->string('remark', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_warehouses_tenant');
            $table->unique(['tenant_id', 'warehouse_no'], 'uk_warehouses_tenant_no');
        });
    }
}
