<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\report\ReportExportTaskService;
use app\merchant\service\report\ReportService;
use app\merchant\support\report\ReportPageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;

final class ReportController extends BaseController
{
    /**
     * 获取统计明细页面结构。
     */
    public function detailMeta(Request $request, string $slug): Response
    {
        $meta = ReportPageRegistry::metaBySlug($slug);
        $searchFields = array_values(array_filter(array_map(static function (array $field): array {
            $key = trim((string)($field['key'] ?? ''));
            $label = trim((string)($field['label'] ?? ''));
            if ($key === '' || $label === '') {
                return [];
            }

            return [
                'key' => $key,
                'label' => $label,
                'type' => $key === 'filter_date' ? 'daterange' : (str_contains($key, 'date') ? 'date' : (string)($field['type'] ?? 'text')),
                'options' => array_values(array_map('strval', (array)($field['options'] ?? []))),
            ];
        }, (array)($meta['filters'] ?? []))));

        return $this->success([
            'title' => (string)($meta['title'] ?? '明细统计'),
            'searchFields' => $searchFields,
            'columns' => $this->pageColumns((array)($meta['columns'] ?? []), []),
        ]);
    }

    /**
     * 获取统计明细列表。
     */
    public function detailList(Request $request, string $slug): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $filters = $this->detailFilters($request, $slug);
        $service = new ReportService();
        $result = match ($slug) {
            'procurement-details' => $service->purchaseStats(
                $pageQuery,
                CurrentUserContext::userId(),
                $filters
            ),
            'quotation-details' => $service->quotationStats(
                $pageQuery,
                CurrentUserContext::userId(),
                $filters
            ),
            'sales-details' => $service->salesStats(
                $pageQuery,
                CurrentUserContext::userId(),
                $filters
            ),
            'shipping-details' => $service->shippingStats(
                $pageQuery,
                CurrentUserContext::userId(),
                $filters
            ),
            'employee-performance' => $service->employeePerformance(
                $pageQuery,
                CurrentUserContext::userId(),
                $filters
            ),
            default => ['items' => [], 'total' => 0],
        };

        if (isset($result['summary']) && is_array($result['summary'])) {
            return $this->success([
                'records' => $result['items'] ?? [],
                'current' => $pageQuery->page,
                'size' => $pageQuery->limit,
                'total' => (int)($result['total'] ?? 0),
                'summary' => $result['summary'],
            ]);
        }

        return $this->paginated($result['items'] ?? [], (int)($result['total'] ?? 0), $pageQuery);
    }

    /**
     * 创建统计全部导出任务。
     */
    public function exportAll(Request $request, string $slug): Response
    {
        return $this->success((new ReportExportTaskService())->createTask(
            $this->datasetBySlug($slug),
            CurrentUserContext::userId(),
            [],
            $this->detailFilters($request, $slug)
        ), '导出任务已创建');
    }

    /**
     * 创建统计选中导出任务。
     */
    public function exportSelected(Request $request, string $slug): Response
    {
        $ids = trim((string)$request->input('ids', ''));
        $ids = $ids === '' ? [] : array_values(array_filter(
            array_map('intval', preg_split('/[,\s]+/', $ids) ?: []),
            static fn (int $id): bool => $id > 0
        ));
        if ($ids === []) {
            throw new BusinessException('请选择要导出的记录');
        }

        return $this->success((new ReportExportTaskService())->createTask(
            $this->datasetBySlug($slug),
            CurrentUserContext::userId(),
            $ids,
            []
        ), '导出任务已创建');
    }

    /**
     * 获取统计导出任务列表。
     */
    public function exportTasks(Request $request, string $slug): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ReportExportTaskService())->taskPage($pageQuery, CurrentUserContext::userId(), [
            'dataset' => $this->datasetBySlug($slug),
            'status' => trim((string)$request->input('status', '')),
        ]);

        return $this->paginated($result['items'] ?? [], (int)($result['total'] ?? 0), $pageQuery);
    }

    /**
     * 重试统计导出任务。
     */
    public function retryExportTask(Request $request, string $slug): Response
    {
        $taskId = (int)$request->input('task_id', 0);
        $this->exportTaskForSlug($taskId, $slug);

        return $this->success((new ReportExportTaskService())->retry($taskId, CurrentUserContext::userId()), '导出任务已重新提交');
    }

    /**
     * 下载统计导出任务文件。
     */
    public function downloadExportTask(Request $request, string $slug): Response
    {
        try {
            $task = $this->exportTaskForSlug((int)$request->input('task_id', 0), $slug);
            return $this->exportTaskFileResponse($task);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    private function detailFilters(Request $request, string $slug): array
    {
        $meta = ReportPageRegistry::metaBySlug($slug);
        $filters = [];
        foreach ((array)($meta['filters'] ?? []) as $field) {
            $key = trim((string)($field['key'] ?? ''));
            if ($key === '') {
                continue;
            }

            $filters[$key] = trim((string)$request->input($key, ''));
        }

        return $filters;
    }

    private function exportTaskForSlug(int $taskId, string $slug): array
    {
        $task = (new ReportExportTaskService())->taskDetail($taskId, CurrentUserContext::userId());
        if ((string)($task['dataset'] ?? '') !== $this->datasetBySlug($slug)) {
            throw new BusinessException('导出任务不属于当前统计页');
        }

        return $task;
    }

    private function datasetBySlug(string $slug): string
    {
        return match ($slug) {
            'procurement-details' => 'purchase_stats',
            'quotation-details' => 'quotation_stats',
            'sales-details' => 'sales_stats',
            'shipping-details' => 'shipping_stats',
            'employee-performance' => 'employee_stats',
            default => throw new BusinessException('不支持的统计页面'),
        };
    }

}
