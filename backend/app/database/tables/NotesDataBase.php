<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 员工个人工作便签。 */
final class NotesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'notes';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('员工个人工作便签');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('title', 180);
            $table->mediumText('content')->nullable();
            $table->tinyInteger('pinned')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_notes_tenant');
            $table->index('user_id', 'idx_notes_user');
        });
    }
}
