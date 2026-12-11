<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 平台商户套餐定义及有效期配置。 */
final class WaimaoPackagesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_packages';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('平台商户套餐定义及有效期配置');

            $table->bigIncrements('id');
            $table->string('name', 100);
            $table->string('code', 64);
            $table->text('description')->nullable();
            $table->integer('duration_days')->default(30);
            $table->tinyInteger('is_trial')->default(0);
            $table->decimal('price', 12, 2)->default(0.00);
            $table->tinyInteger('status')->default(1);
            $table->integer('sort')->default(100);
            $table->dateTime('deleted_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index(['status', 'sort'], 'idx_waimao_packages_status_sort');
            $table->unique('code', 'waimao_packages_code_unique');
        });
    }
}
