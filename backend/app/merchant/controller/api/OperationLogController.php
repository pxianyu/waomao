<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\database\tables\OperationLogsDataBase;
use app\dto\PaginationDTO;
use app\merchant\service\auth\CurrentUserContext;
use Illuminate\Database\Query\Builder;
use support\Db;
use support\Request;
use Webman\Http\Response;

/** 提供当前商户的操作审计记录。 */
final class OperationLogController extends BaseController
{
    /** 按当前商户分页查询操作时间、操作人、动作和目标摘要。 */
    public function index(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->all());
        $query = Db::table(OperationLogsDataBase::TABLE . ' as logs')
            ->join('users as actor', 'actor.id', '=', 'logs.user_id')
            ->where('actor.tenant_id', CurrentUserContext::tenantId());
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $query) use ($keyword): void {
                $query->where('logs.username', 'like', '%' . $keyword . '%')
                    ->orWhere('logs.module', 'like', '%' . $keyword . '%')
                    ->orWhere('logs.action_code', 'like', '%' . $keyword . '%')
                    ->orWhere('logs.target_type', 'like', '%' . $keyword . '%');
            });
        }

        $total = (int)(clone $query)->count('logs.id');
        $items = $query->orderByDesc('logs.id')->offset($page->offset())->limit($page->limit)
            ->get([
                'logs.id', 'logs.username', 'logs.module', 'logs.action_code', 'logs.target_type',
                'logs.target_id', 'logs.result', 'logs.created_at',
            ])
            ->map(static fn (object $log): array => [
                'id' => (int)$log->id,
                'operator' => (string)($log->username ?? ''),
                'action' => (string)$log->module . ' / ' . (string)$log->action_code,
                'content' => trim((string)($log->target_type ?? '') . ((int)($log->target_id ?? 0) > 0
                    ? ' #' . (int)$log->target_id : '')),
                'result' => (string)$log->result,
                'created_at' => (string)($log->created_at ?? ''),
            ])->all();

        return $this->paginated($items, $total, $page);
    }
}
