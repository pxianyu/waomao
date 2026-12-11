<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\dto\PaginationDTO;
use app\platform\model\PlatformOperationLog;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供平台操作审计日志的分页查询入口。 */
final class OperationLogController extends BaseController
{
    /**
     * 获取平台操作日志。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $query = PlatformOperationLog::query();
        $keyword = trim((string)$request->input('keyword', ''));
        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('action', 'like', '%' . $keyword . '%')
                    ->orWhere('target_type', 'like', '%' . $keyword . '%');
            });
        }
        if ((int)$request->input('tenantId', $request->input('tenant_id', 0)) > 0) {
            $query->where('tenant_id', (int)$request->input('tenantId', $request->input('tenant_id', 0)));
        }

        $total = (int)(clone $query)->count();
        $items = $query->orderByDesc('id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->map(static fn (PlatformOperationLog $log): array => [
                'id' => (int)$log->id,
                'adminId' => (int)($log->admin_id ?? 0),
                'tenantId' => (int)($log->tenant_id ?? 0),
                'action' => (string)($log->action ?? ''),
                'targetType' => (string)($log->target_type ?? ''),
                'targetId' => (int)($log->target_id ?? 0),
                'payload' => json_decode((string)($log->payload ?? ''), true) ?: [],
                'ip' => (string)($log->ip ?? ''),
                'userAgent' => (string)($log->user_agent ?? ''),
                'createdAt' => (string)($log->created_at ?? ''),
            ])
            ->toArray();

        return $this->paginated($items, $total, $pageQuery);
    }
}
