<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 客户联系人。 */
final class CustomerContactsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'customer_contacts';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('客户联系人');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_id');
            $table->string('name', 120);
            $table->string('position', 120)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('customer_id', 'idx_customer_contacts_customer');
            $table->index('deleted_at', 'idx_customer_contacts_deleted');
            $table->index('tenant_id', 'idx_customer_contacts_tenant');
        });
    }
}
