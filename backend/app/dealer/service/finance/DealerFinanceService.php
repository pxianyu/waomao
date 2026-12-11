<?php

declare(strict_types=1);

namespace app\dealer\service\finance;

use app\exception\BusinessException;
use app\service\Money;
use Illuminate\Database\Query\Builder;
use app\merchant\model\Customer;
use app\merchant\model\Receivable;
use app\merchant\model\SalesStore;
use app\merchant\model\SettlementAccount;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\repository\support\DataScopeFilter;
use app\dealer\service\sales\DealerOrderService;
use app\merchant\service\system\DataScopeService;
use app\dealer\support\DealerEvidence;
use stdClass;
use support\Db;

/** 处理发货应收、收款凭证及往来账套流水。 */
final class DealerFinanceService
{
    /** 以发货、冲减、核销和冲正流水计算期间期初和期末余额。 */
    public function statement(Builder $bills, string $start, string $end): array
    {
        // Reconstruct the original receivable using the credits already applied to its current total.
        $credits = Db::table('dealer_returns as rt')->whereColumn('rt.tenant_id', 'r.tenant_id')
            ->whereColumn('rt.order_id', 's.order_id')->whereColumn('rt.accounting_store_id', 'r.accounting_store_id')
            ->whereRaw('COALESCE(rt.billing_shipment_id, rt.shipment_id) = s.id')->whereNotNull('rt.received_at')
            ->selectRaw('COALESCE(SUM(rt.amount - IF(rt.refunded_at IS NULL, rt.refund_amount, 0)), 0)');
        $base = (clone $bills)->select('so.id as order_id', 'so.sales_no', 'r.receivable_no', 's.id as shipment_id');
        $shipments = (clone $base)->selectRaw("'SHIPMENT' AS kind, s.id AS entry_id, r.created_at AS occurred_at,
            r.total_amount + ({$credits->toSql()}) AS amount", $credits->getBindings());
        $payments = (clone $base)->join('dealer_payment_allocations as a', static function ($join): void {
            $join->on('a.receivable_id', '=', 'r.id')->on('a.tenant_id', '=', 'r.tenant_id');
        })->selectRaw("IF(a.reverses_id IS NULL, 'ALLOCATION', 'REVERSAL') AS kind,
            a.id AS entry_id, a.created_at AS occurred_at, ABS(a.amount) AS amount");
        $returns = (clone $base)->join('dealer_returns as rt', static function ($join): void {
            $join->on('rt.tenant_id', '=', 'r.tenant_id')->on('rt.order_id', '=', 'so.id')
                ->on('rt.accounting_store_id', '=', 'r.accounting_store_id')
                ->whereRaw('COALESCE(rt.billing_shipment_id, rt.shipment_id) = s.id');
        });
        $events = $shipments->unionAll($payments)->unionAll((clone $returns)->whereNotNull('rt.received_at')
            ->whereRaw('rt.amount > rt.refund_amount')->selectRaw("'CREDIT' AS kind, rt.id AS entry_id,
                rt.received_at AS occurred_at, rt.amount - rt.refund_amount AS amount"))
            ->unionAll($returns->whereNotNull('rt.refunded_at')->where('rt.refund_amount', '>', 0)
                ->selectRaw("'REFUND' AS kind, rt.id AS entry_id, rt.refunded_at AS occurred_at, rt.refund_amount AS amount"));
        $movement = Db::query()->fromSub($events, 'events')->select('*')->selectRaw("CASE
            WHEN kind IN ('ALLOCATION', 'CREDIT') THEN -amount WHEN kind = 'REFUND' THEN 0 ELSE amount END AS balance_change");
        $rows = Db::query()->fromSub($movement, 'movement')->whereBetween('occurred_at', [$start, $end])
            ->orderBy('occurred_at')->orderByRaw("FIELD(kind, 'SHIPMENT', 'ALLOCATION', 'REVERSAL', 'CREDIT', 'REFUND')")
            ->orderBy('entry_id')->limit(5001);
        $opening = Db::query()->fromSub(clone $movement, 'opening')->where('occurred_at', '<', $start)
            ->selectRaw("NULL, NULL, NULL, NULL, 'OPENING', 0, NULL, 0, COALESCE(SUM(balance_change), 0)");
        $result = Db::query()->fromSub($rows, 'period')->unionAll($opening);
        $entries = Db::query()->fromSub($result, 'statement')->orderBy('occurred_at')
            ->orderByRaw("FIELD(kind, 'SHIPMENT', 'ALLOCATION', 'REVERSAL', 'CREDIT', 'REFUND')")->orderBy('entry_id')->get()->all();
        $openingBalance = Money::format(array_shift($entries)->balance_change);
        if (count($entries) > 5000) {
            throw new BusinessException('期间流水超过 5000 条，请缩短对账日期');
        }
        $closingBalance = $openingBalance;
        $totals = array_fill_keys(['SHIPMENT', 'ALLOCATION', 'REVERSAL', 'CREDIT', 'REFUND'], '0.0000');
        foreach ($entries as $row) {
            $totals[$row->kind] = Money::add($totals[$row->kind], $row->amount);
            $closingBalance = Money::add($closingBalance, $row->balance_change);
        }
        return ['opening_balance' => $openingBalance, 'closing_balance' => $closingBalance, 'totals' => $totals, 'entries' => $entries];
    }

    /** 读取当前账套的收款账户。 */
    public function receiptAccount(int $tenantId, int $accountingStoreId): ?array
    {
        if ($accountingStoreId === 0) {
            $accountId = Db::table('system_settings')->where([
                'tenant_id' => $tenantId, 'setting_key' => 'dealer_receipt_account_id',
            ])->value('setting_value');
            if (!(int)$accountId) {
                return null;
            }
            $account = SettlementAccount::dealerReceiptAccounts($tenantId)->whereKey((int)$accountId)
                ->toBase()->first(['account_name as name', 'bank_name as bank', 'account_no as number']);
            $account = (array)$account;
        } else {
            $account = json_decode((string)Db::table('sales_stores')->where([
                'tenant_id' => $tenantId, 'id' => $accountingStoreId, 'mode' => SalesStore::INDEPENDENT, 'enabled' => 1,
            ])->value('receipt_account'), true);
        }
        if (!$account) {
            return null;
        }
        ksort($account);
        return $account + ['key' => hash('sha256', json_encode([$tenantId, $accountingStoreId, $account], JSON_THROW_ON_ERROR))];
    }

    /** 在当前账套登记凭证并保证凭证编号幂等。 */
    public function register(stdClass $account, int $storeId, string $amount, string $paymentDate, string $reference, ?string $attachment, ?string $receiptKey): int
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $paymentDate);
        if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $amount) || !Money::gt($amount, '0')
            || !$date || $date->format('Y-m-d') !== $paymentDate || $paymentDate > date('Y-m-d')
            || $reference === '' || mb_strlen($reference) > 120) {
            throw new BusinessException('请填写转账日期、正数金额及银行流水号');
        }
        DealerEvidence::validate($attachment);
        return Db::transaction(function () use ($account, $storeId, $amount, $paymentDate, $reference, $attachment, $receiptKey): int {
            Db::table('customers')->where(['tenant_id' => $account->tenant_id, 'id' => $account->customer_id])->lockForUpdate()->first(['id']);
            if ($storeId > 0) {
                Db::table('sales_stores')->where(['tenant_id' => $account->tenant_id, 'id' => $storeId])->lockForUpdate()->first(['id']);
            }
            $channel = (new DealerOrderService())->channel($account, $storeId, 'payment');
            $scope = [
                'tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id,
                'accounting_store_id' => $channel['mode'] === SalesStore::INDEPENDENT ? $storeId : 0,
                'reference' => $reference,
            ];
            $existing = Db::table('dealer_payment_vouchers')->where($scope)->first(['id', 'amount', 'payment_date', 'store_id', 'attachment', 'receipt_account']);
            if ($existing) {
                $snapshot = json_decode($existing->receipt_account ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                if ((int)$existing->store_id !== $storeId || Money::cmp($existing->amount, $amount) !== 0 || $existing->payment_date !== $paymentDate
                    || $existing->attachment !== $attachment || ($snapshot['key'] ?? null) !== $receiptKey) {
                    throw new BusinessException('相同银行流水号已登记，请核对原付款凭证', 409);
                }
                return (int)$existing->id;
            }
            $receipt = $this->receiptAccount($account->tenant_id, $scope['accounting_store_id']);
            if (($receipt['key'] ?? null) !== $receiptKey) {
                throw new BusinessException('收款账户已变更，请重新核对收款信息后登记', 409);
            }
            return (int)Db::table('dealer_payment_vouchers')->insertGetId($scope + [
                'store_id' => $storeId, 'dealer_user_id' => $account->id, 'amount' => Money::format($amount),
                'payment_date' => $paymentDate, 'attachment' => $attachment, 'status' => 'PENDING', 'created_at' => Receivable::nowString(),
                'receipt_account' => $receipt === null ? null : json_encode($receipt, JSON_THROW_ON_ERROR),
            ]);
        });
    }

    /** 按商户订单权限和账套限制收款凭证查询。 */
    public function merchantVouchers(): Builder
    {
        return Db::table('dealer_payment_vouchers as v')->where('v.tenant_id', CurrentUserContext::tenantId())
            ->where(static function (Builder $query): void {
                $query->whereIn('v.store_id', SalesStore::accessible()->select('sales_stores.id'));
                if (CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
                    $query->orWhere(static function (Builder $query): void {
                        $customers = Customer::queryNotDeleted();
                        DataScopeFilter::apply($customers, (new DataScopeService())->resolveAllowedUserIds(
                            CurrentUserContext::userId(), 'waimao.page.dealer_orders'
                        ), 'customers.owner_user_id');
                        $query->where('v.store_id', 0)->whereIn('v.customer_id', $customers->select('customers.id'));
                    });
                }
            });
    }

    /** 按状态核实或拒绝凭证。 */
    public function review(int $id, string $action, string $reason): void
    {
        if (!in_array($action, ['confirm', 'reject'], true) || $reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessException('请选择核实结果并填写说明');
        }
        Db::transaction(function () use ($id, $action, $reason): void {
            $query = $this->merchantVouchers()->where('v.id', $id);
            if (!$query->lockForUpdate()->first(['v.id'])) {
                throw new BusinessException('付款凭证不存在或无权审核', 403);
            }
            if (Db::table('dealer_payment_vouchers')->where([
                'tenant_id' => CurrentUserContext::tenantId(), 'id' => $id, 'status' => 'PENDING',
            ])->update([
                'status' => $action === 'confirm' ? 'CONFIRMED' : 'REJECTED', 'reason' => $reason,
                'reviewed_by' => CurrentUserContext::userId(), 'reviewed_at' => Receivable::nowString(),
            ]) !== 1) {
                throw new BusinessException('付款凭证已审核', 409);
            }
        });
    }

    /** 将已核实金额分配给应收，以及回滚既有核销。 */
    public function allocate(int $voucherId, int $receivableId, string $amount, string $requestId, int $reverseId): int
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{16,80}$/D', $requestId)
            || ($reverseId === 0 && (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $amount) || !Money::gt($amount, '0')))) {
            throw new BusinessException('核销金额或请求编号无效');
        }
        return Db::transaction(function () use ($voucherId, $receivableId, $amount, $requestId, $reverseId): int {
            $tenantId = CurrentUserContext::tenantId();
            $voucher = $this->merchantVouchers()->where('v.id', $voucherId)->lockForUpdate()
                ->first(['v.id', 'v.tenant_id', 'v.customer_id', 'v.accounting_store_id', 'v.status', 'v.amount', 'v.allocated']);
            if (!$voucher || $voucher->status !== 'CONFIRMED') {
                throw new BusinessException('付款凭证未确认或无权核销', 403);
            }
            $entries = Db::table('dealer_payment_allocations')->where(['tenant_id' => $tenantId, 'voucher_id' => $voucherId]);
            $entryKey = hash('sha256', $requestId);
            $existing = (clone $entries)->where('request_id', $entryKey)->first(['id', 'receivable_id', 'amount', 'reverses_id']);
            if ($existing) {
                if ($reverseId > 0 ? (int)$existing->reverses_id !== $reverseId
                    : ((int)$existing->receivable_id !== $receivableId || $existing->reverses_id !== null || Money::cmp($existing->amount, $amount) !== 0)) {
                    throw new BusinessException('同一请求编号对应不同核销动作', 409);
                }
                return (int)$existing->id;
            }
            if ($reverseId > 0) {
                $entry = (clone $entries)->where('id', $reverseId)->whereNull('reverses_id')->first(['receivable_id', 'amount']);
                if (!$entry || (clone $entries)->where('reverses_id', $reverseId)->exists()) {
                    throw new BusinessException('核销记录不存在或已冲正', 409);
                }
                $amount = Money::sub('0', $entry->amount);
                $receivableId = (int)$entry->receivable_id;
            }
            $billsForOrder = Db::table('receivables as r')->join('dealer_shipments as s', static function ($join): void {
                $join->on('r.tenant_id', '=', 's.tenant_id')->on('r.source_id', '=', 's.id');
            })->where(['r.tenant_id' => $tenantId, 'r.source_type' => 'DEALER_SHIPMENT'])->whereNull('r.deleted_at');
            $orderId = (clone $billsForOrder)->where('r.id', $receivableId)->value('s.order_id');
            $order = (new DealerOrderService())->merchantOrders()->whereKey($orderId)->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('应收不存在或不在业务范围内', 403);
            }
            $bills = Db::table('receivables')->where([
                'id' => $receivableId, 'tenant_id' => $tenantId, 'customer_id' => $voucher->customer_id,
                'accounting_store_id' => $voucher->accounting_store_id, 'source_type' => 'DEALER_SHIPMENT',
            ])->whereNull('deleted_at');
            $bill = $bills->lockForUpdate()->first(['source_id', 'received_amount', 'total_amount']);
            if (!$bill) {
                throw new BusinessException('应收不存在或不属于同一经销商账套', 403);
            }
            $received = Money::add($bill->received_amount, $amount);
            $allocated = Money::add($voucher->allocated, $amount);
            if ($reverseId > 0) {
                $refunds = Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'shipment_id' => $bill->source_id])
                    ->whereNotNull('received_at')->sum('refund_amount');
                if (Money::gt((string)$refunds, '0')) {
                    throw new BusinessException('该账单已涉及退款，请通过售后调整核对收款', 409);
                }
            }
            if (Money::cmp($received, '0') < 0 || Money::gt($received, $bill->total_amount)
                || Money::cmp($allocated, '0') < 0 || Money::gt($allocated, $voucher->amount)) {
                throw new BusinessException('核销金额超出应收或付款凭证余额', 409);
            }
            $bills->update([
                'received_amount' => $received, 'status' => Money::cmp($received, $bill->total_amount) === 0
                    ? 'RECEIVED' : (Money::gt($received, '0') ? 'PARTIAL' : 'UNRECEIVED'),
                'updated_at' => Receivable::nowString(),
            ]);
            Db::table('dealer_payment_vouchers')->where(['tenant_id' => $tenantId, 'id' => $voucherId])->update(['allocated' => $allocated]);
            $entryId = (int)Db::table('dealer_payment_allocations')->insertGetId([
                'tenant_id' => $tenantId, 'voucher_id' => $voucherId, 'receivable_id' => $receivableId,
                'operator_id' => CurrentUserContext::userId(), 'amount' => Money::format($amount),
                'request_id' => $entryKey, 'reverses_id' => $reverseId ?: null, 'created_at' => Receivable::nowString(),
            ]);
            $billed = '0.0000';
            $paid = '0.0000';
            foreach ($billsForOrder->where('s.order_id', $orderId)->lockForUpdate()->get(['r.total_amount', 'r.received_amount']) as $row) {
                $billed = Money::add($billed, $row->total_amount);
                $paid = Money::add($paid, $row->received_amount);
            }
            $fulfilled = $order->shipping_status === 'SHIPPED'
                || in_array($order->sales_status_code, ['DEALER_PARTIAL_CANCELLED', 'DEALER_COMPLETED'], true);
            $order->payment_status = !Money::gt($paid, '0') ? 'UNPAID'
                : ($fulfilled && Money::cmp($paid, $billed) === 0 ? 'PAID' : 'PARTIAL');
            $order->save();
            return $entryId;
        });
    }
}
