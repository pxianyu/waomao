<?php

declare(strict_types=1);

namespace app\merchant\repository\crm;

use app\dealer\service\sales\DealerOrderService;
use app\dealer\service\sales\DealerRfqService;
use app\merchant\model\Customer;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\system\DataScopeService;
use Illuminate\Database\Eloquent\Builder;
use support\Db;

final class CustomerCareRepository
{
    public function customers(): Builder
    {
        $query = Customer::queryNotDeleted('c')->where('c.is_public_pool', 0);
        $allowed = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.custom_list');
        DataScopeFilter::apply($query, $allowed, 'c.owner_user_id');
        return $query;
    }

    public function portfolio(string $since, string $previous, string $earlier, int $owner, string $keyword, bool $sales): iterable
    {
        $tenant = CurrentUserContext::tenantId();
        $customers = $this->customers()->toBase()->when($owner > 0, static fn ($q) => $q->where('c.owner_user_id', $owner))
            ->when($keyword !== '', static fn ($q) => $q->where(static fn ($search) => $search
                ->where('c.name_zh', 'like', "%$keyword%")->orWhere('c.customer_no', 'like', "%$keyword%")));
        $logs = Db::table('customer_follow_logs')->where('tenant_id', $tenant)->whereNotNull('care_plan')
            ->groupBy('customer_id')->selectRaw("customer_id, MAX(id) AS latest, MIN(follow_at) AS enrolled,
                MAX(IF(care_plan->>'$.purpose' = '七天回访', follow_at, NULL)) AS callback_at,
                MAX(IF(care_plan->>'$.purpose' = '复购计划', follow_at, NULL)) AS planned_at,
                MAX(IF(care_plan->>'$.purpose' = '月度分析', follow_at, NULL)) AS monthly_at,
                MAX(IF(care_plan->>'$.purpose' = '季度评估', follow_at, NULL)) AS quarterly_at,
                MAX(IF(care_plan->>'$.purpose' = '半年复盘', follow_at, NULL)) AS half_year_at,
                SUM(IF(care_plan->>'$.next_date' BETWEEN ? AND ?, 1, 0)) AS scheduled,
                SUM(IF(care_plan->>'$.previous_due' BETWEEN ? AND ? AND care_plan->>'$.previous_action' = '完成', 1, 0)) AS completed,
                SUM(IF(care_plan->>'$.previous_due' BETWEEN ? AND ? AND care_plan->>'$.previous_action' = '完成' AND DATE(follow_at) <= care_plan->>'$.previous_due', 1, 0)) AS timely,
                SUM(IF(follow_at >= ? AND LENGTH(TRIM(care_plan->>'$.attribution_source')) > 0,
                    CAST(care_plan->>'$.attributed_profit' AS DECIMAL(16,2)), NULL)) AS attributed,
                SUM(IF(follow_at >= ?, care_plan->>'$.minutes', 0)) AS minutes,
                SUM(IF(follow_at >= ?, CAST(care_plan->>'$.cost' AS DECIMAL(16,2)), 0)) AS cost,
                SUM(CAST(care_plan->>'$.cost' AS DECIMAL(16,2))) AS lifetime_cost", [$since, date('Y-m-d'), $since, date('Y-m-d'), $since, date('Y-m-d'), $since, $since, $since]);
        $customers->select(['c.id', 'c.name_zh', 'c.customer_no', 'c.owner_user_id', 'c.last_follow_at',
            'u.nickname as owner', 'l.care_plan', 'l.follow_at', 'l.remind_at', 'stats.latest',
            'stats.attributed', 'stats.scheduled', 'stats.completed', 'stats.timely', 'stats.enrolled', 'stats.callback_at', 'stats.planned_at', 'stats.monthly_at', 'stats.quarterly_at',
            'stats.half_year_at', 'stats.cost', 'stats.minutes', 'stats.lifetime_cost'])
            ->leftJoin('users as u', static fn ($join) => $join->on('u.id', '=', 'c.owner_user_id')->on('u.tenant_id', '=', 'c.tenant_id'))
            ->leftJoinSub($logs, 'stats', 'stats.customer_id', '=', 'c.id')
            ->leftJoin('customer_follow_logs as l', static fn ($join) => $join->on('l.id', '=', 'stats.latest')->on('l.tenant_id', '=', 'c.tenant_id'));
        if (CurrentUserContext::canAny(['waimao.page.dealer_rfqs.view']) && CurrentUserContext::canAny(['waimao.menu.DmsRfqs'])) {
            $rfqs = (new DealerRfqService())->merchantQuery()->where('created_at', '>=', $since)
                ->groupBy('customer_id')->selectRaw('customer_id, COUNT(*) AS inquiries, COUNT(order_id) AS converted');
            $customers->leftJoinSub($rfqs, 'rq', 'rq.customer_id', '=', 'c.id')->addSelect(['rq.inquiries', 'rq.converted']);
        }
        if ($sales) {
            $orders = (new DealerOrderService())->merchantOrders()->select(['sales_orders.id', 'sales_orders.customer_id']);
            if (CurrentUserContext::canAny(['waimao.menu.DmsAfterSales'])) {
                $returns = Db::table('dealer_returns as r')->where('r.tenant_id', $tenant)
                    ->joinSub(clone $orders, 'ro', 'ro.id', '=', 'r.order_id')
                    ->whereIn('r.status', ['PENDING', 'APPROVED', 'REFUND_PENDING', 'REPLACEMENT_PENDING'])
                    ->groupBy('ro.customer_id')->selectRaw('ro.customer_id, COUNT(*) AS issues');
                $customers->leftJoinSub($returns, 'issues', 'issues.customer_id', '=', 'c.id')->addSelect('issues.issues');
            }
            $history = Db::table('dealer_shipments as s')->where('s.tenant_id', $tenant)
                ->where('s.accounting_store_id', 0)->whereNull('s.replacement_return_id')
                ->joinSub($orders, 'o', 'o.id', '=', 's.order_id')->groupBy('o.customer_id')
                ->selectRaw('o.customer_id, MIN(s.created_at) AS first_sale, MAX(s.created_at) AS last_sale,
                    MAX(IF(s.created_at < ?, s.created_at, NULL)) AS before_period,
                    COUNT(DISTINCT IF(s.created_at >= ?, s.order_id, NULL)) AS orders_now,
                    SUM(IF(s.created_at >= ?, s.amount, 0)) AS amount_now,
                    SUM(IF(s.created_at >= ? AND s.created_at < ?, s.amount, 0)) AS prior,
                    SUM(IF(s.created_at >= ? AND s.created_at < ?, s.amount, 0)) AS earlier',
                    [$since, $since, $since, $previous, $since, $earlier, $previous]);
            $customers->leftJoinSub($history, 'h', 'h.customer_id', '=', 'c.id')
                ->addSelect(['h.first_sale', 'h.last_sale', 'h.before_period', 'h.orders_now',
                    'h.amount_now', 'h.prior', 'h.earlier']);
        }
        return $customers->orderBy('c.id')->cursor();
    }
}
