<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\Quotation;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;

final class SalesOrderVisibilityService
{
    public function assertSalesOrderVisible(int $salesOrderId, ?array $allowedUserIds): void
    {
        if ($salesOrderId <= 0) {
            return;
        }

        $this->assertSalesOrdersVisible([$salesOrderId], $allowedUserIds);
    }

    public function assertSalesOrdersVisible(array $ids, ?array $allowedUserIds): void
    {
        if ($ids === []) {
            return;
        }

        $query = SalesOrder::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $visibleCount = (int)$query->whereIn('id', $ids)->count();
        if ($visibleCount !== count($ids)) {
            throw new BusinessException('销售订单不存在');
        }
    }

    public function assertQuotationVisible(int $quotationId, ?array $allowedUserIds): void
    {
        if ($quotationId <= 0) {
            return;
        }

        $query = Quotation::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        if (!$query->where('id', $quotationId)->exists()) {
            throw new BusinessException('报价单不存在');
        }
    }

    public function assertCustomerVisible(int $customerId, ?array $allowedUserIds): void
    {
        if ($customerId <= 0) {
            return;
        }

        $query = Customer::queryNotDeleted('c');
        DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');
        if (!$query->where('c.id', $customerId)->exists()) {
            throw new BusinessException('客户不存在');
        }
    }

    public function assertProductsVisible(array $items, ?array $allowedUserIds): void
    {
        $productIds = array_values(array_unique(array_filter(
            array_map(static fn (array $item): int => (int)($item['product_id'] ?? 0), $items),
            static fn (int $id): bool => $id > 0
        )));
        if ($productIds === []) {
            return;
        }

        $query = Product::queryListBase()->whereIn('p.id', $productIds);
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
        $visibleCount = (int)$query->distinct('p.id')->count('p.id');
        if ($visibleCount !== count($productIds)) {
            throw new BusinessException('存在无效产品');
        }
    }
}
