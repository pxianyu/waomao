<?php

declare(strict_types=1);

namespace app\dealer\service\finance;

use app\database\tables\DealerRebatePoliciesDataBase;
use app\database\tables\DealerRebateSettlementsDataBase;
use app\dealer\service\sales\DealerOrderService;
use app\exception\BusinessException;
use app\merchant\model\Receivable;
use app\merchant\service\auth\CurrentUserContext;
use app\service\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\UniqueConstraintViolationException;
use stdClass;
use support\Db;

/** 维护返利政策并按已完成订单的实际核销净额测算及结算。 */
final class DealerRebateService
{
    public const string MODE_CREDIT_OFFSET = 'CREDIT_OFFSET';
    public const string MODE_CASH_PAYOUT = 'CASH_PAYOUT';
    /** 当前商户可维护的返利政策。 */
    public function policies(): Builder
    {
        return Db::table(DealerRebatePoliciesDataBase::TABLE)->where('tenant_id', CurrentUserContext::tenantId());
    }

    /** 读取当前商户的客户等级，门店同名等级按渠道区分。 */
    public function levels(): Builder
    {
        return Db::table('dealer_price_levels as l')->where('l.tenant_id', CurrentUserContext::tenantId())
            ->leftJoin('sales_stores as s', static function (JoinClause $join): void {
                $join->on('s.id', '=', 'l.store_id')->on('s.tenant_id', '=', 'l.tenant_id');
            })
            ->select(['l.id', 'l.name', 'l.store_id', 's.name as channel_name']);
    }

    /** 保存本商户政策，防止引用其他商户等级。 */
    public function save(array $form): int
    {
        $id = (int)($form['id'] ?? 0);
        $levelId = isset($form['level_id']) ? (int)$form['level_id'] : null;
        if ($levelId !== null && !$this->levels()->where('l.id', $levelId)->exists()) {
            throw new BusinessException('请选择本商户的客户等级');
        }
        $fields = [
            'name' => trim($form['name']),
            'level_id' => $levelId,
            'start_date' => $form['start_date'],
            'end_date' => $form['end_date'],
            'minimum_amount' => $form['minimum_amount'],
            'rate' => $form['rate'],
            'updated_by' => CurrentUserContext::userId(),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id === 0) {
            return (int)$this->policies()->insertGetId($fields + ['tenant_id' => CurrentUserContext::tenantId()]);
        }
        $policy = $this->policies()->where('id', $id);
        if (!$policy->exists()) {
            throw new BusinessException('返利政策不存在', 404);
        }
        $policy->update($fields);
        return $id;
    }

