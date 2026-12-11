<?php

declare(strict_types=1);

namespace app\merchant\service\report;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use ArrayObject;
use app\merchant\repository\report\ReportExportTaskRepository;
use app\merchant\support\ContextKeys;
use support\Context;
use support\Log;
use Workerman\Timer;

class ReportExportTaskService extends BaseService
{
    /** 允许导出或查询的业务数据集。 */
    private const array DATASETS = ['purchase', 'purchase_stats', 'quotation', 'sales', 'shipping', 'employee', 'quotation_stats', 'sales_stats', 'shipping_stats', 'employee_stats'];

    public function createTask(string $dataset, int $currentUserId, array $selectedIds, array $filters = []): array
    {
        if ($currentUserId <= 0) {
            throw new BusinessException('当前用户无效，无法创建导出任务');
        }
        if (!in_array($dataset, self::DATASETS, true)) {
            throw new BusinessException('不支持的统计数据集');
        }

        $task = (new ReportExportTaskRepository())->create(
            $currentUserId,
            $dataset,
            $this->normalizeIds($selectedIds),
            $this->normalizeFilters($filters),
        );
        $this->dispatch((int)$task['id']);
        return $task;
    }

    public function taskPage(PaginationDTO $pageQuery, int $currentUserId, array $filters): array
    {
        return (new ReportExportTaskRepository())->page(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId),
            [
                'dataset' => trim((string)($filters['dataset'] ?? '')),
                'status' => trim((string)($filters['status'] ?? '')),
            ],
        );
    }

    public function notificationSummary(int $currentUserId): array
    {
        return (new ReportExportTaskRepository())->notificationSummary($this->dataScopeUserIds($currentUserId));
    }

    public function taskDetail(int $taskId, int $currentUserId): array
    {
        if ($taskId <= 0) {
            throw new BusinessException('任务ID不能为空');
        }
        $row = (new ReportExportTaskRepository())->findByIdInScope($taskId, $this->dataScopeUserIds($currentUserId));
        if ($row === null) {
            throw new BusinessException('导出任务不存在或无权限');
        }
        $row['selected_ids'] = $this->decodeSelectedIds((string)($row['selected_ids'] ?? ''));
        $row['filter_params'] = $this->decodeFilters((string)($row['filter_params'] ?? ''));
        return $row;
    }

    public function retry(int $taskId, int $currentUserId): array
    {
        $row = $this->taskDetail($taskId, $currentUserId);
        if (($row['status'] ?? '') !== 'FAILED') {
            throw new BusinessException('只有失败的导出任务可以重试');
        }
        (new ReportExportTaskRepository())->resetToPending($taskId);
        $this->dispatch($taskId);
        return $this->taskDetail($taskId, $currentUserId);
    }

    private function dispatch(int $taskId): void
    {
        Timer::add(0.05, function () use ($taskId): void {
            $this->runTask($taskId);
        }, [], false);
    }

    private function runTask(int $taskId): void
    {
        $task = null;
        try {
            $task = (new ReportExportTaskRepository())->findByIdForWorker($taskId);
            if ($task === null) {
                return;
            }

            if (!(new ReportExportTaskRepository())->markRunning($taskId)) {
                return;
            }

            $result = $this->runTaskWithTenantContext($task);
            (new ReportExportTaskRepository())->markSuccess($taskId, $result);
        } catch (\Throwable $throwable) {
            (new ReportExportTaskRepository())->markFailed($taskId, $throwable->getMessage());
            Log::error('report_export_task_failed', [
                'task_id' => $taskId,
                'tenant_id' => (int)($task['tenant_id'] ?? 0),
                'user_id' => (int)($task['user_id'] ?? 0),
                'error' => $throwable->getMessage(),
            ]);
        }
    }

    private function runTaskWithTenantContext(array $task): array
    {
        $currentContext = Context::get();
        $previousContext = $currentContext instanceof ArrayObject
            ? new ArrayObject($currentContext->getArrayCopy(), ArrayObject::ARRAY_AS_PROPS)
            : null;
        try {
            $this->setTaskTenantContext($task);
            $selectedIds = $this->decodeSelectedIds((string)($task['selected_ids'] ?? ''));
            $filters = $this->decodeFilters((string)($task['filter_params'] ?? ''));
            return (new ReportService())->exportDataset((string)$task['dataset'], (int)$task['user_id'], $selectedIds, $filters);
        } finally {
            Context::reset($previousContext);
        }
    }

    private function setTaskTenantContext(array $task): void
    {
        $tenantId = (int)($task['tenant_id'] ?? 0);
        $userId = (int)($task['user_id'] ?? 0);
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }
        if ($userId <= 0) {
            throw new BusinessException('导出任务用户上下文缺失');
        }

        Context::set(ContextKeys::CURRENT_TENANT_ID, $tenantId);
        Context::set(ContextKeys::CURRENT_MERCHANT_ID, $tenantId);
        Context::set(ContextKeys::CURRENT_USER_ID, $userId);
        Context::set(ContextKeys::CURRENT_IDENTITY_TYPE, 'merchant_user');
    }

    private function normalizeIds(array $selectedIds): array
    {
        return array_values(array_filter(array_map('intval', $selectedIds), static fn (int $id): bool => $id > 0));
    }

    private function normalizeFilters(array $filters): array
    {
        $result = [];
        foreach ($filters as $key => $value) {
            $key = trim((string)$key);
            if ($key === '' || $value === null) {
                continue;
            }
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            $result[$key] = $value;
        }
        return $result;
    }

    private function decodeSelectedIds(string $selectedIds): array
    {
        if ($selectedIds === '') {
            return [];
        }
        try {
            $rows = json_decode($selectedIds, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($rows)) {
            return [];
        }
        return $this->normalizeIds($rows);
    }

    private function decodeFilters(string $filters): array
    {
        if ($filters === '') {
            return [];
        }
        try {
            $rows = json_decode($filters, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($rows)) {
            return [];
        }
        return $this->normalizeFilters($rows);
    }

}
