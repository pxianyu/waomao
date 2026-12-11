<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\service\Money;
use app\merchant\model\SalesOrder;

final class SalesOrderFlowRowBuilder
{
    public function purchaseOrderRows(array $orderRows, array $productRows): array
    {
        $qtyMap = $this->groupQtyByKey($productRows, 'purchase_no');
        return array_map(fn (array $row): array => [
            (string)($row['purchase_no'] ?? ''),
            SalesOrder::formatNumber((float)($qtyMap[(string)($row['purchase_no'] ?? '')] ?? 0)),
            $this->purchaseStatusText((string)($row['purchase_status_code'] ?? '')),
            (string)($row['order_date'] ?? ''),
            $this->payableStatusText($row['paid_amount'] ?? '0', $row['total_amount'] ?? '0'),
            $this->displayName((string)($row['owner_nickname'] ?? ''), (string)($row['owner_username'] ?? '')),
            (string)($row['created_at'] ?? ''),
        ], $orderRows);
    }

    public function purchaseSummaryRows(array $orderRows, array $productRows): array
    {
        $qtyMap = $this->groupQtyByKey($productRows, 'purchase_no');
        return array_map(fn (array $row): array => [
            (string)($row['purchase_no'] ?? ''),
            SalesOrder::formatNumber((float)($qtyMap[(string)($row['purchase_no'] ?? '')] ?? 0)),
        ], $orderRows);
    }

    public function purchaseOrderRowsWithIndex(array $orderRows, array $productRows): array
    {
        $index = 0;
        return array_map(function (array $row) use ($productRows, &$index): array {
            $index++;
            return array_merge([(string)$index], $this->purchaseOrderRows([$row], $productRows)[0] ?? []);
        }, $orderRows);
    }

    public function purchaseSummaryRowsWithIndex(array $orderRows, array $productRows): array
    {
        $index = 0;
        return array_map(function (array $row) use ($productRows, &$index): array {
            $index++;
            return array_merge([(string)$index], $this->purchaseSummaryRows([$row], $productRows)[0] ?? []);
        }, $orderRows);
    }

    public function purchaseProductRows(array $productRows): array
    {
        if ($this->allPurchaseRowsMissingSku($productRows)) {
            return [];
        }

        return array_map(fn (array $row): array => [
            (string)($row['product_no'] ?? ''),
            (string)($row['sku_no'] ?? ''),
            (string)($row['name_zh'] ?? ''),
            '',
            (string)($row['product_unit_code'] ?? $row['unit_code'] ?? ''),
            SalesOrder::formatNumber((float)($row['quantity'] ?? 0)),
        ], $productRows);
    }

