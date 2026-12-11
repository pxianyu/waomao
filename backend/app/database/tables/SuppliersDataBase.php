<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 供应商资料及业务结算信息。 */
final class SuppliersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'suppliers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('供应商资料及业务结算信息');

            $table->bigIncrements('id');
            $table->string('supplier_no', 60);
            $table->string('name', 180);
            $table->string('country_code', 10)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('remark')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->string('type_code', 80)->nullable();
            $table->string('bank_name', 255)->nullable();
            $table->string('bank_account', 255)->nullable();
            $table->string('taxpayer_no', 255)->nullable();
            $table->string('folder_path', 500)->nullable();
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

            $table->index('name', 'idx_suppliers_name');
            $table->index('tenant_id', 'idx_suppliers_tenant');
            $table->unique(['tenant_id', 'supplier_no'], 'uk_suppliers_tenant_supplier_no');
        });
    }
}
