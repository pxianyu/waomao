<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\exception\BusinessException;
use app\merchant\model\SalesOrder;
use app\merchant\service\auth\CurrentUserContext;
use app\service\Money;
use app\service\PdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use stdClass;
use support\Db;

/** 从订单或已过账的发货批次签发独立商务文件。 */
final class DealerTradeDocumentService
{
    /** 单据支持的中英文名称。 */
    public const array TITLES = [
        'PI' => ['zh-CN' => '形式发票', 'en-US' => 'Proforma Invoice'],
        'INV' => ['zh-CN' => '商业发票', 'en-US' => 'Commercial Invoice'],
        'PL' => ['zh-CN' => '装箱单', 'en-US' => 'Packing List'],
    ];

    /** 列表、详情及 PDF 沿用来源订单当前的数据权限。 */
    public function visibleDocuments(?stdClass $account): QueryBuilder
    {
        $orders = new DealerOrderService();
        $scope = $account === null ? $orders->merchantOrders() : $orders->dealerOrders($account);
        return Db::table('dealer_trade_documents')
            ->where('tenant_id', $account?->tenant_id ?? CurrentUserContext::tenantId())
            ->whereIn('order_id', $scope->select('sales_orders.id')->toBase());
    }

    /** 形式发票可在确认前签发，作废或拒绝的订单不能制单。 */
    public function sourceOrders(): Builder
    {
        return (new DealerOrderService())->merchantOrders()->whereIn('sales_status_code', [
            'DEALER_PENDING', ...DealerOrderService::CONFIRMED_STATES,
        ]);
    }

    /** 读取所选订单的真实发货批次。 */
    public function shipments(SalesOrder $order): QueryBuilder
    {
        return Db::table('dealer_shipments')->where(['tenant_id' => $order->tenant_id, 'order_id' => $order->id]);
    }

