<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\Quotation;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;

final class ReportDatasetRepository
{
    public function datasetRows(string $dataset, ?array $allowedUserIds = null, array $filters = []): array
    {
        return match ($dataset) {
            'purchase' => $this->datasetPurchaseRows($allowedUserIds),
            'purchase_stats' => $this->datasetPurchaseStatsRows($allowedUserIds, $filters),
            'quotation' => $this->datasetQuotationRows($allowedUserIds),
            'sales' => $this->datasetSalesRows($allowedUserIds),
            'shipping' => $this->datasetShippingRows($allowedUserIds),
            'employee' => $this->datasetEmployeeRows($allowedUserIds),
            'quotation_stats' => $this->datasetQuotationStatsRows($allowedUserIds, $filters),
            'sales_stats' => $this->datasetSalesStatsRows($allowedUserIds, $filters),
            'shipping_stats' => $this->datasetShippingStatsRows($allowedUserIds, $filters),
            'employee_stats' => $this->datasetEmployeeStatsRows($allowedUserIds, $filters),
            default => [],
        };
    }

    public function datasetPurchaseRows(?array $allowedUserIds): array
    {
        $query = PurchaseOrder::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');

        return $query->limit(500)->get()->toArray();
    }

    public function datasetPurchaseStatsRows(?array $allowedUserIds, array $filters): array
    {
        return (new ReportPurchaseStatsRepository())->purchaseStats(new PaginationDTO(1, 5000, 'id', 'asc'), $allowedUserIds, $filters)['items'];
    }

    public function datasetQuotationRows(?array $allowedUserIds): array
    {
        $query = Quotation::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');

        return $query->limit(500)->get()->toArray();
    }

    public function datasetSalesRows(?array $allowedUserIds): array
    {
        $query = SalesOrder::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');

        return $query->limit(500)->get()->toArray();
    }

    public function datasetShippingRows(?array $allowedUserIds): array
    {
        $query = ShippingOrder::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');

        return $query->limit(500)->get()->toArray();
    }

    public function datasetEmployeeRows(?array $allowedUserIds): array
    {
        $query = SalesOrder::queryNotDeleted('so')
            ->selectRaw('so.owner_user_id, COUNT(so.id) as order_count, SUM(so.final_amount) as sales_amount')
            ->groupBy('so.owner_user_id');
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');

        return $query->limit(500)->get()->toArray();
    }

    public function datasetQuotationStatsRows(?array $allowedUserIds, array $filters): array
    {
        return (new ReportQuotationStatsRepository())->quotationStats(new PaginationDTO(1, 5000, 'id', 'asc'), $allowedUserIds, $filters)['items'];
    }

    public function datasetSalesStatsRows(?array $allowedUserIds, array $filters): array
    {
        return (new ReportSalesStatsRepository())->salesStats(new PaginationDTO(1, 5000, 'id', 'asc'), $allowedUserIds, $filters)['items'];
    }

    public function datasetShippingStatsRows(?array $allowedUserIds, array $filters): array
    {
        return (new ReportShippingStatsRepository())->shippingStats(new PaginationDTO(1, 5000, 'id', 'asc'), $allowedUserIds, $filters)['items'];
    }

    public function datasetEmployeeStatsRows(?array $allowedUserIds, array $filters): array
    {
        return (new ReportEmployeePerformanceRepository())->employeePerformance(new PaginationDTO(1, 5000, 'id', 'asc'), $allowedUserIds, $filters)['items'];
    }
}
