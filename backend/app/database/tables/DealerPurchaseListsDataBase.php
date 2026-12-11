<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 保存经销商账号的采购计划和常购商品。 */
final class DealerPurchaseListsDataBase
{
    /** 采购清单表。 */
    public const string TABLE = 'dealer_purchase_lists';

    /** 安装采购清单表及渠道查询索引。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('按经销商账号和订货渠道保存的采购清单');
            $table->bigIncrements('id')->comment('清单编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->unsignedBigInteger('dealer_user_id')->comment('清单所属经销商登录账号');
            $table->unsignedBigInteger('store_id')->comment('订货渠道，0 表示厂家直营');
            $table->string('name', 80)->comment('清单名称');
            $table->string('kind', 20)->comment('常购、采购计划或缺货待订');
            $table->date('planned_date')->nullable()->comment('计划采购日期');
            $table->json('items')->comment('商品 ID 及数量，取价和库存由使用时校验');
            $table->dateTime('created_at')->comment('创建时间');
            $table->dateTime('updated_at')->comment('最近编辑时间');
            $table->index(['tenant_id', 'dealer_user_id', 'store_id', 'id'], 'dealer_purchase_lists_channel_index');
        });
    }
}
