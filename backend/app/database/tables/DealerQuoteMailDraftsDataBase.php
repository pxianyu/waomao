<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 记录已经生成的报价邮件草稿及当时使用的模板。 */
final class DealerQuoteMailDraftsDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_quote_mail_drafts';

    /** 安装草稿历史表。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('报价邮件草稿生成与模板历史');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id')->comment('归属商户');
            $table->unsignedBigInteger('quotation_id')->comment('原报价编号');
            $table->unsignedInteger('quote_version')->comment('生成草稿时的报价版本');
            $table->unsignedBigInteger('created_by')->comment('生成草稿的商户员工');
            $table->json('template')->comment('生成时使用的模板快照');
            $table->json('mail')->comment('收件人、主题、正文及附件清单');
            $table->dateTime('created_at')->comment('成功生成的时间');
            $table->index(['tenant_id', 'quotation_id', 'id'], 'idx_quote_mail_history');
        });
    }
}
