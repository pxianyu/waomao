<?php

declare(strict_types=1);

namespace app\merchant\repository\report;

use app\dto\PaginationDTO;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;

final class ReportShippingStatsRepository
{
    public function shippingStats(PaginationDTO $pageQuery, ?array $allowedUserIds = null, array $filters = []): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $query = PurchaseOrderItem::query()
            ->from('shipping_order_items as shi')
            ->join('shipping_orders as sho', function ($join) use ($tenantId): void {
                $join->on('sho.id', '=', 'shi.shipping_order_id');
                $this->applyTenantToJoin($join, 'sho', $tenantId);
            })
            ->join('sales_order_items as soi', function ($join) use ($tenantId): void {
                $join->on('soi.id', '=', 'shi.sales_order_item_id');
                $this->applyTenantToJoin($join, 'soi', $tenantId);
            })
            ->join('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'soi.sales_order_id');
                $this->applyTenantToJoin($join, 'so', $tenantId);
            })
            ->leftJoin('quotations as q', function ($join) use ($tenantId): void {
                $join->on('q.id', '=', 'so.quotation_id');
                $this->applyTenantToJoin($join, 'q', $tenantId);
            })
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                $this->applyTenantToJoin($join, 'p', $tenantId);
            })
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                $this->applyTenantToJoin($join, 'c', $tenantId);
            })
            ->leftJoin('service_providers as sp', function ($join) use ($tenantId): void {
                $join->on('sp.id', '=', 'sho.service_provider_id');
                $this->applyTenantToJoin($join, 'sp', $tenantId);
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'sho.owner_user_id');
                $this->applyTenantToJoin($join, 'owner_user', $tenantId);
            })
            ->leftJoin('units as pu', function ($join) use ($tenantId): void {
                $join->on('pu.unit_name', '=', 'p.package_unit');
                $this->applyTenantToJoin($join, 'pu', $tenantId);
            })
            ->whereNull('sho.deleted_at');
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        TenantScopeFilter::apply($query, 'sho.tenant_id');
        $this->applyShippingStatsFilters($query, $filters);

        $total = (int)(clone $query)->count('shi.id');
        $items = $query
            ->select([
                'shi.id',
                'sho.id as shipping_order_id',
                'so.sales_no',
                'sho.shipping_no',
                'sho.status',
                'sho.export_company',
                'sho.export_company_contact',
                'sho.export_company_phone',
                'sho.export_company_email',
                'sho.export_company_address',
                'sho.consignee_company',
                'sho.consignee_contact',
                'sho.consignee_phone',
                'sho.consignee_email',
                'sho.consignee_address',
                'sho.ship_name',
                'sho.voyage_no',
                'sho.container_no',
                'sho.seal_no',
                'sho.customs_declaration_no',
                'sho.bill_of_lading_no',
                'sho.inspection_date',
                'sho.consignment_date',
                'sho.container_loaded_at',
                'sho.actual_departure_date',
                'sho.created_at',
                'sho.updated_at',
                'sho.remark as shipping_remark',
                'q.remark as quotation_remark',
                'so.remark as sales_remark',
                'sp.name as service_provider_name',
                'sp.contact_name as service_provider_contact',
                'sp.phone as service_provider_phone',
                'sp.address as service_provider_address',
                'p.product_no',
                'p.sku_no',
                'p.pic',
                'p.name_zh',
                'p.name_en',
                'p.spec_zh',
                'p.spec_en',
                'p.remark as product_remark',
                'p.inner_qty',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'shi.quantity',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ])
            ->selectRaw("COALESCE(NULLIF(p.unit_code, ''), soi.unit_code, '') as unit_code")
            ->selectRaw("COALESCE(NULLIF(pu.unit_code, ''), p.package_unit, '') as package_unit")
            ->orderByDesc('sho.shipping_no')
            ->orderBy('shi.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->toArray();

        return [
            'items' => $this->decorateShippingStatsItems($items),
            'total' => $total,
        ];
    }

    public function applyShippingStatsFilters(Builder $query, array $filters): void
    {
        $shippingKeyword = trim((string)($filters['shipping_keyword'] ?? ''));
        if ($shippingKeyword !== '') {
            $query->where(function (Builder $builder) use ($shippingKeyword): void {
                $builder->where('so.sales_no', 'like', '%' . $shippingKeyword . '%')
                    ->orWhere('sho.shipping_no', 'like', '%' . $shippingKeyword . '%');
            });
        }

        $shippingStatus = match (trim((string)($filters['shipping_status'] ?? ''))) {
            '准备运输' => 'CREATED',
            '运输中' => 'SHIPPING',
            '已完成' => 'COMPLETED',
            '运输异常' => 'EXCEPTION',
            default => strtoupper(trim((string)($filters['shipping_status'] ?? ''))),
        };
        if ($shippingStatus !== '') {
            $query->where('sho.status', $shippingStatus);
        }

        $statusView = strtoupper(trim((string)($filters['status_view'] ?? '')));
        if ($statusView !== '' && $statusView !== 'ALL') {
            $query->where('sho.status', $statusView);
        }

        $customerKeyword = trim((string)($filters['customer_keyword'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function (Builder $builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $serviceProviderKeyword = trim((string)($filters['service_provider_keyword'] ?? ''));
        if ($serviceProviderKeyword !== '') {
            $query->where(function (Builder $builder) use ($serviceProviderKeyword): void {
                $builder->where('sp.name', 'like', '%' . $serviceProviderKeyword . '%')
                    ->orWhere('sp.contact_name', 'like', '%' . $serviceProviderKeyword . '%')
                    ->orWhere('sp.phone', 'like', '%' . $serviceProviderKeyword . '%')
                    ->orWhere('sp.address', 'like', '%' . $serviceProviderKeyword . '%');
            });
        }

        $consigneeKeyword = trim((string)($filters['consignee_keyword'] ?? ''));
        if ($consigneeKeyword !== '') {
            $query->where(function (Builder $builder) use ($consigneeKeyword): void {
                $builder->where('sho.consignee_company', 'like', '%' . $consigneeKeyword . '%')
                    ->orWhere('sho.consignee_contact', 'like', '%' . $consigneeKeyword . '%')
                    ->orWhere('sho.consignee_phone', 'like', '%' . $consigneeKeyword . '%')
                    ->orWhere('sho.consignee_email', 'like', '%' . $consigneeKeyword . '%')
                    ->orWhere('sho.consignee_address', 'like', '%' . $consigneeKeyword . '%');
            });
        }

        $vesselKeyword = trim((string)($filters['vessel_keyword'] ?? ''));
        if ($vesselKeyword !== '') {
            $query->where(function (Builder $builder) use ($vesselKeyword): void {
                $builder->where('sho.ship_name', 'like', '%' . $vesselKeyword . '%')
                    ->orWhere('sho.voyage_no', 'like', '%' . $vesselKeyword . '%')
                    ->orWhere('sho.container_no', 'like', '%' . $vesselKeyword . '%')
                    ->orWhere('sho.seal_no', 'like', '%' . $vesselKeyword . '%');
            });
        }

        $billKeyword = trim((string)($filters['bill_keyword'] ?? ''));
        if ($billKeyword !== '') {
            $query->where(function (Builder $builder) use ($billKeyword): void {
                $builder->where('sho.customs_declaration_no', 'like', '%' . $billKeyword . '%')
                    ->orWhere('sho.bill_of_lading_no', 'like', '%' . $billKeyword . '%');
            });
        }

        $containerLoadedAt = trim((string)($filters['container_loaded_at'] ?? ''));
        if ($containerLoadedAt !== '') {
            $query->whereDate('sho.container_loaded_at', $containerLoadedAt);
        }

        $actualDepartureDate = trim((string)($filters['actual_departure_date'] ?? ''));
        if ($actualDepartureDate !== '') {
            $query->whereDate('sho.actual_departure_date', $actualDepartureDate);
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where(function (Builder $builder) use ($remark): void {
                $builder->where('q.remark', 'like', '%' . $remark . '%')
                    ->orWhere('so.remark', 'like', '%' . $remark . '%')
                    ->orWhere('sho.remark', 'like', '%' . $remark . '%');
            });
        }

        $this->applyProductFilters($query, $filters, 'p');
    }

    public function decorateShippingStatsItems(array $items): array
    {
        foreach ($items as &$item) {
            $metrics = $this->caseMetrics((float)($item['quantity'] ?? 0), (float)($item['inner_qty'] ?? 0), $item);
            $displayName = SalesOrder::displayName(
                (string)($item['owner_nickname'] ?? ''),
                (string)($item['owner_username'] ?? ''),
                '管理员',
            );
            $item['status_text'] = ShippingOrder::shippingOrderStatusText((string)($item['status'] ?? ''));
            $item['status'] = $item['status_text'];
            $item['created_by_name'] = $displayName;
            $item['updated_by_name'] = $displayName;
            $item['quantity'] = SalesOrder::formatNumber((float)($item['quantity'] ?? 0));
            $item['inner_qty'] = SalesOrder::formatNumber((float)($item['inner_qty'] ?? 0));
            $item['volume_m3'] = SalesOrder::formatNumber((float)($item['volume_m3'] ?? 0));
            $item['gross_weight'] = SalesOrder::formatNumber((float)($item['gross_weight'] ?? 0));
            $item['net_weight'] = SalesOrder::formatNumber((float)($item['net_weight'] ?? 0));
            $item['case_qty'] = SalesOrder::formatNumber($metrics['case_qty']);
            $item['box_count'] = $item['case_qty'];
            $item['total_net_weight'] = SalesOrder::formatNumber($metrics['total_net_weight']);
            $item['total_gross_weight'] = SalesOrder::formatNumber($metrics['total_gross_weight']);
            $item['total_volume_m3'] = SalesOrder::formatNumber($metrics['total_volume_m3']);
            $item['remark'] = trim((string)($item['quotation_remark'] ?? '')) !== ''
                ? (string)$item['quotation_remark']
                : (trim((string)($item['sales_remark'] ?? '')) !== '' ? (string)$item['sales_remark'] : (string)($item['shipping_remark'] ?? ''));
        }
        unset($item);

        return $items;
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
