<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商品档案、订货标准价和建议零售价。 */
final class ProductsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'products';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品档案、订货标准价和建议零售价');

            $table->bigIncrements('id');
            $table->string('product_no', 60);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('name_zh', 180);
            $table->string('name_en', 180)->nullable();
            $table->string('model', 180)->nullable();
            $table->string('hs_code', 60)->nullable();
            $table->string('unit_code', 60)->nullable();
            $table->string('spec', 255)->nullable();
            $table->string('package_desc', 255)->nullable();
            $table->decimal('net_weight', 10, 3)->nullable()->default(0.000);
            $table->decimal('gross_weight', 10, 3)->nullable()->default(0.000);
            $table->decimal('reference_price', 18, 4)->nullable()->default(0.0000);
            $table->string('currency_code', 20)->nullable()->default('CNY');
            $table->tinyInteger('status')->default(1);
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->string('sku_no', 80)->nullable();
            $table->string('spec_zh', 255)->nullable();
            $table->string('spec_en', 255)->nullable();
            $table->decimal('purchase_price', 18, 4)->default(0.0000);
            $table->decimal('sales_price', 18, 4)->default(0.0000);
            $table->decimal('dealer_standard_price', 18, 4)->default(0.0000);
            $table->decimal('suggested_retail_price', 18, 4)->default(0.0000);
            $table->string('pic', 500)->nullable();
            $table->text('detail_html')->nullable();
            $table->string('package_unit', 120)->nullable();
            $table->integer('inner_qty')->default(0);
            $table->decimal('length_cm', 10, 2)->default(0.00);
            $table->decimal('width_cm', 10, 2)->default(0.00);
            $table->decimal('height_cm', 10, 2)->default(0.00);
            $table->decimal('volume_m3', 12, 6)->default(0.000000);
            $table->string('folder_path', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->string('attr1', 255)->nullable();
            $table->string('attr2', 255)->nullable();
            $table->string('attr3', 255)->nullable();
            $table->string('attr4', 255)->nullable();
            $table->string('attr5', 255)->nullable();
            $table->string('attr6', 255)->nullable();
            $table->string('attr7', 255)->nullable();
            $table->string('attr8', 255)->nullable();
            $table->string('attr9', 255)->nullable();
            $table->string('attr10', 255)->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->boolean('dealer_commission_enabled')->default(1);
            $table->string('dealer_barcode', 64)->default('');
            $table->unsignedInteger('dealer_min_quantity')->default(1);
            $table->boolean('dealer_tiers_enabled')->default(0);
            $table->json('dealer_sell_scope')->nullable();
            $table->unsignedInteger('dealer_order_multiple')->default(1);
            $table->unsignedInteger('dealer_max_quantity')->nullable();

            $table->index('category_id', 'idx_products_category');
            $table->index('name_zh', 'idx_products_name_zh');
            $table->index('tenant_id', 'idx_products_tenant');
            $table->unique('product_no', 'uk_products_product_no');
        });
        if (!$schema->hasColumn(self::TABLE, 'custom_attributes')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->json('custom_attributes')->nullable()->comment('以属性定义 ID 为键的商品属性值');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'dealer_order_units')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->json('dealer_order_units')->nullable()->comment('辅助订货单位、基础单位换算倍数及独立价格');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'dealer_barcodes')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->json('dealer_barcodes')->nullable()->comment('辅助订货条码列表');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'brand_id')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->unsignedBigInteger('brand_id')->nullable()->comment('商品关联的商户品牌');
                $table->foreign('brand_id', 'fk_products_brand')->references('id')->on(ProductBrandsDataBase::TABLE);
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'variant_parent_id')) {
            $schema->schema()->table($schema->schemaTableName(self::TABLE), static function (Blueprint $table): void {
                $table->unsignedBigInteger('variant_parent_id')->nullable()->comment('规格组首次建档的商品 ID，删除该规格后组号保持不变');
                $table->unique(['tenant_id', 'variant_parent_id', 'spec_zh'], 'uq_products_variant_spec');
                $table->unique(['tenant_id', 'variant_parent_id', 'sku_no'], 'uq_products_variant_sku');
            });
        }
    }
}
