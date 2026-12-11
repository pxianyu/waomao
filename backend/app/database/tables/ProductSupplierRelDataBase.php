<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商品与供应商关联及供货资料。 */
final class ProductSupplierRelDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'product_supplier_rel';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品与供应商关联及供货资料');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('supplier_id');
            $table->string('supplier_sku', 120)->nullable();
            $table->decimal('purchase_price', 18, 4)->default(0.0000);
            $table->decimal('tax_rate', 10, 4)->default(0.0000);
            $table->string('currency_code', 20)->nullable()->default('CNY');
            $table->decimal('min_order_qty', 18, 4)->nullable()->default(0.0000);
            $table->integer('lead_time_days')->nullable()->default(0);
            $table->integer('is_default')->default(0);
            $table->string('remark', 500)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_product_supplier_rel_tenant');
            $table->index('supplier_id', 'idx_product_supplier_supplier');
            $table->unique(['product_id', 'supplier_id'], 'uk_product_supplier');
        });
    }
}
