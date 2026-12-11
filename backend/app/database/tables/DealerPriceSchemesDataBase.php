<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 订货价格方案、适用范围及阶梯规则。 */
final class DealerPriceSchemesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_price_schemes';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('订货价格方案、适用范围及阶梯规则');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->string('unit_code', 64);
            $table->string('scope', 8);
            $table->unsignedBigInteger('target_id');
            $table->bigInteger('store_id')->default(-1);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('tiers');

            $table->index(['tenant_id', 'scope', 'target_id'], 'idx_dealer_price_scheme_target');
            $table->unique(['tenant_id', 'product_id', 'unit_code', 'scope', 'target_id', 'store_id', 'starts_on'], 'uq_dealer_price_scheme');
        });
    }
}
