<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商开户申请和审核记录。 */
final class DealerApplicationsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_applications';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商开户申请和审核记录');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->char('code_hash', 64);
            $table->string('status', 16);
            $table->string('name', 80)->default('');
            $table->string('username', 64)->default('');
            $table->string('phone', 24)->default('');
            $table->string('review_reason', 500)->default('');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('expires_at');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique('code_hash', 'dealer_applications_code_hash_unique');
            $table->index(['tenant_id', 'customer_id', 'status'], 'idx_dealer_apply_customer');
        });
    }
}
