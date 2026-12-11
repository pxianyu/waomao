<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\service\BaseService;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\SampleOrder;
use app\merchant\model\SampleOrderItem;
use app\merchant\model\ServiceProvider;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use support\Db;

final class SampleOrderFormService extends BaseService
{
    /** 样品单查询与操作使用的商户权限。 */
    private const string PAGE_SAMPLE_ORDER_LIST = 'waimao.page.yw_yangpindan_list';

    /** 由样品单生成销售订单时使用的默认币种。 */
    private const string SALES_ORDER_DEFAULT_CURRENCY = 'USD';
    /** 由样品单生成销售订单时使用的默认目的港。 */
    private const string SALES_ORDER_DEFAULT_DESTINATION_PORT = '洛杉矶';
    /** 由样品单生成销售订单时使用的默认装运港。 */
    private const string SALES_ORDER_DEFAULT_LOADING_PORT = '青岛港';
    /** 由样品单生成销售订单时使用的默认收汇方式。 */
    private const string SALES_ORDER_DEFAULT_RECEIPT_METHOD = 'T/T ,30% advance payment ,70%balance Before the shipment';
    /** 由样品单生成销售订单时使用的默认价格条款。 */
    private const string SALES_ORDER_DEFAULT_TRADE_TERM = 'FOB';
    /** 由样品单生成销售订单时使用的默认运输方式。 */
    private const string SALES_ORDER_DEFAULT_TRANSPORT_METHOD = 'BY SEA';

    /** 当前单据对外提供的状态筛选项。 */
    private const array STATUS_OPTIONS = [
        ['value' => 'CREATED', 'label' => '备样中'],
        ['value' => 'SHIPPED', 'label' => '已发出'],
        ['value' => 'DONE', 'label' => '已签收'],
        ['value' => 'EXCEPTION', 'label' => '异常备注'],
    ];

    public function pagePayload(int $customerId, int $sampleOrderId, int $currentUserId): array
    {
        $editing = $sampleOrderId > 0;

        return [
            'title' => $editing ? '编辑寄样单' : '添加寄样单',
            'allow_batch_delete' => false,
            'options' => [
                'statuses' => self::STATUS_OPTIONS,
            ],
            'defaults' => $editing
                ? $this->editDefaults($sampleOrderId, $currentUserId)
                : $this->createDefaults($customerId),
        ];
    }

    public function save(array $payload, int $currentUserId): array
    {
        $sampleOrderId = (int)($payload['id'] ?? 0);
        $customer = $this->customerSummary((int)($payload['customer_id'] ?? 0));
        $items = $this->normalizedItems((string)($payload['items_json'] ?? '[]'));

        return Db::transaction(function () use ($sampleOrderId, $payload, $customer, $items, $currentUserId): array {
            $order = $sampleOrderId > 0
                ? $this->existingOrder($sampleOrderId, $currentUserId)
                : new SampleOrder();

            $order->fill($this->orderData($payload, $customer, $currentUserId, $order));
            $now = SampleOrder::nowString();
            $numbers = new DocumentNumberService();
            if ($sampleOrderId <= 0) {
                $order->sample_no = $numbers->temporary('yangpindan', 'YP');
                $order->created_at = $now;
            }
            $order->updated_at = $now;
            $order->save();
            if ($sampleOrderId <= 0) {
                $numbers->assign($order, 'sample_no', 'yangpindan', 'YP');
            }

            $this->persistItems((int)$order->id, $items);

            return [
                'id' => (int)$order->id,
                'sample_no' => (string)$order->sample_no,
            ];
        });
    }

