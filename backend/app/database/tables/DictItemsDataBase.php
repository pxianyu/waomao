<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户字典选项及排序。 */
final class DictItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dict_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户字典选项及排序');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('dict_type_id');
            $table->string('item_label', 120);
            $table->string('item_value', 120);
            $table->string('item_color', 30)->nullable();
            $table->integer('sort')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->json('ext')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('dict_type_id', 'idx_dict_items_dict_type');
            $table->index('tenant_id', 'idx_dict_items_tenant');
            $table->unique(['dict_type_id', 'item_value'], 'uk_dict_items_type_value');
        });
    }
}
