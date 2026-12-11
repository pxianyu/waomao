<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商品提成金额及区间规则。 */
final class ProductCommissionRulesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'product_commission_rules';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品提成金额及区间规则');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('product_id');
            $table->enum('rule_type', ['RATE', 'FIXED']);
            $table->decimal('rule_value', 18, 4)->default(0.0000);
            $table->tinyInteger('status')->default(1);
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('settle_basis', 20)->default('ORDER');
            $table->decimal('min_commission_cny', 18, 4)->default(0.0000);
            $table->decimal('max_commission_cny', 18, 4)->default(0.0000);
            $table->text('tier_rules_json')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('status', 'idx_product_commission_rules_status');
            $table->index('tenant_id', 'idx_product_commission_rules_tenant');
            $table->unique(['user_id', 'product_id'], 'uk_product_commission_rules_user_product');
        });
    }
}
