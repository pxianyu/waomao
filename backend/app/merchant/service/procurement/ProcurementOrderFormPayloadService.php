<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\StockLedger;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\service\BaseService;
use support\Db;

final class ProcurementOrderFormPayloadService extends BaseService
{
    /** 采购单查询与操作使用的商户权限。 */
    private const string PAGE_PURCHASE_ORDER_LIST = 'waimao.page.yw_caigoudingdan_list';

    /** 当前单据对外提供的状态筛选项。 */
    private const array STATUS_OPTIONS = [
        ['value' => '已下单', 'label' => '已下单'],
        ['value' => '付预付款', 'label' => '付预付款'],
        ['value' => '已付尾款', 'label' => '已付尾款'],
        ['value' => '已收货', 'label' => '已收货'],
        ['value' => '已结束', 'label' => '已结束'],
    ];

    public function pagePayload(int $salesOrderId = 0, int $purchaseOrderId = 0, int $currentUserId = 0): array
    {
        return [
            'title' => $purchaseOrderId > 0 ? '编辑采购单' : '添加采购单',
            'submit_label' => $purchaseOrderId > 0 ? '编辑保存' : ($salesOrderId > 0 ? '提交保存' : '立即提交'),
            'status_options' => self::STATUS_OPTIONS,
            'defaults' => $purchaseOrderId > 0
                ? $this->editDefaults($purchaseOrderId, $currentUserId)
                : $this->createDefaults($salesOrderId, $currentUserId),
        ];
    }

    public function salesItemsBySupplier(int $salesOrderId, int $supplierId, int $currentUserId): array
    {
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不能为空');
        }
        if ($supplierId <= 0) {
            throw new BusinessException('请先选择供应商');
        }

