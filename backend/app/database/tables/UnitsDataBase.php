<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商品计量单位。 */
final class UnitsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'units';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品计量单位');

            $table->bigIncrements('id');
            $table->string('unit_code', 60);
            $table->string('unit_name', 120);
            $table->integer('sort')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_units_tenant');
            $table->unique(['tenant_id', 'unit_code'], 'uk_units_tenant_code');
        });
    }
}
