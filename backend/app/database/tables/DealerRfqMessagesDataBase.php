<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 保存询价留言及每一版正式报价的只增不改快照。 */
final class DealerRfqMessagesDataBase
{
    /** 询价留言和报价版本表名称。 */
    public const string TABLE = 'dealer_rfq_messages';

    /** 安装询价沟通记录及版本查询索引。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('询价留言及报价版本快照，不覆盖历史协商内容');
            $table->bigIncrements('id')->comment('询价沟通记录编号');
            $table->unsignedBigInteger('tenant_id')->comment('所属商户');
            $table->unsignedBigInteger('rfq_id')->comment('所属询价主单');
            $table->string('kind', 16)->comment('MESSAGE、QUOTE、CLOSED');
            $table->string('actor_type', 16)->comment('DEALER 或 EMPLOYEE');
            $table->unsignedBigInteger('actor_id')->comment('操作账号');
            $table->unsignedInteger('version')->default(0)->comment('报价版本号，留言时为 0');
            $table->unsignedBigInteger('quote_id')->nullable()->comment('正式报价记录');
            $table->text('message')->nullable()->comment('客户或员工沟通内容');
            $table->json('snapshot')->nullable()->comment('商品价格、税费、有效期及商务条件的报价版本快照');
            $table->dateTime('created_at')->comment('沟通时间');
            $table->index(['tenant_id', 'rfq_id', 'id'], 'idx_dealer_rfq_messages_history');
            $table->index(['tenant_id', 'rfq_id', 'version'], 'idx_dealer_rfq_quote_version');
        });
    }
}
