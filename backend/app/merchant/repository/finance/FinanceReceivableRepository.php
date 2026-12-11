<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\Receivable;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\legacy\LegacyLookupService;
use app\merchant\service\sales\SalesOrderReceivableSyncService;
use support\Db;

final class FinanceReceivableRepository
{
    /** 当前查询选取的数据库列和输出别名。 */
    private const array RECEIVABLE_SELECT_COLUMNS = [
        'r.id', 'r.receivable_no', 'r.source_type', 'r.source_id', 'r.customer_id',
        'r.total_amount as receivable_total_amount', 'COALESCE(rpa.received_amount, 0) as received_amount', 'r.status', 'r.due_date',
        'so.sales_no', 'so.total_amount as sales_order_total_amount', 'so.final_amount',
        'so.order_date', 'so.delivery_date', 'so.trade_term_code', 'so.currency_code',
        'so.receipt_method_code', 'so.sales_status_code', 'so.shipping_status', 'so.payment_status', 'so.receipt_status',
        'so.loading_port_code', 'so.destination_port_code', 'so.transport_method_code',
        'so.other_fee_amount', 'so.discount_amount', 'so.maitou', 'so.remark',
        'so.shuxing1', 'so.shuxing2', 'so.shuxing3', 'so.shuxing4', 'so.shuxing5',
        'so.shuxing6', 'so.shuxing7', 'so.shuxing8', 'so.shuxing9', 'so.shuxing10',
        'so.created_at', 'so.updated_at', 'c.name_zh as customer_name',
        'owner_user.nickname as created_by_name', 'owner_user.username as created_by_username',
        'poa.purchase_count', 'sha.shipping_order_count',
    ];

