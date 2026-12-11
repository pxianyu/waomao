<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\service\Money;
use app\merchant\model\Payable;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;

final class FinancePayableSyncService
{
    public function syncTotals(array $payable): void
    {
        $payableId = (int)($payable['payable_id'] ?? 0);
        if ($payableId <= 0) {
            return;
        }

        $paymentQuery = PayablePayment::queryByPayableId($payableId);
        $paidAmount = Money::format((clone $paymentQuery)->sum('amount'));
        $totalAmount = Money::format($payable['total_amount'] ?? '0');
        $status = $this->payableStatus($paidAmount, $totalAmount);
        $sourceType = strtoupper((string)($payable['source_type'] ?? ''));

        if ($sourceType === 'SALES') {
            $totalAmount = Money::format((clone $paymentQuery)->sum('amount'));
            $paidAmount = Money::format((clone $paymentQuery)->where('is_paid', 1)->sum('amount'));
            $status = $this->payableStatus($paidAmount, $totalAmount);
        }

        $now = Payable::nowString();
        Payable::queryScoped()->where('id', $payableId)->update([
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'status' => $status,
            'updated_at' => $now,
        ]);

        $this->syncSource($payable, $paidAmount, $status, $now);
    }

    public function payableStatus(string $actual, string $total): string
    {
        if (Money::cmp($actual, '0') <= 0) {
            return 'UNPAID';
        }
        if (Money::cmp($actual, $total) >= 0) {
            return 'PAID';
        }
        return 'PARTIAL';
    }

    public function syncSource(array $payable, string $paidAmount, string $status, string $now): void
    {
        $sourceType = strtoupper((string)($payable['source_type'] ?? ''));
        $sourceId = (int)($payable['source_id'] ?? 0);
        if ($sourceId <= 0) {
            return;
        }

        if ($sourceType === 'PURCHASE') {
            PurchaseOrder::queryNotDeleted()->where('id', $sourceId)->update([
                'paid_amount' => $paidAmount,
                'updated_at' => $now,
            ]);
            return;
        }

        if ($sourceType === 'SALES') {
            SalesOrder::queryNotDeleted()->where('id', $sourceId)->update([
                'payment_status' => $status,
                'updated_at' => $now,
            ]);
        }
    }
}
