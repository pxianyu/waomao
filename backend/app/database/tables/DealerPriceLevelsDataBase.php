<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商价格等级及适用渠道。 */
final class DealerPriceLevelsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_price_levels';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商价格等级及适用渠道');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->unsignedBigInteger('store_id')->default(0);
            $table->string('name', 80);
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index('tenant_id', 'idx_dealer_price_levels_tenant');
            $table->unique(['tenant_id', 'store_id', 'name'], 'uk_dealer_price_levels_owner_name');
        });
    }
}
