<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户的商品目录版式和对外文案。 */
final class ProductCatalogTemplatesDataBase
{
    /** 商品目录模板表。 */
    public const string TABLE = 'product_catalog_templates';

    /** 安装独立于报价模板的商品目录配置。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商品目录模板');
            $table->bigIncrements('id')->comment('模板编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->string('name', 120)->comment('模板名称');
            $table->string('company', 180)->comment('企业抬头');
            $table->string('layout', 12)->comment('CARD 商品卡片、LIST 商品列表、ALBUM 产品图册');
            $table->boolean('show_image')->comment('是否显示商品图片');
            $table->boolean('enabled')->comment('是否允许新目录选用');
            $table->string('subject', 250)->comment('目录邮件主题');
            $table->text('body')->comment('目录邮件正文');
            $table->unsignedInteger('version')->default(1)->comment('每次保存递增的版式版本');
            $table->unique(['tenant_id', 'name'], 'uq_catalog_template_name');
        });
    }
}
