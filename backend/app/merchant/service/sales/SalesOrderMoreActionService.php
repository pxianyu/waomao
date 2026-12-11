<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\merchant\repository\sales\SalesOrderRepository;
use app\merchant\service\report\ReportExportTaskService;

final class SalesOrderMoreActionService
{
    /** 本导出入口单批处理的最大记录数。 */
    private const int EXPORT_MAX_LIMIT = 200;
    /** 导出时允许继承的列表筛选字段。 */
    private const array EXPORT_FILTER_KEYS = [
        'bianhao',
        'custom_key',
        'djdate',
        'riqi1',
        'riqi2',
        'owner_name',
        'sales_status_text',
        'receipt_status_text',
        'shipping_status_text',
        'procurement_status_text',
        'delivery_date',
        'trade_term_code',
        'currency_code',
        'receipt_method_code',
        'loading_port_code',
        'destination_port_code',
        'transport_method_code',
        'shuxing1',
        'shuxing2',
        'shuxing3',
        'shuxing4',
        'shuxing5',
        'shuxing6',
        'shuxing7',
        'shuxing8',
        'shuxing9',
        'shuxing10',
        'maitou',
        'remark',
        'status_view',
        'sortBy',
        'sortOrder',
    ];

    public function exportRange(array $input, ?array $allowedUserIds, int $currentUserId): array
    {
        if ($currentUserId <= 0) {
            throw new BusinessException('当前用户无效，无法创建导出任务');
        }

        $selectedIds = array_values(array_unique(array_filter(
            array_map('intval', (array)($input['ids'] ?? [])),
            static fn (int $id): bool => $id > 0
        )));
        if ($selectedIds !== []) {
            if (count($selectedIds) > self::EXPORT_MAX_LIMIT) {
                throw new BusinessException('一次最多导出 200 条，请分批导出');
            }

            return (new ReportExportTaskService())->createTask('sales', $currentUserId, $selectedIds);
        }

        $start = (int)($input['num1'] ?? 0);
        $end = (int)($input['num2'] ?? 0);

        if ($start <= 0) {
            throw new BusinessException('起始条不能为空 !');
        }
        if ($end <= 0) {
            throw new BusinessException('结束条不能为空 !');
        }
        if ($end < $start) {
            throw new BusinessException('结束条不能小于开始条数 !');
        }

        $length = $end - $start + 1;
        if ($length > self::EXPORT_MAX_LIMIT) {
            throw new BusinessException('超出最大导出数量,请分批次导出 !');
        }

        $filters = [];
        foreach (self::EXPORT_FILTER_KEYS as $key) {
            $value = trim((string)($input[$key] ?? ''));
            if ($value !== '') {
                $filters[$key] = $value;
            }
        }
        $ids = (new SalesOrderRepository())->idRange(
            $filters,
            $allowedUserIds,
            $start - 1,
            $length,
            $filters['sortBy'] ?? null,
            $filters['sortOrder'] ?? 'desc'
        );

        if ($ids === []) {
            throw new BusinessException('当前范围内没有可导出的记录');
        }

        return (new ReportExportTaskService())->createTask('sales', $currentUserId, $ids);
    }
}
