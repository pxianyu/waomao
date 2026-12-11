<?php

declare(strict_types=1);

namespace app\merchant\repository\procurement;

use app\dto\PaginationDTO;
use app\service\Money;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class ProcurementRepository
{
    /** 待处理采购需求的列表状态。 */
    private const string STATUS_PENDING = 'PENDING';
    /** 已处理采购需求的列表状态。 */
    private const string STATUS_COMPLETED = 'DONE';
    /** 归入已结束采购订单的状态值。 */
    private const array FINISHED_PURCHASE_STATUS_CODES = ['FINISHED', 'CLOSED'];
    /** 已结束采购订单的统一显示名称。 */
    private const string FINISHED_PURCHASE_STATUS_TEXT = '已结束';
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array PENDING_PURCHASE_SORT_COLUMNS = [
        'sales_no' => 'so.sales_no',
        'receipt_status_text' => 'so.receipt_status',
        'order_date' => 'so.order_date',
        'delivery_date' => 'so.delivery_date',
    ];
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array PURCHASE_ORDER_SORT_COLUMNS = [
        'sales_no' => 'so.sales_no',
        'supplier_name' => 's.name',
        'purchase_status_text' => 'po.purchase_status_code',
        'order_date' => 'po.order_date',
        'payment_status_text' => 'po.paid_amount',
        'other_fee_amount' => 'po.other_fee_amount',
        'expected_delivery_date' => 'po.expected_delivery_date',
        'discount_amount' => 'po.discount_amount',
        'detail_amount' => 'poi.detail_amount',
        'total_amount' => 'po.total_amount',
        'created_at' => 'po.created_at',
    ];

    public function pendingSalesOrderPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $filters = $this->normalizePendingPurchaseFilters($filters);
        $query = $this->pendingSalesOrderQuery($allowedUserIds);
        $this->applyPendingPurchaseFilters($query, $filters);

        $total = (int)(clone $query)->count('so.id');
        if ($total <= 0) {
            return ['items' => [], 'total' => 0];
        }

        $this->applyPendingPurchaseSort($query, $pageQuery);
        $items = $query->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                'so.id',
                'so.sales_no',
                'so.order_date',
                'so.delivery_date',
                'so.receipt_status',
                'so.sales_status_code',
                'so.shipping_status',
                'so.payment_status',
                'c.customer_no',
                'c.name_zh as customer_name',
                'owner_user.nickname as created_by_nickname',
                'owner_user.username as created_by_username',
                'soi.total_qty',
                'poa.purchase_count',
                'poa.purchased_qty',
                'sha.shipping_order_count',
            ])
            ->toArray();

        return [
            'items' => array_map(fn (array $item): array => $this->formatPendingSalesOrderRow($item), $items),
            'total' => $total,
        ];
    }

    public function purchaseOrderPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = PurchaseOrder::queryListPage($filters, $allowedUserIds);
        $total = (int)(clone $query)->count('po.id');
        $this->applyPurchaseOrderSort($query, $pageQuery);
        $items = $query
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        foreach ($items as &$item) {
            $item['purchase_status_text'] = PurchaseOrder::purchaseStatusText((string)($item['purchase_status_code'] ?? ''));
            $item['payment_status_text'] = PurchaseOrder::paymentStatusText($item['paid_amount'] ?? '0', $item['total_amount'] ?? '0');
            $item['product_summary'] = PurchaseOrder::productSummaryText(
                (float)($item['total_qty'] ?? 0),
                (int)($item['item_count'] ?? 0)
            );
            $item['detail_amount'] = PurchaseOrder::formatMoney($item['detail_amount'] ?? '0');
            $item['total_amount'] = PurchaseOrder::formatMoney($item['total_amount'] ?? '0');
            $item['other_fee_amount'] = PurchaseOrder::formatMoney($item['other_fee_amount'] ?? '0');
            $item['discount_amount'] = PurchaseOrder::formatMoney($item['discount_amount'] ?? '0');
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['created_by_name'] ?? ''),
                (string)($item['created_by_username'] ?? ''),
                '管理员'
            );
        }
        unset($item);

        return ['items' => $items, 'total' => $total];
    }

    private function applyPurchaseOrderSort($query, PaginationDTO $pageQuery): void
    {
        $sortBy = trim((string)$pageQuery->sortBy);
        $sortOrder = strtolower((string)$pageQuery->sortOrder) === 'asc' ? 'asc' : 'desc';
        if ($sortBy === '') {
            $query->orderByRaw(LegacySortSql::numericCode('po.purchase_no') . " {$sortOrder}");
            return;
        }

        if ($sortBy === 'created_by_name') {
            $query->orderByRaw("COALESCE(NULLIF(owner_user.nickname, ''), owner_user.username, '管理员') " . $sortOrder);
            return;
        }

        $query->orderBy(self::PURCHASE_ORDER_SORT_COLUMNS[$sortBy] ?? 'po.id', $sortOrder);
    }

    public function boardStats(?array $allowedUserIds = null): array
    {
        $base = PurchaseOrder::queryNotDeleted('po');
        DataScopeFilter::apply($base, $allowedUserIds, 'po.owner_user_id');

        return [
            'total_orders' => (int)(clone $base)->count('po.id'),
            'pending_orders' => (int)(clone $base)
                ->where('po.purchase_status_code', self::STATUS_PENDING)
                ->count('po.id'),
            'completed_orders' => (int)(clone $base)
                ->where('po.purchase_status_code', self::STATUS_COMPLETED)
                ->count('po.id'),
            'total_amount' => Money::format((clone $base)->sum('po.total_amount')),
        ];
    }

    private function pendingSalesOrderQuery(?array $allowedUserIds = null)
    {
        $salesItemAgg = SalesOrderItem::query()
            ->from('sales_order_items as soi')
            ->selectRaw('soi.sales_order_id, SUM(COALESCE(soi.quantity, 0)) as total_qty')
            ->groupBy('soi.sales_order_id');
        $purchaseAgg = Db::table('purchase_orders as po')
            ->leftJoin('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->whereNull('po.deleted_at')
            ->whereRaw(
                "UPPER(TRIM(COALESCE(po.purchase_status_code, ''))) NOT IN (?, ?) AND TRIM(COALESCE(po.purchase_status_code, '')) <> ?",
                [self::FINISHED_PURCHASE_STATUS_CODES[0], self::FINISHED_PURCHASE_STATUS_CODES[1], self::FINISHED_PURCHASE_STATUS_TEXT]
            )
            ->selectRaw('po.sales_order_id, COUNT(DISTINCT po.id) as purchase_count, SUM(COALESCE(poi.quantity, 0)) as purchased_qty')
            ->groupBy('po.sales_order_id');
        TenantScopeFilter::apply($purchaseAgg, 'po.tenant_id');
        $allPurchaseAgg = Db::table('purchase_orders as po')
            ->leftJoin('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->whereNull('po.deleted_at')
            ->selectRaw('po.sales_order_id, COUNT(DISTINCT po.id) as all_purchase_count, SUM(COALESCE(poi.quantity, 0)) as all_purchased_qty')
            ->groupBy('po.sales_order_id');
        TenantScopeFilter::apply($allPurchaseAgg, 'po.tenant_id');
        $shippingAgg = ShippingOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');

        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoinSub($salesItemAgg, 'soi', 'soi.sales_order_id', '=', 'so.id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($allPurchaseAgg, 'poa_all', 'poa_all.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->where(function ($builder): void {
                $builder->whereRaw('COALESCE(poa_all.all_purchase_count, 0) = 0')
                    ->orWhereRaw('COALESCE(soi.total_qty, 0) > COALESCE(poa_all.all_purchased_qty, 0)');
            });
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');

        return $query;
    }

    private function normalizePendingPurchaseFilters(array $filters): array
    {
        return [
            'bianhao' => trim((string)($filters['bianhao'] ?? '')),
            'djdate' => trim((string)($filters['djdate'] ?? '')),
            'custom_key' => trim((string)($filters['custom_key'] ?? '')),
            'purchase_status' => trim((string)($filters['purchase_status'] ?? '')),
        ];
    }

    private function applyPendingPurchaseFilters($query, array $filters): void
    {
        if ($filters['bianhao'] !== '') {
            $query->where('so.sales_no', 'like', '%' . $filters['bianhao'] . '%');
        }
        if ($filters['djdate'] !== '') {
            $query->where('so.order_date', 'like', $filters['djdate'] . '%');
        }
        if ($filters['custom_key'] !== '') {
            $query->where(function ($builder) use ($filters): void {
                $builder->where('c.customer_no', 'like', '%' . $filters['custom_key'] . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $filters['custom_key'] . '%')
                    ->orWhere('c.name_en', 'like', '%' . $filters['custom_key'] . '%');
            });
        }
        if ($filters['purchase_status'] !== '') {
            $this->applyPendingPurchaseStatusFilter($query, $filters['purchase_status']);
        }
    }

    private function applyPendingPurchaseStatusFilter($query, string $status): void
    {
        if ($status === '未采购') {
            $query->where(function ($builder): void {
                $builder->whereRaw('COALESCE(poa.purchase_count, 0) = 0')
                    ->orWhereRaw('COALESCE(poa.purchased_qty, 0) <= 0');
            });
            return;
        }
        if ($status === '部分采购') {
            $query->whereRaw('COALESCE(poa.purchased_qty, 0) > 0')
                ->whereRaw('COALESCE(poa.purchased_qty, 0) < COALESCE(soi.total_qty, 0)');
            return;
        }
        if (in_array($status, ['全部采购', '已采购'], true)) {
            $query->whereRaw('COALESCE(poa.purchase_count, 0) > 0')
                ->whereRaw('COALESCE(poa.purchased_qty, 0) >= COALESCE(soi.total_qty, 0)');
            return;
        }
        if ($status === '已下单') {
            $query->whereRaw('COALESCE(poa.purchase_count, 0) > 0')
                ->whereRaw('COALESCE(poa.purchased_qty, 0) <= 0');
        }
    }

    private function applyPendingPurchaseSort($query, PaginationDTO $pageQuery): void
    {
        $sortBy = trim((string)$pageQuery->sortBy);
        $sortOrder = strtolower((string)$pageQuery->sortOrder) === 'asc' ? 'asc' : 'desc';
        if ($sortBy === '') {
            $query->orderByRaw(LegacySortSql::numericCode('so.sales_no') . " {$sortOrder}");
            return;
        }
        if ($sortBy === 'sales_status_text') {
            $query->orderByRaw($this->pendingOrderStageSortSql() . ' ' . $sortOrder);
            return;
        }
        if ($sortBy === 'created_by_name') {
            $query->orderByRaw("COALESCE(NULLIF(owner_user.nickname, ''), owner_user.username, '管理员') " . $sortOrder);
            return;
        }

        $query->orderBy(self::PENDING_PURCHASE_SORT_COLUMNS[$sortBy] ?? 'so.id', $sortOrder);
    }

    private function pendingOrderStageSortSql(): string
    {
        return "CASE
            WHEN UPPER(TRIM(COALESCE(so.sales_status_code, ''))) = 'DONE' THEN '已结束'
            WHEN UPPER(TRIM(COALESCE(so.shipping_status, ''))) = 'SHIPPED' THEN '已收货'
            WHEN UPPER(TRIM(COALESCE(so.shipping_status, ''))) = 'SHIPPING' THEN '运输中'
            WHEN UPPER(TRIM(COALESCE(so.shipping_status, ''))) = 'PARTIAL' AND UPPER(TRIM(COALESCE(so.payment_status, ''))) = 'PAID' THEN '运输中'
            WHEN UPPER(TRIM(COALESCE(so.payment_status, ''))) = 'PAID' THEN '已付尾款'
            WHEN UPPER(TRIM(COALESCE(so.payment_status, ''))) = 'PARTIAL' THEN '付预付款'
            WHEN COALESCE(sha.shipping_order_count, 0) > 0 THEN '已排货'
            WHEN COALESCE(poa.purchase_count, 0) > 0 THEN '已下单'
            ELSE '已下单'
        END";
    }

    private function formatPendingSalesOrderRow(array $item): array
    {
        $totalQty = (float)($item['total_qty'] ?? 0);
        $purchasedQty = (float)($item['purchased_qty'] ?? 0);
        $purchaseCount = (int)($item['purchase_count'] ?? 0);
        $shippingOrderCount = (int)($item['shipping_order_count'] ?? 0);

        $item['procurement_status_text'] = SalesOrder::procurementStatusText($purchaseCount, $purchasedQty, $totalQty);
        $item['product_total_qty'] = (int)round($totalQty);
        $item['purchased_total_qty'] = (int)round($purchasedQty);
        $item['pending_total_qty'] = max(0, (int)round($totalQty - $purchasedQty));
        $item['sales_status_text'] = SalesOrder::orderStageText(
            (string)($item['sales_status_code'] ?? ''),
            (string)($item['shipping_status'] ?? ''),
            (string)($item['payment_status'] ?? ''),
            $purchaseCount,
            $shippingOrderCount
        );
        $item['receipt_status_text'] = SalesOrder::receiptStatusText((string)($item['receipt_status'] ?? ''));
        $item['created_by_name'] = SalesOrder::displayName(
            (string)($item['created_by_nickname'] ?? ''),
            (string)($item['created_by_username'] ?? ''),
            '管理员'
        );
        $item['operation_text'] = '单一采购 批量采购';

        return $item;
    }
}
