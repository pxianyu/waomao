<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商等级商品价及有效期。 */
final class DealerLevelPricesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_level_prices';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商等级商品价及有效期');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->unsignedBigInteger('store_id')->default(0);
            $table->unsignedBigInteger('level_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('price', 18, 4);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->date('starts_on')->default('1970-01-01');
            $table->date('ends_on')->default('9999-12-31');

            $table->index('tenant_id', 'idx_dealer_level_prices_tenant');
            $table->unique(['tenant_id', 'store_id', 'level_id', 'product_id', 'starts_on'], 'uq_dealer_level_prices_version');
        });
    }
}