    public function paymentRows(array $rows, bool $includePurchaseNo = false): array
    {
        return array_map(function (array $row) use ($includePurchaseNo): array {
            $meta = $this->settlementMeta((string)($row['settlement_ext'] ?? ''));
            $createdBy = $this->displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''));
            $paymentTypeCode = trim((string)($row['payment_type_code'] ?? ''));
            $result = $includePurchaseNo ? [(string)($row['purchase_no'] ?? '')] : [];
            $result[] = (string)($row['payee_name'] ?? '');
            $result[] = (string)($row['account_name'] ?? '');
            $result[] = (string)($row['bank_name'] ?? '');
            $result[] = (string)($row['account_no'] ?? '');
            if (!$includePurchaseNo) {
                $result[] = '';
            }
            $result[] = $meta['settlement_account_name'];
            $result[] = (string)($row['payment_date'] ?? '');
            $result[] = $this->formatMoneyFixed2($row['amount'] ?? '0');
            $result[] = match (strtoupper($paymentTypeCode)) {
                'GOODS' => '璐ф',
                'PURCHASE' => '閲囪喘浠樻',
                default => $paymentTypeCode,
            };
            $result[] = '';
            $result[] = (string)($row['remark'] ?? '');
            $result[] = $createdBy;
            $result[] = (string)($row['created_at'] ?? '');
            $result[] = $createdBy;
            $result[] = (string)($row['created_at'] ?? '');
            return $result;
        }, $rows);
    }

    public function receiptRows(array $rows, SalesOrder $order): array
    {
        $orderStageText = SalesOrder::orderStageText(
            (string)($order->sales_status_code ?? ''),
            (string)($order->shipping_status ?? ''),
            (string)($order->payment_status ?? ''),
            (int)$order->purchaseOrders()->count(),
            (int)$order->shippingOrder()->count()
        );

        return array_map(function (array $row) use ($order, $orderStageText): array {
            $meta = $this->settlementMeta(
                (string)($row['settlement_ext'] ?? ''),
                (string)($row['settlement_account_name'] ?? '')
            );
            $exchangeRate = Money::format($row['exchange_rate'] ?? '1', 6);
            $exchangeRateText = rtrim(rtrim($exchangeRate, '0'), '.') ?: '0';
            $amount = $row['amount'] ?? '0';
            $rmbAmount = Money::mul($amount, $exchangeRate, 2);
            $receiptTypeCode = trim((string)($row['receipt_type_code'] ?? ''));
            return [
                (string)($order->sales_no ?? ''),
                (string)($row['payment_date'] ?? ''),
                $meta['settlement_account_name'],
                match (strtoupper($receiptTypeCode)) {
                    'GOODS' => '璐ф',
                    default => $receiptTypeCode,
                },
                $this->formatMoneyFixed2($amount),
                $exchangeRateText,
                $this->formatMoneyFixed2($rmbAmount),
                (string)($row['remark'] ?? ''),
                (string)($order->customer?->name_zh ?? ''),
                $orderStageText,
                (string)($order->trade_term_code ?? ''),
                (string)($order->order_date ?? ''),
                (string)($order->delivery_date ?? ''),
                SalesOrder::currencyText((string)($order->currency_code ?? '')),
            ];
        }, $rows);
    }

    public function shippingOrderRows(array $rows, string $salesNo): array
    {
        return array_map(fn (array $row): array => [
            $salesNo,
            (string)($row['shipping_no'] ?? ''),
            SalesOrder::formatNumber((float)($row['total_qty'] ?? 0)),
            $this->shippingStatusText((string)($row['status'] ?? '')),
            (string)($row['service_provider_name'] ?? ''),
            (string)($row['service_provider_contact'] ?? ''),
            (string)($row['service_provider_phone'] ?? ''),
            (string)($row['service_provider_address'] ?? ''),
            (string)($row['export_company'] ?? ''),
            (string)($row['consignee_company'] ?? ''),
            (string)($row['etd'] ?? ''),
            (string)($row['eta'] ?? ''),
            (string)($row['created_at'] ?? ''),
        ], $rows);
    }

    public function shippingItemRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            (string)($row['shipping_no'] ?? ''),
            (string)($row['product_no'] ?? ''),
            (string)($row['sku_no'] ?? ''),
            (string)($row['name_zh'] ?? ''),
            (string)($row['spec_zh'] ?? ''),
            (string)($row['unit_code'] ?? ''),
            SalesOrder::formatNumber((float)($row['quantity'] ?? 0)),
        ], $rows);
    }

    public function shippingOrderRowsWithIndex(array $rows): array
    {
        $index = 0;

        return array_map(function (array $row) use (&$index): array {
            $index++;
            $ownerName = $this->displayName((string)($row['owner_nickname'] ?? ''), (string)($row['owner_username'] ?? ''));

            return [
                (string)$index,
                (string)($row['shipping_no'] ?? ''),
                $this->shippingStatusText((string)($row['status'] ?? '')),
                (string)($row['service_provider_type_name'] ?? ''),
                (string)($row['service_provider_name'] ?? ''),
                (string)($row['service_provider_contact'] ?? ''),
                (string)($row['service_provider_phone'] ?? ''),
                (string)($row['service_provider_address'] ?? ''),
                (string)($row['export_company'] ?? ''),
                (string)($row['export_company_contact'] ?? ''),
                (string)($row['export_company_phone'] ?? ''),
                (string)($row['export_company_email'] ?? ''),
                (string)($row['export_company_address'] ?? ''),
                (string)($row['consignee_company'] ?? ''),
                (string)($row['consignee_contact'] ?? ''),
                (string)($row['consignee_phone'] ?? ''),
                (string)($row['consignee_email'] ?? ''),
                (string)($row['consignee_address'] ?? ''),
                (string)($row['ship_name'] ?? ''),
                (string)($row['voyage_no'] ?? ''),
                (string)($row['container_no'] ?? ''),
                (string)($row['seal_no'] ?? ''),
                (string)($row['customs_declaration_no'] ?? ''),
                (string)($row['bill_of_lading_no'] ?? ''),
                (string)($row['inspection_date'] ?? ''),
                (string)($row['consignment_date'] ?? ''),
                (string)($row['container_loaded_at'] ?? ''),
                (string)($row['actual_departure_date'] ?? ''),
                (string)($row['remark'] ?? ''),
                $ownerName,
                (string)($row['created_at'] ?? ''),
                $ownerName,
                (string)($row['updated_at'] ?? ''),
            ];
        }, $rows);
    }

    public function shippingSummaryRowsWithIndex(array $rows): array
    {
        $index = 0;

        return array_map(function (array $row) use (&$index): array {
            $index++;

            return [
                (string)$index,
                (string)($row['shipping_no'] ?? ''),
                $this->shippingStatusText((string)($row['status'] ?? '')),
            ];
        }, $rows);
    }

    public function shippingItemRowsWithIndex(array $rows): array
    {
        $index = 0;

        return array_map(function (array $row) use (&$index): array {
            $index++;
            $quantity = (float)($row['quantity'] ?? 0);
            $innerQty = (float)($row['inner_qty'] ?? 0);
            $boxCount = $innerQty > 0 ? $quantity / $innerQty : 0.0;

            return [
                (string)$index,
                (string)($row['product_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                $this->imageCell((string)($row['pic'] ?? ''), (string)($row['name_zh'] ?? '浜у搧鍥剧墖')),
                (string)($row['unit_code'] ?? ''),
                SalesOrder::formatNumber($quantity),
                (string)($row['package_unit'] ?? ''),
                SalesOrder::formatNumber($innerQty),
                SalesOrder::formatNumber((float)($row['volume_m3'] ?? 0)),
                SalesOrder::formatNumber((float)($row['gross_weight'] ?? 0)),
                SalesOrder::formatNumber((float)($row['net_weight'] ?? 0)),
                SalesOrder::formatNumber($boxCount),
                SalesOrder::formatNumber($boxCount * (float)($row['net_weight'] ?? 0)),
                SalesOrder::formatNumber($boxCount * (float)($row['gross_weight'] ?? 0)),
                SalesOrder::formatNumber($boxCount * (float)($row['volume_m3'] ?? 0)),
                (string)($row['remark'] ?? ''),
            ];
        }, $rows);
    }

    public function outboundOrderRows(array $rows): array
    {
        $index = 0;

        return array_map(function (array $row) use (&$index): array {
            $index++;

            return [
                (string)$index,
                (string)($row['out_no'] ?? ''),
                (string)($row['warehouse_name'] ?? ''),
                (string)($row['out_date'] ?? ''),
                (string)($row['out_no'] ?? ''),
                '销售出库单',
                (string)($row['remark'] ?? ''),
                (string)($row['created_by_name'] ?? ''),
                (string)($row['created_at'] ?? ''),
            ];
        }, $rows);
    }

    public function outboundProductRows(array $rows): array
    {
        $index = 0;

        return array_map(function (array $row) use (&$index): array {
            $index++;

            return [
                (string)$index,
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                (string)($row['spec_zh'] ?? ''),
                (string)($row['unit_code'] ?? ''),
                SalesOrder::formatNumber((float)($row['quantity'] ?? 0)),
                (string)($row['remark'] ?? ''),
            ];
        }, $rows);
    }

    public function sumColumn(array $rows, string $column): float
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            $sum += (float)($row[$column] ?? 0);
        }
        return $sum;
    }

    public function sumMoneyColumn(array $rows, string $column): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            $sum = Money::add($sum, $row[$column] ?? '0');
        }

        return $sum;
    }

    public function formatMoneyFixed2(mixed $value): string
    {
        return Money::format($value, 2);
    }

    private function settlementMeta(string $ext, string $accountName = ''): array
    {
        if ($accountName !== '') {
            return ['settlement_account_name' => $accountName];
        }
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return ['settlement_account_name' => ''];
        }
        return ['settlement_account_name' => (string)($payload['settlement_account_name'] ?? '')];
    }

    private function groupQtyByKey(array $rows, string $key): array
    {
        $result = [];
        foreach ($rows as $row) {
            $groupKey = (string)($row[$key] ?? '');
            $result[$groupKey] = ($result[$groupKey] ?? 0.0) + (float)($row['quantity'] ?? 0);
        }
        return $result;
    }

    private function purchaseStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'ORDERED' => '已下单',
            'DONE', '已结束' => '已结束',
            default => trim($status),
        };
    }

    private function payableStatusText(mixed $paidAmount, mixed $totalAmount): string
    {
        if (!Money::gt($paidAmount, '0')) {
            return '未付款';
        }
        if (Money::gt($totalAmount, '0') && Money::cmp($paidAmount, $totalAmount) >= 0) {
            return '鍏ㄩ儴浠樻';
        }
        return '閮ㄥ垎浠樻';
    }

    private function shippingStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'CREATED' => '准备运输',
            'SHIPPING' => '运输中',
            'COMPLETED' => '已完成',
            default => trim($status),
        };
    }

    private function displayName(string $nickname, string $username): string
    {
        $name = SalesOrder::displayName($nickname, $username, '管理员');
        return $name === '系统管理员' ? '管理员' : $name;
    }

    private function imageCell(string $src, string $alt): array|string
    {
        $value = trim($src);
        if ($value === '') {
            return '';
        }

        return [
            'type' => 'image',
            'src' => $value,
            'alt' => $alt,
        ];
    }

    private function allPurchaseRowsMissingSku(array $productRows): bool
    {
        if ($productRows === []) {
            return false;
        }

        foreach ($productRows as $row) {
            if (trim((string)($row['sku_no'] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }
}