    public function receivablePage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $this->ensureMissingSalesReceivables($allowedUserIds, $filters);
        $query = $this->receivableBaseQuery($allowedUserIds, $filters);
        $summary = $this->receivableSummary(clone $query);
        $result = $this->pageReceivableItems($query, $pageQuery);
        return [
            'items' => $this->decorateReceivableItems($result['items']),
            'total' => $result['total'],
            'summary' => $this->receivableSummaryText($summary),
            'footer_summary' => $this->receivableFooterSummary($summary),
        ];
    }

    public function receivableExportCurrent(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $this->ensureMissingSalesReceivables($allowedUserIds, $filters);
        return $this->decorateReceivableItems(
            $this->pageReceivableItems($this->receivableBaseQuery($allowedUserIds, $filters), $pageQuery)['items']
        );
    }

    public function receivableExportAll(?array $allowedUserIds = null, array $filters = []): array
    {
        $this->ensureMissingSalesReceivables($allowedUserIds, $filters);
        return $this->fetchReceivableItems($this->receivableBaseQuery($allowedUserIds, $filters));
    }

    public function receivableExportSelected(array $ids, ?array $allowedUserIds = null): array
    {
        $query = $this->receivableBaseQuery($allowedUserIds);
        $query->whereIn('r.id', $ids);
        return $this->fetchReceivableItems($query);
    }

    public function applyReceivableFilters($query, array $filters): void
    {
        $sourceOrderNo = trim((string)($filters['source_order_no'] ?? ''));
        if ($sourceOrderNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $sourceOrderNo . '%');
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
        if ($ownerName !== '') {
            $query->where(function (Builder $builder) use ($ownerName): void {
                $builder->where('owner_user.nickname', 'like', '%' . $ownerName . '%')
                    ->orWhere('owner_user.username', 'like', '%' . $ownerName . '%');
                if (str_contains('管理员', $ownerName)) {
                    $builder->orWhereNull('so.owner_user_id');
                }
            });
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($keyword): void {
            $builder->where('so.sales_no', 'like', '%' . $keyword . '%')
                ->orWhere('c.name_zh', 'like', '%' . $keyword . '%')
                ->orWhere('so.trade_term_code', 'like', '%' . $keyword . '%')
                ->orWhere('so.currency_code', 'like', '%' . $keyword . '%')
                ->orWhere('so.receipt_method_code', 'like', '%' . $keyword . '%')
                ->orWhere('so.maitou', 'like', '%' . $keyword . '%')
                ->orWhere('so.remark', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing1', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing2', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing3', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing4', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing5', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing6', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing7', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing8', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing9', 'like', '%' . $keyword . '%')
                ->orWhere('so.shuxing10', 'like', '%' . $keyword . '%');
        });
    }

    public function receivableBaseQuery(?array $allowedUserIds = null, array $filters = []): Builder
    {
        $purchaseAgg = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        TenantScopeFilter::apply($purchaseAgg);
        $shippingAgg = ShippingOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        TenantScopeFilter::apply($shippingAgg);
        $paymentAgg = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->selectRaw('rp.receivable_id, COALESCE(SUM(rp.amount), 0) as received_amount')
            ->groupBy('rp.receivable_id');
        TenantScopeFilter::apply($paymentAgg, 'rp.tenant_id');
        $query = Receivable::queryScoped('r')
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'r.source_id')->where('r.source_type', '=', 'SALES');
            })
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->leftJoinSub($paymentAgg, 'rpa', 'rpa.receivable_id', '=', 'r.id');
        $query->where(function (Builder $builder): void {
            $builder->where('r.source_type', '!=', 'SALES')
                ->orWhereNull('so.deleted_at');
        });
        DataScopeFilter::apply($query, $allowedUserIds, 'r.owner_user_id');
        $query->whereRaw($this->receivableTotalSql() . ' > COALESCE(rpa.received_amount, 0)');
        $this->applyReceivableFilters($query, $filters);
        return $query;
    }

    public function ensureMissingSalesReceivables(?array $allowedUserIds = null, array $filters = []): void
    {
        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoin('receivables as existing_receivable', function ($join): void {
                $join->on('existing_receivable.source_id', '=', 'so.id')
                    ->where('existing_receivable.source_type', '=', 'SALES');
            })
            ->whereNull('existing_receivable.id');

        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        $this->applyReceivableFilters($query, $filters);

        $orders = $query->get([
            'so.id',
            'so.sales_no',
            'so.customer_id',
            'so.currency_code',
            'so.total_amount',
            'so.final_amount',
            'so.delivery_date',
            'so.owner_user_id',
        ]);
        if ($orders->isEmpty()) {
            return;
        }

        $syncService = new SalesOrderReceivableSyncService();
        foreach ($orders as $order) {
            if ($order instanceof SalesOrder) {
                $syncService->ensureForOrder($order);
            }
        }
    }

    public function pageReceivableItems(Builder $query, PaginationDTO $pageQuery): array
    {
        $total = (int)$query->count();
        $this->applyReceivableSort($query, $pageQuery);
        $items = $query->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(array_map(fn (string $column) => $this->normalizeSelectColumn($column), self::RECEIVABLE_SELECT_COLUMNS))
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function fetchReceivableItems(Builder $query): array
    {
        $items = $query->orderBy('r.id', 'desc')
            ->get(array_map(fn (string $column) => $this->normalizeSelectColumn($column), self::RECEIVABLE_SELECT_COLUMNS))
            ->toArray();

        return $this->decorateReceivableItems($items);
    }

    public function applyReceivableSort(Builder $query, PaginationDTO $pageQuery): void
    {
        $sortBy = trim((string)($pageQuery->sortBy ?? ''));
        $sortOrder = strtolower(trim((string)$pageQuery->sortOrder)) === 'asc' ? 'asc' : 'desc';
        if ($sortBy === '') {
            $query->orderByRaw(LegacySortSql::numericCode('so.sales_no') . " {$sortOrder}");
            return;
        }
        if ($sortBy === 'customer_name') {
            $query->orderBy('c.name_zh', $sortOrder);
            return;
        }
        if ($sortBy === 'status_text') {
            $query->orderByRaw($this->receivableStatusSortSql() . ' ' . $sortOrder);
            return;
        }
        $query->orderBy('r.id', $sortOrder);
    }

    public function receivableStatusSortSql(): string
    {
        return 'CASE '
            . "WHEN COALESCE(so.sales_status_code, '') = 'DONE' THEN 70 "
            . "WHEN COALESCE(so.shipping_status, '') = 'SHIPPED' THEN 60 "
            . "WHEN COALESCE(so.shipping_status, '') = 'SHIPPING' THEN 50 "
            . "WHEN COALESCE(so.shipping_status, '') = 'PARTIAL' AND COALESCE(so.payment_status, '') = 'PAID' THEN 50 "
            . "WHEN COALESCE(so.payment_status, '') = 'PAID' THEN 40 "
            . "WHEN COALESCE(so.payment_status, '') = 'PARTIAL' THEN 30 "
            . "WHEN COALESCE(sha.shipping_order_count, 0) > 0 THEN 20 "
            . "WHEN COALESCE(poa.purchase_count, 0) > 0 THEN 10 "
            . 'ELSE 10 END';
    }

    public function receivableSummary($query): array
    {
        $row = $query->selectRaw(
            'COALESCE(SUM(' . $this->receivableTotalSql() . '), 0) as total_amount_sum, '
            . 'COALESCE(SUM(COALESCE(rpa.received_amount, 0)), 0) as received_amount_sum'
        )->first();

        $totalAmount = Money::format($row->total_amount_sum ?? '0');
        $receivedAmount = Money::format($row->received_amount_sum ?? '0');
        $pendingAmount = Money::sub($totalAmount, $receivedAmount);

        return [
            'total_amount' => $totalAmount,
            'received_amount' => $receivedAmount,
            'pending_amount' => Money::gt($pendingAmount, '0') ? $pendingAmount : '0.0000',
        ];
    }

    public function receivableSummaryText(array $summary): string
    {
        return '*因币种不同 此汇总仅供参考(未收款和部分收款) 销售订单总金额： '
            . $this->normalizeMoney($summary['total_amount'] ?? '0')
            . ' 销售已收款总金额：'
            . $this->normalizeMoney($summary['received_amount'] ?? '0')
            . ' 销售应收款总金额：'
            . $this->normalizeMoney($summary['pending_amount'] ?? '0');
    }

    public function receivableFooterSummary(array $summary): array
    {
        return [
            'values' => [
                'total_amount' => $this->footerMoney($summary['total_amount'] ?? '0'),
                'received_amount' => $this->footerMoney($summary['received_amount'] ?? '0'),
                'pending_amount' => $this->footerMoney($summary['pending_amount'] ?? '0'),
            ],
        ];
    }

    public function normalizeSelectColumn(string $column)
    {
        if (str_contains($column, '(')) {
            return Db::raw($column);
        }

        return $column;
    }

    public function decorateReceivableItems(array $items): array
    {
        $dictLabels = $this->receivableDictLabels($items);
        foreach ($items as &$item) {
            $totalAmount = $this->resolveReceivableTotal($item);
            $receivedAmount = Money::format($item['received_amount'] ?? '0');
            $this->decorateReceivableMoneyFields($item, $totalAmount, $receivedAmount);
            $this->decorateReceivableDictFields($item, $dictLabels);
            $ownerName = SalesOrder::displayName(
                (string)($item['created_by_name'] ?? ''),
                (string)($item['created_by_username'] ?? ''),
                '管理员'
            );
            $item['created_by_name'] = $ownerName;
            $item['updated_by_name'] = $ownerName;
            $item['status_text'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['payment_status'] ?? ''),
                (int)($item['purchase_count'] ?? 0),
                (int)($item['shipping_order_count'] ?? 0)
            );
            $item['shipping_status_text'] = SalesOrder::shippingStatusText((string)($item['shipping_status'] ?? ''));
            $item['receipt_status_text'] = SalesOrder::receiptStatusText((string)($item['receipt_status'] ?? ''));
            $item['operation_text'] = Money::gt($this->pendingReceivableAmount($totalAmount, $receivedAmount), '0') ? '去收款' : '';
        }
        unset($item);
        return $items;
    }

    public function decorateReceivableMoneyFields(array &$item, string $totalAmount, string $receivedAmount): void
    {
        $detailAmount = Money::format($item['sales_order_total_amount'] ?? '0');
        if (!Money::gt($detailAmount, '0')) {
            $detailAmount = $totalAmount;
        }

        $item['source_order_no'] = trim((string)($item['sales_no'] ?? ''));
        $item['total_amount'] = $this->tableOrderMoney($totalAmount);
        $item['received_amount'] = $this->normalizeMoney($receivedAmount);
        $item['pending_amount'] = $this->normalizeMoney($this->pendingReceivableAmount($totalAmount, $receivedAmount));
        $item['detail_amount'] = $this->tableOrderMoney($detailAmount);
        $item['final_amount'] = $this->tableOrderMoney($totalAmount);
        $item['other_fee_amount'] = $this->tableOrderMoney(Money::format($item['other_fee_amount'] ?? '0'));
        $item['discount_amount'] = $this->tableOrderMoney(Money::format($item['discount_amount'] ?? '0'));
    }

    public function decorateReceivableDictFields(array &$item, array $dictLabels): void
    {
        $item['trade_term_code'] = $this->mappedLabel($dictLabels['trade_term_code'], $item['trade_term_code'] ?? '');
        $item['currency_code'] = $this->mappedLabel($dictLabels['currency_code'], $item['currency_code'] ?? '');
        $item['receipt_method_code'] = $this->mappedLabel($dictLabels['receipt_method_code'], $item['receipt_method_code'] ?? '');
        $item['loading_port_code'] = $this->mappedLabel($dictLabels['loading_port_code'], $item['loading_port_code'] ?? '');
        $item['destination_port_code'] = $this->mappedLabel($dictLabels['destination_port_code'], $item['destination_port_code'] ?? '');
        $item['transport_method_code'] = $this->mappedLabel($dictLabels['transport_method_code'], $item['transport_method_code'] ?? '');
    }

    public function receivableDictLabels(array $items): array
    {
        $lookup = new LegacyLookupService();
        return [
            'trade_term_code' => $this->dictLabelMap($lookup, $items, 'trade_term_code', 'TRADE_TERM'),
            'currency_code' => $this->dictLabelMap($lookup, $items, 'currency_code', 'CURRENCY'),
            'receipt_method_code' => $this->dictLabelMap($lookup, $items, 'receipt_method_code', 'RECEIPT_METHOD'),
            'loading_port_code' => $this->dictLabelMap($lookup, $items, 'loading_port_code', 'LOADING_PORT'),
            'destination_port_code' => $this->dictLabelMap($lookup, $items, 'destination_port_code', 'DESTINATION_PORT'),
            'transport_method_code' => $this->dictLabelMap($lookup, $items, 'transport_method_code', 'TRANSPORT_MODE'),
        ];
    }

    public function dictLabelMap(LegacyLookupService $lookup, array $items, string $field, string $dictCode): array
    {
        $values = [];
        foreach ($items as $item) {
            $value = trim((string)($item[$field] ?? ''));
            if ($value !== '') {
                $values[] = $value;
            }
        }

        if ($values === []) {
            return [];
        }

        return $lookup->resolve('dict', array_values(array_unique($values)), ['dict_code' => $dictCode]);
    }

    public function mappedLabel(array $map, mixed $value): string
    {
        $raw = trim((string)$value);
        if ($raw === '') {
            return '';
        }

        return (string)($map[$raw] ?? $raw);
    }

    public function receivableTotalSql(): string
    {
        return 'CASE '
            . 'WHEN COALESCE(so.final_amount, 0) > 0 THEN so.final_amount '
            . 'WHEN COALESCE(so.total_amount, 0) > 0 THEN so.total_amount '
            . 'ELSE COALESCE(r.total_amount, 0) END';
    }

    public function resolveReceivableTotal(array $item): string
    {
        $finalAmount = Money::format($item['final_amount'] ?? '0');
        if (Money::gt($finalAmount, '0')) {
            return $finalAmount;
        }

        $salesOrderTotalAmount = Money::format($item['sales_order_total_amount'] ?? '0');
        if (Money::gt($salesOrderTotalAmount, '0')) {
            return $salesOrderTotalAmount;
        }

        return Money::format($item['receivable_total_amount'] ?? '0');
    }

    public function pendingReceivableAmount(string $totalAmount, string $receivedAmount): string
    {
        $pending = Money::sub($totalAmount, $receivedAmount);

        return Money::gt($pending, '0') ? $pending : '0.0000';
    }

    public function normalizeMoney(mixed $amount): string
    {
        $formatted = Money::format($amount);
        $normalized = rtrim(rtrim($formatted, '0'), '.');
        return $normalized === '' ? '0' : $normalized;
    }

    public function footerMoney(mixed $amount): string
    {
        return Money::format($amount, 2);
    }

    public function tableOrderMoney(mixed $amount): string
    {
        return Money::format($amount, 2);
    }
}
