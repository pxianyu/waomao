<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Payable;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\procurement\PurchaseOrderPayableSyncService;
use support\Db;

final class FinancePurchasePayableRepository
{
    /** 系统内部客户的备注标识，用于排除普通业务查询。 */
    private const string SYSTEM_HIDDEN_CUSTOMER_REMARK = 'finance parity hidden customer';
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array PURCHASE_PAYABLE_SORT_MAP = [
        'supplier_name' => 's.name',
        'order_date' => 'po.order_date',
    ];

    public function payablePage(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $this->ensureMissingPurchasePayables($allowedUserIds);
        $payableTotalSql = $this->purchasePayableTotalSql();
        $query = $this->purchasePayableBaseQuery($allowedUserIds, $filters, $payableTotalSql);
        $summary = $this->purchasePayableSummary(clone $query);
        $result = (new FinanceListPaginator())->page(
            $query,
            $pageQuery,
            [
                'p.id',
                'p.payable_no',
                'p.source_type',
                'p.source_id',
                'p.supplier_id',
                Db::raw($payableTotalSql . ' as total_amount'),
                Db::raw('COALESCE(ppa.paid_amount, 0) as paid_amount'),
                'p.status',
                'p.due_date',
                'po.purchase_no',
                'po.purchase_status_code',
                'po.order_date',
                'po.expected_delivery_date',
                'po.created_at',
                'purchase_owner_user.nickname as created_by_name',
                'purchase_owner_user.username as created_by_username',
                'so.sales_no',
                's.name as supplier_name',
            ],
            'p.id',
            array_merge(self::PURCHASE_PAYABLE_SORT_MAP, [
                'status_text' => $this->purchasePayableStatusSortSql(),
            ])
        );

        return [
            'items' => $this->decoratePayableItems($result['items']),
            'total' => $result['total'],
            'summary' => $this->purchasePayableSummaryText($summary),
            'footer_summary' => $this->purchasePayableFooterSummary($summary),
        ];
    }

