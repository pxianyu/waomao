<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 业务页面自定义字段配置。 */
final class LegacyFieldConfigsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'legacy_field_configs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('业务页面自定义字段配置');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->string('scene', 60);
            $table->string('field_key', 60);
            $table->string('field_type', 60)->default('基本属性');
            $table->string('field_label_zh', 120)->default('');
            $table->string('field_label_en', 120)->nullable();
            $table->unsignedInteger('width')->default(120);
            $table->unsignedTinyInteger('enabled')->default(1);
            $table->unsignedTinyInteger('list_visible')->default(1);
            $table->unsignedTinyInteger('search_visible')->default(0);
            $table->unsignedInteger('sort')->default(100);
            $table->unsignedTinyInteger('label_editable')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['scene', 'sort'], 'idx_legacy_field_configs_scene_sort');
            $table->index('tenant_id', 'idx_legacy_field_configs_tenant');
            $table->unique(['tenant_id', 'scene', 'field_key'], 'uk_legacy_field_configs_tenant_scene_key');
        });
    }
}