    public function salesOrderDraftDefaults(int $sampleOrderId, int $currentUserId): array
    {
        $order = $this->sampleOrderRow($sampleOrderId, $currentUserId);
        $customer = $this->customerSummary((int)($order['customer_id'] ?? 0));
        $today = date('Y-m-d');
        $defaults = [
            'id' => 0,
            'customer_id' => (int)($customer['id'] ?? 0),
            'quotation_id' => 0,
            'customer_name' => $this->customerName($customer),
            'order_date' => $today,
            'delivery_date' => $today,
            'folder_path' => (string)($customer['folder_path'] ?? ''),
            'sales_status_code' => 'ORDERED',
            'trade_term_code' => self::SALES_ORDER_DEFAULT_TRADE_TERM,
            'currency_code' => self::SALES_ORDER_DEFAULT_CURRENCY,
            'receipt_method_code' => self::SALES_ORDER_DEFAULT_RECEIPT_METHOD,
            'loading_port_code' => self::SALES_ORDER_DEFAULT_LOADING_PORT,
            'destination_port_code' => self::SALES_ORDER_DEFAULT_DESTINATION_PORT,
            'transport_method_code' => self::SALES_ORDER_DEFAULT_TRANSPORT_METHOD,
            'other_fee_amount' => '0',
            'discount_amount' => '0',
            'exchange_rate' => (string)($order['exchange_rate'] ?? '0'),
            'remark' => $this->salesRemark($order),
            'items' => [],
        ];

        foreach ($this->itemRows((int)($order['id'] ?? 0)) as $item) {
            $purchasePrice = Money::format($item['purchase_price'] ?? '0');
            $salesPrice = Money::format($item['sales_price'] ?? '0');
            $quantity = (float)($item['quantity'] ?? 0);
            $defaults['items'][] = [
                'product_id' => (int)($item['product_id'] ?? 0),
                'product_no' => (string)($item['product_no'] ?? ''),
                'sku_no' => (string)($item['sku_no'] ?? ''),
                'name_zh' => (string)($item['name_zh'] ?? ''),
                'name_en' => (string)($item['name_en'] ?? ''),
                'category_name' => (string)($item['category_name'] ?? ''),
                'pic' => (string)($item['pic'] ?? ''),
                'unit_code' => (string)($item['unit_code'] ?? ''),
                'unit_name' => (string)($item['unit_name'] ?? ''),
                'spec_zh' => (string)($item['spec_zh'] ?? ''),
                'spec_en' => (string)($item['spec_en'] ?? ''),
                'hs_code' => (string)($item['hs_code'] ?? ''),
                'purchase_price' => $purchasePrice,
                'sales_price' => $salesPrice,
                'unit_price' => $salesPrice,
                'quantity' => $quantity,
                'amount' => Money::mul($salesPrice, (string)$quantity),
                'attr1' => (string)($item['attr1'] ?? ''),
                'attr2' => (string)($item['attr2'] ?? ''),
                'attr3' => (string)($item['attr3'] ?? ''),
                'attr4' => (string)($item['attr4'] ?? ''),
                'attr5' => (string)($item['attr5'] ?? ''),
                'attr6' => (string)($item['attr6'] ?? ''),
                'attr7' => (string)($item['attr7'] ?? ''),
                'attr8' => (string)($item['attr8'] ?? ''),
                'attr9' => (string)($item['attr9'] ?? ''),
                'attr10' => (string)($item['attr10'] ?? ''),
                'package_unit' => (string)($item['package_unit'] ?? ''),
                'inner_qty' => (float)($item['inner_qty'] ?? 0),
                'length_cm' => (float)($item['length_cm'] ?? 0),
                'width_cm' => (float)($item['width_cm'] ?? 0),
                'height_cm' => (float)($item['height_cm'] ?? 0),
                'volume_m3' => (float)($item['volume_m3'] ?? 0),
                'gross_weight' => (float)($item['gross_weight'] ?? 0),
                'net_weight' => (float)($item['net_weight'] ?? 0),
                'inventory_qty' => 0,
                'box_count' => (float)($item['box_count'] ?? 0),
                'total_net_weight' => (float)($item['total_net_weight'] ?? 0),
                'total_gross_weight' => (float)($item['total_gross_weight'] ?? 0),
                'total_volume_m3' => (float)($item['total_volume_m3'] ?? 0),
                'remark' => (string)($item['remark'] ?? ''),
            ];
        }

        return $defaults;
    }

    private function createDefaults(int $customerId): array
    {
        $customer = $this->customerSummaryOrEmpty($customerId);
        $today = date('Y-m-d');

        return [
            'id' => 0,
            'customer_id' => (int)($customer['id'] ?? 0),
            'customer_name' => $this->customerName($customer),
            'service_provider_id' => 0,
            'service_provider_name' => '',
            'status' => 'CREATED',
            'sample_date' => $today,
            'logistics_no' => '',
            'receiver_name' => '',
            'receiver_country' => '',
            'receiver_phone' => '',
            'receiver_zip_code' => '',
            'receiver_address' => '',
            'customer_fee' => '0',
            'exchange_rate' => '0',
            'rmb_amount' => '0',
            'sample_fee_amount' => '0',
            'self_shipping_fee' => '0',
            'remark' => '',
            'items' => [],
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
        ];
    }

