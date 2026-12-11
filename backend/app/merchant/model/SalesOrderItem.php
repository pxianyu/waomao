<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use app\merchant\support\TenantScope;

class SalesOrderItem extends BaseModel
{
    protected $table = 'sales_order_items';

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public static function queryBySalesOrderId(int $salesOrderId): Builder
    {
        $query = static::query();
        TenantScope::apply($query);
        return $query->where('sales_order_id', $salesOrderId);
    }

    public static function queryLegacyProductsBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('sales_order_items as soi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'soi.unit_code');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as pu', function ($join) use ($tenantId): void {
                $join->on('pu.unit_code', '=', 'p.unit_code');
                if ($tenantId > 0) {
                    $join->where('pu.tenant_id', '=', $tenantId);
                }
            })
            ->where('soi.sales_order_id', $salesOrderId)
            ->orderBy('soi.id');
        TenantScope::apply($query, 'soi.tenant_id');

        return $query
            ->select([
                'soi.id as sales_order_item_id',
                'soi.product_id',
                'soi.quantity',
                'soi.shipped_qty',
                'soi.unit_code',
                'soi.unit_price',
                'soi.amount',
                'soi.package_unit',
                'soi.inner_qty',
                'soi.length_cm',
                'soi.width_cm',
                'soi.height_cm',
                'soi.volume_m3',
                'soi.gross_weight',
                'soi.net_weight',
                'soi.box_count',
                'soi.total_net_weight',
                'soi.total_gross_weight',
                'soi.total_volume_m3',
                'soi.inventory_qty',
                'soi.remark',
                'p.purchase_price',
                'p.sales_price',
            ])
            ->selectRaw("COALESCE(NULLIF(soi.product_no, ''), p.product_no, '') as product_no")
            ->selectRaw("COALESCE(NULLIF(soi.sku_no, ''), p.sku_no, '') as sku_no")
            ->selectRaw("COALESCE(NULLIF(soi.name_zh, ''), p.name_zh, '') as name_zh")
            ->selectRaw("COALESCE(NULLIF(soi.name_en, ''), p.name_en, '') as name_en")
            ->selectRaw("COALESCE(NULLIF(soi.spec_zh, ''), p.spec_zh, '') as spec_zh")
            ->selectRaw("COALESCE(NULLIF(soi.spec_en, ''), p.spec_en, '') as spec_en")
            ->selectRaw("COALESCE(NULLIF(soi.hs_code, ''), p.hs_code, '') as hs_code")
            ->selectRaw("COALESCE(NULLIF(soi.pic, ''), p.pic, '') as pic")
            ->selectRaw("COALESCE(NULLIF(soi.unit_name, ''), pu.unit_name, u.unit_name, soi.unit_code, '') as unit_name")
            ->selectRaw("COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '') as package_unit")
            ->selectRaw(
                "COALESCE((SELECT ux.unit_code FROM units as ux WHERE ux.unit_name = COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '') AND (? <= 0 OR ux.tenant_id = ?) LIMIT 1), COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '')) as package_unit_code",
                [$tenantId, $tenantId]
            )
            ->selectRaw('COALESCE(NULLIF(soi.inner_qty, 0), p.inner_qty, 0) as inner_qty')
            ->selectRaw('COALESCE(NULLIF(soi.length_cm, 0), p.length_cm, 0) as length_cm')
            ->selectRaw('COALESCE(NULLIF(soi.width_cm, 0), p.width_cm, 0) as width_cm')
            ->selectRaw('COALESCE(NULLIF(soi.height_cm, 0), p.height_cm, 0) as height_cm')
            ->selectRaw('COALESCE(NULLIF(soi.volume_m3, 0), p.volume_m3, 0) as volume_m3')
            ->selectRaw('COALESCE(NULLIF(soi.gross_weight, 0), p.gross_weight, 0) as gross_weight')
            ->selectRaw('COALESCE(NULLIF(soi.net_weight, 0), p.net_weight, 0) as net_weight')
            ->selectRaw('COALESCE(NULLIF(soi.box_count, 0), 0) as box_count')
            ->selectRaw('COALESCE(NULLIF(soi.total_net_weight, 0), 0) as total_net_weight')
            ->selectRaw('COALESCE(NULLIF(soi.total_gross_weight, 0), 0) as total_gross_weight')
            ->selectRaw('COALESCE(NULLIF(soi.total_volume_m3, 0), 0) as total_volume_m3')
            ->selectRaw('COALESCE(NULLIF(soi.inventory_qty, 0), 0) as inventory_qty');
    }

    public static function queryShippingFormRowsBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('sales_order_items as soi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('soi.sales_order_id', $salesOrderId)
            ->orderBy('soi.id');
        TenantScope::apply($query, 'soi.tenant_id');

        return $query
            ->select([
                'soi.id as sales_order_item_id',
                'soi.sales_order_id',
                'soi.product_id',
                'soi.quantity as order_qty',
                'soi.unit_code',
                'soi.unit_price',
                'soi.amount',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.spec_zh',
                'p.pic',
            ])
            ->selectRaw("COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '') as package_unit")
            ->selectRaw(
                "COALESCE((SELECT u.unit_code FROM units as u WHERE u.unit_name = COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '') AND (? <= 0 OR u.tenant_id = ?) LIMIT 1), COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '')) as package_unit_code",
                [$tenantId, $tenantId]
            )
            ->selectRaw('COALESCE(NULLIF(soi.inner_qty, 0), p.inner_qty, 0) as inner_qty')
            ->selectRaw('COALESCE(NULLIF(soi.volume_m3, 0), p.volume_m3, 0) as volume_m3')
            ->selectRaw('COALESCE(NULLIF(soi.gross_weight, 0), p.gross_weight, 0) as gross_weight')
            ->selectRaw('COALESCE(NULLIF(soi.net_weight, 0), p.net_weight, 0) as net_weight')
            ->selectRaw("COALESCE(NULLIF(soi.remark, ''), p.remark, '') as remark");
    }

    public static function queryPurchaseFormRowsBySalesOrderId(int $salesOrderId, int $supplierId = 0): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('sales_order_items as soi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'soi.unit_code');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as pu', function ($join) use ($tenantId): void {
                $join->on('pu.unit_code', '=', 'p.unit_code');
                if ($tenantId > 0) {
                    $join->where('pu.tenant_id', '=', $tenantId);
                }
            })
            ->where('soi.sales_order_id', $salesOrderId)
            ->orderBy('soi.id')
            ->select([
                'soi.id as sales_order_item_id',
                'soi.product_id',
                'soi.quantity as order_qty',
                'soi.unit_code',
                'soi.unit_price',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.pic',
                'p.purchase_price',
            ])
            ->selectRaw("COALESCE(NULLIF(soi.unit_name, ''), pu.unit_name, u.unit_name, '') as unit_name")
            ->selectRaw('COALESCE(NULLIF(soi.inventory_qty, 0), 0) as inventory_qty')
            ->selectRaw("COALESCE(NULLIF(soi.package_unit, ''), p.package_unit, '') as package_unit")
            ->selectRaw('COALESCE(NULLIF(soi.inner_qty, 0), p.inner_qty, 0) as inner_qty')
            ->selectRaw('COALESCE(NULLIF(soi.length_cm, 0), p.length_cm, 0) as length_cm')
            ->selectRaw('COALESCE(NULLIF(soi.width_cm, 0), p.width_cm, 0) as width_cm')
            ->selectRaw('COALESCE(NULLIF(soi.height_cm, 0), p.height_cm, 0) as height_cm')
            ->selectRaw('COALESCE(NULLIF(soi.volume_m3, 0), p.volume_m3, 0) as volume_m3')
            ->selectRaw('COALESCE(NULLIF(soi.gross_weight, 0), p.gross_weight, 0) as gross_weight')
            ->selectRaw('COALESCE(NULLIF(soi.net_weight, 0), p.net_weight, 0) as net_weight')
            ->selectRaw("'' as supplier_sku");
        TenantScope::apply($query, 'soi.tenant_id');

        if ($supplierId <= 0) {
            return $query;
        }

        return $query->whereExists(function (QueryBuilder $builder) use ($supplierId, $tenantId): void {
            $builder->selectRaw('1')
                ->from('product_supplier_rel as psr')
                ->whereColumn('psr.product_id', 'soi.product_id')
                ->where('psr.supplier_id', $supplierId);
            if ($tenantId > 0) {
                $builder->where('psr.tenant_id', $tenantId);
            }
        });
    }

    public static function totalQtyBySalesOrderId(int $salesOrderId): float
    {
        return (float)(static::queryBySalesOrderId($salesOrderId)->sum('quantity') ?? 0);
    }
}
