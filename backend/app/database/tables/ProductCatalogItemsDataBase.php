<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 目录商品和展示顺序。 */
final class ProductCatalogItemsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'product_catalog_items';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('目录商品和展示顺序');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('catalog_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('sort')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('catalog_id', 'idx_product_catalog_items_catalog');
            $table->index('product_id', 'idx_product_catalog_items_product');
            $table->index('tenant_id', 'idx_product_catalog_items_tenant');
        });
        if (!$schema->hasColumn(self::TABLE, 'product_snapshot')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->json('product_snapshot')->nullable()->comment('保存目录时冻结的商品信息和展示价格');
            });
        }
    }
}
