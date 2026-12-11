<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 入驻商户及套餐订阅状态。 */
final class WaimaoTenantsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'waimao_tenants';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('入驻商户及套餐订阅状态');

            $table->bigIncrements('id');
            $table->string('name', 120);
            $table->string('code', 64);
            $table->string('contact_name', 64)->default('');
            $table->string('contact_mobile', 32)->default('');
            $table->string('contact_email', 128)->default('');
            $table->tinyInteger('status')->default(1);
            $table->unsignedBigInteger('package_id')->default(0);
            $table->dateTime('package_started_at')->nullable();
            $table->dateTime('package_expired_at')->nullable();
            $table->dateTime('trial_ended_at')->nullable();
            $table->unsignedBigInteger('created_by')->default(0);
            $table->dateTime('deleted_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index(['status', 'package_id'], 'idx_waimao_tenants_status_package');
            $table->unique('code', 'waimao_tenants_code_unique');
        });
    }
}
