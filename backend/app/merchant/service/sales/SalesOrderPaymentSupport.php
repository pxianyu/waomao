<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\DictItem;
use app\merchant\model\DictType;
use app\merchant\model\PayablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\Payable;
use app\merchant\model\ServiceProvider;
use app\merchant\model\SettlementAccount;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\TenantScope;

final class SalesOrderPaymentSupport
{
    public function resolveSalesOrderId(int $salesOrderId, int $payableId = 0): int
    {
        if ($salesOrderId > 0) {
            return $salesOrderId;
        }

        $payable = $payableId > 0
            ? Payable::queryScoped()->where('id', $payableId)->first(['source_type', 'source_id'])
            : null;
        if (!$payable instanceof Payable || strtoupper((string)$payable->source_type) !== 'SALES') {
            throw new BusinessException('销售订单不存在');
        }

        $resolvedId = (int)($payable->source_id ?? 0);
        if ($resolvedId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        return $resolvedId;
    }

    public function salesOrder(int $salesOrderId): SalesOrder
    {
        $paymentAgg = PayablePayment::query()
            ->from('payable_payments as pp')
            ->selectRaw(
                'pp.payable_id, COALESCE(SUM(pp.amount), 0) as planned_amount, '
                . 'COALESCE(SUM(CASE WHEN COALESCE(pp.is_paid, 0) = 1 THEN pp.amount ELSE 0 END), 0) as paid_amount'
            )
            ->groupBy('pp.payable_id');
        TenantScope::apply($paymentAgg, 'pp.tenant_id');

        $order = SalesOrder::queryNotDeleted('so')
            ->leftJoin('payables as p', function ($join): void {
                $join->on('p.source_id', '=', 'so.id')->where('p.source_type', '=', 'SALES');
            })
            ->leftJoinSub($paymentAgg, 'ppa', 'ppa.payable_id', '=', 'p.id')
            ->where('so.id', $salesOrderId)
            ->select([
                'so.id',
                'so.sales_no',
                'so.currency_code',
                'so.delivery_date',
                'so.owner_user_id',
                'so.payment_status',
                'p.id as payable_id',
                'p.status as payable_status',
            ])
            ->selectRaw('COALESCE(p.total_amount, 0) as payable_total_amount')
            ->selectRaw('COALESCE(ppa.paid_amount, p.paid_amount, 0) as payable_paid_amount')
            ->first();
        if (!$order instanceof SalesOrder) {
            throw new BusinessException('销售订单不存在');
        }

        return $order;
    }

    public function ensurePayable(SalesOrder $order): Payable
    {
        $payableId = (int)($order->payable_id ?? 0);
        $payable = $payableId > 0 ? Payable::queryScoped()->where('id', $payableId)->first() : null;
        if ($payable instanceof Payable && strtoupper((string)$payable->source_type) === 'SALES') {
            return $payable;
        }

        $existing = Payable::queryScoped()
            ->where('source_type', 'SALES')
            ->where('source_id', (int)$order->id)
            ->first();
        if ($existing instanceof Payable) {
            return $existing;
        }

        $now = Payable::nowString();
        $salesNo = trim((string)($order->sales_no ?? ''));

        return Payable::query()->create(TenantScopeFilter::fill([
            'payable_no' => 'YF_' . ($salesNo !== '' ? $salesNo : ('SALES_' . (int)$order->id)),
            'source_type' => 'SALES',
            'source_id' => (int)$order->id,
            'currency_code' => trim((string)($order->currency_code ?? '')) !== '' ? (string)$order->currency_code : 'CNY',
            'total_amount' => 0,
            'paid_amount' => 0,
            'status' => trim((string)($order->payment_status ?? '')) !== '' ? (string)$order->payment_status : 'UNPAID',
            'due_date' => trim((string)($order->delivery_date ?? '')) !== '' ? (string)$order->delivery_date : null,
            'owner_user_id' => (int)($order->owner_user_id ?? 0) > 0 ? (int)$order->owner_user_id : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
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

    public function serviceProviderOptions(): array
    {
        return array_map(static function (ServiceProvider $provider): array {
            $ext = json_decode((string)($provider->ext ?? ''), true);
            $ext = is_array($ext) ? $ext : [];
            $providerNo = trim((string)($ext['bianhao'] ?? ''));
            $name = trim((string)($provider->name ?? ''));

            return [
                'value' => (int)$provider->id,
                'label' => trim($providerNo . ' ' . $name),
                'provider_no' => $providerNo,
                'name' => $name,
                'account_name' => $name,
                'bank_name' => trim((string)($ext['other2'] ?? '')),
                'account_no' => trim((string)($ext['other3'] ?? '')),
                'contact_name' => trim((string)($provider->contact_name ?? '')),
                'phone' => trim((string)($provider->phone ?? '')),
            ];
        }, ServiceProvider::queryNotDeleted()
            ->where('status', 1)
            ->orderBy('id')
            ->get(['id', 'name', 'contact_name', 'phone', 'ext'])
            ->all());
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

    public function paymentTypeOptions(): array
    {
        $typeId = (int)DictType::queryScoped()->where('dict_code', 'PAYMENT_TYPE')->value('id');
        if ($typeId <= 0) {
            return [];
        }

        return DictItem::queryActive()
            ->where('dict_type_id', $typeId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['item_value', 'item_label'])
            ->map(static fn (DictItem $item): array => [
                'value' => (string)$item->item_value,
                'label' => (string)$item->item_label,
            ])
            ->all();
    }

    public function paidFlagOptions(): array
    {
        return [
            ['value' => '0', 'label' => '否'],
            ['value' => '1', 'label' => '是'],
        ];
    }

    public function defaultPaymentType(): string
    {
        return '订仓费';
    }

    public function payableTotalAmount(SalesOrder $order): string
    {
        return Money::format($order->payable_total_amount ?? '0');
    }

    public function salesPurchaseCostAmount(SalesOrder $order): string
    {
        return Money::format($order->payable_total_amount ?? '0');
    }

    public function salesPaidAmount(int $payableId): string
    {
        if ($payableId <= 0) {
            return '0.0000';
        }

        return Money::format(PayablePayment::queryByPayableId($payableId)
            ->where('is_paid', 1)
            ->sum('amount'));
    }

    public function syncSalesPayablePaidAmount(int $payableId): void
    {
        if ($payableId <= 0) {
            return;
        }

        $payable = Payable::queryScoped()->where('id', $payableId)->first([
            'id',
            'source_type',
            'source_id',
            'total_amount',
        ]);
        if (!$payable instanceof Payable) {
            return;
        }

        $paymentQuery = PayablePayment::queryByPayableId($payableId);
        $totalAmount = Money::format($payable->total_amount ?? '0');
        $paidAmount = Money::format((clone $paymentQuery)->where('is_paid', 1)->sum('amount'));
        $status = $this->payableStatus($paidAmount, $totalAmount);
        $now = Payable::nowString();

        Payable::queryScoped()->where('id', $payableId)->update([
            'paid_amount' => $paidAmount,
            'status' => $status,
            'updated_at' => $now,
        ]);

        if (strtoupper((string)($payable->source_type ?? '')) === 'SALES' && (int)$payable->source_id > 0) {
            SalesOrder::queryNotDeleted()->where('id', (int)$payable->source_id)->update([
                'payment_status' => $status,
                'updated_at' => $now,
            ]);
        }
    }

    public function salesPayableByOrderId(int $salesOrderId): ?Payable
    {
        if ($salesOrderId <= 0) {
            return null;
        }

        $payable = Payable::queryScoped()
            ->where('source_type', 'SALES')
            ->where('source_id', $salesOrderId)
            ->first();

        return $payable instanceof Payable ? $payable : null;
    }

    public function payableStatus(string $paidAmount, string $totalAmount): string
    {
        if (Money::cmp($paidAmount, '0') <= 0) {
            return 'UNPAID';
        }
        if (Money::cmp($totalAmount, '0') > 0 && Money::cmp($paidAmount, $totalAmount) >= 0) {
            return 'PAID';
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
}
