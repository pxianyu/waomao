<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商账号和渠道授权变更审计。 */
final class DealerAccountChangesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_account_changes';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商账号和渠道授权变更审计');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('dealer_user_id');
            $table->string('operator_type', 16);
            $table->unsignedBigInteger('operator_id');
            $table->string('action', 16);
            $table->json('details');
            $table->dateTime('created_at');

            $table->index(['tenant_id', 'customer_id'], 'dealer_account_changes_tenant_id_customer_id_index');
        });
    }
}
