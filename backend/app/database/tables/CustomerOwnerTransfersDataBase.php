<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 客户负责人变更审计。 */
final class CustomerOwnerTransfersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'customer_owner_transfers';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('客户负责人变更审计');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('previous_owner_id')->nullable();
            $table->unsignedBigInteger('owner_id');
            $table->unsignedBigInteger('operator_id');
            $table->string('reason', 255);
            $table->dateTime('created_at');

            $table->index(['tenant_id', 'customer_id', 'id'], 'customer_owner_transfers_tenant_id_customer_id_id_index');
        });
    }
}
