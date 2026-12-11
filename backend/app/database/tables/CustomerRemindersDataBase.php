<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 客户跟进和业务待办提醒。 */
final class CustomerRemindersDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'customer_reminders';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('客户跟进和业务待办提醒');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_id');
            $table->dateTime('remind_at');
            $table->text('content');
            $table->tinyInteger('status')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('customer_id', 'idx_customer_reminders_customer');
            $table->index('remind_at', 'idx_customer_reminders_remind_at');
            $table->index('status', 'idx_customer_reminders_status');
            $table->index('tenant_id', 'idx_customer_reminders_tenant');
        });
    }
}
