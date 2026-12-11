<?php

declare(strict_types=1);

namespace app\merchant\repository\shipping;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\ShippingOrderItem;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class ShippingRepository
{
    /** 系统生成出运单编号的前缀。 */
    private const string SHIPPING_PREFIX = 'CY';
    /** 出运单编号末尾随机数的最大值。 */
    private const int RANDOM_MAX = 99;
    /** 出运单随机编号后缀的补零宽度。 */
    private const int RANDOM_PAD = 2;

    public function pendingSalesOrderPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = ShippingOrder::queryPendingSalesOrderPage($filters, $allowedUserIds);
        $total = (int)(clone $query)->count('so.id');
        $this->applyPendingSort($query, $pageQuery);
        $items = $query
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                'so.id',
                'so.sales_no',
                'so.customer_id',
                'so.order_date',
                'so.delivery_date',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.maitou',
                'so.shipping_status',
                'so.sales_status_code',
                'so.payment_status',
                'si.total_qty',
                'si.item_count',
                'po.purchase_count',
                'sha.shipping_order_count',
                'shi.shipped_qty',
                'c.name_zh as customer_name',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->toArray();

        return ['items' => $this->pendingRows($items), 'total' => $total];
    }

    private function applyPendingSort($query, PaginationDTO $pageQuery): void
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
        $query->orderBy($this->pendingSortColumn($sortBy), $sortOrder);
    }

    public function shippingOrderPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = ShippingOrder::queryListPage($filters, $allowedUserIds);
        $total = (int)(clone $query)->count('sho.id');
        $items = $query
            ->orderBy($this->listSortColumn($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                'sho.id',
                'sho.shipping_no',
                'sho.sales_order_id',
                'sho.service_provider_id',
                'sho.order_date',
                'sho.export_company',
                'sho.export_company_contact',
                'sho.export_company_phone',
                'sho.export_company_email',
                'sho.export_company_address',
                'sho.consignee_company',
                'sho.consignee_contact',
                'sho.consignee_phone',
                'sho.consignee_email',
                'sho.consignee_address',
                'sho.ship_name',
                'sho.voyage_no',
                'sho.container_no',
                'sho.seal_no',
                'sho.customs_declaration_no',
                'sho.bill_of_lading_no',
                'sho.logistics_no',
                'sho.inspection_date',
                'sho.consignment_date',
                'sho.etd',
                'sho.eta',
                'sho.container_loaded_at',
                'sho.actual_departure_date',
                'sho.shuxing1',
                'sho.shuxing2',
                'sho.shuxing3',
                'sho.shuxing4',
                'sho.shuxing5',
                'sho.shuxing6',
                'sho.shuxing7',
                'sho.shuxing8',
                'sho.shuxing9',
                'sho.shuxing10',
                'sho.remark',
                'sho.status',
                'sho.created_at',
                'sho.updated_at',
                'so.sales_no',
                'sp.provider_no as service_provider_no',
                'sp.name as service_provider_name',
                'sp.contact_name as service_provider_contact',
                'sp.phone as service_provider_phone',
                'sp.address as service_provider_address',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
                'agg.total_qty',
                'agg.item_count',
            ])
            ->toArray();

        return ['items' => $this->listRows($items), 'total' => $total];
    }

    public function idRange(array $filters, ?array $allowedUserIds, int $offset, int $limit, ?string $sortBy = null, string $sortOrder = 'desc'): array
    {
        if ($limit <= 0) {
            return [];
        }

        $order = strtolower(trim($sortOrder)) === 'asc' ? 'asc' : 'desc';

        return ShippingOrder::queryListPage($filters, $allowedUserIds)
            ->orderBy($this->listSortColumn($sortBy), $order)
            ->offset(max(0, $offset))
            ->limit($limit)
            ->get(['sho.id as id'])
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->all();
    }

    public function createFromSalesOrder(int $salesOrderId, ?array $allowedUserIds = null): array
    {
        return Db::transaction(function () use ($salesOrderId, $allowedUserIds): array {
            $order = $this->findSalesOrder($salesOrderId, $allowedUserIds);
            $rows = SalesOrderItem::queryShippingFormRowsBySalesOrderId($salesOrderId)->get()->toArray();
            if ($rows === []) {
                throw new BusinessException('销售订单无产品明细');
            }

            $items = $this->fullRemainingItems($rows);
            if ($items === []) {
                throw new BusinessException('销售订单已全部出运');
            }

            $now = ShippingOrder::nowString();
            $shippingOrder = ShippingOrder::query()->create(TenantScopeFilter::fill([
                'shipping_no' => $this->generateShippingNo(),
                'sales_order_id' => $salesOrderId,
                'loading_port_code' => (string)($order->loading_port_code ?? ''),
                'destination_port_code' => (string)($order->destination_port_code ?? ''),
                'consignee_company' => (string)($order->customer_name ?? ''),
                'status' => 'CREATED',
                'owner_user_id' => (int)($order->owner_user_id ?? 0) ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

            $this->insertItems((int)$shippingOrder->id, $items, $now);
            $this->syncSalesOrderShippingStatusByIds([$salesOrderId]);

            return ['order' => $shippingOrder->toArray(), 'item_count' => count($items)];
        });
    }

    public function boardStats(?array $allowedUserIds = null): array
    {
        $query = ShippingOrder::queryNotDeleted('sho');
        DataScopeFilter::apply($query, $allowedUserIds, 'sho.owner_user_id');

        return [
            'total_orders' => (int)(clone $query)->count('sho.id'),
            'created_orders' => (int)(clone $query)->where('sho.status', 'CREATED')->count('sho.id'),
            'shipping_orders' => (int)(clone $query)->where('sho.status', 'SHIPPING')->count('sho.id'),
            'completed_orders' => (int)(clone $query)->where('sho.status', 'COMPLETED')->count('sho.id'),
            'exception_orders' => (int)(clone $query)->where('sho.status', 'EXCEPTION')->count('sho.id'),
        ];
    }

    public function boardPage(?array $allowedUserIds = null, array $filters = [], int $page = 1, int $limit = 30): array
    {
        $query = ShippingOrder::queryPendingSalesOrderPage($filters, $allowedUserIds);
        $rows = $query
            ->orderByDesc('so.id')
            ->get([
                'so.id',
                'so.sales_no',
                'so.customer_id',
                'so.order_date',
                'so.delivery_date',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.maitou',
                'so.shipping_status',
                'so.sales_status_code',
                'so.payment_status',
                'si.total_qty',
                'si.item_count',
                'po.purchase_count',
                'sha.shipping_order_count',
                'shi.shipped_qty',
                'c.name_zh as customer_name',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->toArray();
        $items = $this->boardProductRows($rows, $filters);
        $totalCount = count($items);
        $limit = $this->normalizeBoardLimit($limit);
        $requestedPage = $page;
        $totalPages = max(1, (int)ceil($totalCount / $limit));
        $page = min(max(1, $page), $totalPages);
        $offset = ($page - 1) * $limit;
        $pagedItems = array_slice($items, $offset, $limit);
        $summaryRows = ShippingOrder::queryPendingSalesOrderPage([], $allowedUserIds)
            ->orderByDesc('so.id')
            ->get([
                'so.id',
                'so.sales_no',
                'so.customer_id',
                'so.order_date',
                'so.delivery_date',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.maitou',
                'so.shipping_status',
                'so.sales_status_code',
                'so.payment_status',
                'si.total_qty',
                'si.item_count',
                'po.purchase_count',
                'sha.shipping_order_count',
                'shi.shipped_qty',
                'c.name_zh as customer_name',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->toArray();
        $summaryItems = $this->boardProductRows($summaryRows);
        $productTotalQty = array_sum(array_map(static fn (array $item): float => (float)($item['order_qty_raw'] ?? 0), $summaryItems));
        $shippedTotalQty = array_sum(array_map(static fn (array $item): float => (float)($item['shipped_qty_raw'] ?? 0), $summaryItems));
        $salesOrderCount = count(array_unique(array_map(static fn (array $item): int => (int)($item['sales_order_id'] ?? 0), $summaryItems)));

        return [
            'items' => $pagedItems,
            'summary' => [
                'result_count' => $totalCount,
                'sales_order_count' => $salesOrderCount,
                'product_total_qty' => SalesOrder::formatNumber($productTotalQty),
                'shipped_total_qty' => SalesOrder::formatNumber($shippedTotalQty),
                'pending_total_qty' => SalesOrder::formatNumber(max(0, $productTotalQty - $shippedTotalQty)),
            ],
            'paging' => [
                'requested_page' => $requestedPage,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => $totalPages,
                'page_order_qty' => number_format(array_sum(array_map(static fn (array $item): float => (float)($item['order_qty_raw'] ?? 0), $pagedItems)), 2, '.', ''),
                'page_shipped_qty' => number_format(array_sum(array_map(static fn (array $item): float => (float)($item['shipped_qty_raw'] ?? 0), $pagedItems)), 2, '.', ''),
                'page_pending_qty' => number_format(array_sum(array_map(static fn (array $item): float => (float)($item['pending_qty_raw'] ?? 0), $pagedItems)), 2, '.', ''),
            ],
        ];
    }

    public function syncSalesOrderShippingStatusByIds(array $salesOrderIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $salesOrderIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }

        $totalQtyMap = $this->salesItemQtyMap($ids);
        $shippedQtyMap = $this->shippingQtyMap($ids);
        $progressedShippingOrderCountMap = $this->progressedShippingOrderCountMap($ids);
        $now = SalesOrder::nowString();

        foreach ($ids as $salesOrderId) {
            $totalQty = (float)($totalQtyMap[$salesOrderId] ?? 0);
            $shippedQty = (float)($shippedQtyMap[$salesOrderId] ?? 0);
            $progressedShippingOrderCount = (int)($progressedShippingOrderCountMap[$salesOrderId] ?? 0);
            $status = $progressedShippingOrderCount > 0
                ? $this->shippingStatusByQty($totalQty, $shippedQty)
                : 'NOT_SHIPPED';
            SalesOrder::queryNotDeleted()->where('id', $salesOrderId)->update([
                'shipping_status' => $status,
                'updated_at' => $now,
            ]);
        }
    }

    private function pendingRows(array $items): array
    {
        return array_map(function (array $item): array {
            $totalQty = (float)($item['total_qty'] ?? 0);
            $shippedQty = (float)($item['shipped_qty'] ?? 0);
            $purchaseCount = (int)($item['purchase_count'] ?? 0);
            $shippingOrderCount = (int)($item['shipping_order_count'] ?? 0);
            $shippingStatus = strtoupper(trim((string)($item['shipping_status'] ?? '')));
            $effectiveShippingOrderCount = $shippingStatus === 'NOT_SHIPPED' ? 0 : $shippingOrderCount;
            $ownerName = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员'
            );

            $item['product_total_qty'] = SalesOrder::formatNumber($totalQty);
            $item['shipped_total_qty'] = SalesOrder::formatNumber($shippedQty);
            $item['pending_total_qty'] = SalesOrder::formatNumber(max(0, $totalQty - $shippedQty));
            $item['shipping_status_text'] = SalesOrder::shippingStatusText((string)($item['shipping_status'] ?? ''));
            $item['sales_status_text'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['payment_status'] ?? ''),
                $purchaseCount,
                $effectiveShippingOrderCount
            );
            $item['created_by_name'] = $ownerName;
            $item['operation_text'] = '去出运';
            return $item;
        }, $items);
    }

    private function listRows(array $items): array
    {
        return array_map(function (array $item): array {
            $ownerName = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员'
            );
            $item['status_text'] = ShippingOrder::shippingOrderStatusText((string)($item['status'] ?? ''));
            $item['product_summary'] = SalesOrder::productSummaryText(
                (float)($item['total_qty'] ?? 0),
                (int)($item['item_count'] ?? 0)
            );
            $item['service_provider_id'] = (int)($item['service_provider_id'] ?? 0);
            $item['service_provider_no'] = (string)($item['service_provider_no'] ?? '');
            $item['service_provider'] = (string)($item['service_provider_name'] ?? '');
            $item['created_by_name'] = $ownerName;
            $item['updated_by_name'] = $ownerName;
            return $item;
        }, $items);
    }

    private function boardProductRows(array $rows, array $filters = []): array
    {
        if ($rows === []) {
            return [];
        }

        $orderRows = $this->pendingRows($rows);
        $productKey = trim((string)($filters['p_bianhao'] ?? ''));
        $items = [];
        foreach ($orderRows as $orderRow) {
            $salesOrderId = (int)($orderRow['id'] ?? 0);
            if ($salesOrderId <= 0) {
                continue;
            }

            $productRows = SalesOrderItem::queryLegacyProductsBySalesOrderId($salesOrderId)->get()->toArray();
            if ($productRows === []) {
                continue;
            }

            $shippedMap = ShippingOrderItem::shippedQtyMapBySalesItemIds(array_column($productRows, 'sales_order_item_id'));
            foreach ($productRows as $productRow) {
                $salesOrderItemId = (int)($productRow['sales_order_item_id'] ?? 0);
                if ($salesOrderItemId <= 0) {
                    continue;
                }
                if (!$this->matchesBoardProductFilter($productRow, $productKey)) {
                    continue;
                }

                $orderQty = (float)($productRow['quantity'] ?? 0);
                $shippedQty = (float)($shippedMap[$salesOrderItemId] ?? 0);
                $pendingQty = max(0, $orderQty - $shippedQty);
                $resolvedMetrics = $this->resolveBoardProductMetrics($productRow, $orderQty);
                $items[] = [
                    'sales_order_id' => $salesOrderId,
                    'sales_no' => (string)($orderRow['sales_no'] ?? ''),
                    'customer_name' => (string)($orderRow['customer_name'] ?? ''),
                    'product_no' => (string)($productRow['product_no'] ?? ''),
                    'sku_no' => (string)($productRow['sku_no'] ?? ''),
                    'pic' => (string)($productRow['pic'] ?? ''),
                    'order_qty' => SalesOrder::formatNumber($orderQty),
                    'shipped_qty' => SalesOrder::formatNumber($shippedQty),
                    'pending_qty' => SalesOrder::formatNumber($pendingQty),
                    'item_status_text' => $pendingQty > 0.0001 ? '未完成' : '已完成',
                    'order_date' => (string)($orderRow['order_date'] ?? ''),
                    'delivery_date' => (string)($orderRow['delivery_date'] ?? ''),
                    'created_by_name' => (string)($orderRow['created_by_name'] ?? ''),
                    'name_en' => (string)($productRow['name_en'] ?? ''),
                    'name_zh' => (string)($productRow['name_zh'] ?? ''),
                    'hs_code' => (string)($productRow['hs_code'] ?? ''),
                    'package_unit' => (string)($productRow['package_unit_code'] ?? $productRow['package_unit'] ?? ''),
                    'inner_qty' => SalesOrder::formatNumber((float)($productRow['inner_qty'] ?? 0)),
                    'box_count' => SalesOrder::formatNumber($resolvedMetrics['box_count']),
                    'total_net_weight' => SalesOrder::formatNumber($resolvedMetrics['total_net_weight']),
                    'total_gross_weight' => SalesOrder::formatNumber($resolvedMetrics['total_gross_weight']),
                    'total_volume_m3' => SalesOrder::formatNumber($resolvedMetrics['total_volume_m3']),
                    'order_qty_raw' => $orderQty,
                    'shipped_qty_raw' => $shippedQty,
                    'pending_qty_raw' => $pendingQty,
                ];
            }
        }

        usort($items, static function (array $left, array $right): int {
            $salesCompare = ((int)($right['sales_order_id'] ?? 0)) <=> ((int)($left['sales_order_id'] ?? 0));
            if ($salesCompare !== 0) {
                return $salesCompare;
            }

            return strnatcmp((string)($left['product_no'] ?? ''), (string)($right['product_no'] ?? ''));
        });

        return $items;
    }

    private function matchesBoardProductFilter(array $productRow, string $productKey): bool
    {
        if ($productKey === '') {
            return true;
        }

        $needle = mb_strtolower($productKey);
        $candidates = [
            (string)($productRow['product_no'] ?? ''),
            (string)($productRow['sku_no'] ?? ''),
            (string)($productRow['name_zh'] ?? ''),
            (string)($productRow['name_en'] ?? ''),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && mb_strpos(mb_strtolower($candidate), $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function normalizeBoardLimit(int $limit): int
    {
        $allowed = [10, 20, 30, 40, 50, 60, 70, 80, 90];
        return in_array($limit, $allowed, true) ? $limit : 30;
    }

    private function resolveBoardProductMetrics(array $productRow, float $orderQty): array
    {
        $innerQty = (float)($productRow['inner_qty'] ?? 0);
        $boxCount = (float)($productRow['box_count'] ?? 0);
        if ($boxCount <= 0 && $innerQty > 0) {
            $boxCount = round($orderQty / $innerQty, 4);
        }

        $netWeight = (float)($productRow['total_net_weight'] ?? 0);
        if ($netWeight <= 0) {
            $netWeight = round($boxCount * (float)($productRow['net_weight'] ?? 0), 4);
        }

        $grossWeight = (float)($productRow['total_gross_weight'] ?? 0);
        if ($grossWeight <= 0) {
            $grossWeight = round($boxCount * (float)($productRow['gross_weight'] ?? 0), 4);
        }

        $volumeM3 = (float)($productRow['total_volume_m3'] ?? 0);
        if ($volumeM3 <= 0) {
            $volumeM3 = round($boxCount * (float)($productRow['volume_m3'] ?? 0), 6);
        }

        return [
            'box_count' => $boxCount,
            'total_net_weight' => $netWeight,
            'total_gross_weight' => $grossWeight,
            'total_volume_m3' => $volumeM3,
        ];
    }

    private function pendingSortColumn(?string $sortBy): string
    {
        return match (trim((string)$sortBy)) {
            'sales_no' => 'so.sales_no',
            'customer_id', 'customer_name' => 'c.name_zh',
            'order_date' => 'so.order_date',
            'delivery_date' => 'so.delivery_date',
            'loading_port_code' => 'so.loading_port_code',
            'destination_port_code' => 'so.destination_port_code',
            'maitou' => 'so.maitou',
            default => 'so.id',
        };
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
            WHEN COALESCE(po.purchase_count, 0) > 0 THEN '已下单'
            ELSE '已下单'
        END";
    }

    private function listSortColumn(?string $sortBy): string
    {
        return match (trim((string)$sortBy)) {
            'shipping_no' => 'sho.shipping_no',
            'sales_no' => 'so.sales_no',
            'status_text' => 'sho.status',
            'order_date' => 'sho.order_date',
            'inspection_date' => 'sho.inspection_date',
            'consignment_date' => 'sho.consignment_date',
            'etd' => 'sho.etd',
            'eta' => 'sho.eta',
            'container_loaded_at' => 'sho.container_loaded_at',
            'actual_departure_date' => 'sho.actual_departure_date',
            'updated_at' => 'sho.updated_at',
            default => 'sho.shipping_no',
        };
    }

    private function fullRemainingItems(array $rows): array
    {
        $shippedMap = ShippingOrderItem::shippedQtyMapBySalesItemIds(array_column($rows, 'sales_order_item_id'));
        $items = [];
        foreach ($rows as $row) {
            $orderQty = (float)($row['order_qty'] ?? 0);
            $shippedQty = (float)($shippedMap[(int)($row['sales_order_item_id'] ?? 0)] ?? 0);
            $remainingQty = max(0, $orderQty - $shippedQty);
            if ($remainingQty <= 0) {
                continue;
            }
            $items[] = [
                'sales_order_item_id' => (int)$row['sales_order_item_id'],
                'quantity' => $remainingQty,
            ];
        }
        return $items;
    }

    private function insertItems(int $shippingOrderId, array $items, string $now): void
    {
        $rows = array_map(static fn (array $item): array => TenantScopeFilter::fill([
            'shipping_order_id' => $shippingOrderId,
            'sales_order_item_id' => (int)$item['sales_order_item_id'],
            'quantity' => (float)$item['quantity'],
            'created_at' => $now,
            'updated_at' => $now,
        ]), $items);
        ShippingOrderItem::query()->insert($rows);
    }

    private function salesItemQtyMap(array $salesOrderIds): array
    {
        return SalesOrderItem::query()
            ->selectRaw('sales_order_id, COALESCE(SUM(quantity), 0) as total_qty')
            ->whereIn('sales_order_id', $salesOrderIds)
            ->groupBy('sales_order_id')
            ->get()
            ->mapWithKeys(static fn (SalesOrderItem $item): array => [(int)$item->sales_order_id => (float)$item->total_qty])
            ->toArray();
    }

    private function shippingQtyMap(array $salesOrderIds): array
    {
        return ShippingOrderItem::querySalesOrderQtyAgg()
            ->whereIn('so_item.sales_order_id', $salesOrderIds)
            ->get()
            ->mapWithKeys(static fn (ShippingOrderItem $item): array => [(int)$item->sales_order_id => (float)$item->shipped_qty])
            ->toArray();
    }

    private function progressedShippingOrderCountMap(array $salesOrderIds): array
    {
        return ShippingOrder::queryNotDeleted('sho')
            ->whereIn('sho.sales_order_id', $salesOrderIds)
            ->selectRaw(
                "sho.sales_order_id, SUM(CASE WHEN UPPER(TRIM(COALESCE(sho.status, ''))) <> 'CREATED' THEN 1 ELSE 0 END) as progressed_count"
            )
            ->groupBy('sho.sales_order_id')
            ->get()
            ->mapWithKeys(static fn (ShippingOrder $item): array => [(int)$item->sales_order_id => (int)$item->progressed_count])
            ->toArray();
    }

    private function shippingStatusByQty(float $totalQty, float $shippedQty): string
    {
        if ($shippedQty <= 0.00001) {
            return 'NOT_SHIPPED';
        }
        if ($totalQty > 0 && $shippedQty < $totalQty) {
            return 'PARTIAL';
        }
        return 'SHIPPING';
    }

    private function findSalesOrder(int $salesOrderId, ?array $allowedUserIds): ?object
    {
        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->where('so.id', $salesOrderId)
            ->select([
                'so.id',
                'so.customer_id',
                'so.owner_user_id',
                'so.loading_port_code',
                'so.destination_port_code',
                'c.name_zh as customer_name',
            ]);

        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        $row = $query->first();
        if ($row === null) {
            throw new BusinessException('销售订单不存在、已删除或无权限');
        }
        return $row;
    }

    private function generateShippingNo(): string
    {
        $suffix = str_pad((string)random_int(0, self::RANDOM_MAX), self::RANDOM_PAD, '0', STR_PAD_LEFT);
        return self::SHIPPING_PREFIX . date('YmdHis') . $suffix;
    }
}
