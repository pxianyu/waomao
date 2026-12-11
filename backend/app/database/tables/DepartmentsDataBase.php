<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户组织部门及上下级关系。 */
final class DepartmentsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'departments';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户组织部门及上下级关系');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->string('name', 100);
            $table->string('code', 50)->nullable();
            $table->unsignedBigInteger('leader_user_id')->nullable();
            $table->integer('sort')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->json('ext')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('parent_id', 'idx_departments_parent');
            $table->index('tenant_id', 'idx_departments_tenant');
            $table->unique('code', 'uk_departments_code');
        });
    }
}