    /** 保存签发时的内容，唯一索引处理并发重复签发。 */
    public function issue(array $form): int
    {
        $order = $this->sourceOrders()->find((int)$form['order_id']);
        if ($order === null) {
            throw new BusinessException('订单不存在或无权制单', 404);
        }
        $type = $form['type'];
        $shipmentId = $type === 'PI' ? 0 : (int)$form['shipment_id'];
        $shipment = $shipmentId === 0 ? null : $this->shipments($order)->where('id', $shipmentId)->first();
        if ($type !== 'PI' && $shipment === null) {
            throw new BusinessException('请选择该订单的发货批次', 422);
        }

        $orderSnapshot = $order->dealer_order_snapshot;
        $lines = $shipment === null ? $orderSnapshot['items'] : json_decode($shipment->items, true, flags: JSON_THROW_ON_ERROR);
        $products = Db::table('products')->where('tenant_id', $order->tenant_id)
            ->whereIn('id', array_column($lines, 'id'))->get(['id', 'name_en', 'hs_code', 'net_weight', 'gross_weight'])->keyBy('id');
        $rate = (string)$form['exchange_rate'];
        if (!Money::gt($rate, '0', 6) || ($form['currency'] === 'CNY' && Money::cmp($rate, '1', 6) !== 0)) {
            throw new BusinessException('汇率必须大于零，人民币汇率固定为 1', 422);
        }
        $items = [];
        $subtotal = '0.0000';
        foreach ($lines as $line) {
            $quantity = (int)$line['quantity'] - ($shipment === null ? (int)($line['cancelled_quantity'] ?? 0) : 0);
            if ($quantity <= 0) {
                continue;
            }
            $product = $products->get($line['id']);
            $paidQuantity = min($quantity, $line['quantity'] - ($line['gift_quantity'] ?? 0));
            $lineAmount = $shipment === null ? DealerOrderService::paidLineAmount($line, $paidQuantity) : $line['amount'];
            $subtotal = Money::add($subtotal, $lineAmount);
            $items[] = [
                'sku' => $line['sku_no'] ?: $line['product_no'],
                'name' => $form['locale'] === 'en-US' && !empty($product?->name_en) ? $product->name_en : $line['name_zh'],
                'unit' => $line['unit_name'] ?? $line['unit_code'],
                'quantity' => $quantity,
                'unit_price' => $paidQuantity === 0 ? '0.0000' : Money::format(bcdiv((string)$line['price'], $rate, 8)),
                'amount' => Money::format(bcdiv($lineAmount, $rate, 8), 2),
                'hs_code' => $product?->hs_code,
                'net_weight' => Money::gt($product?->net_weight, '0') ? Money::mul($product->net_weight, $quantity, 3) : null,
                'gross_weight' => Money::gt($product?->gross_weight, '0') ? Money::mul($product->gross_weight, $quantity, 3) : null,
            ];
            if ($quantity > $paidQuantity) {
                $items[array_key_last($items)]['gift_quantity'] = $quantity - $paidQuantity;
            }
        }
        if ($items === []) {
            throw new BusinessException('没有可制单的商品明细', 422);
        }

        $tax = $orderSnapshot['tax']['amount'] ?? '0';
        $fees = $orderSnapshot['fees'];
        $discount = $orderSnapshot['discount'];
        if ($type !== 'PL' && ($shipment !== null || Money::cmp($subtotal, $order->total_amount) !== 0)) {
            // 部分履约或取消时，按仍纳入单据的商品金额分摊原订单税费和优惠。
            $ratio = Money::gt($order->total_amount, '0') ? bcdiv($subtotal, (string)$order->total_amount, 12) : '0';
            $tax = Money::mul($tax, $ratio);
            $fees = Money::mul($fees, $ratio);
            $discount = Money::mul($discount, $ratio);
        }
        $total = Money::sub(Money::add($subtotal, $fees), $discount);
        if (($orderSnapshot['tax']['mode'] ?? null) === 'EXCLUSIVE') {
            $total = Money::add($total, $tax);
        }
        $snapshot = [
            'locale' => $form['locale'], 'exchange_rate' => $rate, 'items' => $items,
            'customer_po_no' => $form['customer_po_no'] ?? $orderSnapshot['customer_po_no'] ?? '',
            'channel' => $orderSnapshot['channel'], 'address' => $orderSnapshot['address'],
            'terms' => $form['terms'] ?? '', 'note' => $form['note'] ?? '',
            'tracking_no' => $shipment?->tracking_no, 'shipment_date' => $shipment?->created_at,
        ];
        if ($type === 'PL') {
            foreach ($snapshot['items'] as &$item) {
                unset($item['unit_price'], $item['amount']);
            }
            unset($item);
        } else {
            $snapshot['total'] = Money::format(bcdiv($total, $rate, 8), 2);
            $snapshot['tax'] = Money::format(bcdiv($tax, $rate, 8), 2);
            // 从已舍入的总额扣税，避免两项独立舍入导致单据合计和成交额相差一分。
            $snapshot['net'] = Money::sub($snapshot['total'], $snapshot['tax'], 2);
        }
        try {
            return Db::table('dealer_trade_documents')->insertGetId([
                'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'shipment_id' => $shipmentId,
                'number' => $type . strtoupper(bin2hex(random_bytes(8))), 'type' => $type,
                'order_no' => $order->sales_no, 'customer' => $orderSnapshot['customer'], 'currency' => $form['currency'],
                'created_by' => CurrentUserContext::userId(), 'created_at' => SalesOrder::nowString(),
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('该订单或发货批次已签发同类型单据', 409);
        }
    }

    /** 根据已签发快照生成中文或英文 PDF。 */
    public function pdf(stdClass $row, array $snapshot): string
    {
        $en = $snapshot['locale'] === 'en-US';
        $packing = $row->type === 'PL';
        $title = self::TITLES[$row->type][$snapshot['locale']];
        $escape = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fields = [
            ($en ? 'Order' : '来源订单') => $row->order_no, 'PO' => $snapshot['customer_po_no'],
            ($en ? 'Buyer' : '经销商') => $row->customer,
            ($en ? 'Shipping address' : '收货地址') => $snapshot['address'],
            ($en ? 'Trade terms' : '贸易条款') => $snapshot['terms'],
            ($en ? 'Currency / rate' : '币种 / 汇率') => $row->currency . ' / ' . $snapshot['exchange_rate'],
            ($en ? 'Shipment' : '发货批次') => $row->shipment_id ? '#' . $row->shipment_id . ' ' . $snapshot['tracking_no'] : '',
        ];
        $meta = '';
        foreach ($fields as $label => $value) {
            if ($value !== '' && $value !== null) {
                $meta .= '<div>' . $label . ' · ' . $escape($value) . '</div>';
            }
        }
        $headers = $en ? ['SKU', 'Product', 'Quantity', 'Unit', 'HS code'] : ['货号', '商品', '数量', '单位', '海关编码'];
        if ($packing) {
            array_push($headers, $en ? 'Net kg' : '净重 kg', $en ? 'Gross kg' : '毛重 kg');
        } else {
            array_push($headers, $en ? 'Unit price' : '单价', $en ? 'Amount' : '金额');
        }
        $table = '<table><thead><tr><th>' . implode('</th><th>', $headers) . '</th></tr></thead><tbody>';
        foreach ($snapshot['items'] as $item) {
            $quantity = (string)$item['quantity'];
            if (isset($item['gift_quantity'])) {
                $quantity .= $en ? ' (gift ' . $item['gift_quantity'] . ')' : '（赠 ' . $item['gift_quantity'] . '）';
            }
            $cells = [$item['sku'], $item['name'], $quantity, $item['unit'], $item['hs_code']];
            if ($packing) {
                array_push($cells, $item['net_weight'] ?? '—', $item['gross_weight'] ?? '—');
            } else {
                array_push($cells, $item['unit_price'], $item['amount']);
            }
            $table .= '<tr><td>' . implode('</td><td>', array_map($escape, $cells)) . '</td></tr>';
        }
        $summary = $packing ? '' : '<p>' . ($en ? 'Net / Tax / Total' : '未税 / 税额 / 含税') . ' · '
            . $escape($row->currency . ' ' . $snapshot['net'] . ' / ' . $snapshot['tax'] . ' / ' . $snapshot['total']) . '</p>';
        return (new PdfService())->render("<meta charset='UTF-8'><style>
            @font-face{font-family:QuoteSans;src:url('WaimaoQuoteSans-Regular.ttf') format('truetype')}
            body{font:11px QuoteSans;color:#17283b}h1{font-size:24px;border-bottom:2px solid #176386;padding-bottom:10px}
            table{border-collapse:collapse;width:100%;margin-top:12px}td,th{border:1px solid #c7d3dc;padding:7px}
            th{background:#edf3f7}div,p{margin:6px 0}
            </style><h1>" . $title . '</h1><p>' . $escape($row->number . ' · ' . $row->created_at) . '</p>'
            . $meta . $table . '</tbody></table>' . $summary . '<p>' . nl2br($escape($snapshot['note'])) . '</p>');
    }
}
