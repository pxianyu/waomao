<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\service\Money;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use Carbon\Carbon;

final class SalesOrderPaymentPayloadService
{
    public function listPayload(int $salesOrderId): array
    {
        $support = new SalesOrderPaymentSupport();
        $rowBuilder = new SalesOrderPaymentRowBuilder();
        $order = $support->salesOrder($salesOrderId);
        $generalRows = PayablePayment::queryLegacySalesBySalesOrderId($salesOrderId)->get()->toArray();
        $purchaseRows = PurchaseOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();

        return [
            'sales_order' => [
                'id' => $salesOrderId,
                'sales_no' => (string)$order->sales_no,
            ],
            'summary' => [
                'general_count' => count($generalRows),
                'purchase_count' => count($purchaseRows),
                'general_amount_text' => SalesOrder::formatMoney($rowBuilder->sumAmount($generalRows)),
                'purchase_amount_text' => SalesOrder::formatMoney($rowBuilder->sumPurchaseOrderAmount($purchaseRows)),
            ],
            'purchase_cost_amount' => rtrim(rtrim($support->salesPurchaseCostAmount($order), '0'), '.') ?: '0',
            'general_rows' => $rowBuilder->generalRows($generalRows),
            'purchase_rows' => $rowBuilder->purchaseCostRows($purchaseRows),
        ];
    }

    public function formPayload(int $salesOrderId, int $paymentId = 0): array
    {
        $support = new SalesOrderPaymentSupport();
        $mutation = new SalesOrderPaymentMutationService();
        $order = $support->salesOrder($salesOrderId);
        $payment = $paymentId > 0 ? $mutation->paymentRecord($salesOrderId, $paymentId)->toArray() : [];
        $currentAmount = Money::format($payment['amount'] ?? '0');
        $settlementAccountId = (int)($payment['settlement_account_id'] ?? $support->defaultSettlementAccountId());

        return [
            'sales_order_id' => $salesOrderId,
            'payment_id' => $paymentId,
            'sales_no' => (string)$order->sales_no,
            'payee_name' => (string)($payment['payee_name'] ?? ''),
            'payee_account_name' => (string)($payment['payee_account_name'] ?? ''),
            'payee_bank_name' => (string)($payment['payee_bank_name'] ?? ''),
            'payee_account_no' => (string)($payment['payee_account_no'] ?? ''),
            'settlement_account_id' => $settlementAccountId,
            'payment_date' => (string)($payment['payment_date'] ?? Carbon::today()->toDateString()),
            'amount' => Money::gt($currentAmount, '0') ? rtrim(rtrim($currentAmount, '0'), '.') : '0',
            'payment_type_code' => (string)($payment['payment_type_code'] ?? $support->defaultPaymentType()),
            'is_paid' => array_key_exists('is_paid', $payment) ? (string)((int)$payment['is_paid']) : '0',
            'remark' => (string)($payment['remark'] ?? ''),
            'voucher_image' => (string)($payment['voucher_image'] ?? ''),
            'service_providers' => $support->serviceProviderOptions(),
            'settlement_accounts' => $support->settlementAccountOptions(),
            'payment_types' => $support->paymentTypeOptions(),
            'paid_flags' => $support->paidFlagOptions(),
        ];
    }
}
