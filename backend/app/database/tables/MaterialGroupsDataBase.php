<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户共享素材的分组。 */
final class MaterialGroupsDataBase
{
    /** 分组表名。 */
    public const string TABLE = 'material_groups';

    /** 安装素材分组表，同一商户的分组名称唯一。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->comment('商户素材分组');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->string('name', 80)->comment('分组名称');
            $table->unique(['tenant_id', 'name']);
        });
    }
}
