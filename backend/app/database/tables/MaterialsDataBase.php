<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户可复用的图片与文件索引。 */
final class MaterialsDataBase
{
    /** 素材索引表名。 */
    public const string TABLE = 'materials';

    /** 安装文件索引，实际内容保存在私有存储目录。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->comment('商户素材库');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('name', 255);
            $table->string('extension', 12);
            $table->string('mime', 100);
            $table->string('storage_key', 40)->unique();
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'id']);
        });
        if (!$schema->hasColumn(self::TABLE, 'group_id')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->unsignedBigInteger('group_id')->default(0)->comment('素材分组，0 为未分组');
                $table->index(['tenant_id', 'group_id', 'id']);
            });
        }
    }
}
