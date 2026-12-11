<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Customer;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\Quotation;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\User;
use app\merchant\repository\support\TenantScopeFilter;

final class ReportEmployeePerformanceRepository
{
    public function employeePerformance(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $allowedIds = $this->employeeUserIds($allowedUserIds);
        if ($allowedIds === []) {
            return ['items' => [], 'total' => 0];
        }

        $nameKeyword = trim((string)($filters['employee_name'] ?? ''));
        [$dateStart, $dateEnd] = $this->parseDateRange((string)($filters['filter_date'] ?? ''));

        $customerRows = $this->employeeCustomerAggRows($allowedIds, $dateStart, $dateEnd);
        $orderRows = $this->employeeOrderAggRows($allowedIds, $dateStart, $dateEnd);
        $quotationRows = $this->employeeQuotationAggRows($allowedIds, $dateStart, $dateEnd);
        $users = User::queryNotDeleted('u')
            ->whereIn('u.id', $allowedIds)
            ->orderByDesc('u.id')
            ->get(['u.id', 'u.username', 'u.nickname'])
            ->values();

        $items = [];
        foreach ($users as $user) {
            $userId = (int)$user->id;
            $userName = SalesOrder::displayName((string)$user->nickname, (string)$user->username);
            if ($nameKeyword !== '' && mb_stripos($userName, $nameKeyword) === false && stripos((string)$user->username, $nameKeyword) === false) {
                continue;
            }

            $customer = $customerRows[$userId] ?? [];
            $order = $orderRows[$userId] ?? [];
            $quotation = $quotationRows[$userId] ?? [];
            $dingdanTotalAmount = Money::format($order['dingdan_total_amount'] ?? '0');
            $receivedTotalAmount = Money::format($order['received_total_amount'] ?? '0');
            $unreceivedAmount = Money::sub($dingdanTotalAmount, $receivedTotalAmount);
            $items[] = [
                'id' => $userId,
                'user_name' => $userName,
                'custom_total' => (int)($customer['custom_total'] ?? 0),
                'baojia_total' => (int)($quotation['baojia_total'] ?? 0),
                'dingdan_total' => (int)($order['dingdan_total'] ?? 0),
                'dingdan_total_amount' => $this->formatMoney($dingdanTotalAmount),
                'dingdan_total_amount_cny' => $this->formatMoney($order['dingdan_total_amount_cny'] ?? '0', 2),
                'detail_sum' => $this->formatMoney($order['detail_sum'] ?? '0'),
                'other_fee_amount' => $this->formatMoney($order['other_fee_amount'] ?? '0'),
                'discount_amount' => $this->formatMoney($order['discount_amount'] ?? '0'),
                'received_total_amount' => $this->formatMoney($receivedTotalAmount),
                'received_total_amount_cny' => $this->formatMoney($order['received_total_amount_cny'] ?? '0', 2),
                'unreceived_amount' => $this->formatMoney(Money::gt($unreceivedAmount, '0') ? $unreceivedAmount : '0.0000'),
            ];
        }

        $total = count($items);
        $summary = [];
        foreach ([
            'dingdan_total_amount',
            'dingdan_total_amount_cny',
            'detail_sum',
            'other_fee_amount',
            'discount_amount',
            'received_total_amount',
            'received_total_amount_cny',
            'unreceived_amount',
        ] as $key) {
            $summary[$key] = $this->formatMoney(array_reduce(
                $items,
                static fn (string $sum, array $item): string => Money::add($sum, $item[$key] ?? '0'),
                '0.0000'
            ));
        }
        $items = array_slice($items, $pageQuery->offset(), $pageQuery->limit);
        return ['items' => $items, 'total' => $total, 'summary' => $summary];
    }

    public function employeeUserIds(?array $allowedUserIds = null): array
    {
        $query = User::queryNotDeleted('u')->orderBy('u.id');
        if ($allowedUserIds !== null) {
            $query->whereIn('u.id', $allowedUserIds);
        }

        return $query->pluck('u.id')->map(static fn ($id): int => (int)$id)->toArray();
    }

