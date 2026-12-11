<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class InventoryInItem extends BaseModel
{
    protected $table = 'inventory_in_items';

    public static function queryLegacyStockInboundDetailList(): Builder
    {
        $query = static::query()
            ->from('inventory_in_items as iii')
            ->join('inventory_in_orders as iio', 'iio.id', '=', 'iii.inventory_in_order_id')
            ->leftJoin('purchase_orders as po', function ($join): void {
                $join->on('po.id', '=', 'iio.source_id')
                    ->where('iio.source_type', '=', 'PURCHASE');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'iio.warehouse_id')
            ->leftJoin('products as p', 'p.id', '=', 'iii.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'iio.owner_user_id')
            ->leftJoin('users as source_owner_user', 'source_owner_user.id', '=', 'po.owner_user_id')
            ->leftJoin('units as unit', 'unit.unit_code', '=', 'iii.unit_code')
            ->orderByDesc('iio.in_no')
            ->orderBy('iii.id');
        TenantScope::apply($query, 'iii.tenant_id');

        return $query
            ->selectRaw('iii.id')
            ->selectRaw('iio.in_no')
            ->selectRaw('COALESCE(w.name, "") as warehouse_name')
            ->selectRaw('iio.in_date')
            ->selectRaw('CASE WHEN iio.source_type = "PURCHASE" THEN COALESCE(po.purchase_no, "") ELSE "" END as source_no')
            ->selectRaw('CASE WHEN iio.source_type = "PURCHASE" THEN "采购入库" ELSE "其他入库" END as source_type_text')
            ->selectRaw('COALESCE(iio.remark, "") as order_remark')
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as created_by_name')
            ->selectRaw('iio.created_at')
            ->selectRaw('COALESCE(p.product_no, "") as product_no')
            ->selectRaw('COALESCE(p.sku_no, "") as sku_no')
            ->selectRaw('COALESCE(p.name_zh, "") as name_zh')
            ->selectRaw('COALESCE(unit.unit_name, iii.unit_code, "") as unit_name')
            ->selectRaw('iii.quantity')
            ->selectRaw('COALESCE(iii.remark, "") as item_remark');
    }

    public static function queryLegacyByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        $query = static::query()
            ->from('inventory_in_orders as io')
            ->join('inventory_in_items as iii', 'iii.inventory_in_order_id', '=', 'io.id')
            ->leftJoin('products as p', 'p.id', '=', 'iii.product_id')
            ->where('io.source_type', 'PURCHASE')
            ->where('io.source_id', $purchaseOrderId)
            ->orderBy('io.id')
            ->orderBy('iii.id');
        TenantScope::apply($query, 'iii.tenant_id');

        return $query
            ->select([
                'io.in_no',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.spec_zh',
                'iii.unit_code',
                'iii.quantity',
                'iii.remark',
                'iii.created_at',
            ]);
    }
}
