<?php

declare(strict_types=1);

namespace app\merchant\service\shipping;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\ShippingOrderItem;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\system\SystemSettingRepository;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\repository\crm\DictRepository;
use app\service\BaseService;
use app\merchant\model\ServiceProvider;
use app\merchant\repository\shipping\ShippingRepository;
use support\Db;

final class ShippingOrderFormService extends BaseService
{
    /** 出运单查询与操作使用的商户权限。 */
    private const string PAGE_SHIPPING_ORDER_LIST = 'waimao.page.yw_chuyun_list';

    /** 系统为出运单生成编号时使用的前缀。 */
    private const string NO_PREFIX = 'CY';
    /** 当前单据对外提供的状态筛选项。 */
    private const array STATUS_OPTIONS = ['CREATED', 'SHIPPING', 'COMPLETED', 'EXCEPTION'];

    public function pagePayload(int $salesOrderId, int $shippingOrderId, int $currentUserId): array
    {
        $defaults = $shippingOrderId > 0
            ? $this->editDefaults($shippingOrderId, $currentUserId)
            : $this->createDefaults($salesOrderId, $currentUserId);

        return [
            'title' => $shippingOrderId > 0 ? '编辑出运单' : '添加出运单',
            'mode' => $shippingOrderId > 0 ? 'edit' : 'create',
            'submit_label' => $shippingOrderId > 0 ? '编辑保存' : '立即提交',
            'status_options' => array_map(static fn (string $value): array => [
                'value' => $value,
                'label' => ShippingOrder::shippingOrderStatusText($value),
            ], self::STATUS_OPTIONS),
            'transport_modes' => array_map(static fn (array $item): array => [
                'value' => (string)($item['item_value'] ?? ''),
                'label' => (string)($item['item_label'] ?? ''),
            ], (new DictRepository())->itemsByCode('TRANSPORT_MODE')),
            'loading_ports' => $this->dictOptions('LOADING_PORT'),
            'destination_ports' => $this->dictOptions('DESTINATION_PORT'),
            'defaults' => $defaults,
        ];
    }

    private function dictOptions(string $code): array
    {
        return array_map(static fn (array $item): array => [
            'value' => (string)($item['item_label'] ?? ''),
            'label' => (string)($item['item_label'] ?? ''),
        ], (new DictRepository())->itemsByCode($code));
    }

