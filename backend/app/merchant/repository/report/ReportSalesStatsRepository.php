<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\repository\support\TenantScopeFilter;

final class ReportSalesStatsRepository
{
    public function salesStats(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $detailAgg = PurchaseOrderItem::query()
            ->from('sales_order_items as soi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                $this->applyTenantToJoin($join, 'p', $tenantId);
            })
            ->selectRaw('soi.sales_order_id, COALESCE(SUM(COALESCE(NULLIF(p.sales_price, 0), soi.unit_price) * soi.quantity), 0) as detail_total_amount')
            ->groupBy('soi.sales_order_id');
        TenantScopeFilter::apply($detailAgg, 'soi.tenant_id');

        $purchaseAgg = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        TenantScopeFilter::apply($purchaseAgg);

        $shippingAgg = ShippingOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        TenantScopeFilter::apply($shippingAgg);

        $receivedAgg = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->join('receivables as r', function ($join) use ($tenantId): void {
                $join->on('r.id', '=', 'rp.receivable_id')->where('r.source_type', '=', 'SALES');
                $this->applyTenantToJoin($join, 'r', $tenantId);
            })
            ->whereNotIn('rp.receipt_type_code', ['REBATE', 'REFUND_TAX'])
            ->selectRaw('r.source_id as sales_order_id, COALESCE(SUM(rp.amount), 0) as received_total_amount')
            ->groupBy('r.source_id');
        TenantScopeFilter::apply($receivedAgg, 'rp.tenant_id');

