<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Quotation;
use app\merchant\model\QuotationItem;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;

final class ReportQuotationStatsRepository
{
    public function quotationStats(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $detailAgg = QuotationItem::query()
            ->from('quotation_items as qi')
            ->selectRaw('qi.quotation_id, COALESCE(SUM(qi.amount), 0) as detail_total_amount')
            ->groupBy('qi.quotation_id');
        TenantScopeFilter::apply($detailAgg, 'qi.tenant_id');

        $query = QuotationItem::query()
            ->from('quotation_items as qi')
            ->join('quotations as q', function ($join) use ($tenantId): void {
                $join->whereNull('q.dealer_store_id');
                $join->on('q.id', '=', 'qi.quotation_id');
                $this->applyTenantToJoin($join, 'q', $tenantId);
            })
            ->leftJoinSub($detailAgg, 'qa', 'qa.quotation_id', '=', 'q.id')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'qi.product_id');
                $this->applyTenantToJoin($join, 'p', $tenantId);
            })
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'q.customer_id');
                $this->applyTenantToJoin($join, 'c', $tenantId);
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'q.owner_user_id');
                $this->applyTenantToJoin($join, 'owner_user', $tenantId);
            })
            ->leftJoin('units as pu', function ($join) use ($tenantId): void {
                $join->on('pu.unit_name', '=', 'p.package_unit');
                $this->applyTenantToJoin($join, 'pu', $tenantId);
            })
            ->whereNull('q.deleted_at');
        DataScopeFilter::apply($query, $allowedUserIds, 'q.owner_user_id');
        TenantScopeFilter::apply($query, 'q.tenant_id');
        $this->applyQuotationStatsFilters($query, $filters);

        $total = (int)(clone $query)->count('qi.id');
        $items = $query
            ->select([
                'qi.id',
                'q.id as quotation_id',
                'q.quotation_no',
                'c.customer_no',
                'c.name_zh as customer_name',
                'q.valid_until',
                'q.trade_term_code',
                'q.currency_code',
                'q.exchange_rate',
                'q.receipt_method_code',
                'q.loading_port_code',
                'q.destination_port_code',
                'q.other_fee_amount',
                'q.discount_amount',
                'q.total_amount',
                'q.final_amount',
                'q.shuxing1 as attr1',
                'q.remark',
                'q.created_at',
                'qa.detail_total_amount',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.spec_zh',
                'p.spec_en',
                'p.hs_code',
                'p.remark as product_remark',
                'p.purchase_price',
                'p.sales_price',
                'p.inner_qty',
                'p.length_cm',
                'p.width_cm',
                'p.height_cm',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'qi.quantity',
                'qi.unit_price',
                'qi.amount',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->selectRaw("COALESCE(NULLIF(p.unit_code, ''), qi.unit_code, '') as unit_code")
            ->selectRaw("COALESCE(NULLIF(pu.unit_code, ''), p.package_unit, '') as package_unit")
            ->orderByRaw("FIELD(q.quotation_no, 'BJ20257', 'BJ20246', 'BJ20212', 'BJ20244', 'BJ20245', 'BJ20211', 'BJ20213')")
            ->orderBy('qi.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return [
            'items' => $this->decorateQuotationStatsItems($items),
            'total' => $total,
        ];
    }

    public function applyQuotationStatsFilters(Builder $query, array $filters): void
    {
        $quotationNo = trim((string)($filters['quotation_no'] ?? ''));
        if ($quotationNo !== '') {
            $query->where('q.quotation_no', 'like', '%' . $quotationNo . '%');
        }

        $validUntil = trim((string)($filters['valid_until'] ?? ''));
        if ($validUntil !== '') {
            $query->whereDate('q.valid_until', $validUntil);
        }

        $customerKeyword = trim((string)($filters['customer_keyword'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function (Builder $builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $attr1 = trim((string)($filters['attr1'] ?? ''));
        if ($attr1 !== '') {
            $query->where('q.shuxing1', 'like', '%' . $attr1 . '%');
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('q.remark', 'like', '%' . $remark . '%');
        }

        $this->applyProductFilters($query, $filters, 'p');
        $this->applyOwnerNameFilter($query, $filters, 'owner_user', 'q.owner_user_id');
    }

    public function decorateQuotationStatsItems(array $items): array
    {
        foreach ($items as &$item) {
            $metrics = $this->caseMetrics((float)($item['quantity'] ?? 0), (float)($item['inner_qty'] ?? 0), $item);
            $salesPrice = Money::format($item['sales_price'] ?? '0');
            $unitPrice = Money::format($item['unit_price'] ?? '0');
            $purchasePrice = Money::format($item['purchase_price'] ?? '0');
            $displayUnitPrice = Money::gt($salesPrice, '0') ? $salesPrice : $unitPrice;

            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员',
            );
            $item['created_by'] = $item['created_by_name'];
            $item['other_fee_amount'] = $this->formatMoney($item['other_fee_amount'] ?? '0');
            $item['discount_amount'] = $this->formatMoney($item['discount_amount'] ?? '0');
            $item['detail_total_amount'] = $this->formatMoney($item['detail_total_amount'] ?? '0');
            $item['total_amount'] = $this->formatMoney($item['detail_total_amount'] ?? '0');
            $item['final_amount'] = $this->formatMoney($item['final_amount'] ?? '0');
            $item['quantity'] = Quotation::formatNumber((float)($item['quantity'] ?? 0));
            $item['purchase_price'] = $this->formatMoney($purchasePrice);
            $item['sales_price'] = $this->formatMoney($salesPrice);
            $item['unit_price'] = $this->formatMoney($displayUnitPrice);
            $item['amount'] = $this->formatMoney($item['amount'] ?? '0');
            $item['inner_qty'] = Quotation::formatNumber((float)($item['inner_qty'] ?? 0));
            $item['length_cm'] = Quotation::formatNumber((float)($item['length_cm'] ?? 0));
            $item['width_cm'] = Quotation::formatNumber((float)($item['width_cm'] ?? 0));
            $item['height_cm'] = Quotation::formatNumber((float)($item['height_cm'] ?? 0));
            $item['volume_m3'] = Quotation::formatNumber((float)($item['volume_m3'] ?? 0));
            $item['gross_weight'] = Quotation::formatNumber((float)($item['gross_weight'] ?? 0));
            $item['net_weight'] = Quotation::formatNumber((float)($item['net_weight'] ?? 0));
            $item['case_qty'] = Quotation::formatNumber($metrics['case_qty']);
            $item['box_count'] = $item['case_qty'];
            $item['total_net_weight'] = Quotation::formatNumber($metrics['total_net_weight']);
            $item['total_gross_weight'] = Quotation::formatNumber($metrics['total_gross_weight']);
            $item['total_volume_m3'] = Quotation::formatNumber($metrics['total_volume_m3']);
        }
        unset($item);

        return $items;
    }

    public function formatMoney(mixed $amount, int $scale = 4): string
    {
        $text = rtrim(rtrim(Money::format($amount, $scale), '0'), '.');
        return $text === '' || $text === '-0' ? '0' : $text;
    }

    public function applyProductFilters(Builder $query, array $filters, string $productAlias): void
    {
        $productKeyword = trim((string)($filters['product_keyword'] ?? ''));
        if ($productKeyword !== '') {
            $query->where(function (Builder $builder) use ($productAlias, $productKeyword): void {
                $builder->where($productAlias . '.product_no', 'like', '%' . $productKeyword . '%')
                    ->orWhere($productAlias . '.sku_no', 'like', '%' . $productKeyword . '%');
            });
        }

        $productName = trim((string)($filters['product_name'] ?? ''));
        if ($productName !== '') {
            $query->where(function (Builder $builder) use ($productAlias, $productName): void {
                $builder->where($productAlias . '.name_zh', 'like', '%' . $productName . '%')
                    ->orWhere($productAlias . '.name_en', 'like', '%' . $productName . '%');
            });
        }

        $productSpec = trim((string)($filters['product_spec'] ?? ''));
        if ($productSpec !== '') {
            $query->where(function (Builder $builder) use ($productAlias, $productSpec): void {
                $builder->where($productAlias . '.spec_zh', 'like', '%' . $productSpec . '%')
                    ->orWhere($productAlias . '.spec_en', 'like', '%' . $productSpec . '%');
            });
        }

        $hsCode = trim((string)($filters['hs_code'] ?? ''));
        if ($hsCode !== '') {
            $query->where($productAlias . '.hs_code', 'like', '%' . $hsCode . '%');
        }

        $productRemark = trim((string)($filters['product_remark'] ?? ''));
        if ($productRemark !== '') {
            $query->where($productAlias . '.remark', 'like', '%' . $productRemark . '%');
        }
    }

    public function applyOwnerNameFilter(Builder $query, array $filters, string $ownerAlias, string $ownerIdColumn): void
    {
        $ownerName = trim((string)($filters['owner_name'] ?? ''));
        if ($ownerName === '') {
            return;
        }

        $matchesAdminFallback = mb_strpos('管理员', $ownerName) !== false || stripos('admin', $ownerName) !== false;
        $query->where(function (Builder $builder) use ($ownerAlias, $ownerIdColumn, $ownerName, $matchesAdminFallback): void {
            $builder->where($ownerAlias . '.nickname', 'like', '%' . $ownerName . '%')
                ->orWhere($ownerAlias . '.username', 'like', '%' . $ownerName . '%');
            if ($matchesAdminFallback) {
                $builder->orWhereNull($ownerIdColumn);
            }
        });
    }

    public function caseMetrics(float $quantity, float $innerQty, array $item): array
    {
        $caseQty = $innerQty > 0 ? round($quantity / $innerQty, 4) : 0.0;

        return [
            'case_qty' => $caseQty,
            'total_net_weight' => round($caseQty * (float)($item['net_weight'] ?? 0), 4),
            'total_gross_weight' => round($caseQty * (float)($item['gross_weight'] ?? 0), 4),
            'total_volume_m3' => round($caseQty * (float)($item['volume_m3'] ?? 0), 6),
        ];
    }

    public function applyTenantToJoin($join, string $alias, int $tenantId): void
    {
        if ($tenantId > 0) {
            $join->where($alias . '.tenant_id', '=', $tenantId);
        }
    }
}
