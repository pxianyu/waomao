<?php

declare(strict_types=1);

namespace app\merchant\service\shipping;

use app\exception\BusinessException;
use app\merchant\repository\shipping\ShippingRepository;
use app\merchant\service\report\ReportExportTaskService;

final class ShippingOrderMoreActionService
{
    /** 本导出入口单批处理的最大记录数。 */
    private const int EXPORT_MAX_LIMIT = 200;
    /** 导出时允许继承的列表筛选字段。 */
    private const array EXPORT_FILTER_KEYS = [
        'keyword',
        'consignment_date',
        'bill_key',
        'ship_key',
        'provider_key',
        'consignee_key',
        'remark_key',
        'status_view',
        'sortBy',
        'sortOrder',
    ];

    public function exportRange(array $input, ?array $allowedUserIds, int $currentUserId): array
    {
        if ($currentUserId <= 0) {
            throw new BusinessException('当前用户无效，无法创建导出任务');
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
        $ids = (new ShippingRepository())->idRange(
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

        return (new ReportExportTaskService())->createTask('shipping', $currentUserId, $ids);
    }
}
