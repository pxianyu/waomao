<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户角色及数据可见范围。 */
final class RolesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'roles';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户角色及数据可见范围');

            $table->bigIncrements('id');
            $table->string('name', 100);
            $table->string('code', 80);
            $table->enum('data_scope', ['SELF', 'DEPT', 'DEPT_AND_CHILD', 'ALL'])->default('SELF');
            $table->integer('sort')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->json('ext')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_roles_tenant');
            $table->unique('code', 'uk_roles_code');
        });
    }
}
