<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 商户业务单据和导出模板。 */
final class DocTemplatesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'doc_templates';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('商户业务单据和导出模板');

            $table->bigIncrements('id');
            $table->string('template_name', 180);
            $table->string('template_type', 80);
            $table->string('storage_path', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable()->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->string('template_label', 120)->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('tenant_id')->default(1);

            $table->index('tenant_id', 'idx_doc_templates_tenant');
            $table->index('template_type', 'idx_doc_templates_type');
        });
        if (!$schema->hasColumn(self::TABLE, 'dealer_quote_format')) {
            $schema->schema()->table(self::TABLE, static function (Blueprint $table): void {
                $table->json('dealer_quote_format')->nullable()->comment('经销商报价抬头、标题、邮件及附件配置');
                $table->boolean('dealer_quote_default')->nullable()->comment('启用时为 1，非默认模板为 NULL');
                $table->unique(['tenant_id', 'dealer_quote_default'], 'uq_doc_templates_quote_default');
            });
        }
    }
}
