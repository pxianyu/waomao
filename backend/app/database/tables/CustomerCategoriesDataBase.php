<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 客户分类。 */
final class CustomerCategoriesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'customer_categories';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('客户分类');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->string('name', 120);
            $table->integer('sort')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('parent_id', 'idx_customer_categories_parent');
            $table->index('tenant_id', 'idx_customer_categories_tenant');
        });
    }
}
