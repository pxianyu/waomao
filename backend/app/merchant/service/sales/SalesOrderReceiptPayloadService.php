<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\service\Money;
use app\merchant\model\SalesOrder;
use Carbon\Carbon;
use app\merchant\model\PurchaseOrder;

final class SalesOrderReceiptPayloadService
{
    public function listPayload(int $salesOrderId): array
    {
        $support = new SalesOrderReceiptSupport();
        $order = $support->salesOrder($salesOrderId);
        $rows = $support->customerReceiptRows($salesOrderId);
        $purchaseRows = PurchaseOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();

        $amountSum = '0.0000';
        $rmbAmountSum = '0.0000';
        foreach ($rows as $row) {
            $amount = Money::format($row['amount'] ?? '0');
            $exchangeRate = Money::format($row['exchange_rate'] ?? '0', 6);
            $amountSum = Money::add($amountSum, $amount);
            $rmbAmountSum = Money::add($rmbAmountSum, Money::mul($amount, $exchangeRate));
        }

        return [
            'sales_order' => [
                'id' => $salesOrderId,
                'sales_no' => (string)$order->sales_no,
            ],
            'summary' => [
                'customer_count' => count($rows),
                'customer_amount_text' => SalesOrder::formatMoney($amountSum),
                'customer_rmb_amount_text' => SalesOrder::formatMoney($rmbAmountSum),
                'purchase_count' => count($purchaseRows),
                'purchase_amount_text' => SalesOrder::formatMoney(
                    (new SalesOrderPaymentRowBuilder())->sumPurchaseOrderAmount($purchaseRows)
                ),
                'receipt_status' => (string)($order->receipt_status ?? 'UNRECEIVED'),
                'receipt_status_text' => SalesOrder::receiptStatusText((string)($order->receipt_status ?? '')),
                'total_amount' => SalesOrder::formatMoney($support->orderTotalAmount($order)),
            ],
            'receipt_status_options' => $support->receiptStatusOptions(),
            'customer_rows' => (new SalesOrderReceiptRowBuilder())->listRows($rows),
            'purchase_rows' => (new SalesOrderPaymentRowBuilder())->purchaseCostRows($purchaseRows),
            'tax_rebate_amount' => SalesOrder::formatMoney($order->tax_rebate_amount ?? '0'),
        ];
    }

    public function formPayload(int $salesOrderId, int $paymentId = 0): array
    {
        $support = new SalesOrderReceiptSupport();
        $mutation = new SalesOrderReceiptMutationService();
        $order = $support->salesOrder($salesOrderId);
        $payment = $paymentId > 0 ? $mutation->paymentRecord($salesOrderId, $paymentId)->toArray() : [];
        $currentAmount = Money::format($payment['amount'] ?? '0');
        $exchangeRate = Money::format($payment['exchange_rate'] ?? '0', 6);
        $settlementAccountId = (int)($payment['settlement_account_id'] ?? $support->defaultSettlementAccountId());
        $rmbAmount = Money::mul($currentAmount, $exchangeRate);

        return [
            'sales_order_id' => $salesOrderId,
            'payment_id' => $paymentId,
            'sales_no' => (string)$order->sales_no,
            'remaining_amount' => SalesOrder::formatMoney($mutation->availableAmount($order, $currentAmount)),
            'settlement_account_id' => $settlementAccountId,
            'payment_date' => (string)($payment['payment_date'] ?? Carbon::today()->toDateString()),
            'amount' => Money::gt($currentAmount, '0') ? SalesOrder::formatMoney($currentAmount) : '0',
            'exchange_rate' => Money::gt($exchangeRate, '0', 6) ? (rtrim(rtrim($exchangeRate, '0'), '.') ?: '0') : '0',
            'rmb_amount' => Money::gt($currentAmount, '0') && Money::gt($exchangeRate, '0', 6) ? SalesOrder::formatMoney($rmbAmount) : '',
            'receipt_type_code' => (string)($payment['receipt_type_code'] ?? $support->defaultReceiptType()),
            'remark' => (string)($payment['remark'] ?? ''),
            'voucher_image' => (string)($payment['voucher_image'] ?? ''),
            'settlement_accounts' => $support->settlementAccountOptions(),
            'receipt_types' => $support->receiptTypeOptions((string)($payment['receipt_type_code'] ?? '')),
        ];
    }
}
