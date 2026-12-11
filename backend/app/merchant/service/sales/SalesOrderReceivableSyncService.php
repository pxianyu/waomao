<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use Carbon\Carbon;
use app\merchant\model\Receivable;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\TenantScopeFilter;

final class SalesOrderReceivableSyncService
{
    /** 缺失应收单时按销售单自动补齐基础应收记录。 */
    public function ensureForOrder(SalesOrder $order): Receivable
    {
        $salesOrderId = (int)($order->id ?? 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        $receivable = Receivable::queryScoped()
            ->where('source_type', 'SALES')
            ->where('source_id', $salesOrderId)
            ->first();
        if ($receivable instanceof Receivable) {
            return $receivable;
        }

        $now = Receivable::nowString();
        $salesNo = trim((string)($order->sales_no ?? ''));
        $currencyCode = trim((string)($order->currency_code ?? ''));
        $finalAmount = Money::format($order->final_amount ?? '0');
        $totalAmount = Money::gt($finalAmount, '0')
            ? $finalAmount
            : Money::format($order->total_amount ?? '0');
        $deliveryDate = trim((string)($order->delivery_date ?? ''));

        return Receivable::query()->create(TenantScopeFilter::fill([
            'receivable_no' => 'YS_' . ($salesNo !== '' ? $salesNo : (string)$salesOrderId),
            'source_type' => 'SALES',
            'source_id' => $salesOrderId,
            'customer_id' => (int)($order->customer_id ?? 0) ?: null,
            'currency_code' => $currencyCode !== '' ? $currencyCode : 'CNY',
            'total_amount' => $totalAmount,
            'received_amount' => '0.0000',
            'status' => 'UNRECEIVED',
            'due_date' => $deliveryDate !== '' ? Carbon::parse($deliveryDate)->toDateString() : null,
            'owner_user_id' => (int)($order->owner_user_id ?? 0) ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    public function deleteForOrder(SalesOrder $order): void
    {
        $receivable = Receivable::queryScoped()
            ->where('source_type', 'SALES')
            ->where('source_id', (int)$order->id)
            ->first();
        if (!$receivable instanceof Receivable) {
            return;
        }
        if (ReceivablePayment::queryByReceivableId((int)$receivable->id)->exists()) {
            throw new BusinessException('销售订单已有收款记录，不能删除，请先删除收款记录');
        }

        $receivable->delete();
    }
}
