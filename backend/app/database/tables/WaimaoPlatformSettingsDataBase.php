<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 平台参数及商户注册配置。 */
final class WaimaoPlatformSettingsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_platform_settings';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('平台参数及商户注册配置');

            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->string('type', 32)->default('string');
            $table->string('remark', 255)->default('');
            $table->unsignedBigInteger('updated_by')->default(0);
            $table->dateTime('updated_at')->nullable();

            $table->primary('key');
        });
    }
}