    public function policy(int $id, bool $lock): stdClass
    {
        $query = $this->policies()->where('id', $id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $policy = $query->first(['id', 'name', 'level_id', 'start_date', 'end_date', 'minimum_amount', 'rate']);
        if ($policy === null) {
            throw new BusinessException('返利政策不存在', 404);
        }
        return $policy;
    }

    /** 汇总已完成订单的当前实收余额。核销冲正和已完成退款已反映在应收实收金额中。 */
    public function calculation(stdClass $policy, ?int $customerId, ?int $accountingStoreId): array
    {
        $tenantId = CurrentUserContext::tenantId();
        $orders = (new DealerOrderService())->merchantOrders()
            ->where('sales_status_code', 'DEALER_COMPLETED')
            ->whereBetween('order_date', [$policy->start_date, $policy->end_date])
            ->select(['id', 'tenant_id', 'customer_id', 'dealer_store_id']);

        $query = Db::table('receivables as r')->where([
            'r.tenant_id' => $tenantId, 'r.source_type' => 'DEALER_SHIPMENT', 'r.currency_code' => 'CNY',
        ])->whereNull('r.deleted_at')
            ->join('dealer_shipments as shipment', static function (JoinClause $join): void {
                $join->on('shipment.id', '=', 'r.source_id')->on('shipment.tenant_id', '=', 'r.tenant_id');
            })
            ->joinSub($orders, 'orders', static function (JoinClause $join): void {
                $join->on('orders.id', '=', 'shipment.order_id')->on('orders.tenant_id', '=', 'r.tenant_id')
                    ->on('orders.customer_id', '=', 'r.customer_id');
            })
            ->join('customers as customer', static function (JoinClause $join): void {
                $join->on('customer.id', '=', 'r.customer_id')->on('customer.tenant_id', '=', 'r.tenant_id');
            })
            ->leftJoin('sales_stores as book', static function (JoinClause $join): void {
                $join->on('book.id', '=', 'r.accounting_store_id')->on('book.tenant_id', '=', 'r.tenant_id');
            });
        if ($customerId !== null) {
            $query->where(['r.customer_id' => $customerId, 'r.accounting_store_id' => $accountingStoreId]);
        }
        if ($policy->level_id !== null) {
            $level = $this->levels()->where('l.id', $policy->level_id)->first();
            if ($level === null) {
                throw new BusinessException('政策的客户等级已删除，请重新选择等级', 409);
            }
            $query->where('orders.dealer_store_id', $level->store_id);
            if ((int)$level->store_id === 0) {
                $query->where('customer.dealer_price_level_id', $level->id);
            } else {
                $query->whereExists(static function (Builder $assignment) use ($level): void {
                    $assignment->from('sales_store_customers')->whereColumn('tenant_id', 'r.tenant_id')
                        ->whereColumn('customer_id', 'r.customer_id')
                        ->where(['store_id' => $level->store_id, 'level_id' => $level->id]);
                });
            }
        }
        $rows = $query->groupBy('r.customer_id', 'r.accounting_store_id', 'customer.name_zh', 'book.name')
            ->orderBy('customer.name_zh')->orderBy('r.customer_id')->orderBy('r.accounting_store_id')
            ->select(['r.customer_id', 'r.accounting_store_id', 'customer.name_zh as customer', 'book.name as book'])
            ->selectRaw('SUM(r.received_amount) AS net_amount')->get();
        $rate = bcdiv((string)$policy->rate, '100', 6);
        $settlements = $customerId !== null ? collect() : Db::table(DealerRebateSettlementsDataBase::TABLE)
            ->where(['tenant_id' => $tenantId, 'policy_id' => $policy->id])
            ->get()
            ->keyBy(static fn (stdClass $row): string => $row->customer_id . ':' . $row->accounting_store_id);

        return $rows->map(static function (stdClass $row) use ($policy, $rate, $settlements): array {
            $amount = Money::format($row->net_amount);
            $rebate = Money::cmp($amount, $policy->minimum_amount) >= 0 ? Money::mul($amount, $rate, 2) : '0.00';
            $settled = $settlements->get($row->customer_id . ':' . $row->accounting_store_id);
            $status = $settled !== null ? 'SETTLED' : (Money::gt($rebate, '0') ? 'PENDING' : 'INELIGIBLE');
            return [
                'customer_id' => (int)$row->customer_id,
                'customer' => $row->customer,
                'accounting_store_id' => (int)$row->accounting_store_id,
                'book' => $row->book ?? '厂家统一账套',
                'net_amount' => $amount,
                'rebate_amount' => $rebate,
                'settlement_status' => $status,
                'settlement_id' => $settled !== null ? (int)$settled->id : null,
                'settlement_mode' => $settled?->mode,
                'settled_amount' => $settled !== null ? Money::format($settled->settled_amount, 2) : null,
                'allocated_amount' => $settled !== null ? Money::format($settled->allocated_amount, 2) : null,
                'voucher_id' => $settled?->voucher_id !== null ? (int)$settled->voucher_id : null,
                'payout_reference' => $settled?->payout_reference ?? '',
                'settled_at' => $settled?->settled_at,
            ];
        })->all();
    }

    /** 确认返利冲减应收或线下兑付，并按政策+经销商+账套唯一键防重复结算。 */
    public function settle(int $policyId, int $customerId, int $accountingStoreId, string $expectedAmount, string $mode, string $payoutReference, string $remark): array
    {
        if (!in_array($mode, [self::MODE_CREDIT_OFFSET, self::MODE_CASH_PAYOUT], true)) {
            throw new BusinessException('请选择有效的返利结算方式');
        }
        $payoutReference = trim($payoutReference);
        $remark = trim($remark);
        if ($mode === self::MODE_CASH_PAYOUT && $payoutReference === '') {
            throw new BusinessException('线下兑付请填写打款流水号或凭证号');
        }

        return Db::transaction(function () use ($policyId, $customerId, $accountingStoreId, $expectedAmount, $mode, $payoutReference, $remark): array {
            $tenantId = CurrentUserContext::tenantId();
            $policy = $this->policy($policyId, lock: true);
            $existing = Db::table(DealerRebateSettlementsDataBase::TABLE)->where([
                'tenant_id' => $tenantId,
                'policy_id' => $policyId,
                'customer_id' => $customerId,
                'accounting_store_id' => $accountingStoreId,
            ])->lockForUpdate()->first();
            if ($existing !== null) {
                throw new BusinessException('该经销商在此政策及账套下已完成返利结算，请勿重复操作', 409);
            }

            $matched = $this->calculation($policy, $customerId, $accountingStoreId)[0] ?? null;
            if ($matched === null) {
                throw new BusinessException('未找到可结算的经销商返利记录或不在权限范围内', 404);
            }
            $rebateAmount = Money::format($matched['rebate_amount']);
            if (Money::cmp($rebateAmount, $expectedAmount) !== 0) {
                throw new BusinessException('返利金额已变化，请重新核对测算结果后再结算', 409);
            }
            if (!Money::gt($rebateAmount, '0')) {
                throw new BusinessException('该经销商未达到返利门槛，无法结算', 422);
            }

            $now = Receivable::nowString();
            $userId = CurrentUserContext::userId();
            try {
                $settlementId = (int)Db::table(DealerRebateSettlementsDataBase::TABLE)->insertGetId([
                    'tenant_id' => $tenantId,
                    'policy_id' => $policyId,
                    'customer_id' => $customerId,
                    'accounting_store_id' => $accountingStoreId,
                    'net_amount' => Money::format($matched['net_amount']),
                    'rebate_amount' => $rebateAmount,
                    'settled_amount' => $rebateAmount,
                    'allocated_amount' => '0.0000',
                    'mode' => $mode,
                    'voucher_id' => null,
                    'payout_reference' => $payoutReference,
                    'remark' => $remark,
                    'settled_by' => $userId,
                    'settled_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessException('该经销商在此政策及账套下已完成返利结算，请勿重复操作', 409);
            }

            $voucherId = null;
            $allocatedTotal = '0.0000';
            if ($mode === self::MODE_CREDIT_OFFSET) {
                $reference = sprintf('REBATE-P%d-S%d', $policyId, $settlementId);
                $voucherId = (int)Db::table('dealer_payment_vouchers')->insertGetId([
                    'tenant_id' => $tenantId,
                    'customer_id' => $customerId,
                    'store_id' => $accountingStoreId,
                    'accounting_store_id' => $accountingStoreId,
                    'dealer_user_id' => 0,
                    'reviewed_by' => $userId,
                    'amount' => $rebateAmount,
                    'allocated' => '0.0000',
                    'payment_date' => substr($now, 0, 10),
                    'reference' => $reference,
                    'attachment' => null,
                    'status' => 'CONFIRMED',
                    'reason' => mb_substr('返利冲账：' . $policy->name . ($remark !== '' ? ' · ' . $remark : ''), 0, 500),
                    'reviewed_at' => $now,
                    'created_at' => $now,
                    'receipt_account' => null,
                ]);

                // 自动按到期日升序冲减同一账套的未清经销商应收，余款保留在已确认预收凭证中。
                $remaining = $rebateAmount;
                $shipments = Db::table('dealer_shipments')->where('tenant_id', $tenantId)
                    ->whereIn('order_id', (new DealerOrderService())->merchantOrders()->select('id'))->select('id');
                $openBills = Db::table('receivables')->where([
                    'tenant_id' => $tenantId,
                    'customer_id' => $customerId,
                    'accounting_store_id' => $accountingStoreId,
                    'source_type' => 'DEALER_SHIPMENT',
                ])->whereNull('deleted_at')->whereIn('source_id', $shipments)
                    ->whereColumn('received_amount', '<', 'total_amount')
                    ->orderBy('due_date')->orderBy('id')
                    ->get(['id', 'total_amount', 'received_amount']);

                $finance = new DealerFinanceService();
                foreach ($openBills as $bill) {
                    if (!Money::gt($remaining, '0')) {
                        break;
                    }
                    $unpaid = Money::sub((string)$bill->total_amount, (string)$bill->received_amount);
                    if (!Money::gt($unpaid, '0')) {
                        continue;
                    }
                    $apply = Money::cmp($remaining, $unpaid) <= 0 ? $remaining : $unpaid;
                    $requestId = sprintf('rebate-s%d-r%d-%s', $settlementId, (int)$bill->id, substr(hash('sha256', $reference . ':' . $bill->id), 0, 12));
                    $finance->allocate($voucherId, (int)$bill->id, $apply, $requestId, 0);
                    $allocatedTotal = Money::add($allocatedTotal, $apply);
                    $remaining = Money::sub($remaining, $apply);
                }

                Db::table(DealerRebateSettlementsDataBase::TABLE)->where('id', $settlementId)->update([
                    'voucher_id' => $voucherId,
                    'allocated_amount' => $allocatedTotal,
                    'payout_reference' => $reference,
                ]);
                $payoutReference = $reference;
            }

            return [
                'id' => $settlementId,
                'policy_id' => $policyId,
                'customer_id' => $customerId,
                'accounting_store_id' => $accountingStoreId,
                'mode' => $mode,
                'settled_amount' => Money::format($rebateAmount, 2),
                'allocated_amount' => Money::format($allocatedTotal, 2),
                'remaining_credit' => Money::format(Money::sub($rebateAmount, $allocatedTotal), 2),
                'voucher_id' => $voucherId,
                'payout_reference' => $payoutReference,
                'settled_at' => $now,
            ];
        });
    }

    /** 分页查询当前商户的返利结算流水。 */
    public function settlementsQuery(?int $policyId = null, string $keyword = ''): Builder
    {
        $tenantId = CurrentUserContext::tenantId();
        $query = Db::table(DealerRebateSettlementsDataBase::TABLE . ' as s')
            ->where('s.tenant_id', $tenantId)
            ->join(DealerRebatePoliciesDataBase::TABLE . ' as p', static function (JoinClause $join): void {
                $join->on('p.id', '=', 's.policy_id')->on('p.tenant_id', '=', 's.tenant_id');
            })
            ->join('customers as c', static function (JoinClause $join): void {
                $join->on('c.id', '=', 's.customer_id')->on('c.tenant_id', '=', 's.tenant_id');
            })
            ->leftJoin('sales_stores as book', static function (JoinClause $join): void {
                $join->on('book.id', '=', 's.accounting_store_id')->on('book.tenant_id', '=', 's.tenant_id');
            })
            ->leftJoin('users as u', static function (JoinClause $join): void {
                $join->on('u.id', '=', 's.settled_by')->on('u.tenant_id', '=', 's.tenant_id');
            })
            ->select([
                's.id', 's.policy_id', 'p.name as policy_name', 's.customer_id', 'c.name_zh as customer',
                's.accounting_store_id', 'book.name as book', 's.net_amount', 's.rebate_amount',
                's.settled_amount', 's.allocated_amount', 's.mode', 's.voucher_id',
                's.payout_reference', 's.remark', 's.settled_at', 'u.nickname as operator_name', 'u.username as operator_username',
            ]);
        if ($policyId !== null && $policyId > 0) {
            $query->where('s.policy_id', $policyId);
        }
        if ($keyword !== '') {
            $like = '%' . $keyword . '%';
            $query->where(static function (Builder $match) use ($like): void {
                $match->where('p.name', 'like', $like)
                    ->orWhere('c.name_zh', 'like', $like)
                    ->orWhere('s.payout_reference', 'like', $like);
            });
        }
        return $query;
    }
}