        $query = PurchaseOrderItem::query()
            ->from('sales_order_items as soi')
            ->join('sales_orders as so', function ($join) use ($tenantId): void {
                $join->whereNull('so.dealer_store_id');
                $join->on('so.id', '=', 'soi.sales_order_id');
                $this->applyTenantToJoin($join, 'so', $tenantId);
            })
            ->leftJoinSub($detailAgg, 'da', 'da.sales_order_id', '=', 'so.id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->leftJoinSub($receivedAgg, 'ra', 'ra.sales_order_id', '=', 'so.id')
            ->leftJoin('quotations as q', function ($join) use ($tenantId): void {
                $join->on('q.id', '=', 'so.quotation_id');
                $this->applyTenantToJoin($join, 'q', $tenantId);
            })
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                $this->applyTenantToJoin($join, 'p', $tenantId);
            })
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                $this->applyTenantToJoin($join, 'c', $tenantId);
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'so.owner_user_id');
                $this->applyTenantToJoin($join, 'owner_user', $tenantId);
            })
            ->leftJoin('units as pu', function ($join) use ($tenantId): void {
                $join->on('pu.unit_name', '=', 'p.package_unit');
                $this->applyTenantToJoin($join, 'pu', $tenantId);
            })
            ->whereNull('so.deleted_at');
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        TenantScopeFilter::apply($query, 'so.tenant_id');
        $this->applySalesStatsFilters($query, $filters);

        $total = (int)(clone $query)->count('soi.id');
        $items = $query
            ->select([
                'soi.id',
                'so.id as sales_order_id',
                'so.sales_no',
                'c.customer_no',
                'c.name_zh as customer_name',
                'so.sales_status_code',
                'so.shipping_status',
                'so.payment_status',
                'so.order_date',
                'so.delivery_date',
                'so.trade_term_code',
                'so.currency_code',
                'so.receipt_method_code',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.transport_method_code',
                'so.other_fee_amount',
                'so.discount_amount',
                'so.final_amount',
                'so.maitou',
                'so.remark as sales_remark',
                'q.remark as quotation_remark',
                'so.updated_at',
                'da.detail_total_amount',
                'ra.received_total_amount',
                'poa.purchase_count',
                'sha.shipping_order_count',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.spec_zh',
                'p.spec_en',
                'p.hs_code',
                'p.remark as product_remark',
                'p.sales_price',
                'p.inner_qty',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'soi.quantity',
                'soi.unit_price',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->selectRaw("COALESCE(NULLIF(p.unit_code, ''), soi.unit_code, '') as unit_code")
            ->selectRaw("COALESCE(NULLIF(pu.unit_code, ''), p.package_unit, '') as package_unit")
            ->orderByRaw(LegacySortSql::numericCode('so.sales_no') . ' desc')
            ->orderBy('so.id', 'desc')
            ->orderByRaw(
                "COALESCE(NULLIF(soi.sku_no, ''), NULLIF(p.sku_no, ''), NULLIF(soi.product_no, ''), NULLIF(p.product_no, '')) asc"
            )
            ->orderBy('soi.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return [
            'items' => $this->decorateSalesStatsItems($items),
            'total' => $total,
        ];
    }

    public function applySalesStatsFilters(Builder $query, array $filters): void
    {
        $salesNo = trim((string)($filters['sales_no'] ?? ''));
        if ($salesNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $salesNo . '%');
        }

        $orderDate = trim((string)($filters['order_date'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('so.order_date', $orderDate);
        }

        $customerKeyword = trim((string)($filters['customer_keyword'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function (Builder $builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $orderStatus = trim((string)($filters['order_status'] ?? ''));
        if ($orderStatus !== '') {
            $this->applySalesOrderStatusFilter($query, $orderStatus);
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where(function (Builder $builder) use ($remark): void {
                $builder->where('q.remark', 'like', '%' . $remark . '%')
                    ->orWhere('so.remark', 'like', '%' . $remark . '%');
            });
        }

        $statusView = trim((string)($filters['status_view'] ?? ''));
        if ($statusView !== '' && strtoupper($statusView) !== 'ALL') {
            $this->applySalesStatusView($query, strtoupper($statusView));
        }

        $this->applyProductFilters($query, $filters, 'p');
        $this->applyOwnerNameFilter($query, $filters, 'owner_user', 'so.owner_user_id');
    }

    public function decorateSalesStatsItems(array $items): array
    {
        foreach ($items as &$item) {
            $salesPrice = Money::format($item['sales_price'] ?? '0');
            $unitPrice = Money::format($item['unit_price'] ?? '0');
            $quantity = (float)($item['quantity'] ?? 0);
            $displayUnitPrice = Money::gt($salesPrice, '0') ? $salesPrice : $unitPrice;
            $displayAmount = Money::mul($displayUnitPrice, (string)$quantity);
            $metrics = $this->caseMetrics($quantity, (float)($item['inner_qty'] ?? 0), $item);
            $receivedAmount = Money::format($item['received_total_amount'] ?? '0');
            $finalAmount = Money::format($item['final_amount'] ?? '0');

            $item['sales_status_code'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['payment_status'] ?? ''),
                (int)($item['purchase_count'] ?? 0),
                (int)($item['shipping_order_count'] ?? 0),
            );
            $item['sales_status_text'] = $item['sales_status_code'];
            $item['shipping_status_text'] = SalesOrder::shippingStatusText((string)($item['shipping_status'] ?? ''));
            $item['receipt_status_text'] = SalesOrder::receiptStatusText($this->receiptStatusByAmounts($receivedAmount, $finalAmount));
            $item['payment_status_text'] = $item['receipt_status_text'];
            $item['shipping_status'] = $item['shipping_status_text'];
            $item['receipt_status'] = $item['receipt_status_text'];
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员',
            );
            $item['updated_by_name'] = $item['created_by_name'];
            $item['other_fee_amount'] = $this->formatMoney($item['other_fee_amount'] ?? '0');
            $item['discount_amount'] = $this->formatMoney($item['discount_amount'] ?? '0');
            $item['detail_total_amount'] = $this->formatMoney($item['detail_total_amount'] ?? '0');
            $item['total_amount'] = $this->formatMoney($item['detail_total_amount'] ?? '0');
            $item['final_amount'] = $this->formatMoney($finalAmount);
            $item['received_total_amount'] = $this->formatMoney($receivedAmount);
            $item['sales_price'] = $this->formatMoney($salesPrice);
            $item['unit_price'] = $this->formatMoney($displayUnitPrice);
            $item['quantity'] = SalesOrder::formatNumber($quantity);
            $item['amount'] = $this->formatMoney($displayAmount);
            $item['inner_qty'] = SalesOrder::formatNumber((float)($item['inner_qty'] ?? 0));
            $item['volume_m3'] = SalesOrder::formatNumber((float)($item['volume_m3'] ?? 0));
            $item['gross_weight'] = SalesOrder::formatNumber((float)($item['gross_weight'] ?? 0));
            $item['net_weight'] = SalesOrder::formatNumber((float)($item['net_weight'] ?? 0));
            $item['case_qty'] = SalesOrder::formatNumber($metrics['case_qty']);
            $item['box_count'] = $item['case_qty'];
            $item['total_net_weight'] = SalesOrder::formatNumber($metrics['total_net_weight']);
            $item['total_gross_weight'] = SalesOrder::formatNumber($metrics['total_gross_weight']);
            $item['total_volume_m3'] = SalesOrder::formatNumber($metrics['total_volume_m3']);
            $salesRemark = trim((string)($item['sales_remark'] ?? ''));
            $item['remark'] = $salesRemark !== '' ? $salesRemark : '无';
        }
        unset($item);

        return $items;
    }

    public function formatMoney(mixed $amount, int $scale = 4): string
    {
        $text = rtrim(rtrim(Money::format($amount, $scale), '0'), '.');
        return $text === '' || $text === '-0' ? '0' : $text;
    }

    public function applyProductFilters(Builder $query, array $filters, string $productAlias): void
    {
        $productKeyword = trim((string)($filters['product_keyword'] ?? ''));
        if ($productKeyword !== '') {
            $query->where(function (Builder $builder) use ($productAlias, $productKeyword): void {
                $builder->where($productAlias . '.product_no', 'like', '%' . $productKeyword . '%')
                    ->orWhere($productAlias . '.sku_no', 'like', '%' . $productKeyword . '%');
            });
        }

        $productName = trim((string)($filters['product_name'] ?? ''));
        if ($productName !== '') {
            $query->where(function (Builder $builder) use ($productAlias, $productName): void {
                $builder->where($productAlias . '.name_zh', 'like', '%' . $productName . '%')
                    ->orWhere($productAlias . '.name_en', 'like', '%' . $productName . '%');
            });
        }

        $productSpec = trim((string)($filters['product_spec'] ?? ''));
        if ($productSpec !== '') {
            $query->where(function (Builder $builder) use ($productAlias, $productSpec): void {
                $builder->where($productAlias . '.spec_zh', 'like', '%' . $productSpec . '%')
                    ->orWhere($productAlias . '.spec_en', 'like', '%' . $productSpec . '%');
            });
        }

        $hsCode = trim((string)($filters['hs_code'] ?? ''));
        if ($hsCode !== '') {
            $query->where($productAlias . '.hs_code', 'like', '%' . $hsCode . '%');
        }

        $productRemark = trim((string)($filters['product_remark'] ?? ''));
        if ($productRemark !== '') {
            $query->where($productAlias . '.remark', 'like', '%' . $productRemark . '%');
        }
    }

    public function applyOwnerNameFilter(Builder $query, array $filters, string $ownerAlias, string $ownerIdColumn): void
    {
        $ownerName = trim((string)($filters['owner_name'] ?? ''));
        if ($ownerName === '') {
            return;
        }

        $matchesAdminFallback = mb_strpos('管理员', $ownerName) !== false || stripos('admin', $ownerName) !== false;
        $query->where(function (Builder $builder) use ($ownerAlias, $ownerIdColumn, $ownerName, $matchesAdminFallback): void {
            $builder->where($ownerAlias . '.nickname', 'like', '%' . $ownerName . '%')
                ->orWhere($ownerAlias . '.username', 'like', '%' . $ownerName . '%');
            if ($matchesAdminFallback) {
                $builder->orWhereNull($ownerIdColumn);
            }
        });
    }

    public function applySalesOrderStatusFilter(Builder $query, string $orderStatus): void
    {
        $normalized = trim($orderStatus);
        $statusView = match ($normalized) {
            '已下单' => 'ORDERED',
            '付预付款' => 'PREPAID',
            '已排货' => 'SCHEDULED',
            '已付尾款' => 'PAID',
            '运输中' => 'SHIPPING',
            '已收货' => 'RECEIVED',
            '已结束' => 'FINISHED',
            default => '',
        };
        if ($statusView !== '') {
            $this->applySalesStatusView($query, $statusView);
            return;
        }

        $query->where(function (Builder $builder) use ($normalized): void {
            $builder->where('so.sales_status_code', 'like', '%' . $normalized . '%')
                ->orWhere('so.shipping_status', 'like', '%' . $normalized . '%')
                ->orWhere('so.payment_status', 'like', '%' . $normalized . '%');
        });
    }

    public function applySalesStatusView(Builder $query, string $statusView): void
    {
        match ($statusView) {
            'ORDERED' => $query->where('so.sales_status_code', '<>', 'DONE')
                ->where('so.shipping_status', 'NOT_SHIPPED')
                ->where('so.payment_status', 'UNPAID'),
            'PREPAID' => $query->where('so.payment_status', 'PARTIAL')
                ->whereNotIn('so.shipping_status', ['SHIPPING', 'SHIPPED'])
                ->where('so.sales_status_code', '<>', 'DONE'),
            'SCHEDULED' => $query->whereRaw('COALESCE(sha.shipping_order_count, 0) > 0')
                ->where('so.payment_status', 'UNPAID')
                ->where('so.shipping_status', 'NOT_SHIPPED')
                ->where('so.sales_status_code', '<>', 'DONE'),
            'PAID' => $query->where('so.payment_status', 'PAID')
                ->whereNotIn('so.shipping_status', ['SHIPPING', 'SHIPPED'])
                ->where('so.sales_status_code', '<>', 'DONE'),
            'SHIPPING' => $query->where('so.shipping_status', 'SHIPPING')
                ->where('so.sales_status_code', '<>', 'DONE'),
            'RECEIVED' => $query->where('so.shipping_status', 'SHIPPED')
                ->where('so.sales_status_code', '<>', 'DONE'),
            'FINISHED' => $query->where('so.sales_status_code', 'DONE'),
            default => null,
        };
    }

    public function caseMetrics(float $quantity, float $innerQty, array $item): array
    {
        $caseQty = $innerQty > 0 ? round($quantity / $innerQty, 4) : 0.0;

        return [
            'case_qty' => $caseQty,
            'total_net_weight' => round($caseQty * (float)($item['net_weight'] ?? 0), 4),
            'total_gross_weight' => round($caseQty * (float)($item['gross_weight'] ?? 0), 4),
            'total_volume_m3' => round($caseQty * (float)($item['volume_m3'] ?? 0), 6),
        ];
    }

    public function receiptStatusByAmounts(string $receivedAmount, string $finalAmount): string
    {
        if (!Money::gt($receivedAmount, '0')) {
            return 'UNRECEIVED';
        }
        if (Money::gt($finalAmount, '0') && Money::cmp($receivedAmount, $finalAmount) >= 0) {
            return 'RECEIVED';
        }

        return 'PARTIAL';
    }

    public function applyTenantToJoin($join, string $alias, int $tenantId): void
    {
        if ($tenantId > 0) {
            $join->where($alias . '.tenant_id', '=', $tenantId);
        }
    }
}
