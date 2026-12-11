<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商品与同行资料关联。 */
final class ProductCompetitorRelDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'product_competitor_rel';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品与同行资料关联');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('competitor_id');
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('competitor_id', 'idx_product_competitor_rel_competitor');
            $table->index('product_id', 'idx_product_competitor_rel_product');
            $table->index('tenant_id', 'idx_product_competitor_rel_tenant');
        });
    }
}
