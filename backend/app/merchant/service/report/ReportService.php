<?php

declare(strict_types=1);

namespace app\merchant\service\report;

use app\service\ExcelService;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\repository\report\ReportDatasetRepository;
use app\merchant\repository\report\ReportEmployeePerformanceRepository;
use app\merchant\repository\report\ReportPurchaseStatsRepository;
use app\merchant\repository\report\ReportQuotationStatsRepository;
use app\merchant\repository\report\ReportSalesStatsRepository;
use app\merchant\repository\report\ReportShippingStatsRepository;
use app\merchant\repository\support\TenantScopeFilter;

class ReportService extends BaseService
{
    /** 采购统计查询与操作使用的商户权限。 */
    private const string PAGE_PURCHASE_STATS = 'waimao.page.tongji_yw_caigoudingdan_list';
    /** 报价统计查询与操作使用的商户权限。 */
    private const string PAGE_QUOTATION_STATS = 'waimao.page.tongji_yw_baojiadan_list';
    /** 销售统计查询与操作使用的商户权限。 */
    private const string PAGE_SALES_STATS = 'waimao.page.tongji_yw_xiaoshoudingdan_list';
    /** 出运统计查询与操作使用的商户权限。 */
    private const string PAGE_SHIPPING_STATS = 'waimao.page.tongji_yw_xiaoshouchuyun_list';
    /** 员工业绩查询与操作使用的商户权限。 */
    private const string PAGE_EMPLOYEE_STATS = 'waimao.page.tongji_yuangong_yeji_list';

    /** 报表数据集对应的数据访问权限。 */
    private const array DATASET_PAGE_MARKS = [
        'purchase_stats' => self::PAGE_PURCHASE_STATS,
        'quotation_stats' => self::PAGE_QUOTATION_STATS,
        'sales_stats' => self::PAGE_SALES_STATS,
        'shipping_stats' => self::PAGE_SHIPPING_STATS,
        'employee_stats' => self::PAGE_EMPLOYEE_STATS,
        'purchase' => self::PAGE_PURCHASE_STATS,
        'quotation' => self::PAGE_QUOTATION_STATS,
        'sales' => self::PAGE_SALES_STATS,
        'shipping' => self::PAGE_SHIPPING_STATS,
        'employee' => self::PAGE_EMPLOYEE_STATS,
    ];

    public function purchaseStats(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ReportPurchaseStatsRepository())->purchaseStats(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_PURCHASE_STATS),
            $filters
        );
    }

    public function quotationStats(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ReportQuotationStatsRepository())->quotationStats(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_QUOTATION_STATS),
            $filters
        );
    }

    public function salesStats(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ReportSalesStatsRepository())->salesStats(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_STATS),
            $filters
        );
    }

    public function shippingStats(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ReportShippingStatsRepository())->shippingStats(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_STATS),
            $filters
        );
    }

    public function employeePerformance(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ReportEmployeePerformanceRepository())->employeePerformance(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_EMPLOYEE_STATS),
            $filters
        );
    }

    public function exportDataset(string $dataset, int $currentUserId, array $selectedIds = [], array $filters = []): array
    {
        $rows = (new ReportDatasetRepository())->datasetRows(
            $dataset,
            $this->dataScopeUserIds($currentUserId, self::DATASET_PAGE_MARKS[$dataset] ?? null),
            $filters
        );
        if ($selectedIds !== []) {
            $idSet = array_flip(array_map('intval', $selectedIds));
            $rows = array_values(array_filter($rows, static fn (array $row): bool => isset($idSet[(int)($row['id'] ?? 0)])));
        }

        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        $dir = runtime_path() . '/exports/report/tenant_' . $tenantId;
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导出目录创建失败');
        }

        $file = $dir . '/' . $dataset . '_' . date('YmdHis') . '.csv';
        ExcelService::csv($rows === [] ? [] : array_keys($rows[0]), $rows, $file);

        return ['file' => $file, 'count' => count($rows)];
    }

}
