<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\DictItem;
use app\merchant\model\DictType;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\model\Receivable;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SettlementAccount;
use app\merchant\support\TenantScope;

final class SalesOrderReceiptSupport
{
    public function resolveSalesOrderId(int $salesOrderId, int $receivableId = 0): int
    {
        if ($salesOrderId > 0) {
            return $salesOrderId;
        }

        $receivable = $receivableId > 0
            ? Receivable::queryScoped()->where('id', $receivableId)->first(['source_type', 'source_id'])
            : null;
        if (!$receivable instanceof Receivable || strtoupper((string)$receivable->source_type) !== 'SALES') {
            throw new BusinessException('销售订单不存在');
        }

        $resolvedId = (int)($receivable->source_id ?? 0);
        if ($resolvedId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        return $resolvedId;
    }

    public function salesOrder(int $salesOrderId): SalesOrder
    {
        $purchaseAgg = PurchaseOrder::query()
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($purchaseAgg);
        $shippingAgg = ShippingOrder::query()
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($shippingAgg);
        $paymentAgg = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->selectRaw('rp.receivable_id, COALESCE(SUM(rp.amount), 0) as received_amount')
            ->where(static function ($query): void {
                $query->whereNull('rp.receipt_type_code')
                    ->orWhereNotIn('rp.receipt_type_code', ['REBATE', 'REFUND_TAX']);
            })
            ->groupBy('rp.receivable_id');
        TenantScope::apply($paymentAgg, 'rp.tenant_id');

        $order = SalesOrder::queryLegacy('so', true)
            ->leftJoin('receivables as r', function ($join): void {
                $join->on('r.source_id', '=', 'so.id')->where('r.source_type', '=', 'SALES');
            })
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->leftJoinSub($paymentAgg, 'rpa', 'rpa.receivable_id', '=', 'r.id')
            ->where('so.id', $salesOrderId)
            ->select([
                'so.id',
                'so.sales_no',
                'so.total_amount',
                'so.final_amount',
                'so.receipt_status',
                'so.tax_rebate_amount',
                'r.id as receivable_id',
                'r.total_amount as receivable_total_amount',
                'poa.purchase_count',
                'sha.shipping_order_count',
            ])
            ->selectRaw('COALESCE(rpa.received_amount, r.received_amount, 0) as receivable_received_amount')
            ->first();
        if (!$order instanceof SalesOrder) {
            throw new BusinessException('销售订单不存在');
        }

        return $order;
    }

    public function ensureReceivable(SalesOrder $order): Receivable
    {
        return (new SalesOrderReceivableSyncService())->ensureForOrder($order);
    }

    public function settlementAccountOptions(): array
    {
        return array_map(function (SettlementAccount $account): array {
            return [
                'value' => (int)$account->id,
                'label' => $this->settlementAccountName((string)($account->ext ?? ''), (string)$account->account_name),
            ];
        }, SettlementAccount::queryEnabled()->get(['id', 'account_name', 'ext'])->all());
    }

    public function defaultSettlementAccountId(): int
    {
        $accounts = SettlementAccount::queryEnabled()->get(['id', 'account_name', 'ext'])->all();
        foreach ($accounts as $account) {
            if ($this->isDefaultSettlementAccount((string)($account->ext ?? ''))) {
                return (int)$account->id;
            }
        }

        foreach ($accounts as $account) {
            if ($this->settlementAccountName((string)($account->ext ?? ''), '') !== '') {
                return (int)$account->id;
            }
        }

        return (int)($accounts[0]->id ?? 0);
    }

    public function receiptTypeOptions(string $currentValue = ''): array
    {
        $typeId = (int)DictType::queryScoped()->where('dict_code', 'RECEIPT_TYPE')->value('id');
        $options = $typeId > 0
            ? DictItem::queryActive()
                ->where('dict_type_id', $typeId)
                ->whereNotIn('item_label', ['退税款'])
                ->whereNotIn('item_value', ['REBATE', 'REFUND_TAX', '退税款'])
                ->orderByDesc('sort')
                ->orderBy('id')
                ->get(['item_value', 'item_label'])
                ->map(static fn (DictItem $item): array => [
                    'value' => (string)$item->item_value,
                    'label' => (string)$item->item_label,
                ])
                ->all()
            : [];

        $currentValue = trim($currentValue);
        if ($currentValue !== '' && !in_array($currentValue, array_column($options, 'value'), true)) {
            $options[] = ['value' => $currentValue, 'label' => $this->receiptTypeLabel($currentValue)];
        }

        return $options;
    }

    public function receiptStatusOptions(): array
    {
        return [
            ['value' => 'UNRECEIVED', 'label' => '未收款'],
            ['value' => 'PARTIAL', 'label' => '部分收款'],
            ['value' => 'RECEIVED', 'label' => '全部收款'],
        ];
    }

    public function defaultReceiptType(): string
    {
        $typeId = (int)DictType::queryScoped()->where('dict_code', 'RECEIPT_TYPE')->value('id');
        if ($typeId <= 0) {
            return 'ADVANCE';
        }

        $value = DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->where('item_label', '预付款')
            ->value('item_value');

        return trim((string)$value) !== '' ? (string)$value : 'ADVANCE';
    }

    public function customerReceiptRows(int $salesOrderId): array
    {
        return ReceivablePayment::queryLegacyBySalesOrderId($salesOrderId)
            ->where(static function ($query): void {
                $query->whereNull('rp.receipt_type_code')
                    ->orWhereNotIn('rp.receipt_type_code', ['REBATE', 'REFUND_TAX']);
            })
            ->get()
            ->toArray();
    }

    public function orderTotalAmount(SalesOrder $order): string
    {
        $finalAmount = Money::format($order->final_amount ?? '0');
        return Money::gt($finalAmount, '0') ? $finalAmount : Money::format($order->total_amount ?? '0');
    }

    public function receivableStatus(string $receivedAmount, string $totalAmount): string
    {
        if (Money::cmp($receivedAmount, '0') <= 0) {
            return 'UNRECEIVED';
        }
        if (Money::gt($totalAmount, '0') && Money::cmp($receivedAmount, $totalAmount) >= 0) {
            return 'RECEIVED';
        }
        return 'PARTIAL';
    }

    public function settlementAccountName(string $ext, string $fallback): string
    {
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return trim($fallback);
        }

        $name = trim((string)($payload['settlement_account_name'] ?? ''));
        return $name !== '' ? $name : trim($fallback);
    }

    private function isDefaultSettlementAccount(string $ext): bool
    {
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return false;
        }

        return trim((string)($payload['moren_flg'] ?? '')) === '是';
    }

    private function receiptTypeLabel(string $value): string
    {
        return match (strtoupper($value)) {
            'ADVANCE', 'PREPAYMENT' => '预付款',
            'NORMAL' => '正常付款',
            'PARTIAL' => '部分收款',
            'BALANCE' => '尾款',
            'GOODS' => '货款',
            default => $value,
        };
    }
}
