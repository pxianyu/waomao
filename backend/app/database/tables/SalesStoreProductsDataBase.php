<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 门店商品上架、售价和可售范围。 */
final class SalesStoreProductsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'sales_store_products';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('门店商品上架、售价和可售范围');

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('product_id');

            $table->primary(['tenant_id', 'store_id', 'product_id']);
        });
    }
}
