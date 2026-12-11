<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户字典类型定义。 */
final class DictTypesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dict_types';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户字典类型定义');

            $table->bigIncrements('id');
            $table->string('dict_code', 80);
            $table->string('dict_name', 120);
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_dict_types_tenant');
            $table->unique(['tenant_id', 'dict_code'], 'uk_dict_types_tenant_code');
        });
    }
}
