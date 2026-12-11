<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Quotation;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\StockLedger;
use app\merchant\model\OrderProfitSnapshot;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use app\service\BaseService;
use app\merchant\repository\crm\DictRepository;
use app\merchant\model\QuotationItem;

class TradeDocumentOwnedService extends BaseService
{
    /** 查询商品明细时选取的列和别名。 */
    private const array PRODUCT_SELECT_COLUMNS = [
        'p.id', 'p.product_no', 'p.sku_no', 'p.name_zh', 'p.name_en', 'p.pic',
        'pc.name as category_name', 'p.unit_code', 'u.unit_name', 'p.spec_zh',
        'p.spec_en', 'p.hs_code', 'p.purchase_price', 'p.sales_price',
        'p.package_unit', 'p.inner_qty', 'p.length_cm', 'p.width_cm',
        'p.height_cm', 'p.volume_m3', 'p.gross_weight', 'p.net_weight',
        'p.attr1', 'p.attr2', 'p.attr3', 'p.attr4', 'p.attr5',
        'p.attr6', 'p.attr7', 'p.attr8', 'p.attr9', 'p.attr10',
    ];

    /** 汇总商品明细时使用的分组列。 */
    private const array PRODUCT_GROUP_COLUMNS = [
        'p.id', 'p.product_no', 'p.sku_no', 'p.name_zh', 'p.name_en', 'p.pic',
        'pc.name', 'p.unit_code', 'u.unit_name', 'p.spec_zh', 'p.spec_en',
        'p.hs_code', 'p.purchase_price', 'p.sales_price', 'p.package_unit',
        'p.inner_qty', 'p.length_cm', 'p.width_cm', 'p.height_cm',
        'p.volume_m3', 'p.gross_weight', 'p.net_weight', 'p.attr1',
        'p.attr2', 'p.attr3', 'p.attr4', 'p.attr5', 'p.attr6',
        'p.attr7', 'p.attr8', 'p.attr9', 'p.attr10',
    ];

    public function pagePayload(string $type, int $customerId, int $documentId = 0): array
    {
        $editing = $documentId > 0;
        $scene = $type === 'sales_order' ? 'sales_order_detail' : 'quotation_detail';
        $defaults = $editing
            ? $this->documentDefaults($type, $documentId)
            : $this->defaults($type, $this->customerSummaryOrEmpty($customerId));

        return [
            'type' => $type,
            'title' => $editing
                ? ($type === 'sales_order' ? '编辑销售订单' : '编辑报价单')
                : ($type === 'sales_order' ? '添加销售订单' : '添加报价单'),
            'scene' => $scene,
            'visible_header_custom_fields' => ['shuxing1'],
            'defaults' => $defaults,
            'options' => $this->optionsWithCurrentSelections($defaults),
        ];
    }

    public function salesOrderPagePayloadFromQuotation(int $quotationId): array
    {
        $defaults = $this->salesOrderDefaultsFromQuotation($quotationId);

        return [
            'type' => 'sales_order',
            'title' => '添加销售订单',
            'scene' => 'sales_order_detail',
            'visible_header_custom_fields' => ['shuxing1'],
            'defaults' => $defaults,
            'options' => $this->optionsWithCurrentSelections($defaults),
        ];
    }

    public function salesOrderPagePayloadFromSalesOrder(int $salesOrderId): array
    {
        $defaults = $this->salesOrderDefaultsFromSalesOrder($salesOrderId);

        return [
            'type' => 'sales_order',
            'title' => '添加销售订单',
            'scene' => 'sales_order_detail',
            'visible_header_custom_fields' => ['shuxing1'],
            'defaults' => $defaults,
            'options' => $this->optionsWithCurrentSelections($defaults),
        ];
    }

