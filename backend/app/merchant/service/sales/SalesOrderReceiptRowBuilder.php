<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\service\Money;
use app\merchant\model\SalesOrder;
use app\merchant\model\SettlementAccount;

final class SalesOrderReceiptRowBuilder
{
    public function listRows(array $rows): array
    {
        return array_map(function (array $row, int $index): array {
            $amount = Money::format($row['amount'] ?? '0');
            $exchangeRate = Money::format($row['exchange_rate'] ?? '0', 6);
            $rmbAmount = Money::mul($amount, $exchangeRate);
            $receiptTypeCode = trim((string)($row['receipt_type_code'] ?? ''));
            $settlementPayload = json_decode((string)($row['settlement_ext'] ?? ''), true);
            $settlementFallback = trim((string)($row['settlement_account_name'] ?? ''));
            $settlementName = is_array($settlementPayload)
                ? trim((string)($settlementPayload['settlement_account_name'] ?? ''))
                : '';
            if ($settlementName === '') {
                $settlementName = trim((string)($row['settlement_account_name'] ?? ''));
            }
            if ($settlementName === '' && (int)($row['settlement_account_id'] ?? 0) > 0) {
                $settlementName = trim((string)SettlementAccount::queryNotDeleted()
                    ->where('id', (int)$row['settlement_account_id'])
                    ->value('account_name'));
            }

            return [
                'id' => (int)($row['id'] ?? 0),
                'no' => $index + 1,
                'settlement_account_name' => $settlementName !== '' ? $settlementName : $settlementFallback,
                'receipt_type_text' => match (strtoupper($receiptTypeCode)) {
                    'ADVANCE', 'PREPAYMENT' => '预付款',
                    'NORMAL' => '正常付款',
                    'PARTIAL' => '部分收款',
                    'BALANCE' => '尾款',
                    'REBATE', 'REFUND_TAX' => '退税款',
                    'GOODS' => '货款',
                    default => $receiptTypeCode,
                },
                'payment_date' => (string)($row['payment_date'] ?? ''),
                'amount' => SalesOrder::formatMoney($amount),
                'exchange_rate' => rtrim(rtrim($exchangeRate, '0'), '.') ?: '0',
                'rmb_amount' => SalesOrder::formatMoney($rmbAmount),
                'voucher_image' => (string)($row['voucher_image'] ?? ''),
                'remark' => (string)($row['remark'] ?? ''),
                'created_by_name' => SalesOrder::displayName(
                    (string)($row['created_nickname'] ?? ''),
                    (string)($row['created_username'] ?? ''),
                    '管理员'
                ),
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_by_name' => SalesOrder::displayName(
                    (string)($row['updated_nickname'] ?? ''),
                    (string)($row['updated_username'] ?? ''),
                    ''
                ),
                'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

}
