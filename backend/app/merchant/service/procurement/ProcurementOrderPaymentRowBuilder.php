<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;

final class ProcurementOrderPaymentRowBuilder
{
    public function listRows(array $rows): array
    {
        return array_map(function (array $row, int $index): array {
            $paymentTypeCode = trim((string)($row['payment_type_code'] ?? ''));

            $amount = Money::format($row['amount'] ?? '0');

            return [
                'id' => (int)($row['id'] ?? 0),
                'no' => $index + 1,
                'payee_name' => (string)($row['payee_name'] ?? ''),
                'bank_name' => (string)($row['payee_bank_name'] ?? ''),
                'account_no' => (string)($row['payee_account_no'] ?? ''),
                'settlement_account_name' => (string)($row['settlement_account_name'] ?? ''),
                'amount' => PurchaseOrder::formatMoney($amount),
                'payment_type_text' => match (strtoupper($paymentTypeCode)) {
                    'DEPOSIT' => '首付款',
                    'PARTIAL' => '部分付款',
                    'BALANCE' => '尾款',
                    default => $paymentTypeCode,
                },
                'payment_date' => (string)($row['payment_date'] ?? ''),
                'voucher_image' => (string)($row['voucher_image'] ?? ''),
                'remark' => (string)($row['remark'] ?? ''),
                'created_by_name' => SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员'),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_by_name' => SalesOrder::displayName((string)($row['updated_nickname'] ?? ''), (string)($row['updated_username'] ?? ''), ''),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

}
