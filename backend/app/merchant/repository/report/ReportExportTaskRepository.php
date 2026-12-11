<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\model\ReportExportTask;
use app\merchant\repository\support\TenantScopeFilter;

class ReportExportTaskRepository
{
    public function create(int $userId, string $dataset, array $selectedIds, array $filters): array
    {
        $now = ReportExportTask::nowString();
        $model = ReportExportTask::queryScoped()->create(TenantScopeFilter::fill([
            'user_id' => $userId,
            'dataset' => $dataset,
            'selected_ids' => $selectedIds === [] ? null : json_encode(array_values($selectedIds), JSON_UNESCAPED_UNICODE),
            'filter_params' => $filters === [] ? null : json_encode($filters, JSON_UNESCAPED_UNICODE),
            'status' => 'PENDING',
            'file_path' => null,
            'file_name' => null,
            'row_count' => 0,
            'error_message' => null,
            'finished_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        return $model->toArray();
    }

    public function page(PaginationDTO $pageQuery, ?array $allowedUserIds, array $filters): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $query = ReportExportTask::queryScoped('t')
            ->leftJoin('users as u', function ($join) use ($tenantId): void {
                $join->on('u.id', '=', 't.user_id');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            });
        DataScopeFilter::apply($query, $allowedUserIds, 't.user_id');

        if (($filters['dataset'] ?? '') !== '') {
            $query->where('t.dataset', trim((string)$filters['dataset']));
        }
        if (($filters['status'] ?? '') !== '') {
            $query->where('t.status', trim((string)$filters['status']));
        }

        $total = (int)(clone $query)->count();
        $items = $query->orderBy('t.id', 'desc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                't.id',
                't.user_id',
                'u.nickname as user_name',
                't.dataset',
                't.filter_params',
                't.status',
                't.file_name',
                't.file_path',
                't.row_count',
                't.error_message',
                't.created_at',
                't.finished_at',
            ])
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function notificationSummary(?array $allowedUserIds): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $query = ReportExportTask::queryScoped('t')
            ->leftJoin('users as u', function ($join) use ($tenantId): void {
                $join->on('u.id', '=', 't.user_id');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            });
        DataScopeFilter::apply($query, $allowedUserIds, 't.user_id');

        $baseQuery = clone $query;
        $items = $query->orderBy('t.id', 'desc')
            ->limit(8)
            ->get([
                't.id',
                't.user_id',
                'u.nickname as user_name',
                't.dataset',
                't.status',
                't.file_name',
                't.row_count',
                't.error_message',
                't.created_at',
                't.finished_at',
            ])
            ->toArray();

        $statusCounts = [];
        foreach (['PENDING', 'RUNNING', 'SUCCESS', 'FAILED'] as $status) {
            $statusCounts[$status] = (int)(clone $baseQuery)->where('t.status', $status)->count();
        }

        return [
            'items' => $items,
            'total' => (int)(clone $baseQuery)->count(),
            'status_counts' => $statusCounts,
            'active_count' => $statusCounts['PENDING'] + $statusCounts['RUNNING'] + $statusCounts['FAILED'],
        ];
    }

    public function findById(int $taskId): ?array
    {
        $row = ReportExportTask::queryScoped()->find($taskId);
        return $row?->toArray();
    }

    public function findByIdForWorker(int $taskId): ?array
    {
        $row = ReportExportTask::query()->find($taskId);
        return $row?->toArray();
    }

    public function findByIdInScope(int $taskId, ?array $allowedUserIds): ?array
    {
        $query = ReportExportTask::queryScoped()->where('id', $taskId);
        DataScopeFilter::apply($query, $allowedUserIds, 'user_id');
        $row = $query->first();
        return $row?->toArray();
    }

    public function markRunning(int $taskId): bool
    {
        $now = ReportExportTask::nowString();
        $affected = ReportExportTask::query()
            ->where('id', $taskId)
            ->where('status', 'PENDING')
            ->update([
                'status' => 'RUNNING',
                'error_message' => null,
                'updated_at' => $now,
            ]);
        return $affected > 0;
    }

    public function markSuccess(int $taskId, array $result): void
    {
        $now = ReportExportTask::nowString();
        ReportExportTask::query()->where('id', $taskId)->update([
            'status' => 'SUCCESS',
            'file_path' => (string)($result['file'] ?? ''),
            'file_name' => basename((string)($result['file'] ?? '')),
            'row_count' => (int)($result['count'] ?? 0),
            'error_message' => null,
            'finished_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function markFailed(int $taskId, string $error): void
    {
        $now = ReportExportTask::nowString();
        ReportExportTask::query()->where('id', $taskId)->update([
            'status' => 'FAILED',
            'error_message' => substr($error, 0, 500),
            'finished_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function resetToPending(int $taskId): void
    {
        $now = ReportExportTask::nowString();
        ReportExportTask::queryScoped()->where('id', $taskId)->update([
            'status' => 'PENDING',
            'error_message' => null,
            'file_path' => null,
            'file_name' => null,
            'row_count' => 0,
            'finished_at' => null,
            'updated_at' => $now,
        ]);
    }
}