    public function employeeOrderAggRows(array $allowedIds, string $dateStart, string $dateEnd): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $detailAgg = PurchaseOrderItem::query()
            ->from('sales_order_items as soi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                $this->applyTenantToJoin($join, 'p', $tenantId);
            })
            ->selectRaw('soi.sales_order_id, COALESCE(SUM(COALESCE(NULLIF(p.sales_price, 0), soi.unit_price) * soi.quantity), 0) as detail_sum')
            ->groupBy('soi.sales_order_id');
        TenantScopeFilter::apply($detailAgg, 'soi.tenant_id');
        $receivedAgg = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->join('receivables as r', function ($join) use ($tenantId): void {
                $join->on('r.id', '=', 'rp.receivable_id')->where('r.source_type', '=', 'SALES');
                $this->applyTenantToJoin($join, 'r', $tenantId);
            })
            ->whereNotIn('rp.receipt_type_code', ['REBATE', 'REFUND_TAX'])
            ->selectRaw(
                'r.source_id as sales_order_id, '
                . 'COALESCE(SUM(rp.amount), 0) as received_total_amount, '
                . 'COALESCE(SUM(rp.amount * rp.exchange_rate), 0) as received_total_amount_cny'
            )
            ->groupBy('r.source_id');
        TenantScopeFilter::apply($receivedAgg, 'rp.tenant_id');

        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                $this->applyTenantToJoin($join, 'c', $tenantId);
            })
            ->leftJoin('quotations as q', function ($join) use ($tenantId): void {
                $join->on('q.id', '=', 'so.quotation_id');
                $this->applyTenantToJoin($join, 'q', $tenantId);
            })
            ->leftJoinSub($detailAgg, 'da', 'da.sales_order_id', '=', 'so.id')
            ->leftJoinSub($receivedAgg, 'ra', 'ra.sales_order_id', '=', 'so.id')
            ->whereIn('so.owner_user_id', $allowedIds);
        $this->applyDateRangeFilter($query, 'so.order_date', $dateStart, $dateEnd);

        $orders = $query->get([
            'so.id',
            'so.owner_user_id',
            'c.owner_user_id as customer_owner_user_id',
            'q.owner_user_id as quotation_owner_user_id',
            'so.final_amount',
            'so.exchange_rate',
            'so.other_fee_amount',
            'so.discount_amount',
            'da.detail_sum',
            'ra.received_total_amount',
            'ra.received_total_amount_cny',
        ]);

        $rows = [];
        foreach ($orders as $order) {
            $salesOwnerId = (int)($order->owner_user_id ?? 0);

            $countOwnerIds = [];
            $amountOwnerIds = [];
            if ($salesOwnerId > 0 && in_array($salesOwnerId, $allowedIds, true)) {
                $countOwnerIds[] = $salesOwnerId;
                $amountOwnerIds[] = $salesOwnerId;
            }

            foreach (array_unique(array_merge($countOwnerIds, $amountOwnerIds)) as $ownerId) {
                if (!isset($rows[$ownerId])) {
                    $rows[$ownerId] = [
                        'owner_user_id' => $ownerId,
                        'dingdan_total' => 0,
                        'dingdan_total_amount' => '0.0000',
                        'dingdan_total_amount_cny' => '0.0000',
                        'detail_sum' => '0.0000',
                        'other_fee_amount' => '0.0000',
                        'discount_amount' => '0.0000',
                        'received_total_amount' => '0.0000',
                        'received_total_amount_cny' => '0.0000',
                    ];
                }
            }

            foreach ($countOwnerIds as $ownerId) {
                $rows[$ownerId]['dingdan_total']++;
            }

            foreach ($amountOwnerIds as $ownerId) {
                $rows[$ownerId]['dingdan_total_amount'] = Money::add($rows[$ownerId]['dingdan_total_amount'], $order->final_amount ?? '0');
                $rows[$ownerId]['dingdan_total_amount_cny'] = Money::add(
                    $rows[$ownerId]['dingdan_total_amount_cny'],
                    Money::mul($order->final_amount ?? '0', Money::format($order->exchange_rate ?? '0', 6))
                );
                $rows[$ownerId]['detail_sum'] = Money::add($rows[$ownerId]['detail_sum'], $order->detail_sum ?? '0');
                $rows[$ownerId]['other_fee_amount'] = Money::add($rows[$ownerId]['other_fee_amount'], $order->other_fee_amount ?? '0');
                $rows[$ownerId]['discount_amount'] = Money::add($rows[$ownerId]['discount_amount'], $order->discount_amount ?? '0');
                $rows[$ownerId]['received_total_amount'] = Money::add($rows[$ownerId]['received_total_amount'], $order->received_total_amount ?? '0');
                $rows[$ownerId]['received_total_amount_cny'] = Money::add($rows[$ownerId]['received_total_amount_cny'], $order->received_total_amount_cny ?? '0');
            }
        }

        return $rows;
    }

    public function formatMoney(mixed $amount, int $scale = 4): string
    {
        $text = rtrim(rtrim(Money::format($amount, $scale), '0'), '.');
        return $text === '' || $text === '-0' ? '0' : $text;
    }

    public function employeeQuotationAggRows(array $allowedIds, string $dateStart, string $dateEnd): array
    {
        $query = Quotation::queryNotDeleted('q')->whereIn('q.owner_user_id', $allowedIds);
        $this->applyDateRangeFilter($query, 'q.quote_date', $dateStart, $dateEnd);

        return $query
            ->groupBy('q.owner_user_id')
            ->selectRaw('q.owner_user_id, COUNT(q.id) as baojia_total')
            ->get()
            ->mapWithKeys(static fn ($row): array => [(int)$row->owner_user_id => (array)$row->toArray()])
            ->toArray();
    }

    public function employeeCustomerAggRows(array $allowedIds, string $dateStart, string $dateEnd): array
    {
        $query = Customer::queryNotDeleted('c')
            ->where('c.is_public_pool', 0)
            ->whereIn('c.owner_user_id', $allowedIds);
        $this->applyDateRangeFilter($query, 'c.created_at', $dateStart, $dateEnd);

        return $query
            ->groupBy('c.owner_user_id')
            ->selectRaw('c.owner_user_id, COUNT(c.id) as custom_total')
            ->get()
            ->mapWithKeys(static fn ($row): array => [(int)$row->owner_user_id => (array)$row->toArray()])
            ->toArray();
    }

    public function parseDateRange(string $raw): array
    {
        $value = trim($raw);
        if ($value === '') {
            return ['', ''];
        }

        preg_match_all('/\d{4}-\d{2}-\d{2}/', $value, $matches);
        $dates = $matches[0] ?? [];
        if (count($dates) >= 2) {
            return [$dates[0], $dates[1]];
        }
        if (count($dates) === 1) {
            return [$dates[0], $dates[0]];
        }

        return ['', ''];
    }

    public function applyDateRangeFilter(Builder $query, string $column, string $dateStart, string $dateEnd): void
    {
        if ($dateStart !== '') {
            $query->whereDate($column, '>=', $dateStart);
        }
        if ($dateEnd !== '') {
            $query->whereDate($column, '<=', $dateEnd);
        }
    }

    public function applyTenantToJoin($join, string $alias, int $tenantId): void
    {
        if ($tenantId <= 0) {
            return;
        }

        $join->where($alias . '.tenant_id', '=', $tenantId);
    }
}
