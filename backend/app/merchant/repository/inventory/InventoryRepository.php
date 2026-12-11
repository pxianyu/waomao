<?php

declare(strict_types=1);

namespace app\merchant\repository\inventory;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\model\StockLedger;
use app\merchant\model\InventoryInItem;
use app\merchant\model\InventoryInOrder;
use app\merchant\model\InventoryAudit;
use app\merchant\model\InventoryAuditItem;
use app\merchant\model\InventoryOutItem;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\Warehouse;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class InventoryRepository
{
    /** 系统为盘点单生成编号时使用的前缀。 */
    private const string AUDIT_NO_PREFIX = 'AUD';
    /** 单据编号随机后缀最小值。 */
    private const int RANDOM_SUFFIX_MIN = 0;
    /** 单据编号随机后缀最大值。 */
    private const int RANDOM_SUFFIX_MAX = 999;
    /** 单据编号随机后缀的补零宽度。 */
    private const int RANDOM_SUFFIX_LENGTH = 3;

    public function stockPage(PaginationDTO $pageQuery, array $filters = []): array
    {
        return (new InventoryStockListRepository())->stockPage($pageQuery, $filters);
    }

    public function stockRowsQuery(array $filters = []): \Illuminate\Database\Eloquent\Builder
    {
        return (new InventoryStockListRepository())->stockRowsQuery($filters);
    }

    public function stockRows(PaginationDTO $pageQuery, array $filters = []): array
    {
        $repository = new InventoryStockListRepository();
        $query = $repository->stockRowsQuery($filters);
        $repository->applySorting($query, $pageQuery);

        return $query->get()
            ->map(fn ($row) => $repository->normalizeRow($row->toArray()))
            ->values()
            ->toArray();
    }

    public function stockMovementDetailPage(
        string $direction,
        PaginationDTO $pageQuery,
        array $filters = []
    ): array {
        $inbound = $direction === 'inbound';
        $query = $inbound
            ? InventoryInItem::queryLegacyStockInboundDetailList()
            : InventoryOutItem::queryLegacyStockOutboundDetailList();

        $this->applyStockMovementDetailFilters($query, $direction, $filters);

        $total = (int)(clone $query)->getQuery()->getCountForPagination();
        $items = $query
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function auditPage(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = InventoryAudit::queryList();
        TenantScopeFilter::apply($query, 'ia.tenant_id');
        $this->applyAuditFilters($query, $filters);

        $total = (int)(clone $query)->count('ia.id');
        $items = $query->orderBy($this->resolveAuditSortBy($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->map(fn ($row) => $this->normalizeAuditRow($row->toArray()))
            ->values()
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function pendingInPage(PaginationDTO $pageQuery, array $filters = [], ?array $allowedUserIds = null): array
    {
        $query = PurchaseOrder::queryPendingInboundList();
        DataScopeFilter::apply($query, $allowedUserIds, 'po.owner_user_id');
        $this->applyPendingInFilters($query, $filters);

        $total = (int)(clone $query)->count('po.id');
        $items = $query->orderBy($this->resolvePendingInSortBy($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        foreach ($items as &$item) {
            $totalQty = (float)($item['total_qty'] ?? 0);
            $receivedQty = (float)($item['received_qty'] ?? 0);
            $item['inbound_status_text'] = $this->inboundStatusText($receivedQty, $totalQty);
            $item['product_total_qty'] = (int)round($totalQty);
            $item['received_total_qty'] = (int)round($receivedQty);
            $item['pending_total_qty'] = (int)max(0, round($totalQty - $receivedQty));
            $item['purchase_status_text'] = $this->pendingInboundPurchaseStatusText(
                (string)($item['purchase_status_code'] ?? ''),
                $item['paid_amount'] ?? '0',
                $item['total_amount'] ?? '0'
            );
            $item['payment_status_text'] = $this->purchasePaymentStatusText(
                $item['paid_amount'] ?? '0',
                $item['total_amount'] ?? '0'
            );
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['created_by_name'] ?? ''),
                (string)($item['created_by_username'] ?? ''),
                '管理员'
            );
            $item['operation_text'] = '去入库';
        }
        unset($item);

        return ['items' => $items, 'total' => $total];
    }

    public function inOrderPage(PaginationDTO $pageQuery, array $filters = [], ?array $allowedUserIds = null): array
    {
        $query = InventoryInOrder::queryList();
        DataScopeFilter::apply($query, $allowedUserIds, 'iio.owner_user_id');
        $this->applyInOrderFilters($query, $filters);
        $total = (int)(clone $query)->count('iio.id');
        $items = $query->orderBy($this->resolveInOrderSortBy($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function pendingOutPage(PaginationDTO $pageQuery, array $filters = [], ?array $allowedUserIds = null): array
    {
        $query = SalesOrder::queryPendingOutboundList();
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        $this->applyPendingOutFilters($query, $filters);

        $total = (int)(clone $query)->count('so.id');
        $items = $query->orderBy($this->resolvePendingOutSortBy($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        foreach ($items as &$item) {
            $totalQty = (float)($item['total_qty'] ?? 0);
            $outQty = (float)($item['out_qty'] ?? 0);
            $item['outbound_status_text'] = $this->outboundStatusText($outQty, $totalQty);
            $item['product_total_qty'] = (int)round($totalQty);
            $item['outbound_total_qty'] = (int)round($outQty);
            $item['pending_total_qty'] = (int)max(0, round($totalQty - $outQty));
            $item['shipping_status_text'] = $this->pendingOutboundShippingStatusText((string)($item['shipping_status'] ?? ''));
            $item['sales_status_text'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['payment_status'] ?? ''),
                (int)($item['purchase_count'] ?? 0),
                (int)($item['shipping_order_count'] ?? 0)
            );
            $ownerName = SalesOrder::displayName(
                (string)($item['created_by_name'] ?? ''),
                (string)($item['created_by_username'] ?? ''),
                '管理员'
            );
            $item['created_by_name'] = $ownerName;
            $item['updated_by_name'] = $ownerName;
            $item['receipt_status_text'] = SalesOrder::receiptStatusText((string)($item['receipt_status'] ?? ''));
            $item['detail_amount'] = SalesOrder::formatMoney($item['total_amount'] ?? '0');
            $item['final_amount'] = SalesOrder::formatMoney($item['final_amount'] ?? '0');
            $item['operation_text'] = '去出库';
        }
        unset($item);

        return ['items' => $items, 'total' => $total];
    }

    public function outOrderPage(PaginationDTO $pageQuery, array $filters = [], ?array $allowedUserIds = null): array
    {
        $query = InventoryOutOrder::queryList();
        DataScopeFilter::apply($query, $allowedUserIds, 'ioo.owner_user_id');
        $this->applyOutOrderFilters($query, $filters);
        $total = (int)(clone $query)->count('ioo.id');
        $items = $query->orderBy($this->resolveOutOrderSortBy($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    private function inboundStatusText(float $receivedQty, float $totalQty): string
    {
        if ($receivedQty <= 0) {
            return '未入库';
        }

        if ($totalQty > 0 && $receivedQty >= $totalQty) {
            return '已入库';
        }

        return '部分入库';
    }

    private function applyPendingInFilters($query, array $filters): void
    {
        $purchaseNo = trim((string)($filters['bianhao'] ?? ''));
        if ($purchaseNo !== '') {
            $query->where('po.purchase_no', 'like', '%' . $purchaseNo . '%');
        }

        $orderDate = trim((string)($filters['djdate'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('po.order_date', $orderDate);
        }

        $inboundStatus = trim((string)($filters['inbound_status'] ?? ''));
        if ($inboundStatus === '') {
            return;
        }

        if ($inboundStatus === '未入库') {
            $query->whereRaw('COALESCE(poi.received_qty, 0) <= 0');
            return;
        }

        if ($inboundStatus === '部分入库') {
            $query->whereRaw('COALESCE(poi.received_qty, 0) > 0')
                ->whereRaw('COALESCE(poi.received_qty, 0) < COALESCE(poi.total_qty, 0)');
            return;
        }

        if ($inboundStatus === '已入库') {
            $query->whereRaw('COALESCE(poi.total_qty, 0) > 0')
                ->whereRaw('COALESCE(poi.received_qty, 0) >= COALESCE(poi.total_qty, 0)');
            return;
        }

        $query->whereRaw('1 = 0');
    }

    private function resolvePendingInSortBy(?string $sortBy): string|\Illuminate\Contracts\Database\Query\Expression
    {
        return match (trim((string)$sortBy)) {
            'supplier_name' => 's.name',
            'purchase_status_text' => 'po.purchase_status_code',
            'order_date' => 'po.order_date',
            'payment_status_text' => Db::raw(
                'CASE '
                . 'WHEN COALESCE(po.paid_amount, 0) <= 0 THEN 0 '
                . 'WHEN COALESCE(po.total_amount, 0) > 0 AND COALESCE(po.paid_amount, 0) >= COALESCE(po.total_amount, 0) THEN 2 '
                . 'ELSE 1 END'
            ),
            default => Db::raw(LegacySortSql::numericCode('po.purchase_no')),
        };
    }

    private function applyPendingOutFilters($query, array $filters): void
    {
        $salesNo = trim((string)($filters['bianhao'] ?? ''));
        if ($salesNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $salesNo . '%');
        }

        $orderDate = trim((string)($filters['djdate'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('so.order_date', $orderDate);
        }

        $outboundStatus = trim((string)($filters['outbound_status'] ?? ''));
        if ($outboundStatus === '') {
            return;
        }

        if ($outboundStatus === '未出库') {
            $query->whereRaw('COALESCE(oa.out_qty, 0) <= 0');
            return;
        }

        if ($outboundStatus === '部分出库') {
            $query->whereRaw('COALESCE(oa.out_qty, 0) > 0')
                ->whereRaw('COALESCE(oa.out_qty, 0) < COALESCE(soi.total_qty, 0)');
            return;
        }

        if ($outboundStatus === '已出库') {
            $query->whereRaw('COALESCE(soi.total_qty, 0) > 0')
                ->whereRaw('COALESCE(oa.out_qty, 0) >= COALESCE(soi.total_qty, 0)');
            return;
        }

        $query->whereRaw('1 = 0');
    }

    private function resolvePendingOutSortBy(?string $sortBy): string|\Illuminate\Contracts\Database\Query\Expression
    {
        return match (trim((string)$sortBy)) {
            'customer_name' => 'c.name_zh',
            'sales_status_text' => Db::raw($this->pendingOutOrderStageSortSql()),
            'shipping_status_text' => Db::raw(
                'CASE '
                . 'WHEN UPPER(TRIM(COALESCE(so.shipping_status, ""))) = "NOT_SHIPPED" THEN 0 '
                . 'WHEN UPPER(TRIM(COALESCE(so.shipping_status, ""))) = "PARTIAL" THEN 1 '
                . 'WHEN UPPER(TRIM(COALESCE(so.shipping_status, ""))) IN ("SHIPPING", "SHIPPED") THEN 2 '
                . 'ELSE 99 END'
            ),
            'trade_term_code' => 'so.trade_term_code',
            'order_date' => 'so.order_date',
            'delivery_date' => 'so.delivery_date',
            'loading_port_code' => 'so.loading_port_code',
            'destination_port_code' => 'so.destination_port_code',
            'transport_method_code' => 'so.transport_method_code',
            'created_by_name' => Db::raw('COALESCE(owner_user.nickname, owner_user.username, "")'),
            'created_at' => 'so.created_at',
            default => Db::raw(LegacySortSql::numericCode('so.sales_no')),
        };
    }

    private function applyInOrderFilters($query, array $filters): void
    {
        $keyword = trim((string)($filters['bianhao'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('iio.in_no', 'like', '%' . $keyword . '%')
                    ->orWhere('po.purchase_no', 'like', '%' . $keyword . '%');
            });
        }

        $inDate = trim((string)($filters['djdate'] ?? ''));
        if ($inDate !== '') {
            $query->whereDate('iio.in_date', $inDate);
        }

        $sourceType = strtoupper(trim((string)($filters['source_type'] ?? '')));
        if ($sourceType !== '') {
            if (in_array($sourceType, ['PURCHASE', '采购入库'], true)) {
                $query->where('iio.source_type', 'PURCHASE');
            } elseif (in_array($sourceType, ['OTHER', '其他入库'], true)) {
                $query->where('iio.source_type', 'OTHER');
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $warehouseName = trim((string)($filters['warehouse_name'] ?? ''));
        if ($warehouseName !== '') {
            $query->where('w.name', 'like', '%' . $warehouseName . '%');
        }

        $remark = trim((string)($filters['beizhu'] ?? ''));
        if ($remark !== '') {
            $query->where('iio.remark', 'like', '%' . $remark . '%');
        }
    }

    private function resolveInOrderSortBy(?string $sortBy): string|\Illuminate\Contracts\Database\Query\Expression
    {
        return match (trim((string)$sortBy)) {
            'in_no' => 'iio.in_no',
            'warehouse_name' => 'w.name',
            'in_date' => 'iio.in_date',
            'source_no' => Db::raw('CASE WHEN iio.source_type = "PURCHASE" THEN COALESCE(po.purchase_no, "") ELSE "" END'),
            'source_type_text' => Db::raw('CASE WHEN iio.source_type = "PURCHASE" THEN 1 ELSE 2 END'),
            'attr1' => 'iio.attr1',
            'attr2' => 'iio.attr2',
            'attr3' => 'iio.attr3',
            'attr4' => 'iio.attr4',
            'attr5' => 'iio.attr5',
            'attr6' => 'iio.attr6',
            'attr7' => 'iio.attr7',
            'attr8' => 'iio.attr8',
            'attr9' => 'iio.attr9',
            'attr10' => 'iio.attr10',
            'remark' => 'iio.remark',
            'created_by_name' => Db::raw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "")'),
            'created_at' => 'iio.created_at',
            'updated_by_name' => Db::raw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "")'),
            'updated_at' => 'iio.updated_at',
            default => 'iio.in_no',
        };
    }

    private function applyOutOrderFilters($query, array $filters): void
    {
        $keyword = trim((string)($filters['bianhao'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('ioo.out_no', 'like', '%' . $keyword . '%')
                    ->orWhere('so.sales_no', 'like', '%' . $keyword . '%');
            });
        }

        $outDate = trim((string)($filters['djdate'] ?? ''));
        if ($outDate !== '') {
            $query->whereDate('ioo.out_date', $outDate);
        }

        $remark = trim((string)($filters['beizhu'] ?? ''));
        if ($remark !== '') {
            $query->where('ioo.remark', 'like', '%' . $remark . '%');
        }

        $sourceType = strtoupper(trim((string)($filters['source_type'] ?? '')));
        if ($sourceType !== '') {
            if (in_array($sourceType, ['SALES', '销售出库'], true)) {
                $query->where('ioo.source_type', 'SALES');
            } elseif (in_array($sourceType, ['OTHER', '其他出库'], true)) {
                $query->where('ioo.source_type', 'OTHER');
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $warehouseName = trim((string)($filters['warehouse_name'] ?? ''));
        if ($warehouseName !== '') {
            $query->where('w.name', 'like', '%' . $warehouseName . '%');
        }
    }

    private function resolveOutOrderSortBy(?string $sortBy): string|\Illuminate\Contracts\Database\Query\Expression
    {
        return match (trim((string)$sortBy)) {
            'warehouse_name' => 'w.name',
            'out_date' => 'ioo.out_date',
            'source_no' => Db::raw('CASE WHEN ioo.source_type = "SALES" THEN COALESCE(so.sales_no, "") ELSE "" END'),
            'source_type_text' => Db::raw('CASE WHEN ioo.source_type = "SALES" THEN 1 ELSE 2 END'),
            'attr1' => 'ioo.attr1',
            'attr2' => 'ioo.attr2',
            'attr3' => 'ioo.attr3',
            'attr4' => 'ioo.attr4',
            'attr5' => 'ioo.attr5',
            'attr6' => 'ioo.attr6',
            'attr7' => 'ioo.attr7',
            'attr8' => 'ioo.attr8',
            'attr9' => 'ioo.attr9',
            'attr10' => 'ioo.attr10',
            'remark' => 'ioo.remark',
            'created_by_name' => Db::raw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "")'),
            'created_at' => 'ioo.created_at',
            default => 'ioo.id',
        };
    }

    private function outboundStatusText(float $outQty, float $totalQty): string
    {
        if ($outQty <= 0) {
            return '未出库';
        }
        if ($totalQty > 0 && $outQty >= $totalQty) {
            return '已出库';
        }
        return '部分出库';
    }

    private function pendingInboundPurchaseStatusText(string $status, mixed $paidAmount, mixed $totalAmount): string
    {
        $label = trim($status);
        if (in_array($label, ['未采购', '已下单', '付预付款', '已付尾款', '已收货', '已结束'], true)) {
            return $label;
        }

        if (strtoupper($label) === 'ORDERED') {
            if (Money::gt($totalAmount, '0') && Money::cmp($paidAmount, $totalAmount) >= 0) {
                return '已付尾款';
            }

            return Money::gt($paidAmount, '0') ? '付预付款' : '已下单';
        }

        return match (strtoupper($label)) {
            'PENDING' => '未采购',
            'DONE', 'RECEIVED' => '已收货',
            'FINISHED', 'CLOSED' => '已结束',
            default => $label,
        };
    }

    private function applyStockMovementDetailFilters($query, string $direction, array $filters): void
    {
        $inbound = $direction === 'inbound';
        $orderAlias = $inbound ? 'iio' : 'ioo';
        $itemAlias = $inbound ? 'iii' : 'ioi';
        $numberColumn = $inbound ? 'in_no' : 'out_no';
        $dateColumn = $inbound ? 'in_date' : 'out_date';
        $sourceNumberColumn = $inbound ? 'po.purchase_no' : 'so.sales_no';

        $documentKeyword = trim((string)($filters['document_keyword'] ?? ''));
        if ($documentKeyword !== '') {
            $query->where(static function ($builder) use (
                $documentKeyword,
                $orderAlias,
                $numberColumn,
                $sourceNumberColumn
            ): void {
                $builder->where($orderAlias . '.' . $numberColumn, 'like', '%' . $documentKeyword . '%')
                    ->orWhere($sourceNumberColumn, 'like', '%' . $documentKeyword . '%');
            });
        }

        $date = trim((string)($filters['date'] ?? ''));
        if ($date !== '') {
            $query->whereDate($orderAlias . '.' . $dateColumn, $date);
        }

        $warehouse = trim((string)($filters['warehouse_id'] ?? ''));
        if ($warehouse !== '') {
            if (ctype_digit($warehouse)) {
                $query->where($orderAlias . '.warehouse_id', (int)$warehouse);
            } else {
                $query->where('w.name', 'like', '%' . $warehouse . '%');
            }
        }

        $sourceType = strtoupper(trim((string)($filters['source_type'] ?? '')));
        if ($sourceType !== '') {
            $query->where(
                $orderAlias . '.source_type',
                $sourceType === ($inbound ? 'PURCHASE' : 'SALES') ? $sourceType : 'OTHER'
            );
        }

        $orderRemark = trim((string)($filters['order_remark'] ?? ''));
        if ($orderRemark !== '') {
            $query->where($orderAlias . '.remark', 'like', '%' . $orderRemark . '%');
        }

        $productKeyword = trim((string)($filters['product_keyword'] ?? ''));
        if ($productKeyword !== '') {
            $query->where(static function ($builder) use ($productKeyword): void {
                $builder->where('p.product_no', 'like', '%' . $productKeyword . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $productKeyword . '%');
            });
        }

        $productName = trim((string)($filters['product_name'] ?? ''));
        if ($productName !== '') {
            $query->where(static function ($builder) use ($productName): void {
                $builder->where('p.name_zh', 'like', '%' . $productName . '%')
                    ->orWhere('p.name_en', 'like', '%' . $productName . '%');
            });
        }

        $spec = trim((string)($filters['spec'] ?? ''));
        if ($spec !== '') {
            $query->where(static function ($builder) use ($spec): void {
                $builder->where('p.spec_zh', 'like', '%' . $spec . '%')
                    ->orWhere('p.spec_en', 'like', '%' . $spec . '%');
            });
        }

        $itemRemark = trim((string)($filters['item_remark'] ?? ''));
        if ($itemRemark !== '') {
            $query->where($itemAlias . '.remark', 'like', '%' . $itemRemark . '%');
        }

        $createdBy = trim((string)($filters['created_by'] ?? ''));
        if ($createdBy !== '') {
            $query->where(static function ($builder) use ($createdBy): void {
                $builder->where('u.nickname', 'like', '%' . $createdBy . '%')
                    ->orWhere('u.username', 'like', '%' . $createdBy . '%')
                    ->orWhere('source_owner_user.nickname', 'like', '%' . $createdBy . '%')
                    ->orWhere('source_owner_user.username', 'like', '%' . $createdBy . '%');
            });
        }
    }

    private function pendingOutboundShippingStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'NOT_SHIPPED' => '未出运',
            'PARTIAL' => '部分出运',
            'SHIPPING', 'SHIPPED' => '全部出运',
            default => $status,
        };
    }

    private function pendingOutOrderStageSortSql(): string
    {
        return "CASE
            WHEN UPPER(TRIM(COALESCE(so.sales_status_code, ''))) = 'DONE' THEN 7
            WHEN UPPER(TRIM(COALESCE(so.shipping_status, ''))) = 'SHIPPED' THEN 6
            WHEN UPPER(TRIM(COALESCE(so.shipping_status, ''))) = 'SHIPPING' THEN 5
            WHEN UPPER(TRIM(COALESCE(so.payment_status, ''))) = 'PAID' THEN 4
            WHEN UPPER(TRIM(COALESCE(so.payment_status, ''))) = 'PARTIAL' THEN 3
            WHEN COALESCE(sha.shipping_order_count, 0) > 0 THEN 2
            WHEN COALESCE(poa.purchase_count, 0) > 0 THEN 1
            ELSE 0
        END";
    }

    private function purchasePaymentStatusText(mixed $paidAmount, mixed $totalAmount): string
    {
        if (!Money::gt($paidAmount, '0')) {
            return '未付款';
        }
        if (Money::gt($totalAmount, '0') && Money::cmp($paidAmount, $totalAmount) >= 0) {
            return '全部付款';
        }
        return '部分付款';
    }

    public function warehouseList(): array
    {
        return Warehouse::queryNotDeleted()->orderBy('id')->get([
            'id',
            'warehouse_no',
            'name',
            'address',
            'manager_user_id',
            'status',
        ])->toArray();
    }

    public function importAuditItems(int $warehouseId, array $items, int $ownerUserId): array
    {
        StockLedger::readCommittedForNextTransaction();
        return Db::connection()->transaction(function () use ($warehouseId, $items, $ownerUserId): array {
            $tenantId = TenantScopeFilter::currentTenantId();
            $normalizedItems = $this->normalizeAuditItems($items);
            $productIds = array_values(array_unique(array_column($normalizedItems, 'product_id')));
            StockLedger::lockWarehouseProducts($tenantId, $warehouseId, $productIds);
            $systemQtyMap = StockLedger::stockQtyMapByWarehouse($warehouseId, $productIds);

            $now = InventoryAudit::nowString();
            $audit = InventoryAudit::query()->create(TenantScopeFilter::fill([
                'audit_no' => $this->generateAuditNo(),
                'warehouse_id' => $warehouseId,
                'audit_date' => date('Y-m-d'),
                'status' => 'DONE',
                'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]))->toArray();

            $auditRows = [];
            $adjustRows = [];
            foreach ($normalizedItems as $item) {
                $systemQty = $systemQtyMap[$item['product_id']] ?? 0.0;
                $diffQty = round($item['actual_qty'] - $systemQty, 4);
                $auditRows[] = TenantScopeFilter::fill(
                    $this->buildAuditRow(
                        (int)$audit['id'],
                        $item['product_id'],
                        $systemQty,
                        $item['actual_qty'],
                        $diffQty,
                        $item['remark'],
                        $now
                    )
                );
                if ($diffQty !== 0.0) {
                    $adjustRows[] = TenantScopeFilter::fill($this->buildLedgerRow([
                        'warehouse_id' => $warehouseId,
                        'product_id' => $item['product_id'],
                        'change_type' => 'ADJUST',
                        'change_qty' => $diffQty,
                        'source_type' => 'AUDIT',
                        'source_id' => (int)$audit['id'],
                        'occurred_at' => $now,
                    ]));
                }
            }

            InventoryAuditItem::query()->insert($auditRows);
            if ($adjustRows !== []) {
                StockLedger::query()->insert($adjustRows);
                StockLedger::assertSharedStock($tenantId, $warehouseId, array_fill_keys(array_column($adjustRows, 'product_id'), null));
            }

            return ['audit' => $audit, 'item_count' => count($auditRows), 'adjust_count' => count($adjustRows)];
        });
    }

    private function normalizeAuditItems(array $items): array
    {
        $rows = [];
        foreach ($items as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $actualQty = (float)($item['actual_qty'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $rows[] = [
                'product_id' => $productId,
                'actual_qty' => $actualQty,
                'remark' => trim((string)($item['remark'] ?? '')),
            ];
        }
        if ($rows === []) {
            throw new BusinessException('盘点明细不能为空');
        }
        return $rows;
    }

    private function buildAuditRow(
        int $auditId,
        int $productId,
        float $systemQty,
        float $actualQty,
        float $diffQty,
        string $remark,
        string $now
    ): array {
        return [
            'inventory_audit_id' => $auditId,
            'product_id' => $productId,
            'system_qty' => $systemQty,
            'actual_qty' => $actualQty,
            'diff_qty' => $diffQty,
            'remark' => $remark,
            'created_at' => $now,
        ];
    }

    private function generateAuditNo(): string
    {
        $suffix = str_pad((string)random_int(self::RANDOM_SUFFIX_MIN, self::RANDOM_SUFFIX_MAX), self::RANDOM_SUFFIX_LENGTH, '0', STR_PAD_LEFT);
        return self::AUDIT_NO_PREFIX . date('YmdHis') . $suffix;
    }

    private function buildLedgerRow(array $payload): array
    {
        return [
            'warehouse_id' => (int)$payload['warehouse_id'],
            'product_id' => (int)$payload['product_id'],
            'change_type' => (string)$payload['change_type'],
            'change_qty' => (float)$payload['change_qty'],
            'source_type' => (string)$payload['source_type'],
            'source_id' => (int)$payload['source_id'],
            'occurred_at' => (string)$payload['occurred_at'],
            'created_at' => (string)$payload['occurred_at'],
        ];
    }

    private function applyAuditFilters(\Illuminate\Database\Eloquent\Builder $query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (\Illuminate\Database\Eloquent\Builder $builder) use ($keyword): void {
                $builder->where('ia.audit_no', 'like', '%' . $keyword . '%')
                    ->orWhere('w.name', 'like', '%' . $keyword . '%');
            });
        }

        $warehouseId = (int)($filters['warehouse_id'] ?? 0);
        if ($warehouseId > 0) {
            $query->where('ia.warehouse_id', $warehouseId);
        }

        $auditDate = trim((string)($filters['audit_date'] ?? ''));
        if ($auditDate !== '') {
            $query->whereDate('ia.audit_date', $auditDate);
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('ia.remark', 'like', '%' . $remark . '%');
        }
    }

    private function resolveAuditSortBy(?string $sortBy): string
    {
        return match ($sortBy) {
            'audit_no' => 'ia.audit_no',
            'warehouse_name' => 'w.name',
            'audit_date' => 'ia.audit_date',
            'remark' => 'ia.remark',
            'created_by_name' => 'owner_user.nickname',
            'created_at' => 'ia.created_at',
            'updated_by_name' => 'owner_user.nickname',
            'updated_at' => 'ia.updated_at',
            default => 'ia.id',
        };
    }

    private function normalizeAuditRow(array $row): array
    {
        $row['status_text'] = $this->auditStatusText((string)($row['status'] ?? ''));
        $row['detail_text'] = '详情';
        return $row;
    }

    private function auditStatusText(string $status): string
    {
        return match (strtoupper($status)) {
            'COUNTING' => '盘点中',
            'DONE' => '已完成',
            'CLOSED' => '已关闭',
            default => '新建',
        };
    }

}
