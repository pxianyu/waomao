<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class Supplier extends BaseModel
{
    protected $table = 'suppliers';

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('suppliers as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryLegacyDetail(int $supplierId): Builder
    {
        return static::queryNotDeleted('s')
            ->where('s.id', $supplierId)
            ->select([
                's.*',
            ])
            ->selectRaw("'' as updated_nickname")
            ->selectRaw("'' as updated_username");
    }

    public static function queryLegacyProducts(int $supplierId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('product_supplier_rel as rel')
            ->join('products as p', 'p.id', '=', 'rel.product_id')
            ->leftJoin('users as u', function ($join) use ($tenantId): void {
                $join->on('u.id', '=', 'p.updated_by');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->where('rel.supplier_id', $supplierId)
            ->whereNull('p.deleted_at')
            ->orderByDesc('rel.id');
        TenantScope::apply($query, 'rel.tenant_id');
        TenantScope::apply($query, 'p.tenant_id');

        Product::applySystemHiddenFilter($query, 'p');

        return $query->select([
            'p.product_no',
            'p.sku_no',
            'p.name_zh',
            'p.name_en',
            'p.spec_zh',
            'p.spec_en',
            'p.pic',
            'rel.purchase_price',
            'rel.currency_code',
            'rel.min_order_qty',
            'p.updated_at',
            'u.nickname as updated_nickname',
            'u.username as updated_username',
        ]);
    }

    public static function queryLegacyPurchaseOrders(int $supplierId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $itemAgg = PurchaseOrderItem::query()
            ->selectRaw('purchase_order_id, SUM(quantity) as total_qty, COUNT(*) as item_count')
            ->groupBy('purchase_order_id');
        TenantScope::apply($itemAgg);

        return PurchaseOrder::queryNotDeleted('po')
            ->leftJoin('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'po.sales_order_id');
                if ($tenantId > 0) {
                    $join->where('so.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as u', function ($join) use ($tenantId): void {
                $join->on('u.id', '=', 'po.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoinSub($itemAgg, 'poi', 'poi.purchase_order_id', '=', 'po.id')
            ->where('po.supplier_id', $supplierId)
            ->orderByDesc('po.id')
            ->select([
                'po.purchase_no',
                'po.sales_order_id',
                'po.purchase_status_code',
                'po.order_date',
                'po.total_amount',
                'po.paid_amount',
                'po.created_at',
                'so.sales_no',
                'u.nickname as owner_nickname',
                'u.username as owner_username',
                'poi.total_qty',
                'poi.item_count',
            ]);
    }
}
