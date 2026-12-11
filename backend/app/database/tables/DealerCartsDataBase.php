<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商各订货渠道的购物车商品。 */
final class DealerCartsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_carts';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商各订货渠道的购物车商品');

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dealer_user_id');
            $table->unsignedBigInteger('store_id');
            $table->json('items');

            $table->primary(['tenant_id', 'dealer_user_id', 'store_id']);
        });
    }
}