    private function editDefaults(int $sampleOrderId, int $currentUserId): array
    {
        $order = $this->sampleOrderRow($sampleOrderId, $currentUserId);

        return [
            'id' => (int)($order['id'] ?? 0),
            'customer_id' => (int)($order['customer_id'] ?? 0),
            'customer_name' => $this->customerName($order),
            'service_provider_id' => (int)($order['service_provider_id'] ?? 0),
            'service_provider_name' => (string)($order['service_provider_name'] ?? $order['logistics_company'] ?? ''),
            'status' => (string)($order['status'] ?? 'CREATED'),
            'sample_date' => (string)($order['sample_date'] ?? date('Y-m-d')),
            'logistics_no' => (string)($order['logistics_no'] ?? ''),
            'receiver_name' => (string)($order['receiver_name'] ?? ''),
            'receiver_country' => (string)($order['receiver_country'] ?? ''),
            'receiver_phone' => (string)($order['receiver_phone'] ?? ''),
            'receiver_zip_code' => (string)($order['receiver_zip_code'] ?? ''),
            'receiver_address' => (string)($order['receiver_address'] ?? ''),
            'customer_fee' => $this->stringNumber($order['customer_fee'] ?? 0),
            'exchange_rate' => $this->stringNumber($order['exchange_rate'] ?? 0),
            'rmb_amount' => $this->stringNumber($order['rmb_amount'] ?? 0),
            'sample_fee_amount' => $this->stringNumber($order['sample_fee_amount'] ?? 0),
            'self_shipping_fee' => $this->stringNumber($order['self_shipping_fee'] ?? 0),
            'remark' => (string)($order['remark'] ?? ''),
            'items' => $this->itemRows($sampleOrderId),
            'shuxing1' => (string)($order['shuxing1'] ?? ''),
            'shuxing2' => (string)($order['shuxing2'] ?? ''),
            'shuxing3' => (string)($order['shuxing3'] ?? ''),
            'shuxing4' => (string)($order['shuxing4'] ?? ''),
            'shuxing5' => (string)($order['shuxing5'] ?? ''),
            'shuxing6' => (string)($order['shuxing6'] ?? ''),
            'shuxing7' => (string)($order['shuxing7'] ?? ''),
            'shuxing8' => (string)($order['shuxing8'] ?? ''),
            'shuxing9' => (string)($order['shuxing9'] ?? ''),
            'shuxing10' => (string)($order['shuxing10'] ?? ''),
        ];
    }

