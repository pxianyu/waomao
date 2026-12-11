<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户可复用的商品规格维度与候选值。 */
final class ProductSpecTemplatesDataBase
{
    /** 规格模板表。 */
    public const string TABLE = 'product_spec_templates';

    /** 建立规格模板和商户内的名称唯一约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->comment('商品规格模板');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('name', 120);
            $table->json('axes')->comment('规格维度及各维度的候选值');
            $table->unique(['tenant_id', 'name'], 'uq_product_spec_templates_name');
        });
    }
}
