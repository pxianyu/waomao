<?php

declare(strict_types=1);

namespace app\dealer\service\finance;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\dto\PaginationDTO;
use support\Db;

/** 读取授信账套余额，并在订货和订单确认时校验额度。 */
final class DealerCreditService
{
    /** 查询当前员工有权管理的经销商授信政策及账款占用。 */
    public function page(int $storeId, PaginationDTO $page, string $keyword): array
    {
        if ($storeId < 0) {
            throw new BusinessException('请选择经营渠道');
        }
        if ($storeId > 0) {
            $store = SalesStore::requireAccessible($storeId, false);
            $accountingStoreId = $store->accountingStoreId();
        } else {
            if (!CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
                throw new BusinessException('无权查看直营经销商授信', 403);
            }
            $accountingStoreId = 0;
        }

        $customers = (new SalesStoreService())->dealerCustomers($storeId);
        if ($keyword !== '') {
            $customers->where(static function ($query) use ($keyword): void {
                $query->where('name_zh', 'like', '%' . $keyword . '%')
                    ->orWhere('customer_no', 'like', '%' . $keyword . '%');
            });
        }
        $total = (clone $customers)->count();
        $rows = $customers->orderBy('name_zh')->offset($page->offset())->limit($page->limit)
            ->get(['id', 'customer_no', 'name_zh']);
        $customerIds = $rows->pluck('id')->map(static fn ($id): int => (int)$id)->all();
        if ($customerIds === []) {
            return ['items' => [], 'total' => $total];
        }

        $tenantId = CurrentUserContext::tenantId();
        $policies = Db::table('dealer_credit_policies')->where('tenant_id', $tenantId)
            ->where('accounting_store_id', $accountingStoreId)->whereIn('customer_id', $customerIds)
            ->get()->keyBy('customer_id');
        $balances = $this->pageBalance($tenantId, $customerIds, $accountingStoreId);

        $items = [];
        foreach ($rows as $customer) {
            $policy = $policies[$customer->id] ?? null;
            $pending = $balances[$customer->id]['pending_amount'];
            $receivable = $balances[$customer->id]['receivable_amount'];
            $overdue = $balances[$customer->id]['overdue_amount'];
            $occupied = Money::add($pending, $receivable);
            $limit = (string)($policy->credit_limit ?? '0.0000');
            $items[] = [
                'customer_id' => (int)$customer->id,
                'customer_no' => (string)$customer->customer_no,
                'customer_name' => (string)$customer->name_zh,
                'accounting_store_id' => $accountingStoreId,
                'enabled' => (int)($policy->enabled ?? 0),
                'credit_limit' => Money::format($limit),
                'payment_terms_days' => (int)($policy->payment_terms_days ?? 30),
                'block_overdue' => (int)($policy->block_overdue ?? 0),
                'pending_amount' => Money::format($pending),
                'receivable_amount' => Money::format($receivable),
                'overdue_amount' => Money::format($overdue),
                'occupied_amount' => Money::format($occupied),
                'available_amount' => Money::sub($limit, $occupied),
                'updated_at' => (string)($policy->updated_at ?? ''),
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    /** 返回当前员工可管理的直营和门店授信渠道。 */
    public function channels(): array
    {
        $items = [];
        if (CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
            $items[] = ['id' => 0, 'name' => '厂家直营', 'mode' => 'SHARED'];
        }
        foreach (SalesStore::accessible()->orderBy('id')->get(['id', 'name', 'mode']) as $store) {
            $items[] = ['id' => (int)$store->id, 'name' => (string)$store->name, 'mode' => (string)$store->mode];
        }
        return $items;
    }

    /** 保存指定经销商和实际收款账套的授信政策。 */
    public function save(int $storeId, int $customerId, bool $enabled, string $creditLimit, int $paymentTermsDays, bool $blockOverdue): object
    {
        if ($storeId > 0) {
            $accountingStoreId = SalesStore::requireAccessible($storeId, false)->accountingStoreId();
        } else {
            if (!CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
                throw new BusinessException('无权维护直营经销商授信', 403);
            }
            $accountingStoreId = 0;
        }
        if (!(new SalesStoreService())->dealerCustomers($storeId)->whereKey($customerId)->exists()) {
            throw new BusinessException('经销商未启用或未获当前渠道授权', 403);
        }
        if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $creditLimit)
            || Money::cmp($creditLimit, '0') < 0 || $paymentTermsDays < 1 || $paymentTermsDays > 65535) {
            throw new BusinessException('请填写有效的授信额度和账期天数');
        }

        $tenantId = CurrentUserContext::tenantId();
        $scope = ['tenant_id' => $tenantId, 'customer_id' => $customerId, 'accounting_store_id' => $accountingStoreId];
        $now = SalesOrder::nowString();
        $values = [
            'enabled' => $enabled, 'credit_limit' => Money::format($creditLimit),
            'payment_terms_days' => $paymentTermsDays, 'block_overdue' => $blockOverdue,
            'updated_by' => CurrentUserContext::userId(), 'updated_at' => $now,
        ];
        Db::transaction(function () use ($scope, $values, $now): void {
            $policy = Db::table('dealer_credit_policies')->where($scope)->lockForUpdate()->first(['id']);
            if ($policy === null) {
                Db::table('dealer_credit_policies')->insert($scope + $values + ['created_at' => $now]);
                return;
            }
            Db::table('dealer_credit_policies')->where($scope)->update($values);
        });
        return Db::table('dealer_credit_policies')->where($scope)->first();
    }

    /** 返回一个经销商在指定账套中的当前授信占用。 */
    public function summary(int $tenantId, int $customerId, int $accountingStoreId, bool $lockPolicy = false): array
    {
        $policyQuery = Db::table('dealer_credit_policies')->where([
            'tenant_id' => $tenantId, 'customer_id' => $customerId, 'accounting_store_id' => $accountingStoreId,
        ]);
        if ($lockPolicy) {
            $policyQuery->lockForUpdate();
        }
        $policy = $policyQuery->first();
        if ($policy === null) {
            return [
                'enabled' => false, 'credit_limit' => '0.0000', 'pending_amount' => '0.0000',
                'receivable_amount' => '0.0000', 'overdue_amount' => '0.0000',
                'occupied_amount' => '0.0000', 'available_amount' => '0.0000',
            ];
        }

        $customer = Customer::queryNotDeleted()->where(['tenant_id' => $tenantId, 'id' => $customerId])->first(['id']);
        if (!$customer) {
            throw new BusinessException('经销商不存在或已删除', 404);
        }
        $result = $this->pageBalance($tenantId, [$customerId], $accountingStoreId)[$customerId];
        $occupied = Money::add($result['pending_amount'], $result['receivable_amount']);
        $limit = Money::format((string)$policy->credit_limit);
        return [
            'enabled' => (bool)$policy->enabled,
            'credit_limit' => $limit,
            'payment_terms_days' => (int)$policy->payment_terms_days,
            'block_overdue' => (bool)$policy->block_overdue,
            'pending_amount' => $result['pending_amount'],
            'receivable_amount' => $result['receivable_amount'],
            'overdue_amount' => $result['overdue_amount'],
            'occupied_amount' => $occupied,
            'available_amount' => Money::sub($limit, $occupied),
        ];
    }

    /** 校验新订货金额并返回写入订单历史快照的账期参数。 */
    public function reserveOrder(int $tenantId, int $customerId, int $accountingStoreId, string $amount): ?array
    {
        $summary = $this->summary($tenantId, $customerId, $accountingStoreId, true);
        if (!$summary['enabled']) {
            return null;
        }
        if ($summary['block_overdue'] && Money::gt($summary['overdue_amount'], '0')) {
            throw new BusinessException('该经销商存在逾期应收，暂不能提交账期订单', 409);
        }
        if (Money::cmp(Money::add($summary['occupied_amount'], $amount), $summary['credit_limit']) > 0) {
            throw new BusinessException('订单超出可用授信额度，当前可用 ¥' . $summary['available_amount'], 409);
        }
        return [
            'enabled' => true, 'accounting_store_id' => $accountingStoreId,
            'credit_limit' => $summary['credit_limit'], 'payment_terms_days' => $summary['payment_terms_days'],
            'block_overdue' => $summary['block_overdue'],
        ];
    }

    /** 订单确认时重新检查仍处于占用状态的授信账套。 */
    public function confirmOrder(int $tenantId, int $customerId, array $credit): void
    {
        if (!($credit['enabled'] ?? false)) {
            return;
        }
        $summary = $this->summary($tenantId, $customerId, (int)$credit['accounting_store_id'], true);
        if (!$summary['enabled']) {
            return;
        }
        if ($summary['block_overdue'] && Money::gt($summary['overdue_amount'], '0')) {
            throw new BusinessException('该经销商存在逾期应收，暂不能确认账期订单', 409);
        }
        if (Money::cmp($summary['occupied_amount'], $summary['credit_limit']) > 0) {
            throw new BusinessException('当前授信额度已不足，不能确认订单', 409);
        }
    }

    /** 审批订单数量变更时按新金额重新占用账期额度。 */
    public function reviseOrder(int $tenantId, int $customerId, array $credit, string $previousTotal, string $newTotal): void
    {
        if (!($credit['enabled'] ?? false)) {
            return;
        }
        $summary = $this->summary($tenantId, $customerId, (int)$credit['accounting_store_id'], true);
        if (!$summary['enabled']) {
            return;
        }
        $occupied = Money::add(Money::sub($summary['occupied_amount'], $previousTotal), $newTotal);
        if ($summary['block_overdue'] && Money::gt($summary['overdue_amount'], '0')) {
            throw new BusinessException('该经销商存在逾期应收，暂不能批准订单变更', 409);
        }
        if (Money::cmp($occupied, $summary['credit_limit']) > 0) {
            throw new BusinessException('订单变更后将超出可用授信额度', 409);
        }
    }

    /** 汇总一组客户的待履约订单、已发货应收和逾期金额。 */
    public function pageBalance(int $tenantId, array $customerIds, int $accountingStoreId): array
    {
        $orders = Db::table('sales_orders')->where('tenant_id', $tenantId)->whereIn('customer_id', $customerIds)
            ->whereNotNull('dealer_store_id')->whereNotIn('sales_status_code', ['DEALER_CANCELLED', 'DEALER_REJECTED', 'DEALER_SUPPLY'])
            ->where('dealer_order_snapshot->accounting_store_id', $accountingStoreId)
            ->where('dealer_order_snapshot->credit->enabled', true)
            ->get(['id', 'customer_id', 'total_amount', 'final_amount', 'dealer_order_snapshot']);
        $orderIds = $orders->pluck('id')->all();
        $shipmentAmounts = $orderIds === [] ? collect() : Db::table('dealer_shipments')->where('tenant_id', $tenantId)
            ->whereIn('order_id', $orderIds)->groupBy('order_id')->selectRaw('order_id, SUM(amount) as amount')->pluck('amount', 'order_id');
        $balances = [];
        foreach ($customerIds as $customerId) {
            $balances[$customerId] = [
                'pending_amount' => '0.0000', 'receivable_amount' => '0.0000', 'overdue_amount' => '0.0000',
            ];
        }
        foreach ($orders as $order) {
            $snapshot = is_array($order->dealer_order_snapshot)
                ? $order->dealer_order_snapshot
                : json_decode((string)$order->dealer_order_snapshot, true, flags: JSON_THROW_ON_ERROR);
            $shipped = $shipmentAmounts[$order->id] ?? '0.0000';
            $accrued = Money::cmp($order->total_amount, '0') > 0
                ? Money::format(bcdiv(bcmul((string)$shipped, (string)$order->final_amount, 12), (string)$order->total_amount, 8))
                : '0.0000';
            $cancelledSubtotal = '0.0000';
            foreach ($snapshot['items'] as $line) {
                $cancelledQuantity = (int)($line['cancelled_quantity'] ?? 0);
                if ($cancelledQuantity > 0) {
                    $cancelledSubtotal = Money::add($cancelledSubtotal, Money::mul((string)$line['price'], $cancelledQuantity));
                }
            }
            $cancelledAmount = Money::cmp($order->total_amount, '0') > 0
                ? Money::format(bcdiv(bcmul($cancelledSubtotal, (string)$order->final_amount, 12), (string)$order->total_amount, 8))
                : '0.0000';
            $balances[$order->customer_id]['pending_amount'] = Money::add(
                $balances[$order->customer_id]['pending_amount'], Money::sub(Money::sub((string)$order->final_amount, $accrued), $cancelledAmount)
            );
        }
        $receivables = Db::table('receivables')->where([
            'tenant_id' => $tenantId, 'accounting_store_id' => $accountingStoreId, 'source_type' => 'DEALER_SHIPMENT',
        ])->whereIn('customer_id', $customerIds)->whereNull('deleted_at')
            ->whereColumn('received_amount', '<', 'total_amount')->get(['customer_id', 'total_amount', 'received_amount', 'due_date']);
        foreach ($receivables as $receivable) {
            $balance = Money::sub((string)$receivable->total_amount, (string)$receivable->received_amount);
            $balances[$receivable->customer_id]['receivable_amount'] = Money::add($balances[$receivable->customer_id]['receivable_amount'], $balance);
            if ($receivable->due_date !== null && $receivable->due_date < date('Y-m-d')) {
                $balances[$receivable->customer_id]['overdue_amount'] = Money::add($balances[$receivable->customer_id]['overdue_amount'], $balance);
            }
        }
        return $balances;
    }
}
