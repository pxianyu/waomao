<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\CommissionRecord;
use app\merchant\model\Payable;
use app\merchant\model\ReceivablePayment;

final class OrderProfitPageRepository
{
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'order_date' => 'so.order_date',
        'owner_user_name' => "COALESCE(NULLIF(owner_user.nickname, ''), NULLIF(owner_user.username, ''))",
    ];

    public function page(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = $this->baseQuery($allowedUserIds);
        $this->applyFilters($query, $filters);
        $result = $this->pageModel($query, $pageQuery, self::SORT_MAP);
        $items = $this->decorate($result['items']);

        return [
            'items' => $items,
            'total' => $result['total'],
            'footer_summary' => $this->footerSummaryFromItems($items),
        ];
    }

    private function baseQuery(?array $allowedUserIds)
    {
        $purchaseAgg = PurchaseOrder::query()
            ->from('purchase_orders as po')
            ->selectRaw('po.sales_order_id, COUNT(*) as purchase_count, COALESCE(SUM(po.total_amount), 0) as purchase_total_amount')
            ->whereNull('po.deleted_at')
            ->groupBy('po.sales_order_id');
        $receivedAgg = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->join('receivables as r', function ($join): void {
                $join->on('r.id', '=', 'rp.receivable_id')->where('r.source_type', '=', 'SALES');
            })
            ->where(static function ($query): void {
                $query->whereNull('rp.receipt_type_code')
                    ->orWhereNotIn('rp.receipt_type_code', ['REBATE', 'REFUND_TAX']);
            })
            ->selectRaw(
                'r.source_id as sales_order_id, '
                . 'COALESCE(SUM(rp.amount), 0) as received_total_amount, '
                . 'COALESCE(SUM(rp.amount * rp.exchange_rate), 0) as received_total_amount_cny'
            )
            ->groupBy('r.source_id');

        $orderPaidAgg = Payable::query()
            ->from('payable_payments as pp')
            ->join('payables as p', function ($join): void {
                $join->on('p.id', '=', 'pp.payable_id')->where('p.source_type', '=', 'SALES');
            })
            ->where('pp.is_paid', 1)
            ->selectRaw('p.source_id as sales_order_id, COALESCE(SUM(pp.amount), 0) as order_paid_amount')
            ->groupBy('p.source_id');

        $actualPurchaseCostAgg = Payable::query()
            ->from('payables as actual_cost')
            ->where('actual_cost.source_type', 'SALES')
            ->selectRaw(
                'actual_cost.source_id as sales_order_id, '
                . 'COALESCE(MAX(actual_cost.total_amount), 0) as actual_purchase_cost_amount'
            )
            ->groupBy('actual_cost.source_id');
        TenantScopeFilter::apply($actualPurchaseCostAgg, 'actual_cost.tenant_id');

        $commissionAgg = CommissionRecord::query()
            ->selectRaw('sales_order_id, COALESCE(SUM(commission_amount), 0) as commission_total_amount')
            ->groupBy('sales_order_id');

        $query = SalesOrder::query()
            ->from('sales_orders as so')
            ->join('order_profit_snapshots as ops', 'ops.sales_order_id', '=', 'so.id')
            ->whereNull('so.deleted_at')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($receivedAgg, 'ra', 'ra.sales_order_id', '=', 'so.id')
            ->leftJoinSub($orderPaidAgg, 'opa', 'opa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($actualPurchaseCostAgg, 'apca', 'apca.sales_order_id', '=', 'so.id')
            ->leftJoinSub($commissionAgg, 'ca', 'ca.sales_order_id', '=', 'so.id');
        TenantScopeFilter::apply($query, 'so.tenant_id');
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');

        return $query;
    }

    private function applyFilters($query, array $filters): void
    {
        $salesNo = trim((string)($filters['sales_no'] ?? ''));
        if ($salesNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $salesNo . '%');
        }

        $orderDate = trim((string)($filters['order_date'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('so.order_date', $orderDate);
        }

        $orderDateStart = trim((string)($filters['order_date_start'] ?? ''));
        if ($orderDateStart !== '') {
            $query->whereDate('so.order_date', '>=', $orderDateStart);
        }

        $orderDateEnd = trim((string)($filters['order_date_end'] ?? ''));
        if ($orderDateEnd !== '') {
            $query->whereDate('so.order_date', '<=', $orderDateEnd);
        }

        $customerKeyword = trim((string)($filters['customer_keyword'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function (Builder $builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $ownerName = trim((string)($filters['owner_name'] ?? ''));
        if ($ownerName === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($ownerName): void {
            $builder->where('owner_user.nickname', 'like', '%' . $ownerName . '%')
                ->orWhere('owner_user.username', 'like', '%' . $ownerName . '%');
        });
    }

    private function pageModel($query, PaginationDTO $pageQuery, array $sortMap = []): array
    {
        $sortBy = trim((string)$pageQuery->sortBy);
        if (!isset($sortMap[$sortBy])) {
            $sortBy = 'ops.id';
        }

        $columns = [
            'ops.id',
            'ops.sales_order_id',
            'so.sales_no',
            'so.order_date',
            'so.final_amount',
            'so.exchange_rate',
            'c.name_zh as customer_name',
            'owner_user.nickname as owner_nickname',
            'owner_user.username as owner_username',
            'poa.purchase_total_amount',
            'ra.received_total_amount',
            'ra.received_total_amount_cny',
            'apca.actual_purchase_cost_amount',
            'opa.order_paid_amount',
            'so.tax_rebate_amount',
            'ca.commission_total_amount',
        ];

        $total = (int)$query->count();

        if ($sortBy === 'ops.id') {
            $items = $query->orderByDesc('so.order_date')
                ->orderByRaw('CAST(SUBSTRING(so.sales_no, 6) AS UNSIGNED) DESC')
                ->offset($pageQuery->offset())
                ->limit($pageQuery->limit)
                ->get($columns)
                ->toArray();
        } else {
            if ($sortBy === 'owner_user_name') {
                $query->orderByRaw($sortMap[$sortBy] . ' ' . strtoupper($pageQuery->sortOrder));
            } else {
                $query->orderBy($sortMap[$sortBy], $pageQuery->sortOrder);
            }
            $items = $query
                ->offset($pageQuery->offset())
                ->limit($pageQuery->limit)
                ->get($columns)
                ->toArray();
        }

        return ['items' => $items, 'total' => $total];
    }

    private function decorate(array $items): array
    {
        foreach ($items as &$item) {
            $orderAmount = Money::format($item['final_amount'] ?? '0');
            $exchangeRate = Money::format($item['exchange_rate'] ?? '0', 6);
            $orderAmountCny = Money::mul($orderAmount, Money::gt($exchangeRate, '0', 6) ? $exchangeRate : '1');
            $purchaseTotalAmount = Money::format($item['purchase_total_amount'] ?? '0');
            $receivedTotalAmount = Money::format($item['received_total_amount'] ?? '0');
            $receivedTotalAmountCny = Money::format($item['received_total_amount_cny'] ?? '0');
            $orderPaidAmount = Money::format($item['order_paid_amount'] ?? '0');
            $actualPurchaseCostAmount = Money::format($item['actual_purchase_cost_amount'] ?? '0');
            $taxRebateAmount = Money::format($item['tax_rebate_amount'] ?? '0');
            $commissionTotalAmount = Money::format($item['commission_total_amount'] ?? '0');
            $realtimeProfitAmount = Money::sub(
                Money::sub($receivedTotalAmountCny, $orderPaidAmount),
                $actualPurchaseCostAmount
            );
            $profitWithRebate = Money::add($realtimeProfitAmount, $taxRebateAmount);

            $item['order_amount'] = $this->money($orderAmount);
            $item['order_amount_cny'] = $this->money($orderAmountCny);
            $item['purchase_total_amount'] = $this->money($purchaseTotalAmount);
            $item['estimated_profit_amount'] = $this->money(Money::sub($orderAmountCny, $purchaseTotalAmount));
            $item['received_total_amount'] = $this->money($receivedTotalAmount);
            $item['received_total_amount_cny'] = $this->money($receivedTotalAmountCny);
            $item['order_paid_amount'] = $this->money($orderPaidAmount);
            $item['actual_purchase_cost_amount'] = $this->money($actualPurchaseCostAmount);
            $item['realtime_profit_amount'] = $this->money($realtimeProfitAmount);
            $item['tax_rebate_amount'] = $this->money($taxRebateAmount);
            $item['profit_with_rebate'] = $this->money($profitWithRebate);
            $item['commission_total_amount'] = $this->money($commissionTotalAmount);
            $item['realtime_profit_after_commission'] = $this->money(Money::sub($realtimeProfitAmount, $commissionTotalAmount));
            $item['profit_with_rebate_after_commission'] = $this->money(Money::sub($profitWithRebate, $commissionTotalAmount));
            $item['owner_user_name'] = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员'
            );
            $item['commission_action_text'] = '分配提成';
            $item['detail_text'] = '明细';
        }
        unset($item);

        return $items;
    }

    private function footerSummaryFromItems(array $items): array
    {
        $orderAmountCny = $this->sumItemValues($items, 'order_amount_cny');
        $purchaseTotalAmount = $this->sumItemValues($items, 'purchase_total_amount');
        $receivedTotalAmount = $this->sumItemValues($items, 'received_total_amount');
        $receivedTotalAmountCny = $this->sumItemValues($items, 'received_total_amount_cny');
        $orderPaidAmount = $this->sumItemValues($items, 'order_paid_amount');
        $actualPurchaseCostAmount = $this->sumItemValues($items, 'actual_purchase_cost_amount');
        $taxRebateAmount = $this->sumItemValues($items, 'tax_rebate_amount');
        $commissionTotalAmount = $this->sumItemValues($items, 'commission_total_amount');
        $realtimeProfitAmount = Money::sub(
            Money::sub($receivedTotalAmountCny, $orderPaidAmount),
            $actualPurchaseCostAmount
        );
        $profitWithRebate = Money::add($realtimeProfitAmount, $taxRebateAmount);

        return [
            'label_key' => 'sales_no',
            'label' => '合计 ：',
            'values' => [
                'order_amount_cny' => $this->footerMoney($orderAmountCny),
                'purchase_total_amount' => $this->footerMoney($purchaseTotalAmount),
                'estimated_profit_amount' => $this->footerMoney(Money::sub($orderAmountCny, $purchaseTotalAmount)),
                'received_total_amount' => $this->footerMoney($receivedTotalAmount),
                'received_total_amount_cny' => $this->footerMoney($receivedTotalAmountCny),
                'order_paid_amount' => $this->footerMoney($orderPaidAmount),
                'actual_purchase_cost_amount' => $this->footerMoney($actualPurchaseCostAmount),
                'realtime_profit_amount' => $this->footerMoney($realtimeProfitAmount),
                'tax_rebate_amount' => $this->footerMoney($taxRebateAmount),
                'profit_with_rebate' => $this->footerMoney($profitWithRebate),
                'commission_total_amount' => $this->footerMoney($commissionTotalAmount),
                'realtime_profit_after_commission' => $this->footerMoney(Money::sub($realtimeProfitAmount, $commissionTotalAmount)),
                'profit_with_rebate_after_commission' => $this->footerMoney(Money::sub($profitWithRebate, $commissionTotalAmount)),
            ],
        ];
    }

    private function sumItemValues(array $items, string $key): string
    {
        $total = '0';
        foreach ($items as $item) {
            $total = Money::add($total, $item[$key] ?? '0');
        }

        return $total;
    }

    private function money(mixed $amount): string
    {
        $formatted = Money::format($amount, 2);
        $normalized = rtrim(rtrim($formatted, '0'), '.');

        return $normalized === '' ? '0' : $normalized;
    }

    private function footerMoney(mixed $amount): string
    {
        return Money::format($amount, 2);
    }

}