    public function purchasePayableBaseQuery(?array $allowedUserIds, array $filters, string $payableTotalSql)
    {
        $paymentAgg = PayablePayment::query()
            ->from('payable_payments as pp')
            ->join('payables as pp_parent', 'pp_parent.id', '=', 'pp.payable_id')
            ->where('pp_parent.source_type', 'PURCHASE')
            ->selectRaw('pp_parent.source_id as purchase_order_id, COALESCE(SUM(pp.amount), 0) as paid_amount')
            ->groupBy('pp_parent.source_id');
        TenantScopeFilter::apply($paymentAgg, 'pp.tenant_id');
        TenantScopeFilter::apply($paymentAgg, 'pp_parent.tenant_id');

        $query = Payable::queryScoped('p')
            ->leftJoin('purchase_orders as po', function ($join): void {
                $join->on('po.id', '=', 'p.source_id')->where('p.source_type', '=', 'PURCHASE');
            })
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'p.source_id')->where('p.source_type', '=', 'SALES');
            })
            ->leftJoin('sales_orders as po_so', 'po_so.id', '=', 'po.sales_order_id')
            ->leftJoin('customers as hidden_customer', function ($join): void {
                $join->on('hidden_customer.id', '=', 'so.customer_id')
                    ->orOn('hidden_customer.id', '=', 'po_so.customer_id');
            })
            ->leftJoin('users as purchase_owner_user', 'purchase_owner_user.id', '=', 'po.owner_user_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->leftJoinSub($paymentAgg, 'ppa', 'ppa.purchase_order_id', '=', 'po.id')
            ->where('p.source_type', 'PURCHASE')
            ->whereNotNull('po.id')
            ->whereNull('po.deleted_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('hidden_customer.remark')
                    ->orWhere('hidden_customer.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            });
        DataScopeFilter::apply($query, $allowedUserIds, 'p.owner_user_id');
        $query->whereRaw($payableTotalSql . ' > COALESCE(ppa.paid_amount, 0)');
        $this->applyPurchasePayableFilters($query, $filters);

        return $query;
    }

    private function ensureMissingPurchasePayables(?array $allowedUserIds): void
    {
        $query = PurchaseOrder::queryNotDeleted('po')
            ->leftJoin('sales_orders as po_so', 'po_so.id', '=', 'po.sales_order_id')
            ->leftJoin('customers as hidden_customer', 'hidden_customer.id', '=', 'po_so.customer_id')
            ->leftJoin('payables as missing_payable', function ($join): void {
                $join->on('missing_payable.source_id', '=', 'po.id')
                    ->on('missing_payable.tenant_id', '=', 'po.tenant_id')
                    ->where('missing_payable.source_type', '=', 'PURCHASE');
            })
            ->whereNull('missing_payable.id')
            ->where(function (Builder $builder): void {
                $builder->whereNull('hidden_customer.remark')
                    ->orWhere('hidden_customer.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            })
            ->select('po.*');
        DataScopeFilter::apply($query, $allowedUserIds, 'po.owner_user_id');

        $syncService = new PurchaseOrderPayableSyncService();
        foreach ($query->get() as $order) {
            if ($order instanceof PurchaseOrder) {
                $syncService->sync($order);
            }
        }
    }

    public function applyPurchasePayableFilters($query, array $filters): void
    {
        $sourceOrderNo = trim((string)($filters['source_order_no'] ?? ''));
        if ($sourceOrderNo !== '') {
            $query->where('po.purchase_no', 'like', '%' . $sourceOrderNo . '%');
        }

        $orderDate = trim((string)($filters['order_date'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('po.order_date', $orderDate);
        }

        $orderDateStart = trim((string)($filters['order_date_start'] ?? ''));
        if ($orderDateStart !== '') {
            $query->whereDate('po.order_date', '>=', $orderDateStart);
        }

        $orderDateEnd = trim((string)($filters['order_date_end'] ?? ''));
        if ($orderDateEnd !== '') {
            $query->whereDate('po.order_date', '<=', $orderDateEnd);
        }

        $supplierKeyword = trim((string)($filters['supplier_keyword'] ?? ''));
        if ($supplierKeyword !== '') {
            $query->where(function (Builder $builder) use ($supplierKeyword): void {
                $builder->where('s.supplier_no', 'like', '%' . $supplierKeyword . '%')
                    ->orWhere('s.name', 'like', '%' . $supplierKeyword . '%');
            });
        }

        $ownerName = trim((string)($filters['owner_name'] ?? ''));
        if ($ownerName !== '') {
            $query->where(function (Builder $builder) use ($ownerName): void {
                $builder->where('purchase_owner_user.nickname', 'like', '%' . $ownerName . '%')
                    ->orWhere('purchase_owner_user.username', 'like', '%' . $ownerName . '%');
                if (str_contains('管理员', $ownerName)) {
                    $builder->orWhereNull('purchase_owner_user.id');
                }
            });
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($keyword): void {
            $builder->where('po.purchase_no', 'like', '%' . $keyword . '%')
                ->orWhere('s.name', 'like', '%' . $keyword . '%')
                ->orWhere('p.status', 'like', '%' . $keyword . '%')
                ->orWhere('po.order_date', 'like', '%' . $keyword . '%')
                ->orWhere('po.expected_delivery_date', 'like', '%' . $keyword . '%')
                ->orWhere('po.remark', 'like', '%' . $keyword . '%');
            for ($index = 1; $index <= 10; $index++) {
                $builder->orWhere('po.shuxing' . $index, 'like', '%' . $keyword . '%');
            }
        });
    }

    public function purchasePayableSummary($query): array
    {
        $row = $query->selectRaw(
            'COALESCE(SUM(' . $this->purchasePayableTotalSql() . '), 0) as total_amount_sum, '
            . 'COALESCE(SUM(COALESCE(ppa.paid_amount, 0)), 0) as paid_amount_sum'
        )->first();

        $totalAmount = Money::format($row->total_amount_sum ?? '0');
        $paidAmount = Money::format($row->paid_amount_sum ?? '0');
        $pendingAmount = Money::sub($totalAmount, $paidAmount);

        return [
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'pending_amount' => Money::gt($pendingAmount, '0') ? $pendingAmount : '0.0000',
        ];
    }

    public function purchasePayableSummaryText(array $summary): string
    {
        return '(未付款和部分付款) 采购订单总金额: '
            . $this->normalizeMoney($summary['total_amount'] ?? '0')
            . ' 采购已付款总金额：'
            . $this->normalizeMoney($summary['paid_amount'] ?? '0')
            . ' 采购应付款总金额：'
            . $this->normalizeMoney($summary['pending_amount'] ?? '0');
    }

    public function purchasePayableFooterSummary(array $summary): array
    {
        return [
            'values' => [
                'total_amount' => $this->footerMoney($summary['total_amount'] ?? '0'),
                'paid_amount' => $this->footerMoney($summary['paid_amount'] ?? '0'),
                'pending_amount' => $this->footerMoney($summary['pending_amount'] ?? '0'),
            ],
        ];
    }

    public function purchasePayableStatusSortSql(): string
    {
        return 'CASE '
            . "WHEN COALESCE(po.purchase_status_code, '') IN ('FINISHED', 'CLOSED', '已结束') THEN 40 "
            . "WHEN COALESCE(po.purchase_status_code, '') IN ('DONE', 'RECEIVED', '已收货', '已完成') THEN 30 "
            . "WHEN COALESCE(po.purchase_status_code, '') IN ('ORDERED', '已下单') THEN 20 "
            . "WHEN COALESCE(po.purchase_status_code, '') IN ('PENDING', '未采购') THEN 10 "
            . 'ELSE 0 END';
    }

    public function decoratePayableItems(array $items): array
    {
        foreach ($items as &$item) {
            $pendingAmount = $this->pendingAmount($item);
            $item['source_order_no'] = $this->resolveSourceOrderNo($item);
            $item['total_amount'] = $this->normalizeMoney(Money::format($item['total_amount'] ?? '0'));
            $item['paid_amount'] = $this->normalizeMoney(Money::format($item['paid_amount'] ?? '0'));
            $item['pending_amount'] = $this->normalizeMoney($pendingAmount);
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['created_by_name'] ?? ''),
                (string)($item['created_by_username'] ?? ''),
                '管理员'
            );
            $item['status_text'] = PurchaseOrder::purchaseStatusText((string)($item['purchase_status_code'] ?? ''));
            $item['operation_text'] = $this->payableOperationText($item, $pendingAmount);
        }
        unset($item);
        return $items;
    }

    public function resolveSourceOrderNo(array $item): string
    {
        $sourceType = strtoupper(trim((string)($item['source_type'] ?? '')));
        if ($sourceType === 'SALES') {
            return trim((string)($item['sales_no'] ?? ''));
        }

        return trim((string)($item['purchase_no'] ?? ''));
    }

    public function purchasePayableTotalSql(): string
    {
        return 'COALESCE(po.total_amount, p.total_amount, 0)';
    }

    public function payableOperationText(array $item, ?string $pendingAmount = null): string
    {
        $status = strtoupper(trim((string)($item['status'] ?? '')));
        $pendingAmount ??= $this->pendingAmount($item);
        if (in_array($status, ['PAID', 'RECEIVED'], true) || !Money::gt($pendingAmount, '0')) {
            return '';
        }

        return '去付款';
    }

    public function pendingAmount(array $item): string
    {
        $pending = Money::sub($item['total_amount'] ?? '0', $item['paid_amount'] ?? '0');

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
}
