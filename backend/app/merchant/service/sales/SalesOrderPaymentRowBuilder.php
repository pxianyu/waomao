<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\service\Money;
use app\merchant\model\SalesOrder;

final class SalesOrderPaymentRowBuilder
{
    public function generalRows(array $rows): array
    {
        return array_map(function (array $row, int $index): array {
            $isPaid = $row['is_paid'] ?? null;
            $isPaidText = $isPaid === null || $isPaid === '' ? '' : ((int)$isPaid === 1 ? '是' : '否');
            $payeeName = trim((string)($row['payee_name'] ?? '')) ?: trim((string)($row['settlement_account_fallback'] ?? ''));

            return [
                'id' => (int)($row['id'] ?? 0),
                'no' => $index + 1,
                'payee_name' => $payeeName,
                'account_name' => trim((string)($row['payee_account_name'] ?? '')) ?: $payeeName,
                'bank_name' => trim((string)($row['payee_bank_name'] ?? '')) ?: trim((string)($row['settlement_bank_name'] ?? '')),
                'account_no' => trim((string)($row['payee_account_no'] ?? '')) ?: trim((string)($row['settlement_account_no'] ?? '')),
                'is_paid' => (int)($row['is_paid'] ?? 0),
                'is_paid_text' => $isPaidText,
                'settlement_account_name' => $this->settlementAccountName((string)($row['settlement_ext'] ?? ''), (string)($row['settlement_account_name'] ?? '')),
                'payment_date' => (string)($row['payment_date'] ?? ''),
                'amount' => SalesOrder::formatMoney($row['amount'] ?? '0'),
                'payment_type_text' => trim((string)($row['payment_type_code'] ?? '')),
                'voucher_image' => (string)($row['voucher_image'] ?? ''),
                'remark' => $this->remarkText((string)($row['remark'] ?? ''), (string)($row['payment_type_code'] ?? '')),
                'created_by_name' => SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员'),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_by_name' => SalesOrder::displayName((string)($row['updated_nickname'] ?? ''), (string)($row['updated_username'] ?? ''), ''),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    public function purchaseRows(array $rows): array
    {
        return array_map(function (array $row, int $index): array {
            return [
                'id' => (int)($row['id'] ?? 0),
                'no' => $index + 1,
                'purchase_no' => (string)($row['purchase_no'] ?? ''),
                'payee_name' => (string)($row['payee_name'] ?? ''),
                'account_name' => (string)($row['account_name'] ?? ''),
                'bank_name' => (string)($row['bank_name'] ?? ''),
                'account_no' => (string)($row['account_no'] ?? ''),
                'settlement_account_name' => $this->settlementAccountName((string)($row['settlement_ext'] ?? ''), (string)($row['settlement_account_name'] ?? '')),
                'payment_date' => (string)($row['payment_date'] ?? ''),
                'amount' => SalesOrder::formatMoney($row['amount'] ?? '0'),
                'payment_type_text' => trim((string)($row['payment_type_code'] ?? '')),
                'voucher_image' => (string)($row['voucher_image'] ?? ''),
                'remark' => $this->remarkText((string)($row['remark'] ?? ''), (string)($row['payment_type_code'] ?? '')),
                'created_by_name' => SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员'),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_by_name' => SalesOrder::displayName((string)($row['updated_nickname'] ?? ''), (string)($row['updated_username'] ?? ''), ''),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    public function purchaseCostRows(array $rows): array
    {
        return array_map(function (array $row, int $index): array {
            $purchaseStatus = trim((string)($row['purchase_status_code'] ?? ''));

            return [
                'id' => (int)($row['id'] ?? 0),
                'no' => $index + 1,
                'purchase_no' => (string)($row['purchase_no'] ?? ''),
                'supplier_name' => (string)($row['supplier_name'] ?? ''),
                'purchase_status_text' => match (strtoupper($purchaseStatus)) {
                    'PENDING' => '未采购',
                    'ORDERED' => '已下单',
                    'DONE', 'RECEIVED' => '已收货',
                    'FINISHED', 'CLOSED' => '已结束',
                    default => $purchaseStatus,
                },
                'order_date' => (string)($row['order_date'] ?? ''),
                'expected_delivery_date' => (string)($row['expected_delivery_date'] ?? ''),
                'total_amount' => SalesOrder::formatMoney($row['total_amount'] ?? '0'),
                'remark' => (string)($row['remark'] ?? ''),
                'updated_by_name' => SalesOrder::displayName((string)($row['owner_nickname'] ?? ''), (string)($row['owner_username'] ?? ''), '管理员'),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    public function sumAmount(array $rows): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            $sum = Money::add($sum, $row['amount'] ?? '0');
        }

        return $sum;
    }

    public function sumPurchaseOrderAmount(array $rows): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            $sum = Money::add($sum, $row['total_amount'] ?? '0');
        }

        return $sum;
    }

    private function remarkText(string $remark, string $paymentType): string
    {
        $normalizedRemark = trim($remark);
        $normalizedType = trim($paymentType);
        if ($normalizedRemark === '') {
            return '';
        }

        return $normalizedRemark === $normalizedType ? '' : $normalizedRemark;
    }

    private function settlementAccountName(string $ext, string $fallback): string
    {
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return trim($fallback);
        }

        $name = trim((string)($payload['settlement_account_name'] ?? ''));
        return $name !== '' ? $name : trim($fallback);
    }

}