        $this->salesOrderRow($salesOrderId, $currentUserId);
        return $this->buildSalesItems($salesOrderId, $supplierId);
    }

    public function remainingSalesItems(int $salesOrderId): array
    {
        $items = [];
        foreach ($this->buildSalesItems($salesOrderId) as $item) {
            $quantity = max(0.0, (float)$item['order_qty'] - (float)$item['purchased_qty']);
            if ($quantity <= 0) {
                continue;
            }

            $item['current_purchase_qty'] = $quantity;
            $item['quantity'] = $quantity;
            $item['amount'] = Money::mul((string)$quantity, (string)$item['unit_price']);
            $items[] = $item;
        }

        return $items;
    }

    private function createDefaults(int $salesOrderId, int $currentUserId): array
    {
        if ($salesOrderId <= 0) {
            return [
                'id' => 0,
                'sales_order_id' => 0,
                'sales_no' => '',
                'supplier_id' => 0,
                'supplier_name' => '',
                'purchase_status_code' => '已下单',
                'order_date' => date('Y-m-d'),
                'expected_delivery_date' => date('Y-m-d'),
                'other_fee_amount' => '0',
                'discount_amount' => '0',
                'total_amount' => '0.00',
                'remark' => '',
                'folder_path' => '',
                'items' => [],
            ] + $this->extraAttrs();
        }

        return $this->createSalesDefaults($salesOrderId, $currentUserId);
    }

    private function createSalesDefaults(int $salesOrderId, int $currentUserId): array
    {
        $salesOrder = $this->salesOrderRow($salesOrderId, $currentUserId);
        $items = $this->buildSalesItems($salesOrderId);
        if ($items === []) {
            throw new BusinessException('销售订单没有待采购产品');
        }

        return [
            'id' => 0,
            'sales_order_id' => $salesOrderId,
            'sales_no' => (string)($salesOrder['sales_no'] ?? ''),
            'supplier_id' => 0,
            'supplier_name' => '',
            'purchase_status_code' => '已下单',
            'order_date' => date('Y-m-d'),
            'expected_delivery_date' => date('Y-m-d'),
            'other_fee_amount' => '0',
            'discount_amount' => '0',
            'total_amount' => '0.00',
            'remark' => '注：从销售订单：' . (string)($salesOrder['sales_no'] ?? '') . ' 创建',
            'folder_path' => '',
            'items' => $items,
        ] + $this->extraAttrs();
    }

    private function editDefaults(int $purchaseOrderId, int $currentUserId): array
    {
        $query = PurchaseOrder::queryLegacyDetail($purchaseOrderId);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_PURCHASE_ORDER_LIST), 'po.owner_user_id');
        $order = $query->first();
        if ($order === null) {
            throw new BusinessException('采购订单不存在');
        }

        $rows = PurchaseOrderItem::queryLegacyDetailRowsByPurchaseOrderId($purchaseOrderId)->get()->toArray();
        $productIds = array_map(static fn (array $row): int => (int)($row['product_id'] ?? 0), $rows);
        $stockMap = StockLedger::stockQtyMapByProductIds($productIds);
        $itemBuilder = new ProcurementOrderFormItemBuilder();
        $items = [];
        foreach ($rows as $row) {
            $items[] = $itemBuilder->fromDetailRow(
                $row,
                (float)($stockMap[(int)($row['product_id'] ?? 0)] ?? 0)
            );
        }

        $otherFeeAmount = Money::format($order->other_fee_amount ?? '0');
        $discountAmount = Money::format($order->discount_amount ?? '0');
        $totals = $itemBuilder->totals($items, $otherFeeAmount, $discountAmount);

        return [
            'id' => (int)$order->id,
            'sales_order_id' => (int)($order->sales_order_id ?? 0),
            'sales_no' => (string)($order->sales_no ?? ''),
            'supplier_id' => (int)$order->supplier_id,
            'supplier_name' => (string)($order->supplier_name ?? ''),
            'purchase_status_code' => (string)($order->purchase_status_code ?? '已下单'),
            'order_date' => (string)($order->order_date ?? date('Y-m-d')),
            'expected_delivery_date' => (string)($order->expected_delivery_date ?? ''),
            'other_fee_amount' => PurchaseOrder::formatMoney($otherFeeAmount),
            'discount_amount' => PurchaseOrder::formatMoney($discountAmount),
            'total_amount' => $totals['total_amount'],
            'remark' => (string)($order->remark ?? ''),
            'folder_path' => (string)($order->folder_path ?? ''),
            'items' => $items,
        ] + $this->extraAttrs($order->toArray());
    }

    private function salesOrderRow(int $salesOrderId, int $currentUserId): array
    {
        $query = SalesOrder::queryNotDeleted('so')
            ->where('so.id', $salesOrderId)
            ->select(['so.id', 'so.sales_no', 'so.owner_user_id']);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_PURCHASE_ORDER_LIST), 'so.owner_user_id');

        $row = $query->first();
        if ($row === null) {
            throw new BusinessException('销售订单不存在、已删除或无权限');
        }

        return $row->toArray();
    }

    private function buildSalesItems(int $salesOrderId, int $supplierId = 0): array
    {
        $rows = SalesOrderItem::queryPurchaseFormRowsBySalesOrderId($salesOrderId, $supplierId)->get()->toArray();
        $productIds = array_values(array_unique(array_column($rows, 'product_id')));
        $stockMap = StockLedger::stockQtyMapByProductIds($productIds);
        $purchasedMap = $this->purchasedQtyMap($salesOrderId);
        $supplierMap = $this->defaultSupplierMap($productIds);
        $itemBuilder = new ProcurementOrderFormItemBuilder();
        $items = [];

        foreach ($rows as $row) {
            $item = $itemBuilder->fromSalesRow(
                $row,
                $this->resolvedStockQty($row, $stockMap),
                $this->allocatedPurchasedQty($row, $purchasedMap)
            );
            $defaultSupplier = $supplierMap[(int)$item['product_id']] ?? null;
            $item['default_supplier_id'] = (int)($defaultSupplier['supplier_id'] ?? 0);
            $defaultSupplierPrice = Money::format($defaultSupplier['purchase_price'] ?? '0');
            if (Money::gt($defaultSupplierPrice, '0')) {
                $item['supplier_price'] = $defaultSupplierPrice;
                $item['unit_price'] = $defaultSupplierPrice;
                $item['amount'] = Money::mul((string)($item['current_purchase_qty'] ?? 0), $defaultSupplierPrice);
            }
            $items[] = $item;
        }

        return $items;
    }

    private function purchasedQtyMap(int $salesOrderId): array
    {
        $rows = PurchaseOrder::queryNotDeleted('po')
            ->join('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->where('po.sales_order_id', $salesOrderId)
            ->whereRaw("UPPER(TRIM(COALESCE(po.purchase_status_code, ''))) NOT IN (?, ?) AND TRIM(COALESCE(po.purchase_status_code, '')) <> ?", ['FINISHED', 'CLOSED', '已结束'])
            ->groupBy('poi.product_id')
            ->selectRaw('poi.product_id, COALESCE(SUM(poi.quantity), 0) as purchased_qty')
            ->get()
            ->toArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['product_id'] ?? 0)] = (float)($row['purchased_qty'] ?? 0);
        }
        return $map;
    }

    private function defaultSupplierMap(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $query = Db::table('product_supplier_rel')
            ->whereIn('product_id', $productIds)
            ->orderByDesc('is_default')
            ->orderBy('id');
        TenantScopeFilter::apply($query);

        $map = [];
        foreach ($query->get(['product_id', 'supplier_id', 'purchase_price']) as $row) {
            $productId = (int)$row->product_id;
            $map[$productId] ??= [
                'supplier_id' => (int)$row->supplier_id,
                'purchase_price' => Money::format($row->purchase_price ?? '0'),
            ];
        }
        return $map;
    }

    private function allocatedPurchasedQty(array $row, array &$purchasedMap): float
    {
        $productId = (int)($row['product_id'] ?? 0);
        $orderQty = (float)($row['order_qty'] ?? 0);
        $purchasedQty = (float)($purchasedMap[$productId] ?? 0);
        $consumedQty = min($orderQty, $purchasedQty);
        $purchasedMap[$productId] = max(0, $purchasedQty - $consumedQty);
        return $consumedQty;
    }

    private function resolvedStockQty(array $row, array $stockMap): float
    {
        $inventoryQty = (float)($row['inventory_qty'] ?? 0);
        if ($inventoryQty > 0) {
            return $inventoryQty;
        }

        $productId = (int)($row['product_id'] ?? 0);
        $stockQty = (float)($stockMap[$productId] ?? 0);
        if ($stockQty > 0) {
            return $stockQty;
        }

        return $inventoryQty;
    }

    private function extraAttrs(array $data = []): array
    {
        $attrs = [];
        foreach (range(1, 10) as $index) {
            $attrs['shuxing' . $index] = (string)($data['shuxing' . $index] ?? '');
        }
        return $attrs;
    }

}
