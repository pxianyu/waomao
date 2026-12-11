<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户物流、货代等服务商档案。 */
final class ServiceProvidersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'service_providers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户物流、货代等服务商档案');

            $table->bigIncrements('id');
            $table->string('name', 180);
            $table->string('type_code', 80)->nullable();
            $table->string('country_code', 20)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->tinyInteger('status')->default(1);
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->string('provider_no', 80)->nullable();
            $table->json('ext')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('status', 'idx_service_providers_status');
            $table->index('tenant_id', 'idx_service_providers_tenant');
            $table->index('type_code', 'idx_service_providers_type');
        });
    }
}
