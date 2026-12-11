<?php

declare(strict_types=1);

namespace app\merchant\service\inventory;

use app\exception\BusinessException;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\StockLedger;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use app\service\BaseService;
use app\merchant\model\InventoryInItem;
use app\merchant\model\InventoryInOrder;
use app\merchant\model\Warehouse;

final class InventoryInboundFormService extends BaseService
{
    /** 入库单查询与操作使用的商户权限。 */
    private const string PAGE_IN_ORDER_LIST = 'waimao.page.kc_ruku_list';

    /** 当前表单可配置的自定义属性数量。 */
    private const int ATTRIBUTE_COUNT = 10;
    /** 系统为入库单生成编号时使用的前缀。 */
    private const string NO_PREFIX = 'IN';
    /** 表单选择默认仓库时优先使用的名称。 */
    private const string PREFERRED_WAREHOUSE_NAME = '北京仓库';

    public function pagePayload(int $purchaseOrderId, int $currentUserId): array
    {
        return [
            'title' => '添加采购入库',
            'warehouse_options' => Warehouse::enabledOptions(false, self::PREFERRED_WAREHOUSE_NAME),
            'defaults' => $this->createDefaults($purchaseOrderId, $currentUserId),
        ];
    }

    public function quickCreate(int $purchaseOrderId, int $warehouseId, int $currentUserId): array
    {
        $this->purchaseOrderRow($purchaseOrderId, $currentUserId);
        $sourceMap = $this->sourceItemMap($purchaseOrderId);
        $items = array_map(static fn (array $item): array => [
            'purchase_order_item_id' => $item['purchase_order_item_id'],
            'quantity' => $item['pending_qty'],
            'remark' => '',
        ], array_values($sourceMap));

        return $this->save([
            'yw_caigoudingdan_id' => $purchaseOrderId,
            'cangku_id' => $warehouseId,
            'djdate' => date('Y-m-d'),
            'beizhu' => '',
            'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $currentUserId);
    }

    /** 先锁采购单，再写入库明细和库存，确保采购状态与收货数量同步。 */
    public function save(array $payload, int $currentUserId): array
    {
        $purchaseOrderId = (int)($payload['yw_caigoudingdan_id'] ?? $payload['purchase_order_id'] ?? 0);
        $warehouseId = (int)($payload['cangku_id'] ?? $payload['warehouse_id'] ?? 0);
        $order = $this->purchaseOrderRow($purchaseOrderId, $currentUserId);
        $warehouse = $this->warehouseRow($warehouseId);
        $inDate = $this->normalizedDate((string)($payload['djdate'] ?? $payload['in_date'] ?? ''));
        $remark = trim((string)($payload['beizhu'] ?? $payload['remark'] ?? ''));
        $customAttrs = $this->normalizeCustomAttrs($payload);

        StockLedger::readCommittedForNextTransaction();
        return $this->transaction(function () use ($payload, $purchaseOrderId, $order, $warehouse, $inDate, $remark, $customAttrs, $currentUserId): array {
            if (PurchaseOrder::queryNotDeleted()->whereKey($purchaseOrderId)->lockForUpdate()->first(['id']) === null) {
                throw new BusinessException('采购订单不存在');
            }
            $items = $this->normalizedItems($payload, $purchaseOrderId, true);
            StockLedger::lockWarehouseProducts(TenantScopeFilter::currentTenantId(), (int)$warehouse['id'], array_column($items, 'product_id'));
            return $this->createOrder($order, $warehouse, $items, $inDate, $remark, $customAttrs, $currentUserId);
        });
    }

    /** 撤销入库时同步回退采购收货量，并复核已有库存预占。 */
    public function deleteOrders(array $ids, int $currentUserId): int
    {
        $idList = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($idList === []) {
            throw new BusinessException('请先勾选入库单');
        }

        StockLedger::readCommittedForNextTransaction();
        return $this->transaction(function () use ($idList, $currentUserId): int {
            $orderQuery = InventoryInOrder::query()->whereIn('id', $idList);
            TenantScopeFilter::apply($orderQuery);
            $allowedUserIds = $this->dataScopeUserIds($currentUserId, self::PAGE_IN_ORDER_LIST);
            if ($allowedUserIds !== null) {
                $allowedUserIds = array_values(array_unique(array_filter(array_map('intval', $allowedUserIds), static fn (int $id): bool => $id > 0)));
                if ($allowedUserIds === []) {
                    $orderQuery->whereRaw('1 = 0');
                } else {
                    $orderQuery->whereIn('owner_user_id', $allowedUserIds);
                }
            }

            $orders = $orderQuery->orderBy('id')->lockForUpdate()->get(['id', 'source_type', 'source_id', 'warehouse_id'])->toArray();
            if ($orders === []) {
                throw new BusinessException('入库单不存在');
            }

            $orderIds = array_map(static fn (array $row): int => (int)($row['id'] ?? 0), $orders);
            $tenantId = TenantScopeFilter::currentTenantId();
            $itemQuery = InventoryInItem::query()->whereIn('inventory_in_order_id', $orderIds);
            TenantScopeFilter::apply($itemQuery);
            $items = $itemQuery
                ->get(['inventory_in_order_id', 'purchase_order_item_id', 'product_id', 'quantity'])
                ->toArray();

            $now = InventoryInOrder::nowString();
            $purchaseIds = array_column(array_filter($orders, static fn (array $order): bool => strtoupper($order['source_type']) === 'PURCHASE'), 'source_id');
            PurchaseOrder::queryNotDeleted()->whereIn('id', $purchaseIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $purchaseOrderIds = $this->rollbackPurchaseReceivedQty($orders, $items, $now);
            foreach ($purchaseOrderIds as $purchaseOrderId) {
                $this->syncPurchaseOrderStatus($purchaseOrderId, $now);
            }

            $ledgerDeleteQuery = StockLedger::query()
                ->where('source_type', 'IN_ORDER')
                ->whereIn('source_id', $orderIds);
            TenantScopeFilter::apply($ledgerDeleteQuery);
            $warehouseByOrder = array_column($orders, 'warehouse_id', 'id');
            $productsByWarehouse = [];
            foreach ($items as $item) {
                $productsByWarehouse[$warehouseByOrder[$item['inventory_in_order_id']]][$item['product_id']] = null;
            }
            ksort($productsByWarehouse, SORT_NUMERIC);
            foreach ($productsByWarehouse as $warehouseId => $products) {
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, array_keys($products), false);
            }
            $ledgerDeleteQuery->delete();
            foreach ($productsByWarehouse as $warehouseId => $products) {
                StockLedger::assertSharedStock($tenantId, $warehouseId, $products);
            }
            $itemDeleteQuery = InventoryInItem::query()->whereIn('inventory_in_order_id', $orderIds);
            TenantScopeFilter::apply($itemDeleteQuery);
            $itemDeleteQuery->delete();

            $deleteQuery = InventoryInOrder::query()->whereIn('id', $orderIds);
            TenantScopeFilter::apply($deleteQuery);
            return (int)$deleteQuery->delete();
        });
    }

    private function createDefaults(int $purchaseOrderId, int $currentUserId): array
    {
        $order = $this->purchaseOrderRow($purchaseOrderId, $currentUserId);
        $warehouse = $this->defaultWarehouse();
        $items = $this->formItems($purchaseOrderId);
        if ($items === []) {
            throw new BusinessException('当前采购单没有可入库明细');
        }

        return [
            'purchase_order_id' => (int)($order['id'] ?? 0),
            'purchase_no' => (string)($order['purchase_no'] ?? ''),
            'supplier_name' => (string)($order['supplier_name'] ?? ''),
            'purchase_status_text' => PurchaseOrder::purchaseStatusText((string)($order['purchase_status_code'] ?? '')),
            'payment_status_text' => PurchaseOrder::paymentStatusText(
                $order['paid_amount'] ?? '0',
                $order['total_amount'] ?? '0'
            ),
            'order_date' => (string)($order['order_date'] ?? ''),
            'warehouse_id' => (int)($warehouse['id'] ?? 0),
            'in_date' => date('Y-m-d'),
            'remark' => '',
            'attributes' => array_map(static fn (int $index): array => ['key' => 'attr' . $index, 'label' => '属性' . $index, 'value' => ''], range(1, self::ATTRIBUTE_COUNT)),
            'items' => $items,
        ];
    }

    private function defaultWarehouse(): array
    {
        $warehouse = Warehouse::queryEnabled()
            ->where('name', self::PREFERRED_WAREHOUSE_NAME)
            ->first(['id', 'name']);
        if ($warehouse === null) {
            $warehouse = Warehouse::queryEnabled()
                ->orderBy('id')
                ->first(['id', 'name']);
        }
        if ($warehouse === null) {
            throw new BusinessException('请先维护仓库信息');
        }
        return ['id' => (int)$warehouse->id, 'name' => (string)$warehouse->name];
    }

    private function formItems(int $purchaseOrderId): array
    {
        return array_values(array_map(function (array $item): array {
            return [
                'purchase_order_item_id' => $item['purchase_order_item_id'],
                'product_id' => $item['product_id'],
                'product_no' => $item['product_no'],
                'sku_no' => $item['sku_no'],
                'name_zh' => $item['name_zh'],
                'pic' => $item['pic'],
                'unit_name' => $item['unit_name'],
                'unit_code' => $item['unit_code'],
                'order_qty' => PurchaseOrder::formatNumber($item['order_qty']),
                'received_qty' => PurchaseOrder::formatNumber($item['received_qty']),
                'pending_qty' => PurchaseOrder::formatNumber($item['pending_qty']),
                'quantity' => PurchaseOrder::formatNumber($item['pending_qty']),
                'remark' => '',
            ];
        }, array_values($this->sourceItemMap($purchaseOrderId))));
    }

    private function sourceItemMap(int $purchaseOrderId, bool $lockForUpdate = false): array
    {
        $query = PurchaseOrderItem::queryLegacyDetailRowsByPurchaseOrderId($purchaseOrderId);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $rows = $query->get()->toArray();
        $items = [];
        foreach ($rows as $row) {
            $pendingQty = max(0, round((float)($row['quantity'] ?? 0) - (float)($row['received_qty'] ?? 0), 4));
            if ($pendingQty <= 0) {
                continue;
            }
            $itemId = (int)($row['id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }
            $items[$itemId] = [
                'purchase_order_item_id' => $itemId,
                'product_id' => (int)($row['product_id'] ?? 0),
                'product_no' => (string)($row['product_no'] ?? ''),
                'sku_no' => (string)($row['sku_no'] ?? ''),
                'name_zh' => (string)($row['name_zh'] ?? ''),
                'pic' => (string)($row['pic'] ?? ''),
                'unit_name' => (string)($row['unit_name'] ?? $row['unit_code'] ?? ''),
                'unit_code' => (string)($row['unit_code'] ?? ''),
                'order_qty' => (float)($row['quantity'] ?? 0),
                'received_qty' => (float)($row['received_qty'] ?? 0),
                'pending_qty' => $pendingQty,
            ];
        }
        return $items;
    }

    private function normalizedItems(array $payload, int $purchaseOrderId, bool $lockForUpdate = false): array
    {
        $sourceMap = $this->sourceItemMap($purchaseOrderId, $lockForUpdate);
        $rows = $this->decodedItems((string)($payload['items_json'] ?? '[]'));
        $items = [];
        foreach ($rows as $row) {
            $itemId = (int)($row['purchase_order_item_id'] ?? 0);
            $source = $sourceMap[$itemId] ?? null;
            if ($source === null) {
                continue;
            }
            $quantity = round((float)($row['quantity'] ?? 0), 4);
            if ($quantity <= 0) {
                continue;
            }
            if ($quantity > $source['pending_qty'] + 0.0001) {
                throw new BusinessException('入库数量不能大于未入库数量');
            }
            $items[] = [
                'purchase_order_item_id' => $itemId,
                'product_id' => $source['product_id'],
                'unit_code' => $source['unit_code'],
                'quantity' => $quantity,
                'remark' => trim((string)($row['remark'] ?? '')),
            ];
        }

        if ($items === []) {
            throw new BusinessException('请至少填写一条本次入库数量');
        }
        return $items;
    }

    private function decodedItems(string $itemsJson): array
    {
        if (trim($itemsJson) === '') {
            return [];
        }
        $rows = json_decode($itemsJson, true);
        if (!is_array($rows)) {
            throw new BusinessException('入库明细格式错误');
        }
        return $rows;
    }

    private function normalizeCustomAttrs(array $payload): array
    {
        $values = [];
        for ($index = 1; $index <= self::ATTRIBUTE_COUNT; $index++) {
            $fieldKey = 'attr' . $index;
            $value = trim((string)($payload[$fieldKey] ?? ''));
            if ($value === '') {
                $value = trim((string)($payload['shuxing' . $index] ?? ''));
            }
            $values[$fieldKey] = $value;
        }

        return $values;
    }

    private function normalizedDate(string $date): string
    {
        $value = trim($date);
        if ($value === '') {
            return date('Y-m-d');
        }
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            throw new BusinessException('入库日期格式错误');
        }
        return date('Y-m-d', $timestamp);
    }

    private function createOrder(
        array $order,
        array $warehouse,
        array $items,
        string $inDate,
        string $remark,
        array $customAttrs,
        int $currentUserId
    ): array {
        $now = InventoryInOrder::nowString();
        $ownerUserId = (int)($order['owner_user_id'] ?? 0);
        $numbers = new DocumentNumberService();
        $record = InventoryInOrder::query()->create(TenantScopeFilter::fill([
            'in_no' => $numbers->temporary('rukudan', 'RK'),
            'source_type' => 'PURCHASE',
            'source_id' => (int)($order['id'] ?? 0),
            'warehouse_id' => (int)($warehouse['id'] ?? 0),
            'in_date' => $inDate,
            'status' => 'CREATED',
            'remark' => $remark,
            'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : ($currentUserId > 0 ? $currentUserId : null),
            'created_at' => $now,
            'updated_at' => $now,
        ] + $customAttrs));
        $numbers->assign($record, 'in_no', 'rukudan', 'RK');

        InventoryInItem::query()->insert(TenantScopeFilter::fillRows($this->itemRows((int)$record->id, $items, $now)));
        StockLedger::query()->insert(TenantScopeFilter::fillRows($this->ledgerRows((int)($warehouse['id'] ?? 0), (int)$record->id, $items, $now)));

        $this->applyReceivedQty($items, $now);
        $this->syncPurchaseOrderStatus((int)($order['id'] ?? 0), $now);

        return ['id' => (int)$record->id, 'in_no' => (string)$record->in_no];
    }

    private function itemRows(int $orderId, array $items, string $now): array
    {
        return array_map(static fn (array $item): array => [
            'inventory_in_order_id' => $orderId,
            'purchase_order_item_id' => (int)$item['purchase_order_item_id'],
            'product_id' => (int)$item['product_id'],
            'quantity' => (float)$item['quantity'],
            'unit_code' => (string)$item['unit_code'],
            'remark' => (string)$item['remark'],
            'created_at' => $now,
        ], $items);
    }

    private function ledgerRows(int $warehouseId, int $orderId, array $items, string $now): array
    {
        return array_map(static fn (array $item): array => [
            'warehouse_id' => $warehouseId,
            'product_id' => (int)$item['product_id'],
            'change_type' => 'IN',
            'change_qty' => (float)$item['quantity'],
            'source_type' => 'IN_ORDER',
            'source_id' => $orderId,
            'occurred_at' => $now,
            'created_at' => $now,
        ], $items);
    }

    private function applyReceivedQty(array $items, string $now): void
    {
        foreach ($items as $item) {
            $query = PurchaseOrderItem::query()
                ->whereKey((int)$item['purchase_order_item_id'])
                ->whereRaw('received_qty + ? <= quantity + 0.0001', [(float)$item['quantity']]);
            TenantScopeFilter::apply($query);
            $affected = $query->increment('received_qty', (float)$item['quantity'], ['updated_at' => $now]);
            if ($affected < 1) {
                throw new BusinessException('入库数量不能大于未入库数量');
            }
        }
    }

    private function rollbackPurchaseReceivedQty(array $orders, array $items, string $now): array
    {
        $purchaseOrderIdsByInOrder = [];
        foreach ($orders as $order) {
            if (strtoupper((string)($order['source_type'] ?? '')) !== 'PURCHASE') {
                continue;
            }

            $orderId = (int)($order['id'] ?? 0);
            $purchaseOrderId = (int)($order['source_id'] ?? 0);
            if ($orderId > 0 && $purchaseOrderId > 0) {
                $purchaseOrderIdsByInOrder[$orderId] = $purchaseOrderId;
            }
        }
        if ($purchaseOrderIdsByInOrder === []) {
            return [];
        }

        $affectedPurchaseOrderIds = [];
        $qtyByPurchaseItem = [];
        $qtyByPurchaseProduct = [];
        foreach ($items as $item) {
            $inOrderId = (int)($item['inventory_in_order_id'] ?? 0);
            $purchaseOrderId = $purchaseOrderIdsByInOrder[$inOrderId] ?? 0;
            $purchaseOrderItemId = (int)($item['purchase_order_item_id'] ?? 0);
            $productId = (int)($item['product_id'] ?? 0);
            $quantity = round((float)($item['quantity'] ?? 0), 4);
            if ($purchaseOrderId <= 0 || $quantity <= 0) {
                continue;
            }

            $affectedPurchaseOrderIds[$purchaseOrderId] = $purchaseOrderId;
            if ($purchaseOrderItemId > 0) {
                $qtyByPurchaseItem[$purchaseOrderId][$purchaseOrderItemId] = round(
                    (float)($qtyByPurchaseItem[$purchaseOrderId][$purchaseOrderItemId] ?? 0) + $quantity,
                    4
                );
                continue;
            }

            if ($productId > 0) {
                $qtyByPurchaseProduct[$purchaseOrderId][$productId] = round(
                    (float)($qtyByPurchaseProduct[$purchaseOrderId][$productId] ?? 0) + $quantity,
                    4
                );
            }
        }

        foreach ($qtyByPurchaseItem as $purchaseOrderId => $itemQtyMap) {
            foreach ($itemQtyMap as $purchaseOrderItemId => $quantity) {
                $this->decrementPurchaseItemReceivedQtyById((int)$purchaseOrderId, (int)$purchaseOrderItemId, (float)$quantity, $now);
            }
        }

        foreach ($qtyByPurchaseProduct as $purchaseOrderId => $productQtyMap) {
            foreach ($productQtyMap as $productId => $quantity) {
                $this->decrementPurchaseItemReceivedQty((int)$purchaseOrderId, (int)$productId, (float)$quantity, $now);
            }
        }

        return array_values($affectedPurchaseOrderIds);
    }

    private function decrementPurchaseItemReceivedQtyById(int $purchaseOrderId, int $purchaseOrderItemId, float $quantity, string $now): void
    {
        $remaining = round($quantity, 4);
        if ($purchaseOrderId <= 0 || $purchaseOrderItemId <= 0 || $remaining <= 0) {
            return;
        }

        $row = PurchaseOrderItem::queryByPurchaseOrderId($purchaseOrderId)
            ->whereKey($purchaseOrderItemId)
            ->first(['id', 'received_qty']);
        if ($row === null) {
            return;
        }

        $currentQty = max(0, (float)($row->received_qty ?? 0));
        $decrementQty = min($currentQty, $remaining);
        if ($decrementQty <= 0) {
            return;
        }

        $updateQuery = PurchaseOrderItem::query()->whereKey((int)$row->id);
        TenantScopeFilter::apply($updateQuery);
        $updateQuery->update([
            'received_qty' => round(max(0, $currentQty - $decrementQty), 4),
            'updated_at' => $now,
        ]);
    }

    private function decrementPurchaseItemReceivedQty(int $purchaseOrderId, int $productId, float $quantity, string $now): void
    {
        $remaining = round($quantity, 4);
        if ($purchaseOrderId <= 0 || $productId <= 0 || $remaining <= 0) {
            return;
        }

        $rows = PurchaseOrderItem::queryByPurchaseOrderId($purchaseOrderId)
            ->where('product_id', $productId)
            ->orderByDesc('id')
            ->get(['id', 'received_qty'])
            ->toArray();

        foreach ($rows as $row) {
            if ($remaining <= 0) {
                return;
            }

            $currentQty = max(0, (float)($row['received_qty'] ?? 0));
            $decrementQty = min($currentQty, $remaining);
            if ($decrementQty <= 0) {
                continue;
            }

            $updateQuery = PurchaseOrderItem::query()->whereKey((int)$row['id']);
            TenantScopeFilter::apply($updateQuery);
            $updateQuery->update([
                'received_qty' => round(max(0, $currentQty - $decrementQty), 4),
                'updated_at' => $now,
            ]);
            $remaining = round($remaining - $decrementQty, 4);
        }
    }

    private function syncPurchaseOrderStatus(int $purchaseOrderId, string $now): void
    {
        $rows = PurchaseOrderItem::queryByPurchaseOrderId($purchaseOrderId)->get(['quantity', 'received_qty'])->toArray();
        if ($rows === []) {
            return;
        }

        $isDone = true;
        foreach ($rows as $row) {
            if ((float)($row['received_qty'] ?? 0) + 0.0001 < (float)($row['quantity'] ?? 0)) {
                $isDone = false;
                break;
            }
        }

        $order = PurchaseOrder::queryNotDeleted()->whereKey($purchaseOrderId)->first(['id', 'purchase_status_code']);
        if ($order === null) {
            return;
        }

        if ($isDone) {
            PurchaseOrder::queryNotDeleted()->whereKey($purchaseOrderId)->update([
                'purchase_status_code' => 'DONE',
                'updated_at' => $now,
            ]);
            return;
        }

        $currentStatus = trim((string)$order->purchase_status_code);
        if (in_array(strtoupper($currentStatus), ['DONE', 'RECEIVED'], true) || in_array($currentStatus, ['已收货', '已完成'], true)) {
            PurchaseOrder::queryNotDeleted()->whereKey($purchaseOrderId)->update([
                'purchase_status_code' => 'ORDERED',
                'updated_at' => $now,
            ]);
        }
    }

    private function purchaseOrderRow(int $purchaseOrderId, int $currentUserId): array
    {
        if ($purchaseOrderId <= 0) {
            throw new BusinessException('缺少采购订单ID');
        }
        $query = PurchaseOrder::queryLegacyDetail($purchaseOrderId);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_IN_ORDER_LIST), 'po.owner_user_id');
        $order = $query->first();
        if ($order === null) {
            throw new BusinessException('采购订单不存在');
        }
        return $order->toArray();
    }

    private function warehouseRow(int $warehouseId): array
    {
        if ($warehouseId <= 0) {
            throw new BusinessException('请选择入库仓库');
        }
        $warehouse = Warehouse::queryEnabled()
            ->find($warehouseId, ['id', 'name']);
        if ($warehouse === null) {
            throw new BusinessException('入库仓库不存在');
        }
        return ['id' => (int)$warehouse->id, 'name' => (string)$warehouse->name];
    }

}
