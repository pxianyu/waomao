<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 维护租户订货优惠的匹配条件和优惠金额。 */
final class DealerPromotionsDataBase
{
    /** 创建订货优惠表。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable('dealer_promotions', static function (Blueprint $table): void {
            $table->comment('经销商订货优惠活动');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->comment('商户租户');
            $table->string('name', 120)->comment('活动名称');
            $table->unsignedBigInteger('store_id')->nullable()->comment('供货渠道，NULL 全部，0 厂家直营');
            $table->unsignedBigInteger('level_id')->nullable()->comment('适用价格等级，NULL 全部');
            $table->decimal('minimum_amount', 18, 4)->comment('优惠前商品小计门槛');
            $table->decimal('discount_amount', 18, 4)->comment('满减金额');
            $table->date('start_date')->comment('活动起始日，含当天');
            $table->date('end_date')->comment('活动结束日，含当天');
            $table->boolean('enabled')->comment('是否启用');
            $table->index(['tenant_id', 'enabled', 'minimum_amount'], 'idx_dealer_promotions_match');
        });
        if (!$schema->hasColumn('dealer_promotions', 'gift_product_id')) {
            $schema->schema()->table($schema->schemaTableName('dealer_promotions'), static function (Blueprint $table): void {
                $table->unsignedBigInteger('gift_product_id')->nullable()->comment('满赠商品，空表示满减');
                $table->unsignedInteger('gift_quantity')->default(0)->comment('赠品基础单位数量');
            });
        }
    }
}
