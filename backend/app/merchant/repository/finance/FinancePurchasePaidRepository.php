<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;

final class FinancePurchasePaidRepository
{
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array PURCHASE_PAID_SORT_MAP = [
        'payment_date' => 'pp.payment_date',
        'settlement_account_name' => 'sa.account_name',
        'amount' => 'pp.amount',
        'remark' => 'pp.remark',
        'supplier_name' => 's.name',
        'created_at' => 'pp.created_at',
        'updated_at' => 'pp.updated_at',
    ];

    public function payablePaymentPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = PayablePayment::query()
            ->from('payable_payments as pp')
            ->leftJoin('payables as p', 'p.id', '=', 'pp.payable_id')
            ->leftJoin('purchase_orders as po', function ($join): void {
                $join->on('po.id', '=', 'p.source_id')->where('p.source_type', '=', 'PURCHASE');
            })
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'p.source_id')->where('p.source_type', '=', 'SALES');
            })
            ->leftJoin('settlement_accounts as sa', 'sa.id', '=', 'pp.settlement_account_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'pp.created_by')
            ->leftJoin('users as uu', 'uu.id', '=', 'pp.updated_by')
            ->where('p.source_type', 'PURCHASE');
        TenantScopeFilter::apply($query, 'pp.tenant_id');
        TenantScopeFilter::apply($query, 'p.tenant_id');
        DataScopeFilter::apply($query, $allowedUserIds, 'p.owner_user_id');
        $this->applyPurchasePaidFilters($query, $filters);
        $summary = $this->purchasePaidSummary(clone $query);
        $result = (new FinanceListPaginator())->page(
            $query,
            $pageQuery,
            [
                'pp.id',
                'pp.payable_id',
                'pp.settlement_account_id',
                'pp.payment_type_code',
                'pp.amount',
                'pp.payment_date',
                'pp.exchange_rate',
                'pp.created_by',
                'pp.updated_by',
                'pp.created_at',
                'pp.updated_at',
                'pp.remark',
                'p.source_type',
                'p.source_id',
                'p.status',
                'po.purchase_no',
                'po.purchase_status_code',
                'po.order_date',
                'po.expected_delivery_date',
                'po.remark as order_remark',
                'po.shuxing1',
                'po.shuxing2',
                'po.shuxing3',
                'po.shuxing4',
                'po.shuxing5',
                'po.shuxing6',
                'po.shuxing7',
                'po.shuxing8',
                'po.shuxing9',
                'po.shuxing10',
                'so.sales_no',
                'sa.account_name',
                's.name as supplier_name',
                's.supplier_no',
                's.bank_name as payee_bank_name',
                's.bank_account as payee_account_no',
                'cu.nickname as created_nickname',
                'cu.username as created_username',
                'uu.nickname as updated_nickname',
                'uu.username as updated_username',
            ],
            'pp.id',
            array_merge(self::PURCHASE_PAID_SORT_MAP, [
                'payment_type_text' => $this->purchasePaidPaymentTypeSortSql(),
                'created_by_name' => $this->userDisplayNameSortSql('cu'),
                'updated_by_name' => $this->userDisplayNameSortSql('uu'),
            ])
        );

        return [
            'items' => $this->decoratePayablePaymentItems($result['items']),
            'total' => $result['total'],
            'summary' => $this->purchasePaidSummaryText($summary['amount'] ?? '0'),
        ];
    }

    public function purchasePaidPaymentTypeSortSql(): string
    {
        return 'CASE '
            . "WHEN COALESCE(pp.payment_type_code, '') = 'DEPOSIT' THEN 10 "
            . "WHEN COALESCE(pp.payment_type_code, '') = 'PARTIAL' THEN 20 "
            . "WHEN COALESCE(pp.payment_type_code, '') = 'BALANCE' THEN 30 "
            . 'ELSE 0 END';
    }

    public function userDisplayNameSortSql(string $alias): string
    {
        return "COALESCE(NULLIF({$alias}.nickname, ''), {$alias}.username, '')";
    }

    public function decoratePayablePaymentItems(array $items): array
    {
        foreach ($items as &$item) {
            $item['source_order_no'] = $this->resolveSourceOrderNo($item);
            $item['payee_name'] = (string)($item['supplier_name'] ?? '');
            $item['settlement_account_name'] = (string)($item['account_name'] ?? '');
            $item['bank_name'] = (string)($item['payee_bank_name'] ?? '');
            $item['account_no'] = (string)($item['payee_account_no'] ?? '');
            $item['payment_type_text'] = $this->paymentTypeText((string)($item['payment_type_code'] ?? ''));
            $item['amount'] = $this->normalizeMoney(Money::format($item['amount'] ?? '0'));
            $item['status_text'] = PurchaseOrder::purchaseStatusText((string)($item['purchase_status_code'] ?? ''));
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['created_nickname'] ?? ''),
                (string)($item['created_username'] ?? ''),
                '管理员'
            );
            $item['updated_by_name'] = SalesOrder::displayName(
                (string)($item['updated_nickname'] ?? ''),
                (string)($item['updated_username'] ?? ''),
                '管理员'
            );
            $item['operation_text'] = '删除';
        }
        unset($item);
        return $items;
    }

    public function applyPurchasePaidFilters($query, array $filters): void
    {
        $sourceOrderNo = trim((string)($filters['source_order_no'] ?? ''));
        if ($sourceOrderNo !== '') {
            $query->where('po.purchase_no', 'like', '%' . $sourceOrderNo . '%');
        }

        $paymentDate = trim((string)($filters['payment_date'] ?? ''));
        if ($paymentDate !== '') {
            $query->whereDate('pp.payment_date', $paymentDate);
        }

        $paymentDateStart = trim((string)($filters['payment_date_start'] ?? ''));
        if ($paymentDateStart !== '') {
            $query->whereDate('pp.payment_date', '>=', $paymentDateStart);
        }

        $paymentDateEnd = trim((string)($filters['payment_date_end'] ?? ''));
        if ($paymentDateEnd !== '') {
            $query->whereDate('pp.payment_date', '<=', $paymentDateEnd);
        }

        $supplierKeyword = trim((string)($filters['supplier_keyword'] ?? ''));
        if ($supplierKeyword !== '') {
            $query->where(function (Builder $builder) use ($supplierKeyword): void {
                $builder->where('s.supplier_no', 'like', '%' . $supplierKeyword . '%')
                    ->orWhere('s.name', 'like', '%' . $supplierKeyword . '%');
            });
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('pp.remark', 'like', '%' . $remark . '%');
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($keyword): void {
            $builder->where('po.purchase_no', 'like', '%' . $keyword . '%')
                ->orWhere('s.supplier_no', 'like', '%' . $keyword . '%')
                ->orWhere('s.name', 'like', '%' . $keyword . '%')
                ->orWhere('pp.remark', 'like', '%' . $keyword . '%')
                ->orWhere('po.remark', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing1', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing2', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing3', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing4', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing5', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing6', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing7', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing8', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing9', 'like', '%' . $keyword . '%')
                ->orWhere('po.shuxing10', 'like', '%' . $keyword . '%');
        });
    }

    public function purchasePaidSummary($query): array
    {
        $row = $query->selectRaw('COALESCE(SUM(pp.amount), 0) as amount_sum')->first();

        return ['amount' => Money::format($row->amount_sum ?? '0')];
    }

    public function purchasePaidSummaryText(mixed $amount): string
    {
        return '采购已付款总金额：' . $this->normalizeMoney($amount);
    }

    public function paymentTypeText(string $code): string
    {
        return match (strtoupper(trim($code))) {
            'DEPOSIT' => '首付款',
            'PARTIAL' => '部分付款',
            'BALANCE' => '尾款',
            'GOODS' => '货款',
            default => trim($code),
        };
    }

    public function resolveSourceOrderNo(array $item): string
    {
        $sourceType = strtoupper(trim((string)($item['source_type'] ?? '')));
        if ($sourceType === 'SALES') {
            return trim((string)($item['sales_no'] ?? ''));
        }

        return trim((string)($item['purchase_no'] ?? ''));
    }

    public function normalizeMoney(mixed $amount): string
    {
        $formatted = Money::format($amount);
        $normalized = rtrim(rtrim($formatted, '0'), '.');
        return $normalized === '' ? '0' : $normalized;
    }
}
