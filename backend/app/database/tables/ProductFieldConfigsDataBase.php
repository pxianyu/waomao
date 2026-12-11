<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商品列表、搜索和表单字段配置。 */
final class ProductFieldConfigsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'product_field_configs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品列表、搜索和表单字段配置');

            $table->bigIncrements('id');
            $table->string('field_key', 60);
            $table->string('field_type', 40)->default('BASE');
            $table->string('field_label_zh', 120);
            $table->string('field_label_en', 120)->nullable();
            $table->unsignedInteger('width')->default(120);
            $table->unsignedTinyInteger('enabled')->default(1);
            $table->unsignedTinyInteger('list_visible')->default(1);
            $table->unsignedTinyInteger('search_visible')->default(0);
            $table->unsignedInteger('sort')->default(100);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('enabled', 'idx_product_field_configs_enabled');
            $table->index('sort', 'idx_product_field_configs_sort');
            $table->index('tenant_id', 'idx_product_field_configs_tenant');
            $table->unique(['tenant_id', 'field_key'], 'uk_product_field_configs_tenant_key');
        });
    }
}
