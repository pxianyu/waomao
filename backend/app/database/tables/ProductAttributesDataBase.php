<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户维护的商品资料属性，独立于 SKU 规格。 */
final class ProductAttributesDataBase
{
    /** 属性定义表名。 */
    public const string TABLE = 'product_attributes';

    /** 安装属性定义及租户级代码唯一约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->comment('商户商品自定义属性定义');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->string('code', 40)->comment('租户内唯一的属性代码');
            $table->string('name', 80)->comment('属性显示名称');
            $table->string('type', 12)->comment('文本、数字或单选');
            $table->json('options')->comment('单选可用选项');
            $table->unsignedBigInteger('category_id')->default(0)->comment('适用商品分类，0 为全部分类');
            $table->boolean('required')->default(false)->comment('是否必填');
            $table->boolean('dealer_visible')->default(false)->comment('是否显示给经销商');
            $table->boolean('enabled')->default(true)->comment('是否启用');
            $table->unsignedInteger('sort')->default(100)->comment('显示顺序');
            $table->unique(['tenant_id', 'code']);
        });
    }
}
