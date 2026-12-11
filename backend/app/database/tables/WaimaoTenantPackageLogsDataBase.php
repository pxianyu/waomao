<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户套餐订阅变更流水。 */
final class WaimaoTenantPackageLogsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_tenant_package_logs';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户套餐订阅变更流水');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('old_package_id')->default(0);
            $table->unsignedBigInteger('new_package_id')->default(0);
            $table->dateTime('old_expired_at')->nullable();
            $table->dateTime('new_expired_at')->nullable();
            $table->string('operator_type', 32)->default('');
            $table->unsignedBigInteger('operator_id')->default(0);
            $table->string('remark', 500)->default('');
            $table->dateTime('created_at')->nullable();

            $table->index('tenant_id', 'idx_waimao_tenant_package_logs_tenant');
        });
    }
}
