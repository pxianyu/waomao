<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 冻结询价时提交的商品、单位及数量信息。 */
final class DealerRfqItemsDataBase
{
    /** 询价商品明细表名称。 */
    public const string TABLE = 'dealer_rfq_items';

    /** 安装询价商品明细及询价排序索引。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('询价商品快照，报价及协商不覆写原始需求');
            $table->bigIncrements('id')->comment('询价商品行编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->unsignedBigInteger('rfq_id')->comment('所属询价主单');
            $table->unsignedBigInteger('product_id')->comment('商品 SKU');
            $table->string('product_no', 80)->comment('提交时商品编号');
            $table->string('sku_no', 80)->comment('提交时 SKU 编码');
            $table->string('name_zh', 180)->comment('提交时商品名称');
            $table->string('spec_zh', 255)->nullable()->comment('提交时商品规格');
            $table->string('unit_code', 60)->comment('提交时订货单位');
            $table->decimal('quantity', 18, 4)->comment('询价数量');
            $table->decimal('target_price', 18, 4)->nullable()->comment('经销商可选目标价');
            $table->string('remark', 500)->nullable()->comment('单行采购要求');
            $table->dateTime('created_at')->comment('创建时间');
            $table->index(['tenant_id', 'rfq_id', 'id'], 'idx_dealer_rfq_items_order');
            $table->index(['tenant_id', 'product_id'], 'idx_dealer_rfq_items_product');
        });
    }
}
