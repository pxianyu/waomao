<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;
use app\service\Money;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Payable;
use app\merchant\service\legacy\LegacyLookupService;

final class SalesPayablePageRepository
{
    /** 列表查询选取的业务字段及别名。 */
    private const array COLUMNS = [
        'p.id',
        'p.id as payable_id',
        'p.source_id as sales_order_id',
        'ppa.total_amount as total_amount',
        'ppa.paid_amount as paid_amount',
        'p.status',
        'so.sales_no',
        'so.order_date',
        'so.delivery_date',
        'so.trade_term_code',
        'so.currency_code',
        'so.receipt_method_code',
        'so.sales_status_code',
        'so.shipping_status',
        'so.payment_status',
        'so.created_at as order_created_at',
        'c.name_zh as customer_name',
        'owner_user.nickname as owner_nickname',
        'owner_user.username as owner_username',
        'poa.purchase_count',
        'sha.shipping_order_count',
        'preview.amount',
        'preview.payment_date',
        'preview.payment_type_code',
        'preview.remark',
        'preview.is_paid',
        'preview.payee_name',
        'preview.payee_account_name',
        'preview.payee_bank_name',
        'preview.payee_account_no',
        'preview.created_at',
        'preview.updated_at',
        'sa.account_name as settlement_account_name',
        'sa.account_name as settlement_account_fallback',
        'sa.bank_name as settlement_bank_name',
        'sa.account_no as settlement_account_no',
        'sa.ext as settlement_ext',
        'created_user.nickname as payment_created_nickname',
        'created_user.username as payment_created_username',
        'updated_user.nickname as payment_updated_nickname',
        'updated_user.username as payment_updated_username',
    ];

    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'settlement_account_name' => 'sa.account_name',
        'payment_date' => 'preview.payment_date',
        'amount' => 'preview.amount',
        'payment_type_code' => 'preview.payment_type_code',
        'remark' => 'preview.remark',
        'customer_name' => 'c.name_zh',
        'created_by_name' => "COALESCE(created_user.nickname, created_user.username, owner_user.nickname, owner_user.username, '')",
        'created_at' => 'preview.created_at',
        'updated_by_name' => "COALESCE(updated_user.nickname, updated_user.username, created_user.nickname, created_user.username, '')",
        'updated_at' => 'preview.updated_at',
    ];

    public function page(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $query = $this->baseQuery($allowedUserIds);
        $this->applyFilters($query, $filters);
        $summary = $this->summary(clone $query);
        $result = (new FinanceListPaginator())->page($query, $pageQuery, self::COLUMNS, 'p.id', self::SORT_MAP, 'p.id');

        return [
            'items' => $this->decorate($result['items']),
            'total' => $result['total'],
            'summary' => '销售应付款总金额：' . $this->normalizeMoney($summary['amount'] ?? '0'),
            'footer_summary' => $this->footerSummary($summary),
        ];
    }

    private function baseQuery(?array $allowedUserIds)
    {
        $purchaseAgg = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        $shippingAgg = ShippingOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        $previewAgg = PayablePayment::query()
            ->from('payable_payments as pp')
            ->selectRaw(
                'pp.payable_id, '
                . 'CAST(SUBSTRING_INDEX(GROUP_CONCAT(pp.id ORDER BY pp.created_at DESC, pp.id DESC), \',\', 1) AS UNSIGNED) as preview_payment_id, '
                . 'COALESCE(SUM(pp.amount), 0) as total_amount, '
                . 'COALESCE(SUM(CASE WHEN COALESCE(pp.is_paid, 0) = 1 THEN pp.amount ELSE 0 END), 0) as paid_amount'
            )
            ->groupBy('pp.payable_id');

        $query = Payable::query()
            ->from('payables as p')
            ->join('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'p.source_id')->where('p.source_type', '=', 'SALES');
            })
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->joinSub($previewAgg, 'ppa', 'ppa.payable_id', '=', 'p.id')
            ->leftJoin('payable_payments as preview', 'preview.id', '=', 'ppa.preview_payment_id')
            ->leftJoin('settlement_accounts as sa', 'sa.id', '=', 'preview.settlement_account_id')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'preview.created_by')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'preview.updated_by');
        TenantScopeFilter::apply($query, 'p.tenant_id');
        DataScopeFilter::apply($query, $allowedUserIds, 'p.owner_user_id');
        $query->whereRaw('COALESCE(ppa.total_amount, 0) > COALESCE(ppa.paid_amount, 0)');

        return $query;
    }

    private function applyFilters($query, array $filters): void
    {
        $salesNo = trim((string)($filters['source_order_no'] ?? ''));
        if ($salesNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $salesNo . '%');
        }

        $paymentDate = trim((string)($filters['payment_date'] ?? ''));
        if ($paymentDate !== '') {
            $query->whereDate('preview.payment_date', $paymentDate);
        }

        $paymentDateStart = trim((string)($filters['payment_date_start'] ?? ''));
        if ($paymentDateStart !== '') {
            $query->whereDate('preview.payment_date', '>=', $paymentDateStart);
        }

        $paymentDateEnd = trim((string)($filters['payment_date_end'] ?? ''));
        if ($paymentDateEnd !== '') {
            $query->whereDate('preview.payment_date', '<=', $paymentDateEnd);
        }

        $payeeName = trim((string)($filters['payee_name'] ?? ''));
        if ($payeeName !== '') {
            $query->where(function (Builder $builder) use ($payeeName): void {
                $builder->where('preview.payee_name', 'like', '%' . $payeeName . '%')
                    ->orWhere('preview.payee_account_name', 'like', '%' . $payeeName . '%')
                    ->orWhere('sa.account_name', 'like', '%' . $payeeName . '%');
            });
        }

        $paymentTypeCode = trim((string)($filters['payment_type_code'] ?? ''));
        if ($paymentTypeCode !== '') {
            $query->where('preview.payment_type_code', 'like', '%' . $paymentTypeCode . '%');
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('preview.remark', 'like', '%' . $remark . '%');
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
                ->orWhere('preview.payee_name', 'like', '%' . $keyword . '%')
                ->orWhere('preview.remark', 'like', '%' . $keyword . '%')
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

    private function summary($query): array
    {
        $row = $query->selectRaw('COALESCE(SUM(COALESCE(preview.amount, 0)), 0) as amount_sum')->first();

        return [
            'amount' => Money::format($row->amount_sum ?? '0'),
        ];
    }

    private function footerSummary(array $summary): array
    {
        return [
            'values' => [
                'amount' => $this->footerMoney($summary['amount'] ?? '0'),
            ],
        ];
    }

    private function decorate(array $items): array
    {
        $dictLabels = $this->dictLabels($items);
        foreach ($items as &$item) {
            $pendingAmount = $this->pendingAmount($item);
            $item['yw_xiaoshoudingdan_id'] = (int)($item['sales_order_id'] ?? 0);
            $item['source_order_no'] = trim((string)($item['sales_no'] ?? ''));
            $item['payee_name'] = trim((string)($item['payee_name'] ?? '')) ?: trim((string)($item['settlement_account_fallback'] ?? ''));
            $item['account_name'] = trim((string)($item['payee_account_name'] ?? '')) ?: $item['payee_name'];
            $item['bank_name'] = trim((string)($item['payee_bank_name'] ?? '')) ?: trim((string)($item['settlement_bank_name'] ?? ''));
            $item['account_no'] = trim((string)($item['payee_account_no'] ?? '')) ?: trim((string)($item['settlement_account_no'] ?? ''));
            $item['settlement_account_name'] = $this->settlementAccountName(
                (string)($item['settlement_ext'] ?? ''),
                (string)($item['settlement_account_name'] ?? '')
            );
            $item['amount'] = array_key_exists('amount', $item) && $item['amount'] !== null
                ? $this->normalizeMoney(Money::format($item['amount'] ?? '0'))
                : '';
            $item['payment_type_code'] = $this->paymentTypeText((string)($item['payment_type_code'] ?? ''));
            $item['trade_term_code'] = $this->mappedLabel($dictLabels['trade_term_code'], $item['trade_term_code'] ?? '');
            $item['currency_code'] = $this->mappedLabel($dictLabels['currency_code'], $item['currency_code'] ?? '');
            $item['receipt_method_code'] = $this->mappedLabel($dictLabels['receipt_method_code'], $item['receipt_method_code'] ?? '');
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['payment_created_nickname'] ?? $item['owner_nickname'] ?? ''),
                (string)($item['payment_created_username'] ?? $item['owner_username'] ?? ''),
                '管理员'
            );
            $item['updated_by_name'] = SalesOrder::displayName(
                (string)($item['payment_updated_nickname'] ?? $item['payment_created_nickname'] ?? ''),
                (string)($item['payment_updated_username'] ?? $item['payment_created_username'] ?? ''),
                ''
            );
            $item['created_at'] = (string)($item['created_at'] ?? $item['order_created_at'] ?? '');
            $item['updated_at'] = (string)($item['updated_at'] ?? $item['created_at'] ?? '');
            $item['status_text'] = SalesOrder::orderStageText(
                (string)($item['sales_status_code'] ?? ''),
                (string)($item['shipping_status'] ?? ''),
                (string)($item['status'] ?? $item['payment_status'] ?? ''),
                (int)($item['purchase_count'] ?? 0),
                (int)($item['shipping_order_count'] ?? 0)
            );
            $item['operation_text'] = Money::gt($pendingAmount, '0') ? '去付款' : '';
        }
        unset($item);

        return $items;
    }

    private function pendingAmount(array $item): string
    {
        $pending = Money::sub($item['total_amount'] ?? '0', $item['paid_amount'] ?? '0');

        return Money::gt($pending, '0') ? $pending : '0.0000';
    }

    private function settlementAccountName(string $ext, string $fallback): string
    {
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return trim($fallback);
        }

        $name = trim((string)($payload['settlement_account_name'] ?? ''));
        return $name !== '' ? $name : trim($fallback);
    }

    private function normalizeMoney(mixed $amount): string
    {
        $formatted = Money::format($amount);
        $normalized = rtrim(rtrim($formatted, '0'), '.');

        return $normalized === '' ? '0' : $normalized;
    }

    private function footerMoney(mixed $amount): string
    {
        return Money::format($amount, 2);
    }

    private function dictLabels(array $items): array
    {
        $lookup = new LegacyLookupService();

        return [
            'trade_term_code' => $this->dictLabelMap($lookup, $items, 'trade_term_code', 'TRADE_TERM'),
            'currency_code' => $this->dictLabelMap($lookup, $items, 'currency_code', 'CURRENCY'),
            'receipt_method_code' => $this->dictLabelMap($lookup, $items, 'receipt_method_code', 'RECEIPT_METHOD'),
        ];
    }

    private function dictLabelMap(LegacyLookupService $lookup, array $items, string $field, string $dictCode): array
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

    private function mappedLabel(array $map, mixed $value): string
    {
        $raw = trim((string)$value);
        if ($raw === '') {
            return '';
        }

        return (string)($map[$raw] ?? $raw);
    }

    private function paymentTypeText(string $code): string
    {
        return match (strtoupper(trim($code))) {
            'GOODS' => '货款',
            'PURCHASE' => '采购付款',
            default => trim($code),
        };
    }
}
