<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\service\Money;
use app\merchant\model\Payable;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\repository\support\TenantScopeFilter;

final class PurchaseOrderPayableSyncService
{
    public function sync(PurchaseOrder $order): void
    {
        $totalAmount = Money::format($order->total_amount ?? '0');
        $now = PurchaseOrder::nowString();
        $payable = Payable::queryPurchaseBySourceId((int)$order->id)->first();

        if (!$payable instanceof Payable) {
            $paidAmount = Money::format($order->paid_amount ?? '0');
            $payable = Payable::query()->create(TenantScopeFilter::fill([
                'payable_no' => 'YF_' . (string)$order->purchase_no,
                'source_type' => 'PURCHASE',
                'source_id' => (int)$order->id,
                'supplier_id' => (int)($order->supplier_id ?? 0) ?: null,
                'currency_code' => 'CNY',
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'status' => $this->status($paidAmount, $totalAmount),
                'owner_user_id' => (int)($order->owner_user_id ?? 0) ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }

        $paidAmount = Money::format($payable->paid_amount ?? '0');
        $payable->fill([
            'supplier_id' => (int)($order->supplier_id ?? 0) ?: null,
            'currency_code' => 'CNY',
            'total_amount' => $totalAmount,
            'status' => $this->status($paidAmount, $totalAmount),
            'owner_user_id' => (int)($order->owner_user_id ?? 0) ?: null,
            'updated_at' => $now,
        ])->save();
    }

    public function deleteForOrder(PurchaseOrder $order): void
    {
        $payable = Payable::queryPurchaseBySourceId((int)$order->id)->first();
        if (!$payable instanceof Payable) {
            return;
        }
        if (PayablePayment::queryByPayableId((int)$payable->id)->exists()) {
            throw new \app\exception\BusinessException('采购订单已有付款记录，不能删除，请先删除付款记录');
        }

        $payable->delete();
    }

    private function status(string $paidAmount, string $totalAmount): string
    {
        if (!Money::gt($paidAmount, '0')) {
            return 'UNPAID';
        }
        if (Money::gt($totalAmount, '0') && Money::cmp($paidAmount, $totalAmount) >= 0) {
            return 'PAID';
        }

        return 'PARTIAL';
    }
}
