<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;

final class ProcurementOrderPageRowBuilder
{
    public function detailRows(PurchaseOrder $order): array
    {
        return [
            ['供应商名称', (string)($order->supplier_name ?? '')],
            ['订单状态', PurchaseOrder::purchaseStatusText((string)($order->purchase_status_code ?? ''))],
            ['单据日期', (string)($order->order_date ?? '')],
            ['付款状态', PurchaseOrder::paymentStatusText($order->paid_amount ?? '0', $order->total_amount ?? '0')],
            ['其他费用', PurchaseOrder::formatMoney($order->other_fee_amount ?? '0')],
            ['预计交货日期', (string)($order->expected_delivery_date ?? '')],
            ['优惠金额', PurchaseOrder::formatMoney($order->discount_amount ?? '0')],
            ['明细总金额', PurchaseOrder::formatMoney($order->detail_amount ?? $order->total_amount ?? '0')],
            ['总金额', PurchaseOrder::formatMoney($order->total_amount ?? '0')],
            ['备注', (string)($order->remark ?? '')],
            ['创建人', SalesOrder::displayName((string)($order->owner_nickname ?? ''), (string)($order->owner_username ?? ''), '管理员')],
            ['创建时间', (string)($order->created_at ?? '')],
        ];
    }

    public function productDetailRows(array $rows): array
    {
        $result = [];
        foreach (array_values($rows) as $index => $row) {
            $pieces = $this->pieces((float)($row['quantity'] ?? 0), (float)($row['inner_qty'] ?? 0));
            $result[] = [
                (string)($index + 1),
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                '',
                (string)($row['unit_code'] ?? ''),
                PurchaseOrder::formatMoney($row['purchase_price'] ?? '0'),
                PurchaseOrder::formatMoney($row['unit_price'] ?? '0'),
                PurchaseOrder::formatNumber((float)($row['quantity'] ?? 0)),
                PurchaseOrder::formatMoney($row['amount'] ?? '0'),
                (string)($row['package_unit'] ?? ''),
                PurchaseOrder::formatNumber((float)($row['inner_qty'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['length_cm'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['width_cm'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['height_cm'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['volume_m3'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['gross_weight'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['net_weight'] ?? 0)),
                PurchaseOrder::formatNumber($pieces),
                PurchaseOrder::formatNumber($pieces * (float)($row['net_weight'] ?? 0)),
                PurchaseOrder::formatNumber($pieces * (float)($row['gross_weight'] ?? 0)),
            ];
        }

        return $result;
    }

    public function productListRows(array $rows): array
    {
        $result = [];
        foreach (array_values($rows) as $index => $row) {
            $pieces = $this->pieces((float)($row['quantity'] ?? 0), (float)($row['inner_qty'] ?? 0));
            $result[] = [
                (string)($index + 1),
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                '',
                (string)($row['name_zh'] ?? ''),
                '',
                (string)($row['unit_code'] ?? ''),
                PurchaseOrder::formatMoney($row['unit_price'] ?? '0'),
                PurchaseOrder::formatNumber((float)($row['quantity'] ?? 0)),
                PurchaseOrder::formatMoney($row['amount'] ?? '0'),
                (string)($row['package_unit'] ?? ''),
                PurchaseOrder::formatNumber((float)($row['inner_qty'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['length_cm'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['width_cm'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['height_cm'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['volume_m3'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['gross_weight'] ?? 0)),
                PurchaseOrder::formatNumber((float)($row['net_weight'] ?? 0)),
                PurchaseOrder::formatNumber($pieces),
                PurchaseOrder::formatNumber($pieces * (float)($row['net_weight'] ?? 0)),
                PurchaseOrder::formatNumber($pieces * (float)($row['gross_weight'] ?? 0)),
            ];
        }

        return $result;
    }

    public function followRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            (string)($row['follow_at'] ?? ''),
            (string)($row['content'] ?? ''),
            SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员'),
            (string)($row['created_at'] ?? ''),
        ], $rows);
    }

    public function paymentRows(array $rows): array
    {
        return array_map(function (array $row): array {
            $paymentTypeCode = trim((string)($row['payment_type_code'] ?? ''));

            return [
                (string)($row['settlement_account_name'] ?? ''),
                (string)($row['bank_name'] ?? ''),
                (string)($row['account_no'] ?? ''),
                (string)($row['settlement_account_name'] ?? ''),
                PurchaseOrder::formatMoney($row['amount'] ?? '0'),
                match (strtoupper($paymentTypeCode)) {
                    'DEPOSIT' => '首付款',
                    'BALANCE' => '尾款',
                    'GOODS' => '货款',
                    'OTHER' => '其他',
                    default => $paymentTypeCode,
                },
                (string)($row['payment_date'] ?? ''),
                '',
                (string)($row['remark'] ?? ''),
                SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员'),
                (string)($row['created_at'] ?? ''),
                '',
                (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }, $rows);
    }

    public function inboundOrderRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            (string)($row['in_no'] ?? ''),
            (string)($row['warehouse_name'] ?? ''),
            (string)($row['in_date'] ?? ''),
            (string)($row['source_no'] ?? ''),
            '采购入库',
            (string)($row['remark'] ?? ''),
            SalesOrder::displayName((string)($row['owner_nickname'] ?? ''), (string)($row['owner_username'] ?? ''), '管理员'),
            (string)($row['created_at'] ?? ''),
        ], $rows);
    }

    public function inboundProductRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            (string)($row['product_no'] ?? ''),
            (string)($row['sku_no'] ?? ''),
            (string)($row['name_zh'] ?? ''),
            (string)($row['spec_zh'] ?? ''),
            (string)($row['unit_code'] ?? ''),
            PurchaseOrder::formatNumber((float)($row['quantity'] ?? 0)),
            (string)($row['remark'] ?? ''),
        ], $rows);
    }

    public function supplierProductRows(array $rows): array
    {
        $result = [];
        foreach (array_values($rows) as $index => $row) {
            $result[] = [
                (string)($index + 1),
                (string)($row['product_no'] ?? ''),
                '',
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                (string)($row['name_en'] ?? ''),
                (string)($row['spec_zh'] ?? ''),
                (string)($row['spec_en'] ?? ''),
                '',
                PurchaseOrder::formatMoney($row['purchase_price'] ?? '0'),
                '0',
                PurchaseOrder::formatNumber((float)($row['min_order_qty'] ?? 0)),
                '',
                SalesOrder::displayName((string)($row['updated_nickname'] ?? ''), (string)($row['updated_username'] ?? ''), '管理员'),
                (string)($row['updated_at'] ?? ''),
            ];
        }

        return $result;
    }

    public function supplierPurchaseRows(array $rows): array
    {
        $result = [];
        foreach (array_values($rows) as $index => $row) {
            $result[] = [
                (string)($index + 1),
                (string)($row['purchase_no'] ?? ''),
                (string)($row['sales_no'] ?? '无'),
                PurchaseOrder::formatNumber((float)($row['total_qty'] ?? 0)) . '/' . max(0, (int)($row['item_count'] ?? 0)),
                PurchaseOrder::purchaseStatusText((string)($row['purchase_status_code'] ?? '')),
                (string)($row['order_date'] ?? ''),
                PurchaseOrder::paymentStatusText($row['paid_amount'] ?? '0', $row['total_amount'] ?? '0'),
                PurchaseOrder::formatMoney($row['total_amount'] ?? '0'),
                SalesOrder::displayName((string)($row['owner_nickname'] ?? ''), (string)($row['owner_username'] ?? ''), '管理员'),
                (string)($row['created_at'] ?? ''),
            ];
        }

        return $result;
    }

    public function sumColumn(array $rows, string $column): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            $sum = Money::add($sum, $row[$column] ?? '0');
        }
        return $sum;
    }

    private function pieces(float $quantity, float $innerQty): float
    {
        if ($innerQty <= 0) {
            return $quantity;
        }

        return $quantity / $innerQty;
    }

}
