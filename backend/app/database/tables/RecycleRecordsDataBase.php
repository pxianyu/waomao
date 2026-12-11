<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户业务记录删除和恢复审计。 */
final class RecycleRecordsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'recycle_records';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户业务记录删除和恢复审计');

            $table->bigIncrements('id');
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id');
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->dateTime('deleted_at');
            $table->unsignedBigInteger('restored_by')->nullable();
            $table->dateTime('restored_at')->nullable();
            $table->string('status', 40)->default('DELETED');
            $table->json('payload')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index(['entity_type', 'entity_id'], 'idx_recycle_records_entity');
            $table->index('status', 'idx_recycle_records_status');
            $table->index('tenant_id', 'idx_recycle_records_tenant');
        });
    }
}
