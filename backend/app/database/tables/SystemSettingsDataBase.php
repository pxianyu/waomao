<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户业务参数及系统设置。 */
final class SystemSettingsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'system_settings';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户业务参数及系统设置');

            $table->bigIncrements('id');
            $table->string('setting_key', 120);
            $table->text('setting_value')->nullable();
            $table->string('setting_group', 80)->nullable()->default('system');
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('setting_group', 'idx_system_settings_group');
            $table->index('tenant_id', 'idx_system_settings_tenant');
            $table->unique(['tenant_id', 'setting_key'], 'uk_system_settings_tenant_key');
        });
    }
}
