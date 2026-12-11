<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class PurchaseOrderItem extends BaseModel
{
    protected $table = 'purchase_order_items';

    public static function queryByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        $query = static::query();
        TenantScope::apply($query);
        return $query->where('purchase_order_id', $purchaseOrderId);
    }

    public static function queryLegacyProductsByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('purchase_order_items as poi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'poi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('poi.purchase_order_id', $purchaseOrderId)
            ->orderBy('poi.id');
        TenantScope::apply($query, 'poi.tenant_id');

        return $query
            ->select([
                'poi.quantity',
                'poi.received_qty',
                'poi.unit_code',
                'poi.unit_price',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.spec_zh',
            ]);
    }

    public static function queryLegacyDetailRowsByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('purchase_order_items as poi')
            ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'poi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'poi.unit_code');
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
            ->leftJoin('product_supplier_rel as psr', function ($join) use ($tenantId): void {
                $join->on('psr.product_id', '=', 'poi.product_id')
                    ->on('psr.supplier_id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('psr.tenant_id', '=', $tenantId);
                }
            })
            ->where('poi.purchase_order_id', $purchaseOrderId)
            ->orderBy('poi.id');
        TenantScope::apply($query, 'poi.tenant_id');

        return $query
            ->select([
                'poi.id',
                'poi.product_id',
                'poi.quantity',
                'poi.received_qty',
                'poi.unit_code',
                'poi.unit_price',
                'poi.amount',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.spec_zh',
                'p.spec_en',
                'p.pic',
                'p.purchase_price',
                'p.package_unit',
                'p.inner_qty',
                'p.length_cm',
                'p.width_cm',
                'p.height_cm',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'psr.purchase_price as supplier_price',
                'psr.min_order_qty',
            ])
            ->selectRaw("COALESCE(pu.unit_name, u.unit_name, '') as unit_name")
            ->selectRaw("'' as supplier_sku")
            ->selectRaw('poi.quantity as order_qty')
            ->selectRaw('0 as purchased_qty')
            ->selectRaw('poi.quantity as current_purchase_qty');
    }

    public static function totalQtyByPurchaseOrderId(int $purchaseOrderId): float
    {
        return (float)(static::queryByPurchaseOrderId($purchaseOrderId)->sum('quantity') ?? 0);
    }
}
