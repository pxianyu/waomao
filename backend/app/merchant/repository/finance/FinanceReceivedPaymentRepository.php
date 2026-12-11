<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\legacy\LegacyLookupService;
use support\Db;

final class FinanceReceivedPaymentRepository
{
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SALES_RECEIVED_SORT_MAP = [
        'payment_date' => 'rp.payment_date',
        'settlement_account_name' => 'COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(sa.ext, "$.settlement_account_name")), \'\'), sa.account_name, \'\')',
        'amount' => 'rp.amount',
        'remark' => 'rp.remark',
        'customer_name' => 'c.name_zh',
        'created_at' => 'rp.created_at',
        'updated_at' => 'rp.updated_at',
    ];

    public function receivablePaymentPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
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

        $query = ReceivablePayment::query()
            ->from('receivable_payments as rp')
            ->join('receivables as r', static function ($join): void {
                $join->on('r.id', '=', 'rp.receivable_id')->on('r.tenant_id', '=', 'rp.tenant_id')
                    ->where('r.source_type', '<>', 'DEALER_SHIPMENT');
            })
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'r.source_id')->where('r.source_type', '=', 'SALES');
            })
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->leftJoin('settlement_accounts as sa', 'sa.id', '=', 'rp.settlement_account_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'rp.created_by')
            ->leftJoin('users as uu', 'uu.id', '=', 'rp.updated_by');
        TenantScopeFilter::apply($query, 'rp.tenant_id');
        TenantScopeFilter::apply($query, 'r.tenant_id');
        DataScopeFilter::apply($query, $allowedUserIds, 'r.owner_user_id');
        $this->applyReceivedPaymentFilters($query, $filters);
        $summary = $this->salesReceivedSummary(clone $query);
        $result = $this->pageModel($query, $pageQuery, [
            'rp.id', 'rp.receivable_id', 'rp.settlement_account_id', 'rp.receipt_type_code',
            'rp.amount', 'rp.payment_date', 'rp.exchange_rate', 'rp.created_by', 'rp.updated_by', 'rp.created_at', 'rp.updated_at', 'rp.remark',
            'r.source_type', 'r.source_id', 'r.status',
            'so.sales_no', 'so.trade_term_code', 'so.currency_code', 'so.receipt_method_code',
            'so.sales_status_code', 'so.shipping_status', 'so.payment_status', 'so.receipt_status',
            'so.order_date', 'so.delivery_date',
            'c.customer_no', 'c.name_zh as customer_name',
            'owner_user.nickname as owner_nickname', 'owner_user.username as owner_username',
            'poa.purchase_count', 'sha.shipping_order_count',
            'sa.account_name', 'sa.ext as settlement_ext',
            'cu.nickname as created_nickname', 'cu.username as created_username',
            'uu.nickname as updated_nickname', 'uu.username as updated_username',
        ], 'rp.created_at', array_merge(self::SALES_RECEIVED_SORT_MAP, [
            'receipt_type_code' => $this->salesReceivedReceiptTypeSortSql(),
            'created_by_name' => $this->userDisplayNameSortSql('cu'),
            'updated_by_name' => $this->userDisplayNameSortSql('uu'),
        ]));

        return [
            'items' => $this->decorateReceivablePaymentItems($result['items']),
            'total' => $result['total'],
            'summary' => $this->salesReceivedSummaryText($summary),
        ];
    }

    public function pageModel($query, PaginationDTO $pageQuery, array $columns, string $defaultSortColumn, array $sortMap = []): array
    {
        $sortBy = trim((string)$pageQuery->sortBy);
        if ($sortBy === '') {
            $sortBy = $defaultSortColumn;
        }
        $total = (int)$query->count();
        $selectColumns = array_map(fn ($column) => $this->normalizeSelectColumn($column), $columns);
        $sortColumn = $sortMap[$sortBy] ?? $sortBy;
        if ($this->isRawSortExpression($sortColumn)) {
            $query->orderByRaw($sortColumn . ' ' . $pageQuery->sortOrder);
        } else {
            $query->orderBy($sortColumn, $pageQuery->sortOrder);
        }
        $items = $query->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get($selectColumns)
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function salesReceivedReceiptTypeSortSql(): string
    {
        return 'CASE '
            . "WHEN UPPER(TRIM(COALESCE(rp.receipt_type_code, ''))) IN ('ADVANCE', 'PREPAYMENT', '预付款') THEN 10 "
            . "WHEN UPPER(TRIM(COALESCE(rp.receipt_type_code, ''))) IN ('PARTIAL', '部分收款') THEN 20 "
            . "WHEN UPPER(TRIM(COALESCE(rp.receipt_type_code, ''))) IN ('BALANCE', '尾款') THEN 30 "
            . "WHEN UPPER(TRIM(COALESCE(rp.receipt_type_code, ''))) IN ('GOODS', '货款') THEN 40 "
            . "WHEN UPPER(TRIM(COALESCE(rp.receipt_type_code, ''))) IN ('REBATE', 'REFUND_TAX', '退税款') THEN 50 "
            . 'ELSE 0 END';
    }

    public function userDisplayNameSortSql(string $alias): string
    {
        return "COALESCE(NULLIF({$alias}.nickname, ''), {$alias}.username, '')";
    }

    public function isRawSortExpression(string $column): bool
    {
        return str_contains($column, '(') || str_contains($column, 'CASE ');
    }

    public function normalizeSelectColumn(string $column)
    {
        if (str_contains($column, '(')) {
            return Db::raw($column);
        }

        return $column;
    }

    public function decorateReceivablePaymentItems(array $items): array
    {
        $dictLabels = $this->receivableDictLabels($items);
        foreach ($items as &$item) {
            $item['source_order_no'] = trim((string)($item['sales_no'] ?? ''));
            $item['settlement_account_name'] = $this->settlementAccountName(
                (string)($item['settlement_ext'] ?? ''),
                (string)($item['account_name'] ?? '')
            );
            $item['receipt_type_code'] = $this->receiptTypeText((string)($item['receipt_type_code'] ?? ''));
            $amount = Money::format($item['amount'] ?? '0');
            $exchangeRate = Money::format($item['exchange_rate'] ?? '1', 6);
            $item['amount'] = $this->normalizeMoney($amount);
            $item['amount_cny'] = $this->normalizeMoney(Money::mul($amount, $exchangeRate));
            $item['trade_term_code'] = $this->mappedLabel($dictLabels['trade_term_code'], $item['trade_term_code'] ?? '');
            $item['currency_code'] = $this->mappedLabel($dictLabels['currency_code'], $item['currency_code'] ?? '');
            $item['receipt_method_code'] = $this->mappedLabel($dictLabels['receipt_method_code'], $item['receipt_method_code'] ?? '');
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['created_nickname'] ?? $item['owner_nickname'] ?? ''),
                (string)($item['created_username'] ?? $item['owner_username'] ?? ''),
                '管理员'
            );
            $item['updated_by_name'] = SalesOrder::displayName(
                (string)($item['updated_nickname'] ?? $item['created_nickname'] ?? ''),
                (string)($item['updated_username'] ?? $item['created_username'] ?? ''),
                ''
            );
            $item['updated_at'] = (string)($item['updated_at'] ?? $item['created_at'] ?? '');
            $item['status_text'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['payment_status'] ?? $item['status'] ?? ''),
                (int)($item['purchase_count'] ?? 0),
                (int)($item['shipping_order_count'] ?? 0)
            );
            $item['operation_text'] = '删除';
        }
        unset($item);
        return $items;
    }

    public function receiptTypeText(string $code): string
    {
        return match (strtoupper(trim($code))) {
            'ADVANCE', 'PREPAYMENT' => '预付款',
            'PARTIAL' => '部分收款',
            'BALANCE' => '尾款',
            'REBATE', 'REFUND_TAX' => '退税款',
            'GOODS' => '货款',
            default => trim($code),
        };
    }

    public function applyReceivedPaymentFilters($query, array $filters): void
    {
        $sourceOrderNo = trim((string)($filters['source_order_no'] ?? ''));
        if ($sourceOrderNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $sourceOrderNo . '%');
        }

        $paymentDate = trim((string)($filters['payment_date'] ?? ''));
        if ($paymentDate !== '') {
            $query->whereDate('rp.payment_date', $paymentDate);
        }

        $paymentDateStart = trim((string)($filters['payment_date_start'] ?? ''));
        if ($paymentDateStart !== '') {
            $query->whereDate('rp.payment_date', '>=', $paymentDateStart);
        }

        $paymentDateEnd = trim((string)($filters['payment_date_end'] ?? ''));
        if ($paymentDateEnd !== '') {
            $query->whereDate('rp.payment_date', '<=', $paymentDateEnd);
        }

        $customerKeyword = trim((string)($filters['customer_keyword'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function (Builder $builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('rp.remark', 'like', '%' . $remark . '%');
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($keyword): void {
            $builder->where('so.sales_no', 'like', '%' . $keyword . '%')
                ->orWhere('c.name_zh', 'like', '%' . $keyword . '%')
                ->orWhere('rp.remark', 'like', '%' . $keyword . '%')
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

    public function salesReceivedSummary($query): array
    {
        $row = $query->selectRaw(
            'COALESCE(SUM(rp.amount), 0) as amount_sum, '
            . 'COALESCE(SUM(rp.amount * COALESCE(NULLIF(rp.exchange_rate, 0), 1)), 0) as amount_cny_sum'
        )->first();

        return [
            'amount' => Money::format($row->amount_sum ?? '0'),
            'amount_cny' => Money::format($row->amount_cny_sum ?? '0'),
        ];
    }

    public function salesReceivedSummaryText(array $summary): string
    {
        return '销售已收款总金额：'
            . $this->normalizeMoney($summary['amount'] ?? '0')
            . ' 销售已收款总金额(兑RMB)：'
            . $this->normalizeMoney($summary['amount_cny'] ?? '0');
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

    public function settlementAccountName(string $ext, string $fallback): string
    {
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return trim($fallback);
        }

        $name = trim((string)($payload['settlement_account_name'] ?? ''));
        return $name !== '' ? $name : trim($fallback);
    }

    public function normalizeMoney(mixed $amount): string
    {
        $formatted = Money::format($amount);
        $normalized = rtrim(rtrim($formatted, '0'), '.');
        return $normalized === '' ? '0' : $normalized;
    }
}