    public function productPicker(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $query = Product::queryListBase();
        DataScopeFilter::apply($query, $this->dataScopeUserIds($currentUserId), 'p.created_by');
        $this->applyProductFilters($query, $filters);
        $total = (int)(clone $query)->distinct('p.id')->count('p.id');
        $rows = $query->groupBy(self::PRODUCT_GROUP_COLUMNS)
            ->orderByDesc('p.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(self::PRODUCT_SELECT_COLUMNS)
            ->toArray();
        $stockMap = StockLedger::stockQtyMapByProductIds(array_map(static fn (array $row): int => (int)$row['id'], $rows));

        return [
            'items' => array_map(
                fn (array $row): array => $this->mergeItem(
                    $row,
                    ['quantity' => 1, 'unit_price' => Money::format($row['sales_price'] ?? '0')],
                    (float)($stockMap[(int)$row['id']] ?? 0)
                ),
                $rows
            ),
            'total' => $total,
        ];
    }

    public function createQuotation(array $payload, int $currentUserId, ?string $dealerTotal = null): array
    {
        return $this->transaction(function () use ($payload, $currentUserId, $dealerTotal): array {
            $customer = $this->customerSummary((int)($payload['customer_id'] ?? 0));
            $items = $this->resolvedItems((array)($payload['items'] ?? []), $dealerTotal !== null);
            $totals = $this->totals(
                $items,
                Money::format($payload['other_fee_amount'] ?? '0'),
                Money::format($payload['discount_amount'] ?? '0'),
                Money::format($payload['exchange_rate'] ?? '0', 6)
            );
            $now = Quotation::nowString();
            $numbers = new DocumentNumberService();
            $quotation = Quotation::query()->create(TenantScopeFilter::fill([
                'quotation_no' => $numbers->temporary('baojiadan', 'BJ'),
                'customer_id' => $customer['id'],
                'quote_date' => (string)($payload['quote_date'] ?? date('Y-m-d')),
                'valid_until' => array_key_exists('valid_until', $payload)
                    ? $payload['valid_until']
                    : date('Y-m-d'),
                'currency_code' => (string)($payload['currency_code'] ?? ''),
                'exchange_rate' => $totals['exchange_rate'],
                'trade_term_code' => (string)($payload['trade_term_code'] ?? ''),
                'loading_port_code' => (string)($payload['loading_port_code'] ?? ''),
                'destination_port_code' => (string)($payload['destination_port_code'] ?? ''),
                'receipt_method_code' => (string)($payload['receipt_method_code'] ?? ''),
                'total_amount' => $totals['detail_total'],
                'discount_amount' => $totals['discount_amount'],
                'other_fee_amount' => $totals['other_fee_amount'],
                'final_amount' => $dealerTotal ?? $totals['final_amount'],
                'status' => $payload['dealer_quote_status'] ?? 'DRAFT',
                'owner_user_id' => array_key_exists('dealer_store_id', $payload)
                    ? $currentUserId : ((int)($customer['owner_user_id'] ?? $currentUserId ?: 0) ?: null),
                'dealer_store_id' => $payload['dealer_store_id'] ?? null,
                'dealer_quote_snapshot' => $payload['dealer_quote_snapshot'] ?? null,
                'remark' => (string)($payload['remark'] ?? ''),
                'folder_path' => (string)($payload['folder_path'] ?? ''),
                'shuxing1' => (string)($payload['shuxing1'] ?? ''),
                'shuxing2' => (string)($payload['shuxing2'] ?? ''),
                'shuxing3' => (string)($payload['shuxing3'] ?? ''),
                'shuxing4' => (string)($payload['shuxing4'] ?? ''),
                'shuxing5' => (string)($payload['shuxing5'] ?? ''),
                'shuxing6' => (string)($payload['shuxing6'] ?? ''),
                'shuxing7' => (string)($payload['shuxing7'] ?? ''),
                'shuxing8' => (string)($payload['shuxing8'] ?? ''),
                'shuxing9' => (string)($payload['shuxing9'] ?? ''),
                'shuxing10' => (string)($payload['shuxing10'] ?? ''),
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $numbers->assign($quotation, 'quotation_no', 'baojiadan', 'BJ');
            $this->saveQuotationItems((int)$quotation->id, $items);
            return ['id' => (int)$quotation->id, 'quotation_no' => (string)$quotation->quotation_no];
        });
    }

    public function createSalesOrder(array $payload, int $currentUserId): array
    {
        return $this->transaction(function () use ($payload, $currentUserId): array {
            $customer = $this->customerSummary((int)($payload['customer_id'] ?? 0));
            $items = $this->resolvedItems((array)($payload['items'] ?? []));
            $totals = $this->totals(
                $items,
                Money::format($payload['other_fee_amount'] ?? '0'),
                Money::format($payload['discount_amount'] ?? '0'),
                Money::format($payload['exchange_rate'] ?? '0', 6)
            );
            $now = SalesOrder::nowString();
            $numbers = new DocumentNumberService();
            $order = SalesOrder::query()->create(TenantScopeFilter::fill([
                'sales_no' => $numbers->temporary('xiaoshoudingdan', 'XS'),
                'customer_id' => $customer['id'],
                'quotation_id' => (int)($payload['quotation_id'] ?? 0) ?: null,
                'order_date' => (string)($payload['order_date'] ?? date('Y-m-d')),
                'delivery_date' => array_key_exists('delivery_date', $payload)
                    ? $payload['delivery_date']
                    : date('Y-m-d'),
                'currency_code' => (string)($payload['currency_code'] ?? ''),
                'exchange_rate' => $totals['exchange_rate'],
                'sales_status_code' => (string)($payload['sales_status_code'] ?? 'ORDERED'),
                'shipping_status' => 'NOT_SHIPPED',
                'receipt_status' => 'UNRECEIVED',
                'payment_status' => 'UNPAID',
                'trade_term_code' => (string)($payload['trade_term_code'] ?? ''),
                'receipt_method_code' => (string)($payload['receipt_method_code'] ?? ''),
                'loading_port_code' => (string)($payload['loading_port_code'] ?? ''),
                'destination_port_code' => (string)($payload['destination_port_code'] ?? ''),
                'transport_method_code' => (string)($payload['transport_method_code'] ?? ''),
                'total_amount' => $totals['detail_total'],
                'discount_amount' => $totals['discount_amount'],
                'other_fee_amount' => $totals['other_fee_amount'],
                'final_amount' => $totals['final_amount'],
                'owner_user_id' => (int)($customer['owner_user_id'] ?? $currentUserId ?: 0) ?: null,
                'maitou' => (string)($payload['maitou'] ?? ''),
                'remark' => (string)($payload['remark'] ?? ''),
                'folder_path' => (string)($payload['folder_path'] ?? ''),
                'shuxing1' => (string)($payload['shuxing1'] ?? ''),
                'shuxing2' => (string)($payload['shuxing2'] ?? ''),
                'shuxing3' => (string)($payload['shuxing3'] ?? ''),
                'shuxing4' => (string)($payload['shuxing4'] ?? ''),
                'shuxing5' => (string)($payload['shuxing5'] ?? ''),
                'shuxing6' => (string)($payload['shuxing6'] ?? ''),
                'shuxing7' => (string)($payload['shuxing7'] ?? ''),
                'shuxing8' => (string)($payload['shuxing8'] ?? ''),
                'shuxing9' => (string)($payload['shuxing9'] ?? ''),
                'shuxing10' => (string)($payload['shuxing10'] ?? ''),
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $numbers->assign($order, 'sales_no', 'xiaoshoudingdan', 'XS');
            $this->saveSalesOrderItems((int)$order->id, $items);
            $this->syncProfitSnapshot($order);
            return ['id' => (int)$order->id, 'sales_no' => (string)$order->sales_no];
        });
    }

    public function updateQuotation(array $payload, int $currentUserId, ?Quotation $dealerQuotation = null, ?string $dealerTotal = null): array
    {
        return $this->transaction(function () use ($payload, $currentUserId, $dealerQuotation, $dealerTotal): array {
            $quotationId = (int)($payload['id'] ?? 0);
            $quotation = $dealerQuotation ?? Quotation::queryNotDeleted()->where('id', $quotationId)->first();
            if ($quotation === null) {
                throw new BusinessException('报价单不存在');
            }
            $customer = $this->customerSummary((int)($payload['customer_id'] ?? 0));
            $items = $this->resolvedItems((array)($payload['items'] ?? []), $dealerQuotation !== null);
            $totals = $this->totals(
                $items,
                Money::format($payload['other_fee_amount'] ?? '0'),
                Money::format($payload['discount_amount'] ?? '0'),
                Money::format($payload['exchange_rate'] ?? '0', 6)
            );
            $quotation->fill($this->quotationData($payload, $customer, $totals, $currentUserId));
            if ($dealerQuotation !== null) {
                $quotation->fill([
                    'final_amount' => $dealerTotal,
                    'status' => $payload['dealer_quote_status'],
                    'owner_user_id' => $currentUserId,
                    'dealer_quote_snapshot' => $payload['dealer_quote_snapshot'],
                ]);
            }
            $quotation->updated_at = Quotation::nowString();
            $quotation->save();
            QuotationItem::queryByQuotationId($quotationId)->delete();
            $this->saveQuotationItems($quotationId, $items);
            return ['id' => (int)$quotation->id, 'quotation_no' => (string)$quotation->quotation_no];
        });
    }

    public function updateSalesOrder(array $payload, int $currentUserId): array
    {
        return $this->transaction(function () use ($payload, $currentUserId): array {
            $salesOrderId = (int)($payload['id'] ?? 0);
            $order = SalesOrder::queryNotDeleted()->where('id', $salesOrderId)->first();
            if ($order === null) {
                throw new BusinessException('销售订单不存在');
            }
            $customer = $this->customerSummary((int)($payload['customer_id'] ?? 0));
            $items = $this->resolvedItems((array)($payload['items'] ?? []));
            $totals = $this->totals(
                $items,
                Money::format($payload['other_fee_amount'] ?? '0'),
                Money::format($payload['discount_amount'] ?? '0'),
                Money::format($payload['exchange_rate'] ?? '0', 6)
            );
            $order->fill($this->salesOrderData($payload, $customer, $totals, $currentUserId));
            $order->updated_at = SalesOrder::nowString();
            $order->save();
            SalesOrderItem::queryBySalesOrderId($salesOrderId)->delete();
            $this->saveSalesOrderItems($salesOrderId, $items);
            $this->syncProfitSnapshot($order);
            return ['id' => (int)$order->id, 'sales_no' => (string)$order->sales_no];
        });
    }

    private function syncProfitSnapshot(SalesOrder $order): void
    {
        $snapshot = OrderProfitSnapshot::query()
            ->where('sales_order_id', (int)$order->id);
        TenantScopeFilter::apply($snapshot);
        $snapshot = $snapshot->first();

        $salesAmount = Money::format($order->final_amount ?? '0');
        $snapshotData = TenantScopeFilter::fill([
            'sales_order_id' => (int)$order->id,
            'currency_code' => trim((string)($order->currency_code ?? '')) ?: 'USD',
            'sales_amount' => $salesAmount,
            'purchase_amount' => '0.0000',
            'logistics_amount' => '0.0000',
            'other_cost_amount' => '0.0000',
            'gross_profit' => $salesAmount,
            'gross_profit_rate' => Money::gt($salesAmount, '0') ? '1.0000' : '0.0000',
            'snapshot_at' => SalesOrder::nowString(),
        ]);

        if ($snapshot === null) {
            $snapshotData['created_at'] = SalesOrder::nowString();
            OrderProfitSnapshot::query()->create($snapshotData);
            return;
        }

        $snapshot->fill($snapshotData);
        $snapshot->save();
    }

    private function defaults(string $type, array $customer): array
    {
        $today = date('Y-m-d');

        $tradeTermCode = '';
        $currencyCode = '';
        $receiptMethodCode = '';
        $loadingPortCode = '';
        $destinationPortCode = '';
        $transportMethodCode = '';

        if ($type === 'quotation') {
            $tradeTermCode = $this->preferredDictValue('TRADE_TERM', 'FOB');
            $currencyCode = $this->preferredDictValue('CURRENCY', 'USD', '美元');
            $receiptMethodCode = $this->preferredDictValue('RECEIPT_METHOD', 'T/T ,30% advance payment ,70%balance Before the shipment');
            $loadingPortCode = $this->preferredDictValue('LOADING_PORT', '青岛港');
            $destinationPortCode = $this->preferredDictValue('DESTINATION_PORT', '洛杉矶');
        } elseif ($type === 'sales_order') {
            $tradeTermCode = $this->preferredDictValue('TRADE_TERM', 'CIF');
            $currencyCode = $this->preferredDictValue('CURRENCY', 'USD', '美元');
            $receiptMethodCode = $this->preferredDictValue('RECEIPT_METHOD', 'T/T ,30% advance payment ,70%balance Before the shipment');
            $loadingPortCode = $this->preferredDictValue('LOADING_PORT', '青岛港');
            $destinationPortCode = $this->preferredDictValue('DESTINATION_PORT', '洛杉矶');
            $transportMethodCode = $this->preferredDictValue('TRANSPORT_MODE', 'BY SEA');
        }

        return [
            'id' => 0,
            'customer_id' => (int)$customer['id'],
            'quotation_id' => 0,
            'customer_name' => $this->customerName($customer),
            'quote_date' => $today,
            'valid_until' => $today,
            'order_date' => $today,
            'delivery_date' => $today,
            'trade_term_code' => $tradeTermCode,
            'currency_code' => $currencyCode,
            'receipt_method_code' => $receiptMethodCode,
            'loading_port_code' => $loadingPortCode,
            'destination_port_code' => $destinationPortCode,
            'transport_method_code' => $transportMethodCode,
            'folder_path' => (string)($customer['folder_path'] ?? ''),
            'sales_status_code' => $type === 'sales_order' ? 'ORDERED' : '',
            'items' => [],
        ];
    }

    private function options(): array
    {
        $dict = new DictRepository();
        return [
            'trade_terms' => $dict->itemsByCode('TRADE_TERM'),
            'currencies' => $dict->itemsByCode('CURRENCY'),
            'receipt_methods' => $dict->itemsByCode('RECEIPT_METHOD'),
            'loading_ports' => $dict->itemsByCode('LOADING_PORT'),
            'destination_ports' => $dict->itemsByCode('DESTINATION_PORT'),
            'transport_modes' => $dict->itemsByCode('TRANSPORT_MODE'),
            'sales_statuses' => $dict->itemsByCode('SALES_STATUS'),
        ];
    }

    private function optionsWithCurrentSelections(array $defaults): array
    {
        $options = $this->options();
        $mapping = [
            'trade_terms' => 'trade_term_code',
            'currencies' => 'currency_code',
            'receipt_methods' => 'receipt_method_code',
            'loading_ports' => 'loading_port_code',
            'destination_ports' => 'destination_port_code',
            'transport_modes' => 'transport_method_code',
            'sales_statuses' => 'sales_status_code',
        ];

        foreach ($mapping as $optionKey => $fieldKey) {
            $value = trim((string)($defaults[$fieldKey] ?? ''));
            if ($value === '') {
                continue;
            }

            $items = $options[$optionKey] ?? [];
            $exists = false;
            foreach ($items as $item) {
                if (trim((string)($item['item_value'] ?? '')) === $value) {
                    $exists = true;
                    break;
                }
            }

            if (!$exists) {
                $items[] = [
                    'item_label' => $value,
                    'item_value' => $value,
                    'item_color' => null,
                ];
            }

            $options[$optionKey] = $items;
        }

        return $options;
    }

    private function customerSummary(int $customerId): array
    {
        $customer = Customer::queryNotDeleted('c')->where('c.id', $customerId)->first(['c.id', 'c.customer_no', 'c.name_zh', 'c.folder_path', 'c.owner_user_id']);
        if ($customer === null) {
            throw new BusinessException('客户不存在');
        }
        return $customer->toArray();
    }

    private function customerSummaryOrEmpty(int $customerId): array
    {
        if ($customerId <= 0) {
            return ['id' => 0, 'customer_no' => '', 'name_zh' => '', 'folder_path' => '', 'owner_user_id' => null];
        }
        return $this->customerSummary($customerId);
    }

    private function customerName(array $customer): string
    {
        return trim((string)($customer['customer_no'] ?? '') . ' ' . (string)($customer['name_zh'] ?? ''));
    }

    private function documentDefaults(string $type, int $documentId): array
    {
        return $type === 'sales_order'
            ? $this->salesOrderDefaults($documentId)
            : $this->quotationDefaults($documentId);
    }

    private function quotationDefaults(int $quotationId): array
    {
        $quotation = Quotation::queryNotDeleted()->where('id', $quotationId)->first();
        if ($quotation === null) {
            throw new BusinessException('报价单不存在');
        }
        $customer = $this->customerSummary((int)$quotation->customer_id);
        return [
            'id' => (int)$quotation->id,
            'customer_id' => (int)$quotation->customer_id,
            'customer_name' => $this->customerName($customer),
            'quote_date' => (string)($quotation->quote_date ?? date('Y-m-d')),
            'valid_until' => (string)($quotation->valid_until ?? ''),
            'currency_code' => (string)($quotation->currency_code ?? ''),
            'exchange_rate' => (string)($quotation->exchange_rate ?? ''),
            'trade_term_code' => (string)($quotation->trade_term_code ?? ''),
            'loading_port_code' => (string)($quotation->loading_port_code ?? ''),
            'destination_port_code' => (string)($quotation->destination_port_code ?? ''),
            'receipt_method_code' => (string)($quotation->receipt_method_code ?? ''),
            'other_fee_amount' => Money::format($quotation->other_fee_amount ?? '0'),
            'discount_amount' => Money::format($quotation->discount_amount ?? '0'),
            'remark' => (string)($quotation->remark ?? ''),
            'folder_path' => (string)($quotation->folder_path ?? ''),
            'shuxing1' => (string)($quotation->shuxing1 ?? ''),
            'shuxing2' => (string)($quotation->shuxing2 ?? ''),
            'shuxing3' => (string)($quotation->shuxing3 ?? ''),
            'shuxing4' => (string)($quotation->shuxing4 ?? ''),
            'shuxing5' => (string)($quotation->shuxing5 ?? ''),
            'shuxing6' => (string)($quotation->shuxing6 ?? ''),
            'shuxing7' => (string)($quotation->shuxing7 ?? ''),
            'shuxing8' => (string)($quotation->shuxing8 ?? ''),
            'shuxing9' => (string)($quotation->shuxing9 ?? ''),
            'shuxing10' => (string)($quotation->shuxing10 ?? ''),
            'items' => QuotationItem::queryByQuotationId($quotationId)->orderBy('id')->get()->toArray(),
        ];
    }

    private function salesOrderDefaults(int $salesOrderId): array
    {
        $order = SalesOrder::queryNotDeleted()->where('id', $salesOrderId)->first();
        if ($order === null) {
            throw new BusinessException('销售订单不存在');
        }
        $customer = $this->customerSummary((int)$order->customer_id);
        $items = SalesOrderItem::queryBySalesOrderId($salesOrderId)
            ->orderBy('id')
            ->get()
            ->toArray();

        return [
            'id' => (int)$order->id,
            'customer_id' => (int)$order->customer_id,
            'quotation_id' => (int)($order->quotation_id ?? 0),
            'customer_name' => $this->customerName($customer),
            'order_date' => (string)($order->order_date ?? date('Y-m-d')),
            'delivery_date' => (string)($order->delivery_date ?? ''),
            'currency_code' => (string)($order->currency_code ?? ''),
            'exchange_rate' => (string)($order->exchange_rate ?? ''),
            'trade_term_code' => (string)($order->trade_term_code ?? ''),
            'receipt_method_code' => (string)($order->receipt_method_code ?? ''),
            'loading_port_code' => (string)($order->loading_port_code ?? ''),
            'destination_port_code' => (string)($order->destination_port_code ?? ''),
            'transport_method_code' => (string)($order->transport_method_code ?? ''),
            'sales_status_code' => (string)($order->sales_status_code ?? 'ORDERED'),
            'other_fee_amount' => Money::format($order->other_fee_amount ?? '0'),
            'discount_amount' => Money::format($order->discount_amount ?? '0'),
            'maitou' => (string)($order->maitou ?? ''),
            'remark' => (string)($order->remark ?? ''),
            'folder_path' => (string)($order->folder_path ?? ''),
            'shuxing1' => (string)($order->shuxing1 ?? ''),
            'shuxing2' => (string)($order->shuxing2 ?? ''),
            'shuxing3' => (string)($order->shuxing3 ?? ''),
            'shuxing4' => (string)($order->shuxing4 ?? ''),
            'shuxing5' => (string)($order->shuxing5 ?? ''),
            'shuxing6' => (string)($order->shuxing6 ?? ''),
            'shuxing7' => (string)($order->shuxing7 ?? ''),
            'shuxing8' => (string)($order->shuxing8 ?? ''),
            'shuxing9' => (string)($order->shuxing9 ?? ''),
            'shuxing10' => (string)($order->shuxing10 ?? ''),
            'items' => $this->hydrateDocumentItems($items),
        ];
    }

    private function salesOrderDefaultsFromQuotation(int $quotationId): array
    {
        $quotation = Quotation::queryNotDeleted()->where('id', $quotationId)->first();
        if ($quotation === null) {
            throw new BusinessException('报价单不存在');
        }

        $customer = $this->customerSummary((int)$quotation->customer_id);
        $items = QuotationItem::queryByQuotationId($quotationId)
            ->orderBy('id')
            ->get()
            ->map(static function (QuotationItem $item): array {
                $payload = $item->toArray();
                unset($payload['id'], $payload['quotation_id']);
                return $payload;
            })
            ->all();
        $items = $this->hydrateDocumentItems($items);

        $remarkPrefix = '注：从报价单：' . (string)($quotation->quotation_no ?? '') . ' 创建';
        $remark = trim((string)($quotation->remark ?? ''));
        if ($remark !== '') {
            $remark .= "\n" . $remarkPrefix;
        } else {
            $remark = $remarkPrefix;
        }

        return [
            'id' => 0,
            'customer_id' => (int)$quotation->customer_id,
            'quotation_id' => (int)$quotation->id,
            'customer_name' => $this->customerName($customer),
            'order_date' => date('Y-m-d'),
            'delivery_date' => date('Y-m-d'),
            'currency_code' => (string)($quotation->currency_code ?? ''),
            'exchange_rate' => (string)($quotation->exchange_rate ?? ''),
            'trade_term_code' => (string)($quotation->trade_term_code ?? ''),
            'receipt_method_code' => (string)($quotation->receipt_method_code ?? ''),
            'loading_port_code' => (string)($quotation->loading_port_code ?? ''),
            'destination_port_code' => (string)($quotation->destination_port_code ?? ''),
            'transport_method_code' => $this->preferredDictValue('TRANSPORT_MODE', 'BY SEA'),
            'sales_status_code' => 'ORDERED',
            'other_fee_amount' => Money::format($quotation->other_fee_amount ?? '0'),
            'discount_amount' => Money::format($quotation->discount_amount ?? '0'),
            'folder_path' => (string)($quotation->folder_path ?? ''),
            'remark' => $remark,
            'shuxing1' => (string)($quotation->shuxing1 ?? ''),
            'shuxing2' => (string)($quotation->shuxing2 ?? ''),
            'shuxing3' => (string)($quotation->shuxing3 ?? ''),
            'shuxing4' => (string)($quotation->shuxing4 ?? ''),
            'shuxing5' => (string)($quotation->shuxing5 ?? ''),
            'shuxing6' => (string)($quotation->shuxing6 ?? ''),
            'shuxing7' => (string)($quotation->shuxing7 ?? ''),
            'shuxing8' => (string)($quotation->shuxing8 ?? ''),
            'shuxing9' => (string)($quotation->shuxing9 ?? ''),
            'shuxing10' => (string)($quotation->shuxing10 ?? ''),
            'items' => $items,
        ];
    }

    private function salesOrderDefaultsFromSalesOrder(int $salesOrderId): array
    {
        $order = SalesOrder::queryNotDeleted()->where('id', $salesOrderId)->first();
        if ($order === null) {
            throw new BusinessException('销售订单不存在');
        }

        $customer = $this->customerSummary((int)$order->customer_id);
        $items = SalesOrderItem::queryBySalesOrderId($salesOrderId)
            ->orderBy('id')
            ->get()
            ->map(static function (SalesOrderItem $item): array {
                $payload = $item->toArray();
                unset($payload['id'], $payload['sales_order_id']);
                return $payload;
            })
            ->all();
        $items = $this->hydrateDocumentItems($items);

        $remarkPrefix = '注：从销售订单：' . (string)($order->sales_no ?? '') . ' 创建';
        $remark = trim((string)($order->remark ?? ''));
        if ($remark !== '') {
            $remark .= "\n" . $remarkPrefix;
        } else {
            $remark = $remarkPrefix;
        }

        return [
            'id' => 0,
            'customer_id' => (int)$order->customer_id,
            'quotation_id' => (int)($order->quotation_id ?? 0),
            'customer_name' => $this->customerName($customer),
            'order_date' => date('Y-m-d'),
            'delivery_date' => (string)($order->delivery_date ?? date('Y-m-d')),
            'currency_code' => (string)($order->currency_code ?? ''),
            'exchange_rate' => (string)($order->exchange_rate ?? ''),
            'trade_term_code' => (string)($order->trade_term_code ?? ''),
            'receipt_method_code' => (string)($order->receipt_method_code ?? ''),
            'loading_port_code' => (string)($order->loading_port_code ?? ''),
            'destination_port_code' => (string)($order->destination_port_code ?? ''),
            'transport_method_code' => (string)($order->transport_method_code ?? ''),
            'sales_status_code' => 'ORDERED',
            'other_fee_amount' => Money::format($order->other_fee_amount ?? '0'),
            'discount_amount' => Money::format($order->discount_amount ?? '0'),
            'maitou' => (string)($order->maitou ?? ''),
            'folder_path' => (string)($order->folder_path ?? ''),
            'remark' => $remark,
            'shuxing1' => (string)($order->shuxing1 ?? ''),
            'shuxing2' => (string)($order->shuxing2 ?? ''),
            'shuxing3' => (string)($order->shuxing3 ?? ''),
            'shuxing4' => (string)($order->shuxing4 ?? ''),
            'shuxing5' => (string)($order->shuxing5 ?? ''),
            'shuxing6' => (string)($order->shuxing6 ?? ''),
            'shuxing7' => (string)($order->shuxing7 ?? ''),
            'shuxing8' => (string)($order->shuxing8 ?? ''),
            'shuxing9' => (string)($order->shuxing9 ?? ''),
            'shuxing10' => (string)($order->shuxing10 ?? ''),
            'items' => $items,
        ];
    }

    private function resolvedItems(array $items, bool $dealerQuote = false): array
    {
        if ($items === []) {
            throw new BusinessException('请至少添加一个产品');
        }

        $productIds = array_values(array_unique(array_filter(array_map(static fn (array $item): int => (int)($item['product_id'] ?? 0), $items))));
        $products = Product::queryListBase()->whereIn('p.id', $productIds)->get(self::PRODUCT_SELECT_COLUMNS)->keyBy('id')->toArray();
        $stockMap = StockLedger::stockQtyMapByProductIds($productIds);
        $result = [];
        foreach ($items as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $product = $products[$productId] ?? null;
            if (!is_array($product)) {
                throw new BusinessException('存在无效产品');
            }
            // 经销商报价明细的单位由报价服务按商品价盘校验后传入。
            if ($dealerQuote && $item['unit_code'] !== $product['unit_code']) {
                $product['unit_code'] = $item['unit_code'];
                $product['unit_name'] = $item['unit_code'];
            }
            $result[] = $this->mergeItem($product, $item, $stockMap[$productId] ?? 0.0);
        }
        return $result;
    }

    private function mergeItem(array $product, array $item, float $stockQty): array
    {
        $qty = max(0.0001, (float)($item['quantity'] ?? 1));
        $unitPrice = Money::format($item['unit_price'] ?? ($product['sales_price'] ?? '0'));
        $innerQty = max(0.0, (float)($product['inner_qty'] ?? 0));
        $boxCount = $innerQty > 0 ? $qty / $innerQty : $qty;
        return [
            'product_id' => (int)$product['id'],
            'product_no' => (string)($product['product_no'] ?? ''),
            'sku_no' => (string)($product['sku_no'] ?? ''),
            'name_zh' => (string)($product['name_zh'] ?? ''),
            'name_en' => (string)($product['name_en'] ?? ''),
            'pic' => (string)($product['pic'] ?? ''),
            'category_name' => (string)($product['category_name'] ?? ''),
            'unit_code' => (string)($product['unit_code'] ?? ''),
            'unit_name' => trim((string)($product['unit_name'] ?? '')) ?: (string)($product['unit_code'] ?? ''),
            'spec_zh' => (string)($product['spec_zh'] ?? ''),
            'spec_en' => (string)($product['spec_en'] ?? ''),
            'hs_code' => (string)($product['hs_code'] ?? ''),
            'purchase_price' => Money::format($product['purchase_price'] ?? '0'),
            'sales_price' => Money::format($product['sales_price'] ?? '0'),
            'package_unit' => (string)($product['package_unit'] ?? ''),
            'inner_qty' => $innerQty,
            'length_cm' => (float)($product['length_cm'] ?? 0),
            'width_cm' => (float)($product['width_cm'] ?? 0),
            'height_cm' => (float)($product['height_cm'] ?? 0),
            'volume_m3' => (float)($product['volume_m3'] ?? 0),
            'gross_weight' => (float)($product['gross_weight'] ?? 0),
            'net_weight' => (float)($product['net_weight'] ?? 0),
            'inventory_qty' => $stockQty,
            'unit_price' => $unitPrice,
            'quantity' => $qty,
            'amount' => Money::mul($unitPrice, (string)$qty),
            'box_count' => $boxCount,
            'total_net_weight' => (float)($product['net_weight'] ?? 0) * $qty,
            'total_gross_weight' => (float)($product['gross_weight'] ?? 0) * $qty,
            'total_volume_m3' => (float)($product['volume_m3'] ?? 0) * $qty,
            'remark' => (string)($item['remark'] ?? ''),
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

    private function totals(array $items, mixed $otherFee, mixed $discount, mixed $exchangeRate): array
    {
        $detailTotal = '0.0000';
        foreach ($items as $item) {
            $detailTotal = Money::add($detailTotal, $item['amount'] ?? '0');
        }
        $otherFeeAmount = Money::format($otherFee);
        $discountAmount = Money::format($discount);
        $finalAmount = Money::sub(Money::add($detailTotal, $otherFeeAmount), $discountAmount);
        return [
            'detail_total' => $detailTotal,
            'other_fee_amount' => $otherFeeAmount,
            'discount_amount' => $discountAmount,
            'final_amount' => $finalAmount,
            'exchange_rate' => Money::format($exchangeRate, 6),
        ];
    }

    private function quotationData(array $payload, array $customer, array $totals, int $currentUserId): array
    {
        return [
            'customer_id' => $customer['id'],
            'quote_date' => (string)($payload['quote_date'] ?? date('Y-m-d')),
            'valid_until' => array_key_exists('valid_until', $payload)
                ? $payload['valid_until']
                : date('Y-m-d'),
            'currency_code' => (string)($payload['currency_code'] ?? ''),
            'exchange_rate' => $totals['exchange_rate'],
            'trade_term_code' => (string)($payload['trade_term_code'] ?? ''),
            'loading_port_code' => (string)($payload['loading_port_code'] ?? ''),
            'destination_port_code' => (string)($payload['destination_port_code'] ?? ''),
            'receipt_method_code' => (string)($payload['receipt_method_code'] ?? ''),
            'total_amount' => $totals['detail_total'],
            'discount_amount' => $totals['discount_amount'],
            'other_fee_amount' => $totals['other_fee_amount'],
            'final_amount' => $totals['final_amount'],
            'status' => 'DRAFT',
            'owner_user_id' => (int)($customer['owner_user_id'] ?? $currentUserId ?: 0) ?: null,
            'remark' => (string)($payload['remark'] ?? ''),
            'folder_path' => (string)($payload['folder_path'] ?? ''),
            'shuxing1' => (string)($payload['shuxing1'] ?? ''),
            'shuxing2' => (string)($payload['shuxing2'] ?? ''),
            'shuxing3' => (string)($payload['shuxing3'] ?? ''),
            'shuxing4' => (string)($payload['shuxing4'] ?? ''),
            'shuxing5' => (string)($payload['shuxing5'] ?? ''),
            'shuxing6' => (string)($payload['shuxing6'] ?? ''),
            'shuxing7' => (string)($payload['shuxing7'] ?? ''),
            'shuxing8' => (string)($payload['shuxing8'] ?? ''),
            'shuxing9' => (string)($payload['shuxing9'] ?? ''),
            'shuxing10' => (string)($payload['shuxing10'] ?? ''),
        ];
    }

    private function salesOrderData(array $payload, array $customer, array $totals, int $currentUserId): array
    {
        return [
            'customer_id' => $customer['id'],
            'quotation_id' => (int)($payload['quotation_id'] ?? 0) ?: null,
            'order_date' => (string)($payload['order_date'] ?? date('Y-m-d')),
            'delivery_date' => array_key_exists('delivery_date', $payload)
                ? $payload['delivery_date']
                : date('Y-m-d'),
            'currency_code' => (string)($payload['currency_code'] ?? ''),
            'exchange_rate' => $totals['exchange_rate'],
            'sales_status_code' => (string)($payload['sales_status_code'] ?? 'ORDERED'),
            'shipping_status' => 'NOT_SHIPPED',
            'receipt_status' => 'UNRECEIVED',
            'payment_status' => 'UNPAID',
            'trade_term_code' => (string)($payload['trade_term_code'] ?? ''),
            'receipt_method_code' => (string)($payload['receipt_method_code'] ?? ''),
            'loading_port_code' => (string)($payload['loading_port_code'] ?? ''),
            'destination_port_code' => (string)($payload['destination_port_code'] ?? ''),
            'transport_method_code' => (string)($payload['transport_method_code'] ?? ''),
            'total_amount' => $totals['detail_total'],
            'discount_amount' => $totals['discount_amount'],
            'other_fee_amount' => $totals['other_fee_amount'],
            'final_amount' => $totals['final_amount'],
            'owner_user_id' => (int)($customer['owner_user_id'] ?? $currentUserId ?: 0) ?: null,
            'maitou' => (string)($payload['maitou'] ?? ''),
            'remark' => (string)($payload['remark'] ?? ''),
            'folder_path' => (string)($payload['folder_path'] ?? ''),
            'shuxing1' => (string)($payload['shuxing1'] ?? ''),
            'shuxing2' => (string)($payload['shuxing2'] ?? ''),
            'shuxing3' => (string)($payload['shuxing3'] ?? ''),
            'shuxing4' => (string)($payload['shuxing4'] ?? ''),
            'shuxing5' => (string)($payload['shuxing5'] ?? ''),
            'shuxing6' => (string)($payload['shuxing6'] ?? ''),
            'shuxing7' => (string)($payload['shuxing7'] ?? ''),
            'shuxing8' => (string)($payload['shuxing8'] ?? ''),
            'shuxing9' => (string)($payload['shuxing9'] ?? ''),
            'shuxing10' => (string)($payload['shuxing10'] ?? ''),
        ];
    }

    private function preferredDictValue(string $dictCode, string ...$preferredValues): string
    {
        $items = (new DictRepository())->itemsByCode($dictCode);
        if ($items === []) {
            return '';
        }

        foreach ($preferredValues as $preferredValue) {
            $preferred = trim($preferredValue);
            if ($preferred === '') {
                continue;
            }

            foreach ($items as $item) {
                $value = trim((string)($item['item_value'] ?? ''));
                $label = trim((string)($item['item_label'] ?? ''));
                if ($value === $preferred || $label === $preferred) {
                    return $value !== '' ? $value : $label;
                }
            }
        }

        return trim((string)($items[0]['item_value'] ?? ''));
    }

    private function saveQuotationItems(int $quotationId, array $items): void
    {
        $now = QuotationItem::nowString();
        foreach ($items as $item) {
            QuotationItem::query()->create(TenantScopeFilter::fill(array_merge($item, [
                'quotation_id' => $quotationId,
                'created_at' => $now,
                'updated_at' => $now,
            ])));
        }
    }

    private function saveSalesOrderItems(int $salesOrderId, array $items): void
    {
        $now = SalesOrderItem::nowString();
        foreach ($items as $item) {
            SalesOrderItem::query()->create(TenantScopeFilter::fill(array_merge($item, [
                'sales_order_id' => $salesOrderId,
                'shipped_qty' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ])));
        }
    }

    private function applyProductFilters($query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('p.product_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_zh', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_en', 'like', '%' . $keyword . '%');
            });
        }
        $categoryId = (int)($filters['type_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('p.category_id', $categoryId);
        }
    }

    private function hydrateDocumentItems(array $items): array
    {
        $productIds = array_values(array_unique(array_filter(array_map(
            static fn (array $item): int => (int)($item['product_id'] ?? 0),
            $items
        ))));
        if ($productIds === []) {
            return $items;
        }

        $products = Product::queryListBase()
            ->whereIn('p.id', $productIds)
            ->get(self::PRODUCT_SELECT_COLUMNS)
            ->keyBy('id')
            ->toArray();
        $stockMap = StockLedger::stockQtyMapByProductIds($productIds);

        return array_map(function (array $item) use ($products, $stockMap): array {
            $productId = (int)($item['product_id'] ?? 0);
            $product = $products[$productId] ?? null;
            if (!is_array($product)) {
                return $item;
            }

            return $this->mergeItem($product, $item, (float)($stockMap[$productId] ?? 0));
        }, $items);
    }

}
