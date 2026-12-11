<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户用于商品主档和订货筛选的品牌资料。 */
final class ProductBrandsDataBase
{
    /** 品牌资料表。 */
    public const string TABLE = 'product_brands';

    /** 建立品牌资料及商户内的名称唯一约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->comment('商户商品品牌资料');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->comment('品牌归属商户');
            $table->string('name', 120)->comment('品牌名称');
            $table->unique(['tenant_id', 'name'], 'uq_product_brands_tenant_name');
        });
    }
}
