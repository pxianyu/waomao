<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;

final class ReportPurchaseStatsRepository
{
    /** 系统内部客户的备注标识，用于排除普通业务查询。 */
    private const string SYSTEM_HIDDEN_CUSTOMER_REMARK = 'finance parity hidden customer';

    public function purchaseStats(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $query = PurchaseOrderItem::query()
            ->from('purchase_order_items as poi')
            ->join('purchase_orders as po', function ($join) use ($tenantId): void {
                $join->on('po.id', '=', 'poi.purchase_order_id');
                $this->applyTenantToJoin($join, 'po', $tenantId);
            })
            ->leftJoin('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'po.sales_order_id');
                $this->applyTenantToJoin($join, 'so', $tenantId);
            })
            ->leftJoin('customers as hidden_customer', function ($join) use ($tenantId): void {
                $join->on('hidden_customer.id', '=', 'so.customer_id');
                $this->applyTenantToJoin($join, 'hidden_customer', $tenantId);
            })
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'poi.product_id');
                $this->applyTenantToJoin($join, 'p', $tenantId);
            })
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                $this->applyTenantToJoin($join, 's', $tenantId);
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'po.owner_user_id');
                $this->applyTenantToJoin($join, 'owner_user', $tenantId);
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'p.unit_code');
                $this->applyTenantToJoin($join, 'u', $tenantId);
            })
            ->whereNull('po.deleted_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('hidden_customer.remark')
                    ->orWhere('hidden_customer.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            });
        DataScopeFilter::apply($query, $allowedUserIds, 'po.owner_user_id');
        TenantScopeFilter::apply($query, 'po.tenant_id');
        $this->applyPurchaseStatsFilters($query, $filters);

        $total = (int)(clone $query)->count('poi.id');
        $items = $query
            ->select([
                'poi.id as id',
                'po.id as purchase_order_id',
                'po.purchase_no',
                'po.order_date',
                'po.purchase_status_code',
                'po.total_amount',
                'po.paid_amount',
                'po.other_fee_amount',
                'po.expected_delivery_date',
                'po.discount_amount',
                'po.remark',
                'po.created_at',
                's.name as supplier_name',
                'poi.unit_price',
                'poi.quantity',
                'poi.amount',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.spec_zh',
                'p.spec_en',
                'p.purchase_price',
                'p.package_unit',
                'p.inner_qty',
                'p.length_cm',
                'p.width_cm',
                'p.height_cm',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->selectRaw("COALESCE(u.unit_name, p.unit_code, poi.unit_code, '') as unit_code")
            ->orderByDesc('po.id')
            ->orderBy('p.product_no')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return [
            'items' => $this->decoratePurchaseStatsItems($items),
            'total' => $total,
        ];
    }

    public function applyPurchaseStatsFilters(Builder $query, array $filters): void
    {
        $purchaseNo = trim((string)($filters['purchase_no'] ?? ''));
        if ($purchaseNo !== '') {
            $query->where('po.purchase_no', 'like', '%' . $purchaseNo . '%');
        }

        $orderDate = trim((string)($filters['order_date'] ?? ''));
        if ($orderDate !== '') {
            $query->where('po.order_date', 'like', $orderDate . '%');
        }

        $supplierKeyword = trim((string)($filters['supplier_keyword'] ?? ''));
        if ($supplierKeyword !== '') {
            $query->where(function (Builder $builder) use ($supplierKeyword): void {
                $builder->where('s.supplier_no', 'like', '%' . $supplierKeyword . '%')
                    ->orWhere('s.name', 'like', '%' . $supplierKeyword . '%');
            });
        }

        $orderStatus = trim((string)($filters['order_status'] ?? ''));
        if ($orderStatus !== '') {
            $query->where('po.purchase_status_code', 'like', '%' . $orderStatus . '%');
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('po.remark', 'like', '%' . $remark . '%');
        }

        $this->applyProductFilters($query, $filters, 'p');
        $this->applyOwnerNameFilter($query, $filters, 'owner_user', 'po.owner_user_id');
    }

    public function decoratePurchaseStatsItems(array $items): array
    {
        foreach ($items as &$item) {
            $quantity = (float)($item['quantity'] ?? 0);
            $innerQty = (float)($item['inner_qty'] ?? 0);
            $caseQty = $this->purchaseStatsCaseQty($quantity, $innerQty);
            $purchasePrice = Money::format($item['purchase_price'] ?? '0');
            $unitPrice = Money::format($item['unit_price'] ?? '0');
            $displayUnitPrice = Money::gt($purchasePrice, '0') ? $purchasePrice : $unitPrice;
            $displayAmount = Money::mul($displayUnitPrice, (string)$quantity);

            $item['purchase_status_code'] = PurchaseOrder::purchaseStatusText((string)($item['purchase_status_code'] ?? ''));
            $item['payment_status_text'] = $this->purchaseStatsPaymentStatusText(
                Money::format($item['paid_amount'] ?? '0'),
                Money::format($item['total_amount'] ?? '0'),
            );
            $item['total_amount'] = $this->formatMoney($item['total_amount'] ?? '0');
            $item['other_fee_amount'] = $this->formatMoney($item['other_fee_amount'] ?? '0');
            $item['discount_amount'] = $this->formatMoney($item['discount_amount'] ?? '0');
            $item['detail_total_amount'] = $item['total_amount'];
            $item['purchase_price'] = $this->formatMoney($purchasePrice);
            $item['unit_price'] = $this->formatMoney($displayUnitPrice);
            $item['quantity'] = PurchaseOrder::formatNumber($quantity);
            $item['amount'] = $this->formatMoney($displayAmount);
            $item['inner_qty'] = PurchaseOrder::formatNumber($innerQty);
            $item['length_cm'] = PurchaseOrder::formatNumber((float)($item['length_cm'] ?? 0));
            $item['width_cm'] = PurchaseOrder::formatNumber((float)($item['width_cm'] ?? 0));
            $item['height_cm'] = PurchaseOrder::formatNumber((float)($item['height_cm'] ?? 0));
            $item['volume_m3'] = PurchaseOrder::formatNumber((float)($item['volume_m3'] ?? 0));
            $item['gross_weight'] = PurchaseOrder::formatNumber((float)($item['gross_weight'] ?? 0));
            $item['net_weight'] = PurchaseOrder::formatNumber((float)($item['net_weight'] ?? 0));
            $item['created_by_name'] = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员',
            );
            $item['unit_code'] = trim((string)($item['unit_code'] ?? ''));
            $item['case_qty'] = PurchaseOrder::formatNumber($caseQty);
            $item['total_net_weight'] = PurchaseOrder::formatNumber($caseQty * (float)($item['net_weight'] ?? 0));
            $item['total_gross_weight'] = PurchaseOrder::formatNumber($caseQty * (float)($item['gross_weight'] ?? 0));
        }
        unset($item);

        return $items;
    }

    public function purchaseStatsCaseQty(float $quantity, float $innerQty): float
    {
        if ($innerQty <= 0) {
            return 0.0;
        }

        return round($quantity / $innerQty, 4);
    }

    public function purchaseStatsPaymentStatusText(string $paidAmount, string $totalAmount): string
    {
        if (!Money::gt($paidAmount, '0')) {
            return '未付款';
        }
        if (Money::gt($totalAmount, '0') && Money::cmp($paidAmount, $totalAmount) >= 0) {
            return '已付尾款';
        }

        return '付预付款';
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

    public function applyTenantToJoin($join, string $alias, int $tenantId): void
    {
        if ($tenantId > 0) {
            $join->where($alias . '.tenant_id', '=', $tenantId);
        }
    }
}
