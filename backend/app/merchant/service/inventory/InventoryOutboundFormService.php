<?php

declare(strict_types=1);

namespace app\merchant\service\inventory;

use app\exception\BusinessException;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\StockLedger;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use app\service\BaseService;
use app\merchant\model\InventoryOutItem;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\Warehouse;

final class InventoryOutboundFormService extends BaseService
{
    /** 出库单查询与操作使用的商户权限。 */
    private const string PAGE_OUT_ORDER_LIST = 'waimao.page.kc_chuku_list';

    /** 当前表单可配置的自定义属性数量。 */
    private const int ATTRIBUTE_COUNT = 10;
    /** 系统为出库单生成编号时使用的前缀。 */
    private const string NO_PREFIX = 'OUT';
    /** 表单选择默认仓库时优先使用的名称。 */
    private const string PREFERRED_WAREHOUSE_NAME = '北京仓库';

    public function pagePayload(int $salesOrderId, int $currentUserId, int $warehouseId = 0): array
    {
        return [
            'title' => '添加销售出库',
            'warehouse_options' => Warehouse::enabledOptions(false, self::PREFERRED_WAREHOUSE_NAME),
            'defaults' => $this->createDefaults($salesOrderId, $currentUserId, $warehouseId),
        ];
    }

    public function quickCreate(int $salesOrderId, int $warehouseId, int $currentUserId): array
    {
        $this->salesOrderRow($salesOrderId, $currentUserId);
        $items = array_map(static fn (array $item): array => [
            'sales_order_item_id' => $item['sales_order_item_id'],
            'quantity' => $item['pending_qty'],
            'remark' => '',
        ], array_values($this->sourceItemMap($salesOrderId)));

        return $this->save([
            'yw_xiaoshoudingdan_id' => $salesOrderId,
            'cangku_id' => $warehouseId,
            'djdate' => date('Y-m-d'),
            'beizhu' => '',
            'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $currentUserId);
    }

    public function save(array $payload, int $currentUserId): array
    {
        $salesOrderId = (int)($payload['yw_xiaoshoudingdan_id'] ?? $payload['sales_order_id'] ?? 0);
        $warehouseId = (int)($payload['cangku_id'] ?? $payload['warehouse_id'] ?? 0);
        $order = $this->salesOrderRow($salesOrderId, $currentUserId);
        $warehouse = $this->warehouseRow($warehouseId);
        $outDate = $this->normalizedDate((string)($payload['djdate'] ?? $payload['out_date'] ?? ''));
        $remark = trim((string)($payload['beizhu'] ?? $payload['remark'] ?? ''));
        $customAttrs = $this->normalizeCustomAttrs($payload);

        StockLedger::readCommittedForNextTransaction();
        return $this->transaction(function () use ($payload, $salesOrderId, $order, $warehouse, $outDate, $remark, $customAttrs, $currentUserId): array {
            $tenantId = TenantScopeFilter::currentTenantId();
            $items = $this->normalizedItems($payload, $salesOrderId, true);
            StockLedger::lockWarehouseProducts($tenantId, (int)$warehouse['id'], array_column($items, 'product_id'));
            $created = $this->createOrder($order, $warehouse, $items, $outDate, $remark, $customAttrs, $currentUserId);
            StockLedger::assertSharedStock($tenantId, (int)$warehouse['id'], array_fill_keys(array_column($items, 'product_id'), null));
            return $created;
        });
    }

    public function deleteOrders(array $ids, int $currentUserId): int
    {
        $idList = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($idList === []) {
            throw new BusinessException('请先勾选出库单');
        }

        StockLedger::readCommittedForNextTransaction();
        return $this->transaction(function () use ($idList, $currentUserId): int {
            $orderQuery = InventoryOutOrder::query()->whereIn('id', $idList);
            TenantScopeFilter::apply($orderQuery);
            $allowedUserIds = $this->dataScopeUserIds($currentUserId, self::PAGE_OUT_ORDER_LIST);
            if ($allowedUserIds !== null) {
                $allowedUserIds = array_values(array_unique(array_filter(array_map('intval', $allowedUserIds), static fn (int $id): bool => $id > 0)));
                if ($allowedUserIds === []) {
                    $orderQuery->whereRaw('1 = 0');
                } else {
                    $orderQuery->whereIn('owner_user_id', $allowedUserIds);
                }
            }

            $orders = $orderQuery->orderBy('id')->lockForUpdate()->get(['id'])->toArray();
            if ($orders === []) {
                throw new BusinessException('出库单不存在');
            }

            $orderIds = array_map(static fn (array $row): int => (int)($row['id'] ?? 0), $orders);
            $ledgerDeleteQuery = StockLedger::query()
                ->where('source_type', 'OUT_ORDER')
                ->whereIn('source_id', $orderIds);
            TenantScopeFilter::apply($ledgerDeleteQuery);
            $productsByWarehouse = [];
            foreach ((clone $ledgerDeleteQuery)->get(['warehouse_id', 'product_id']) as $row) {
                $productsByWarehouse[$row->warehouse_id][] = $row->product_id;
            }
            $tenantId = TenantScopeFilter::currentTenantId();
            ksort($productsByWarehouse, SORT_NUMERIC);
            foreach ($productsByWarehouse as $warehouseId => $products) {
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, $products, false);
            }
            $ledgerDeleteQuery->delete();
            $itemDeleteQuery = InventoryOutItem::query()->whereIn('inventory_out_order_id', $orderIds);
            TenantScopeFilter::apply($itemDeleteQuery);
            $itemDeleteQuery->delete();

            $deleteQuery = InventoryOutOrder::query()->whereIn('id', $orderIds);
            TenantScopeFilter::apply($deleteQuery);
            return (int)$deleteQuery->delete();
        });
    }

    private function createDefaults(int $salesOrderId, int $currentUserId, int $warehouseId = 0): array
    {
        $order = $this->salesOrderRow($salesOrderId, $currentUserId);
        $warehouse = $warehouseId > 0 ? $this->warehouseRow($warehouseId) : $this->defaultWarehouse();
        $items = $this->formItems($salesOrderId, (int)$warehouse['id']);
        if ($items === []) {
            throw new BusinessException('当前销售单没有可出库明细');
        }

        return [
            'sales_order_id' => (int)($order['id'] ?? 0),
            'sales_no' => (string)($order['sales_no'] ?? ''),
            'customer_name' => (string)($order['customer_name'] ?? ''),
            'sales_status_text' => SalesOrder::salesStatusText((string)($order['sales_status_code'] ?? '')),
            'shipping_status_text' => SalesOrder::shippingStatusText((string)($order['shipping_status'] ?? '')),
            'order_date' => (string)($order['order_date'] ?? ''),
            'warehouse_id' => (int)($warehouse['id'] ?? 0),
            'out_date' => date('Y-m-d'),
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

    private function formItems(int $salesOrderId, int $warehouseId): array
    {
        $sourceMap = $this->sourceItemMap($salesOrderId);
        $stockQtyMap = StockLedger::stockQtyMapByWarehouse($warehouseId, array_column($sourceMap, 'product_id'));

        return array_values(array_map(function (array $item) use ($stockQtyMap): array {
            return [
                'sales_order_item_id' => $item['sales_order_item_id'],
                'product_id' => $item['product_id'],
                'product_no' => $item['product_no'],
                'sku_no' => $item['sku_no'],
                'name_zh' => $item['name_zh'],
                'pic' => $item['pic'],
                'unit_name' => $item['unit_name'],
                'unit_code' => $item['unit_code'],
                'spec_zh' => $item['spec_zh'],
                'order_qty' => SalesOrder::formatNumber($item['order_qty']),
                'stock_qty' => SalesOrder::formatNumber($stockQtyMap[$item['product_id']] ?? 0),
                'outbound_qty' => SalesOrder::formatNumber($item['outbound_qty']),
                'pending_qty' => SalesOrder::formatNumber($item['pending_qty']),
                'quantity' => SalesOrder::formatNumber($item['pending_qty']),
                'remark' => '',
            ];
        }, array_values($sourceMap)));
    }

    private function sourceItemMap(int $salesOrderId, bool $lockForUpdate = false): array
    {
        $query = SalesOrderItem::queryShippingFormRowsBySalesOrderId($salesOrderId)
            ->leftJoin('units as u', 'u.unit_code', '=', 'soi.unit_code')
            ->addSelect('u.unit_name');
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $rows = $query->get()->toArray();
        $outQtyMap = $this->outboundQtyMap($salesOrderId);
        $items = [];

        foreach ($rows as $row) {
            $salesOrderItemId = (int)($row['sales_order_item_id'] ?? 0);
            $productId = (int)($row['product_id'] ?? 0);
            if ($salesOrderItemId <= 0 || $productId <= 0) {
                continue;
            }

            $outboundQty = $outQtyMap[$salesOrderItemId] ?? ($outQtyMap['product:' . $productId] ?? 0.0);
            $orderQty = (float)($row['order_qty'] ?? 0);
            $pendingQty = max(0, round($orderQty - $outboundQty, 4));
            if ($pendingQty <= 0) {
                continue;
            }

            $items[$salesOrderItemId] = [
                'sales_order_item_id' => $salesOrderItemId,
                'product_id' => $productId,
                'product_no' => (string)($row['product_no'] ?? ''),
                'sku_no' => (string)($row['sku_no'] ?? ''),
                'name_zh' => (string)($row['name_zh'] ?? ''),
                'pic' => (string)($row['pic'] ?? ''),
                'unit_name' => (string)($row['unit_name'] ?? $row['unit_code'] ?? ''),
                'unit_code' => (string)($row['unit_code'] ?? ''),
                'spec_zh' => (string)($row['spec_zh'] ?? ''),
                'order_qty' => $orderQty,
                'outbound_qty' => $outboundQty,
                'pending_qty' => $pendingQty,
            ];
        }

        return $items;
    }

    private function outboundQtyMap(int $salesOrderId): array
    {
        $outboundQuery = InventoryOutItem::query()
            ->from('inventory_out_items as ioi')
            ->join('inventory_out_orders as ioo', 'ioo.id', '=', 'ioi.inventory_out_order_id')
            ->where('ioo.source_type', 'SALES')
            ->where('ioo.source_id', $salesOrderId)
            ->selectRaw('COALESCE(ioi.sales_order_item_id, 0) as sales_order_item_id')
            ->selectRaw('ioi.product_id')
            ->selectRaw('SUM(ioi.quantity) as quantity')
            ->groupBy('ioi.sales_order_item_id', 'ioi.product_id');
        TenantScopeFilter::apply($outboundQuery, 'ioi.tenant_id');
        TenantScopeFilter::apply($outboundQuery, 'ioo.tenant_id');
        $rows = $outboundQuery
            ->get()
            ->toArray();
        $map = [];

        foreach ($rows as $row) {
            $quantity = (float)($row['quantity'] ?? 0);
            $salesOrderItemId = (int)($row['sales_order_item_id'] ?? 0);
            $productId = (int)($row['product_id'] ?? 0);
            if ($salesOrderItemId > 0) {
                $map[$salesOrderItemId] = ($map[$salesOrderItemId] ?? 0.0) + $quantity;
            }
            if ($productId > 0) {
                $key = 'product:' . $productId;
                $map[$key] = ($map[$key] ?? 0.0) + $quantity;
            }
        }

        return $map;
    }

    private function normalizedItems(array $payload, int $salesOrderId, bool $lockForUpdate = false): array
    {
        $sourceMap = $this->sourceItemMap($salesOrderId, $lockForUpdate);
        $rows = $this->decodedItems((string)($payload['items_json'] ?? ''));
        $items = [];

        foreach ($rows as $row) {
            $itemId = (int)($row['sales_order_item_id'] ?? 0);
            $source = $sourceMap[$itemId] ?? null;
            if ($source === null) {
                continue;
            }

            $quantity = round((float)($row['quantity'] ?? 0), 4);
            if ($quantity <= 0) {
                continue;
            }
            if ($quantity > $source['pending_qty'] + 0.0001) {
                throw new BusinessException('出库数量不能大于未出库数量');
            }

            $items[] = [
                'sales_order_item_id' => $itemId,
                'product_id' => $source['product_id'],
                'unit_code' => $source['unit_code'],
                'quantity' => $quantity,
                'remark' => trim((string)($row['remark'] ?? '')),
            ];
        }

        if ($items === []) {
            throw new BusinessException('请至少填写一条本次出库数量');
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
            throw new BusinessException('出库明细格式错误');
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
            throw new BusinessException('出库日期格式错误');
        }

        return date('Y-m-d', $timestamp);
    }

    private function createOrder(
        array $order,
        array $warehouse,
        array $items,
        string $outDate,
        string $remark,
        array $customAttrs,
        int $currentUserId
    ): array {
        $now = InventoryOutOrder::nowString();
        $ownerUserId = (int)($order['owner_user_id'] ?? 0);
        $numbers = new DocumentNumberService();
        $record = InventoryOutOrder::query()->create(TenantScopeFilter::fill([
            'out_no' => $numbers->temporary('chukudan', 'CK'),
            'source_type' => 'SALES',
            'source_id' => (int)($order['id'] ?? 0),
            'warehouse_id' => (int)($warehouse['id'] ?? 0),
            'out_date' => $outDate,
            'status' => 'CREATED',
            'remark' => $remark,
            'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : ($currentUserId > 0 ? $currentUserId : null),
            'created_at' => $now,
            'updated_at' => $now,
        ] + $customAttrs));
        $numbers->assign($record, 'out_no', 'chukudan', 'CK');

        InventoryOutItem::query()->insert(TenantScopeFilter::fillRows($this->itemRows((int)$record->id, $items, $now)));
        StockLedger::query()->insert(TenantScopeFilter::fillRows($this->ledgerRows((int)($warehouse['id'] ?? 0), (int)$record->id, $items, $now)));

        return ['id' => (int)$record->id, 'out_no' => (string)$record->out_no];
    }

    private function itemRows(int $orderId, array $items, string $now): array
    {
        return array_map(static fn (array $item): array => [
            'inventory_out_order_id' => $orderId,
            'sales_order_item_id' => (int)$item['sales_order_item_id'],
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
            'change_type' => 'OUT',
            'change_qty' => (float)$item['quantity'],
            'source_type' => 'OUT_ORDER',
            'source_id' => $orderId,
            'occurred_at' => $now,
            'created_at' => $now,
        ], $items);
    }

    private function salesOrderRow(int $salesOrderId, int $currentUserId): array
    {
        if ($salesOrderId <= 0) {
            throw new BusinessException('缺少销售订单ID');
        }

        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->where('so.id', $salesOrderId)
            ->select([
                'so.id',
                'so.sales_no',
                'so.sales_status_code',
                'so.shipping_status',
                'so.order_date',
                'so.owner_user_id',
            ])
            ->selectRaw('COALESCE(c.name_zh, "") as customer_name');
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_OUT_ORDER_LIST), 'so.owner_user_id');

        $order = $query->first();
        if ($order === null) {
            throw new BusinessException('销售订单不存在');
        }

        return $order->toArray();
    }

    private function warehouseRow(int $warehouseId): array
    {
        if ($warehouseId <= 0) {
            throw new BusinessException('请选择出库仓库');
        }

        $warehouse = Warehouse::queryEnabled()
            ->find($warehouseId, ['id', 'name']);
        if ($warehouse === null) {
            throw new BusinessException('出库仓库不存在');
        }

        return ['id' => (int)$warehouse->id, 'name' => (string)$warehouse->name];
    }

}
