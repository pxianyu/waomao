<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 对外销售商品目录。 */
final class ProductCatalogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'product_catalogs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('对外销售商品目录');

            $table->bigIncrements('id');
            $table->string('catalog_no', 80)->nullable();
            $table->string('name', 255);
            $table->unsignedTinyInteger('show_company_info')->default(1);
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('deleted_at', 'idx_product_catalogs_deleted');
            $table->index('catalog_no', 'idx_product_catalogs_no');
            $table->index('tenant_id', 'idx_product_catalogs_tenant');
        });
        if (!$schema->hasColumn(self::TABLE, 'template_snapshot')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->json('template_snapshot')->nullable()->comment('目录保存时冻结的版式、公司抬头及邮件配置');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'show_price')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->boolean('show_price')->default(true)->comment('预览及导出是否展示标准价和阶梯价');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'valid_until')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->date('valid_until')->nullable()->comment('有效期末日，留空表示长期有效');
                $table->dateTime('revoked_at')->nullable()->comment('撤销时间，撤销后停止导出');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'customer_id')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable()->comment('专属目录的经销商，普通目录留空');
                $table->unsignedBigInteger('store_id')->default(0)->comment('专属目录的供货渠道，0 为厂家直营');
                $table->index(['tenant_id', 'customer_id', 'store_id'], 'idx_catalog_dealer_channel');
            });
        }
        if (!$schema->hasColumn(self::TABLE, 'public_share_hash')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->char('public_share_hash', 64)->nullable()->comment('普通目录分享凭据的 SHA-256 摘要')->unique();
            });
        }
    }
}