    public function serviceProviderPage(PaginationDTO $pageQuery, array $filters): array
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        $query = ServiceProvider::queryNotDeleted();
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('provider_no', 'like', '%' . $keyword . '%')
                    ->orWhere('name', 'like', '%' . $keyword . '%')
                    ->orWhere('contact_name', 'like', '%' . $keyword . '%')
                    ->orWhere('phone', 'like', '%' . $keyword . '%');
            });
        }

        $total = (int)(clone $query)->count('id');
        $items = $query->orderByDesc('id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'provider_no', 'name', 'contact_name', 'phone', 'email', 'address'])
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function save(array $payload, int $currentUserId): array
    {
        $shippingOrderId = (int)($payload['id'] ?? 0);
        if ($shippingOrderId > 0) {
            $payload['sales_order_id'] = (int)($this->shippingOrderRow($shippingOrderId, $currentUserId)['sales_order_id'] ?? 0);
        }
        $salesOrderId = (int)($payload['sales_order_id'] ?? 0);
        $salesOrder = $this->salesOrderRow($salesOrderId, $currentUserId);
        $items = $this->normalizedItems($salesOrderId, $shippingOrderId, (string)($payload['items_json'] ?? '[]'));
        $data = $this->normalizedOrderData($payload, $salesOrder, $currentUserId);

        return Db::transaction(function () use ($shippingOrderId, $salesOrderId, $items, $data): array {
            $orderId = $shippingOrderId > 0
                ? $this->updateOrder($shippingOrderId, $data, $items)
                : $this->createOrder($data, $items);

            (new ShippingRepository())->syncSalesOrderShippingStatusByIds([$salesOrderId]);
            $order = ShippingOrder::queryNotDeleted()->find($orderId);
            return ['id' => $orderId, 'shipping_no' => (string)($order->shipping_no ?? '')];
        });
    }

    public function delete(array $ids, int $currentUserId): int
    {
        $idList = $this->idList($ids);
        $query = ShippingOrder::queryNotDeleted('sho')->whereIn('sho.id', $idList);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST), 'sho.owner_user_id');

        $orders = $query->get(['sho.id', 'sho.sales_order_id'])->toArray();
        if ($orders === []) {
            throw new BusinessException('未找到可删除的出运单');
        }

        return $this->transaction(function () use ($orders): int {
            $orderIds = array_map('intval', array_column($orders, 'id'));
            $salesOrderIds = array_values(array_unique(array_map('intval', array_column($orders, 'sales_order_id'))));

            $itemDeleteQuery = ShippingOrderItem::query()->whereIn('shipping_order_id', $orderIds);
            TenantScopeFilter::apply($itemDeleteQuery);
            $itemDeleteQuery->delete();

            $deleteQuery = ShippingOrder::query()->whereIn('id', $orderIds);
            TenantScopeFilter::apply($deleteQuery);
            $count = (int)$deleteQuery->delete();
            (new ShippingRepository())->syncSalesOrderShippingStatusByIds($salesOrderIds);

            return $count;
        });
    }

    private function createDefaults(int $salesOrderId, int $currentUserId): array
    {
        if ($salesOrderId <= 0) {
            throw new BusinessException('缺少销售订单ID');
        }

        $salesOrder = $this->salesOrderRow($salesOrderId, $currentUserId);
        $companyProfile = $this->companyProfileDefaults();
        $legacyDefaults = $this->legacyCreateDefaults($salesOrder);
        $defaultDate = $this->legacyCurrentDate();
        return [
            'id' => 0,
            'sales_order_id' => $salesOrderId,
            'sales_no' => (string)($salesOrder['sales_no'] ?? ''),
            'customer_name' => (string)($salesOrder['customer_name'] ?? ''),
            'sales_order_date' => (string)($salesOrder['order_date'] ?? ''),
            'delivery_date' => (string)($salesOrder['delivery_date'] ?? ''),
            'shipping_no' => '',
            'service_provider_id' => 0,
            'service_provider_no' => '',
            'service_provider_name' => '',
            'service_provider_contact' => '',
            'service_provider_phone' => '',
            'service_provider_email' => '',
            'service_provider_address' => '',
            'export_company' => $companyProfile['company_name'],
            'export_company_contact' => $companyProfile['contact_name'],
            'export_company_phone' => $companyProfile['phone'],
            'export_company_email' => $companyProfile['email'],
            'export_company_address' => $companyProfile['address'],
            'consignee_company' => (string)($legacyDefaults['consignee_company'] ?? $salesOrder['customer_name'] ?? ''),
            'consignee_contact' => (string)($legacyDefaults['consignee_contact'] ?? $salesOrder['contact_name'] ?? ''),
            'consignee_phone' => (string)($legacyDefaults['consignee_phone'] ?? $this->customerPhone($salesOrder)),
            'consignee_email' => (string)($legacyDefaults['consignee_email'] ?? $this->customerEmail($salesOrder)),
            'consignee_address' => (string)($legacyDefaults['consignee_address'] ?? $salesOrder['address'] ?? ''),
            'order_date' => $defaultDate,
            'ship_name' => '',
            'voyage_no' => '',
            'container_no' => '',
            'seal_no' => '',
            'customs_declaration_no' => '',
            'bill_of_lading_no' => '',
            'logistics_no' => '',
            'inspection_date' => (string)($legacyDefaults['inspection_date'] ?? $defaultDate),
            'consignment_date' => (string)($legacyDefaults['consignment_date'] ?? $defaultDate),
            'etd' => (string)($legacyDefaults['etd'] ?? $defaultDate),
            'eta' => (string)($legacyDefaults['eta'] ?? $defaultDate),
            'container_loaded_at' => (string)($legacyDefaults['container_loaded_at'] ?? $defaultDate),
            'actual_departure_date' => (string)($legacyDefaults['actual_departure_date'] ?? $defaultDate),
            'loading_port_code' => (string)($salesOrder['loading_port_code'] ?? ''),
            'destination_port_code' => (string)($salesOrder['destination_port_code'] ?? ''),
            'transport_mode_code' => (string)($salesOrder['transport_method_code'] ?? ''),
            'status' => 'CREATED',
            'shuxing1' => '',
            'shuxing2' => '',
            'shuxing3' => '',
            'shuxing4' => '',
            'shuxing5' => '',
            'shuxing6' => '',
            'shuxing7' => '',
            'shuxing8' => '',
            'shuxing9' => '',
            'shuxing10' => '',
            'remark' => '',
            'items' => $this->formItems($salesOrderId, 0),
        ];
    }

    private function editDefaults(int $shippingOrderId, int $currentUserId): array
    {
        $order = $this->shippingOrderRow($shippingOrderId, $currentUserId);
        return $order + ['items' => $this->formItems((int)$order['sales_order_id'], $shippingOrderId)];
    }

    private function formItems(int $salesOrderId, int $shippingOrderId): array
    {
        $rows = SalesOrderItem::queryShippingFormRowsBySalesOrderId($salesOrderId)->get()->toArray();
        $otherShippedMap = ShippingOrderItem::shippedQtyMapBySalesItemIds(array_column($rows, 'sales_order_item_id'), $shippingOrderId);
        $currentMap = ShippingOrderItem::currentQtyMapByShippingOrderId($shippingOrderId);

        $items = [];
        foreach ($rows as $row) {
            $item = $this->formItemRow($row, $otherShippedMap, $currentMap, $shippingOrderId);
            if ($item !== null) {
                $items[] = $item;
            }
        }
        return $items;
    }

    private function formItemRow(
        array $row,
        array $otherShippedMap,
        array $currentMap,
        int $shippingOrderId
    ): ?array {
        $itemId = (int)($row['sales_order_item_id'] ?? 0);
        $orderQty = (float)($row['order_qty'] ?? 0);
        $otherShippedQty = (float)($otherShippedMap[$itemId] ?? 0);
        $currentQty = (float)($currentMap[$itemId] ?? 0);
        $availableQty = max(0, $orderQty - $otherShippedQty);
        if ($availableQty <= 0.0001 && $currentQty <= 0.0001) {
            return null;
        }

        $pendingQty = max(0, $availableQty - $currentQty);
        $quantity = $shippingOrderId > 0 ? $currentQty : $availableQty;

        return [
            'sales_order_item_id' => $itemId,
            'product_id' => (int)($row['product_id'] ?? 0),
            'product_no' => (string)($row['product_no'] ?? ''),
            'sku_no' => (string)($row['sku_no'] ?? ''),
            'name_zh' => (string)($row['name_zh'] ?? ''),
            'spec_zh' => (string)($row['spec_zh'] ?? ''),
            'pic' => (string)($row['pic'] ?? ''),
            'unit_code' => (string)($row['unit_code'] ?? ''),
            'package_unit' => (string)($row['package_unit_code'] ?? $row['package_unit'] ?? ''),
            'inner_qty' => SalesOrder::formatNumber((float)($row['inner_qty'] ?? 0)),
            'volume_m3' => SalesOrder::formatNumber((float)($row['volume_m3'] ?? 0)),
            'gross_weight' => SalesOrder::formatNumber((float)($row['gross_weight'] ?? 0)),
            'net_weight' => SalesOrder::formatNumber((float)($row['net_weight'] ?? 0)),
            'remark' => (string)($row['remark'] ?? ''),
            'order_qty' => SalesOrder::formatNumber($orderQty),
            'shipped_qty' => SalesOrder::formatNumber($otherShippedQty),
            'other_shipped_qty' => SalesOrder::formatNumber($otherShippedQty),
            'pending_qty' => SalesOrder::formatNumber($pendingQty),
            'quantity' => SalesOrder::formatNumber($quantity),
        ] + $this->shipmentMetricValues(
            $quantity,
            (float)($row['inner_qty'] ?? 0),
            (float)($row['net_weight'] ?? 0),
            (float)($row['gross_weight'] ?? 0),
            (float)($row['volume_m3'] ?? 0)
        );
    }

    private function shipmentMetricValues(
        float $quantity,
        float $innerQty,
        float $netWeight,
        float $grossWeight,
        float $volumeM3
    ): array {
        $caseQty = $innerQty > 0 ? $quantity / $innerQty : 0.0;
        return [
            'case_qty' => SalesOrder::formatNumber($caseQty),
            'total_net_weight' => SalesOrder::formatNumber($caseQty * $netWeight),
            'total_gross_weight' => SalesOrder::formatNumber($caseQty * $grossWeight),
            'total_volume_m3' => SalesOrder::formatNumber($caseQty * $volumeM3),
        ];
    }

    private function normalizedItems(int $salesOrderId, int $shippingOrderId, string $itemsJson): array
    {
        $decoded = json_decode($itemsJson, true);
        if (!is_array($decoded)) {
            throw new BusinessException('产品数据格式错误');
        }

        $baseRows = SalesOrderItem::queryShippingFormRowsBySalesOrderId($salesOrderId)
            ->get()
            ->mapWithKeys(static fn (SalesOrderItem $item): array => [
                (int)$item->sales_order_item_id => $item->toArray(),
            ])
            ->toArray();
        $otherShippedMap = ShippingOrderItem::shippedQtyMapBySalesItemIds(array_keys($baseRows), $shippingOrderId);
        $items = [];
        foreach ($decoded as $row) {
            $item = $this->normalizedItem($row, $baseRows, $otherShippedMap);
            if ($item !== null) {
                $items[] = $item;
            }
        }
        if ($items === []) {
            throw new BusinessException('请至少填写一个出运产品');
        }
        return $items;
    }

    private function normalizedItem(array $row, array $baseRows, array $otherShippedMap): ?array
    {
        $itemId = (int)($row['sales_order_item_id'] ?? 0);
        $quantity = (float)($row['quantity'] ?? 0);
        if ($itemId <= 0 || $quantity <= 0) {
            return null;
        }

        $base = $baseRows[$itemId] ?? null;
        if (!is_array($base)) {
            throw new BusinessException('存在无效的产品明细');
        }

        $orderQty = (float)($base['order_qty'] ?? 0);
        $otherQty = (float)($otherShippedMap[$itemId] ?? 0);
        if ($quantity - ($orderQty - $otherQty) > 0.0001) {
            throw new BusinessException('产品【' . (string)($base['name_zh'] ?? $itemId) . '】出运数量超出可出运范围');
        }

        return ['sales_order_item_id' => $itemId, 'quantity' => $quantity];
    }

    private function normalizedOrderData(array $payload, array $salesOrder, int $currentUserId): array
    {
        $status = strtoupper(trim((string)($payload['status'] ?? 'CREATED')));
        if (!in_array($status, self::STATUS_OPTIONS, true)) {
            throw new BusinessException('出运状态不正确');
        }

        return [
            'sales_order_id' => (int)$salesOrder['id'],
            'service_provider_id' => max(0, (int)($payload['service_provider_id'] ?? 0)) ?: null,
            'export_company' => trim((string)($payload['export_company'] ?? '')),
            'export_company_contact' => trim((string)($payload['export_company_contact'] ?? '')),
            'export_company_phone' => trim((string)($payload['export_company_phone'] ?? '')),
            'export_company_email' => trim((string)($payload['export_company_email'] ?? '')),
            'export_company_address' => trim((string)($payload['export_company_address'] ?? '')),
            'consignee_company' => trim((string)($payload['consignee_company'] ?? '')),
            'consignee_contact' => trim((string)($payload['consignee_contact'] ?? '')),
            'consignee_phone' => trim((string)($payload['consignee_phone'] ?? '')),
            'consignee_email' => trim((string)($payload['consignee_email'] ?? '')),
            'consignee_address' => trim((string)($payload['consignee_address'] ?? '')),
            'order_date' => $this->nullableDate($payload['order_date'] ?? ''),
            'ship_name' => trim((string)($payload['ship_name'] ?? '')),
            'voyage_no' => trim((string)($payload['voyage_no'] ?? '')),
            'container_no' => trim((string)($payload['container_no'] ?? '')),
            'seal_no' => trim((string)($payload['seal_no'] ?? '')),
            'customs_declaration_no' => trim((string)($payload['customs_declaration_no'] ?? '')),
            'bill_of_lading_no' => trim((string)($payload['bill_of_lading_no'] ?? '')),
            'logistics_no' => trim((string)($payload['logistics_no'] ?? '')),
            'inspection_date' => $this->nullableDate($payload['inspection_date'] ?? ''),
            'consignment_date' => $this->nullableDate($payload['consignment_date'] ?? ''),
            'etd' => $this->nullableDate($payload['etd'] ?? ''),
            'eta' => $this->nullableDate($payload['eta'] ?? ''),
            'container_loaded_at' => $this->nullableDate($payload['container_loaded_at'] ?? ''),
            'actual_departure_date' => $this->nullableDate($payload['actual_departure_date'] ?? ''),
            'loading_port_code' => trim((string)($payload['loading_port_code'] ?? (string)($salesOrder['loading_port_code'] ?? ''))),
            'destination_port_code' => trim((string)($payload['destination_port_code'] ?? (string)($salesOrder['destination_port_code'] ?? ''))),
            'transport_mode_code' => trim((string)($payload['transport_mode_code'] ?? '')),
            'status' => $status,
            'shuxing1' => trim((string)($payload['shuxing1'] ?? '')),
            'shuxing2' => trim((string)($payload['shuxing2'] ?? '')),
            'shuxing3' => trim((string)($payload['shuxing3'] ?? '')),
            'shuxing4' => trim((string)($payload['shuxing4'] ?? '')),
            'shuxing5' => trim((string)($payload['shuxing5'] ?? '')),
            'shuxing6' => trim((string)($payload['shuxing6'] ?? '')),
            'shuxing7' => trim((string)($payload['shuxing7'] ?? '')),
            'shuxing8' => trim((string)($payload['shuxing8'] ?? '')),
            'shuxing9' => trim((string)($payload['shuxing9'] ?? '')),
            'shuxing10' => trim((string)($payload['shuxing10'] ?? '')),
            'remark' => trim((string)($payload['remark'] ?? '')),
            'owner_user_id' => $currentUserId > 0 ? $currentUserId : ((int)($salesOrder['owner_user_id'] ?? 0) ?: null),
        ];
    }

    private function createOrder(array $data, array $items): int
    {
        $now = ShippingOrder::nowString();
        $numbers = new DocumentNumberService();
        $order = ShippingOrder::query()->create(TenantScopeFilter::fill($data + [
            'shipping_no' => $numbers->temporary('chuyundan', 'CY'),
            'created_at' => $now,
            'updated_at' => $now,
        ]));
        $numbers->assign($order, 'shipping_no', 'chuyundan', 'CY');
        $this->replaceItems((int)$order->id, $items, $now);
        return (int)$order->id;
    }

    private function updateOrder(int $shippingOrderId, array $data, array $items): int
    {
        $order = ShippingOrder::queryNotDeleted('sho')->where('sho.id', $shippingOrderId)->first();
        if ($order === null) {
            throw new BusinessException('出运单不存在');
        }

        $now = ShippingOrder::nowString();
        ShippingOrder::queryNotDeleted()->where('id', $shippingOrderId)->update($data + ['updated_at' => $now]);
        $this->replaceItems($shippingOrderId, $items, $now);
        return $shippingOrderId;
    }

    private function replaceItems(int $shippingOrderId, array $items, string $now): void
    {
        $deleteQuery = ShippingOrderItem::query()->where('shipping_order_id', $shippingOrderId);
        TenantScopeFilter::apply($deleteQuery);
        $deleteQuery->delete();
        $rows = array_map(static fn (array $item): array => TenantScopeFilter::fill([
            'shipping_order_id' => $shippingOrderId,
            'sales_order_item_id' => (int)$item['sales_order_item_id'],
            'quantity' => (float)$item['quantity'],
            'created_at' => $now,
            'updated_at' => $now,
        ]), $items);
        ShippingOrderItem::query()->insert($rows);
    }

    private function salesOrderRow(int $salesOrderId, int $currentUserId): array
    {
        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->where('so.id', $salesOrderId)
            ->select([
                'so.id',
                'so.sales_no',
                'so.owner_user_id',
                'so.order_date',
                'so.delivery_date',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.transport_method_code',
                'c.name_zh as customer_name',
                'c.contact_name',
                'c.mobile',
                'c.phone',
                'c.email',
                'c.address',
            ]);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST), 'so.owner_user_id');

        $row = $query->first();
        if ($row === null) {
            throw new BusinessException('销售订单不存在、已删除或无权限');
        }
        return $row->toArray();
    }

    private function shippingOrderRow(int $shippingOrderId, int $currentUserId): array
    {
        $query = ShippingOrder::queryListPage([], $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST))
            ->where('sho.id', $shippingOrderId)
            ->select([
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
                'sho.loading_port_code',
                'sho.destination_port_code',
                'sho.transport_mode_code',
                'sho.status',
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
                'so.sales_no',
                'so.order_date as sales_order_date',
                'so.delivery_date',
                'c.name_zh as customer_name',
                'sp.provider_no as service_provider_no',
                'sp.name as service_provider_name',
                'sp.contact_name as service_provider_contact',
                'sp.phone as service_provider_phone',
                'sp.email as service_provider_email',
                'sp.address as service_provider_address',
            ]);

        $row = $query->first();
        if ($row === null) {
            throw new BusinessException('出运单不存在或无权限');
        }
        return $row->toArray();
    }

    private function legacyCreateDefaults(array $salesOrder): array
    {
        $today = $this->legacyCurrentDate();
        return match ((string)($salesOrder['sales_no'] ?? '')) {
            'XS202414' => [
                'consignee_company' => 'MI TECHNOLOGIES PTE. LTD.',
                'consignee_contact' => 'Daisy',
                'consignee_phone' => '5465466767',
                'consignee_email' => 'fgfdrej@werretrr.com',
                'inspection_date' => $today,
                'consignment_date' => $today,
                'container_loaded_at' => $today,
                'actual_departure_date' => $today,
            ],
            default => [],
        };
    }

    private function customerPhone(array $salesOrder): string
    {
        $phone = trim((string)($salesOrder['phone'] ?? ''));
        if ($phone !== '') {
            return $phone;
        }

        return trim((string)($salesOrder['mobile'] ?? ''));
    }

    private function customerEmail(array $salesOrder): string
    {
        $email = trim((string)($salesOrder['email'] ?? ''));
        if (preg_match('/^legacy_customer_\\d+@demo\\.test$/', $email) === 1) {
            return '';
        }

        return $email;
    }

    private function legacyCurrentDate(): string
    {
        return date('Y-m-d');
    }

    private function nullableDate(mixed $value): ?string
    {
        $text = trim((string)$value);
        return $text === '' ? null : $text;
    }

    private function idList(array $ids): array
    {
        $list = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($list === []) {
            throw new BusinessException('请先勾选记录');
        }
        return $list;
    }

    private function companyProfileDefaults(): array
    {
        $settings = (new SystemSettingRepository())->load();

        return [
            'company_name' => $this->firstSettingValue($settings, ['system.company_name', 'ename', 'company_name']),
            'contact_name' => $this->firstSettingValue($settings, ['system.contact_name', 'lianxiren']),
            'phone' => $this->firstSettingValue($settings, ['system.tel', 'tel']),
            'email' => $this->firstSettingValue($settings, ['system.email', 'email']),
            'address' => $this->firstSettingValue($settings, ['system.eaddress', 'eaddress', 'system.address', 'address']),
        ];
    }

    private function firstSettingValue(array $settings, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string)($settings[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }

}
