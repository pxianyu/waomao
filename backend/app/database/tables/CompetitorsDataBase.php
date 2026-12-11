<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 同行资料。 */
final class CompetitorsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'competitors';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('同行资料');

            $table->bigIncrements('id');
            $table->string('name', 180);
            $table->string('website', 255)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('country_code', 10)->nullable();
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->string('competitor_no', 80)->nullable();
            $table->string('company_type', 120)->nullable();
            $table->string('main_products', 255)->nullable();
            $table->string('company_address', 255)->nullable();
            $table->string('strength_scale', 120)->nullable();
            $table->string('business_platform', 120)->nullable();
            $table->string('attr1', 255)->nullable();
            $table->string('attr2', 255)->nullable();
            $table->string('attr3', 255)->nullable();
            $table->string('attr4', 255)->nullable();
            $table->string('attr5', 255)->nullable();
            $table->string('attr6', 255)->nullable();
            $table->string('attr7', 255)->nullable();
            $table->string('attr8', 255)->nullable();
            $table->string('attr9', 255)->nullable();
            $table->string('attr10', 255)->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('name', 'idx_competitors_name');
            $table->index('tenant_id', 'idx_competitors_tenant');
            $table->unique(['tenant_id', 'competitor_no'], 'uk_competitors_tenant_competitor_no');
        });
    }
}