    private function sampleOrderRow(int $sampleOrderId, int $currentUserId): array
    {
        $query = SampleOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('service_providers as sp', 'sp.id', '=', 'so.service_provider_id')
            ->where('so.id', $sampleOrderId)
            ->select([
                'so.*',
                'c.customer_no',
                'c.name_zh',
                'c.folder_path',
                'c.owner_user_id as customer_owner_user_id',
                'sp.name as service_provider_name',
            ]);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_SAMPLE_ORDER_LIST), 'so.owner_user_id');

        $row = $query->first();
        if ($row === null) {
            throw new BusinessException('寄样单不存在、已删除或无权限');
        }

        return $row->toArray();
    }

    private function existingOrder(int $sampleOrderId, int $currentUserId): SampleOrder
    {
        $query = SampleOrder::queryNotDeleted('so')->where('so.id', $sampleOrderId);
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId, self::PAGE_SAMPLE_ORDER_LIST), 'so.owner_user_id');
        $order = $query->first();
        if (!$order instanceof SampleOrder) {
            throw new BusinessException('寄样单不存在、已删除或无权限');
        }
        return $order;
    }

    private function itemRows(int $sampleOrderId): array
    {
        $rows = SampleOrderItem::query()
            ->from('sample_order_items as soi')
            ->leftJoin('products as p', 'p.id', '=', 'soi.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.unit_code', '=', 'p.unit_code')
            ->where('soi.sample_order_id', $sampleOrderId)
            ->orderBy('soi.id')
            ->get([
                'soi.id',
                'soi.product_id',
                Db::raw("COALESCE(soi.product_no, p.product_no, '') as product_no"),
                Db::raw("COALESCE(soi.sku_no, p.sku_no, '') as sku_no"),
                Db::raw("COALESCE(soi.name_zh, p.name_zh, '') as name_zh"),
                Db::raw("COALESCE(soi.name_en, p.name_en, '') as name_en"),
                Db::raw("COALESCE(soi.pic, p.pic, '') as pic"),
                Db::raw("COALESCE(soi.category_name, pc.name, '') as category_name"),
                Db::raw("COALESCE(soi.unit_code, p.unit_code, '') as unit_code"),
                Db::raw("COALESCE(soi.unit_name, u.unit_name, '') as unit_name"),
                Db::raw("COALESCE(soi.spec_zh, p.spec_zh, '') as spec_zh"),
                Db::raw("COALESCE(soi.spec_en, p.spec_en, '') as spec_en"),
                Db::raw("COALESCE(soi.hs_code, p.hs_code, '') as hs_code"),
                Db::raw('COALESCE(soi.purchase_price, p.purchase_price, 0) as purchase_price'),
                Db::raw('COALESCE(soi.sales_price, p.sales_price, 0) as sales_price'),
                Db::raw("COALESCE(soi.package_unit, p.package_unit, '') as package_unit"),
                Db::raw('COALESCE(soi.inner_qty, p.inner_qty, 0) as inner_qty'),
                Db::raw('COALESCE(soi.length_cm, p.length_cm, 0) as length_cm'),
                Db::raw('COALESCE(soi.width_cm, p.width_cm, 0) as width_cm'),
                Db::raw('COALESCE(soi.height_cm, p.height_cm, 0) as height_cm'),
                Db::raw('COALESCE(soi.volume_m3, p.volume_m3, 0) as volume_m3'),
                Db::raw('COALESCE(soi.gross_weight, p.gross_weight, 0) as gross_weight'),
                Db::raw('COALESCE(soi.net_weight, p.net_weight, 0) as net_weight'),
                Db::raw('COALESCE(soi.quantity, 0) as quantity'),
                Db::raw('COALESCE(soi.box_count, 0) as box_count'),
                Db::raw('COALESCE(soi.total_net_weight, 0) as total_net_weight'),
                Db::raw('COALESCE(soi.total_gross_weight, 0) as total_gross_weight'),
                Db::raw('COALESCE(soi.total_volume_m3, 0) as total_volume_m3'),
                Db::raw("COALESCE(soi.remark, '') as remark"),
                Db::raw("COALESCE(soi.attr1, p.attr1, '') as attr1"),
                Db::raw("COALESCE(soi.attr2, p.attr2, '') as attr2"),
                Db::raw("COALESCE(soi.attr3, p.attr3, '') as attr3"),
                Db::raw("COALESCE(soi.attr4, p.attr4, '') as attr4"),
                Db::raw("COALESCE(soi.attr5, p.attr5, '') as attr5"),
                Db::raw("COALESCE(soi.attr6, p.attr6, '') as attr6"),
                Db::raw("COALESCE(soi.attr7, p.attr7, '') as attr7"),
                Db::raw("COALESCE(soi.attr8, p.attr8, '') as attr8"),
                Db::raw("COALESCE(soi.attr9, p.attr9, '') as attr9"),
                Db::raw("COALESCE(soi.attr10, p.attr10, '') as attr10"),
            ])
            ->map(fn (SampleOrderItem $item): array => $item->toArray())
            ->toArray();

        return array_map(function (array $row): array {
            return [
                'id' => (int)($row['id'] ?? 0),
                'product_id' => (int)($row['product_id'] ?? 0),
                'product_no' => (string)($row['product_no'] ?? ''),
                'sku_no' => (string)($row['sku_no'] ?? ''),
                'name_zh' => (string)($row['name_zh'] ?? ''),
                'name_en' => (string)($row['name_en'] ?? ''),
                'pic' => (string)($row['pic'] ?? ''),
                'category_name' => (string)($row['category_name'] ?? ''),
                'unit_code' => (string)($row['unit_code'] ?? ''),
                'unit_name' => (string)($row['unit_name'] ?? ''),
                'spec_zh' => (string)($row['spec_zh'] ?? ''),
                'spec_en' => (string)($row['spec_en'] ?? ''),
                'hs_code' => (string)($row['hs_code'] ?? ''),
                'purchase_price' => Money::format($row['purchase_price'] ?? '0'),
                'sales_price' => Money::format($row['sales_price'] ?? '0'),
                'package_unit' => (string)($row['package_unit'] ?? ''),
                'inner_qty' => (float)($row['inner_qty'] ?? 0),
                'length_cm' => (float)($row['length_cm'] ?? 0),
                'width_cm' => (float)($row['width_cm'] ?? 0),
                'height_cm' => (float)($row['height_cm'] ?? 0),
                'volume_m3' => (float)($row['volume_m3'] ?? 0),
                'gross_weight' => (float)($row['gross_weight'] ?? 0),
                'net_weight' => (float)($row['net_weight'] ?? 0),
                'quantity' => (float)($row['quantity'] ?? 0),
                'box_count' => (float)($row['box_count'] ?? 0),
                'total_net_weight' => (float)($row['total_net_weight'] ?? 0),
                'total_gross_weight' => (float)($row['total_gross_weight'] ?? 0),
                'total_volume_m3' => (float)($row['total_volume_m3'] ?? 0),
                'remark' => (string)($row['remark'] ?? ''),
                'attr1' => (string)($row['attr1'] ?? ''),
                'attr2' => (string)($row['attr2'] ?? ''),
                'attr3' => (string)($row['attr3'] ?? ''),
                'attr4' => (string)($row['attr4'] ?? ''),
                'attr5' => (string)($row['attr5'] ?? ''),
                'attr6' => (string)($row['attr6'] ?? ''),
                'attr7' => (string)($row['attr7'] ?? ''),
                'attr8' => (string)($row['attr8'] ?? ''),
                'attr9' => (string)($row['attr9'] ?? ''),
                'attr10' => (string)($row['attr10'] ?? ''),
            ];
        }, $rows);
    }

    private function normalizedItems(string $itemsJson): array
    {
        $decoded = json_decode($itemsJson, true);
        if (!is_array($decoded)) {
            throw new BusinessException('产品数据格式错误');
        }

        $productIds = [];
        foreach ($decoded as $row) {
            $productId = (int)($row['product_id'] ?? 0);
            if ($productId > 0) {
                $productIds[] = $productId;
            }
        }
        $productIds = array_values(array_unique($productIds));
        $productMap = $this->productSnapshotMap($productIds);

        $items = [];
        foreach ($decoded as $row) {
            $item = $this->normalizedItem($row, $productMap);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        if ($items === []) {
            throw new BusinessException('请至少添加一个寄样产品');
        }

        return $items;
    }

    private function normalizedItem(array $row, array $productMap): ?array
    {
        $productId = (int)($row['product_id'] ?? 0);
        $quantity = (float)($row['quantity'] ?? 0);
        if ($productId <= 0 || $quantity <= 0) {
            return null;
        }

        $product = $productMap[$productId] ?? null;
        if (!is_array($product)) {
            throw new BusinessException('存在无效的寄样产品');
        }

        $remark = trim((string)($row['remark'] ?? ''));
        $metrics = $this->detailMetrics(
            $quantity,
            (float)($product['inner_qty'] ?? 0),
            (float)($product['net_weight'] ?? 0),
            (float)($product['gross_weight'] ?? 0),
            (float)($product['volume_m3'] ?? 0)
        );

        return [
            'product_id' => $productId,
            'product_no' => (string)($product['product_no'] ?? ''),
            'sku_no' => (string)($product['sku_no'] ?? ''),
            'name_zh' => (string)($product['name_zh'] ?? ''),
            'name_en' => (string)($product['name_en'] ?? ''),
            'pic' => (string)($product['pic'] ?? ''),
            'category_name' => (string)($product['category_name'] ?? ''),
            'unit_code' => (string)($product['unit_code'] ?? ''),
            'unit_name' => (string)($product['unit_name'] ?? ''),
            'spec_zh' => (string)($product['spec_zh'] ?? ''),
            'spec_en' => (string)($product['spec_en'] ?? ''),
            'hs_code' => (string)($product['hs_code'] ?? ''),
            'purchase_price' => Money::format($product['purchase_price'] ?? '0'),
            'sales_price' => Money::format($product['sales_price'] ?? '0'),
            'package_unit' => (string)($product['package_unit'] ?? ''),
            'inner_qty' => (float)($product['inner_qty'] ?? 0),
            'length_cm' => (float)($product['length_cm'] ?? 0),
            'width_cm' => (float)($product['width_cm'] ?? 0),
            'height_cm' => (float)($product['height_cm'] ?? 0),
            'volume_m3' => (float)($product['volume_m3'] ?? 0),
            'gross_weight' => (float)($product['gross_weight'] ?? 0),
            'net_weight' => (float)($product['net_weight'] ?? 0),
            'quantity' => $quantity,
            'box_count' => $metrics['box_count'],
            'total_net_weight' => $metrics['total_net_weight'],
            'total_gross_weight' => $metrics['total_gross_weight'],
            'total_volume_m3' => $metrics['total_volume_m3'],
            'remark' => $remark,
            'attr1' => (string)($product['attr1'] ?? ''),
            'attr2' => (string)($product['attr2'] ?? ''),
            'attr3' => (string)($product['attr3'] ?? ''),
            'attr4' => (string)($product['attr4'] ?? ''),
            'attr5' => (string)($product['attr5'] ?? ''),
            'attr6' => (string)($product['attr6'] ?? ''),
            'attr7' => (string)($product['attr7'] ?? ''),
            'attr8' => (string)($product['attr8'] ?? ''),
            'attr9' => (string)($product['attr9'] ?? ''),
            'attr10' => (string)($product['attr10'] ?? ''),
        ];
    }

    private function persistItems(int $sampleOrderId, array $items): void
    {
        $deleteQuery = SampleOrderItem::query()->where('sample_order_id', $sampleOrderId);
        TenantScopeFilter::apply($deleteQuery);
        $deleteQuery->delete();

        $now = SampleOrderItem::nowString();
        foreach ($items as $item) {
            SampleOrderItem::query()->create(TenantScopeFilter::fill($item + [
                'sample_order_id' => $sampleOrderId,
                'unit_price' => 0,
                'amount' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    private function orderData(array $payload, array $customer, int $currentUserId, SampleOrder $order): array
    {
        $status = $this->normalizedStatus((string)($payload['status'] ?? 'CREATED'));
        $sampleDate = trim((string)($payload['sample_date'] ?? ''));
        if ($sampleDate === '') {
            throw new BusinessException('寄样日期不能为空');
        }

        $serviceProviderId = (int)($payload['service_provider_id'] ?? 0);
        $serviceProviderName = '';
        if ($serviceProviderId > 0) {
            $providerQuery = ServiceProvider::queryNotDeleted()->where('id', $serviceProviderId);
            $provider = $providerQuery->first(['id', 'name']);
            if ($provider instanceof ServiceProvider) {
                $serviceProviderName = trim((string)($provider->name ?? ''));
            }
        }

        $customerFee = Money::format($payload['customer_fee'] ?? '0');
        $exchangeRate = Money::format($payload['exchange_rate'] ?? '0', 6);
        $rmbAmount = array_key_exists('rmb_amount', $payload)
            ? Money::format($payload['rmb_amount'] ?? '0')
            : Money::mul($customerFee, $exchangeRate);
        if (Money::gt($customerFee, '0') && Money::gt($exchangeRate, '0') && Money::cmp($rmbAmount, '0') === 0) {
            $rmbAmount = Money::mul($customerFee, $exchangeRate);
        }
        $customerOwnerId = (int)($customer['owner_user_id'] ?? $customer['customer_owner_user_id'] ?? 0);
        $ownerUserId = $customerOwnerId > 0 ? $customerOwnerId : ((int)($order->owner_user_id ?? 0) ?: $currentUserId);

        return [
            'customer_id' => (int)($customer['id'] ?? 0),
            'quotation_id' => max(0, (int)($payload['quotation_id'] ?? 0)) ?: null,
            'service_provider_id' => $serviceProviderId > 0 ? $serviceProviderId : null,
            'logistics_company' => $serviceProviderName !== '' ? $serviceProviderName : trim((string)($payload['service_provider_name'] ?? '')),
            'status' => $status,
            'sample_date' => $sampleDate,
            'logistics_no' => trim((string)($payload['logistics_no'] ?? '')),
            'receiver_name' => trim((string)($payload['receiver_name'] ?? '')),
            'receiver_country' => trim((string)($payload['receiver_country'] ?? '')),
            'receiver_phone' => trim((string)($payload['receiver_phone'] ?? '')),
            'receiver_zip_code' => trim((string)($payload['receiver_zip_code'] ?? '')),
            'receiver_address' => trim((string)($payload['receiver_address'] ?? '')),
            'customer_fee' => $customerFee,
            'exchange_rate' => $exchangeRate,
            'rmb_amount' => $rmbAmount,
            'sample_fee_amount' => Money::format($payload['sample_fee_amount'] ?? '0'),
            'self_shipping_fee' => Money::format($payload['self_shipping_fee'] ?? '0'),
            'shipping_fee' => Money::format($payload['self_shipping_fee'] ?? '0'),
            'remark' => trim((string)($payload['remark'] ?? '')),
            'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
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
            'deleted_at' => null,
        ];
    }

    private function normalizedStatus(string $status): string
    {
        $normalized = strtoupper(trim($status));
        return match ($normalized) {
            'CREATED', 'SHIPPED', 'DONE', 'EXCEPTION' => $normalized,
            '备样中' => 'CREATED',
            '已发出' => 'SHIPPED',
            '已签收' => 'DONE',
            '异常备注' => 'EXCEPTION',
            default => throw new BusinessException('寄样状态不正确'),
        };
    }

    private function customerSummary(int $customerId): array
    {
        $customer = Customer::queryNotDeleted('c')
            ->where('c.id', $customerId)
            ->first(['c.id', 'c.customer_no', 'c.name_zh', 'c.folder_path', 'c.owner_user_id']);
        if ($customer === null) {
            throw new BusinessException('客户不存在');
        }

        return $customer->toArray();
    }

    private function customerSummaryOrEmpty(int $customerId): array
    {
        if ($customerId <= 0) {
            return ['id' => 0, 'customer_no' => '', 'name_zh' => '', 'folder_path' => '', 'owner_user_id' => 0];
        }

        return $this->customerSummary($customerId);
    }

    private function customerName(array $customer): string
    {
        $customerNo = trim((string)($customer['customer_no'] ?? ''));
        $name = trim((string)($customer['name_zh'] ?? ''));

        return trim($customerNo . ' ' . $name);
    }

    private function productSnapshotMap(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = Product::queryNotDeleted('p')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.unit_code', '=', 'p.unit_code')
            ->whereIn('p.id', $productIds)
            ->get([
                'p.id',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.pic',
                'pc.name as category_name',
                'p.unit_code',
                'u.unit_name',
                'p.spec_zh',
                'p.spec_en',
                'p.hs_code',
                'p.purchase_price',
                'p.sales_price',
                'p.package_unit',
                'p.inner_qty',
                'p.length_cm',
                'p.width_cm',
                'p.height_cm',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'p.attr1',
                'p.attr2',
                'p.attr3',
                'p.attr4',
                'p.attr5',
                'p.attr6',
                'p.attr7',
                'p.attr8',
                'p.attr9',
                'p.attr10',
            ])
            ->mapWithKeys(static fn (Product $product): array => [
                (int)$product->id => $product->toArray(),
            ])
            ->toArray();

        return $rows;
    }

    private function detailMetrics(
        float $quantity,
        float $innerQty,
        float $netWeight,
        float $grossWeight,
        float $volumeM3
    ): array {
        $boxCount = $innerQty > 0 ? round($quantity / $innerQty, 4) : $quantity;

        return [
            'box_count' => $boxCount,
            'total_net_weight' => round($boxCount * $netWeight, 4),
            'total_gross_weight' => round($boxCount * $grossWeight, 4),
            'total_volume_m3' => round($boxCount * $volumeM3, 6),
        ];
    }

    private function stringNumber(mixed $value): string
    {
        $formatted = rtrim(rtrim(Money::format($value, 6), '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }

    private function salesRemark(array $order): string
    {
        $prefix = '注：从样品单：' . trim((string)($order['sample_no'] ?? '')) . ' 创建';
        $remark = trim((string)($order['remark'] ?? ''));
        if ($remark === '') {
            return $prefix;
        }

        return $remark . "\n" . $prefix;
    }
}
