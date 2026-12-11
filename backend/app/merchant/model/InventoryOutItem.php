<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class InventoryOutItem extends BaseModel
{
    protected $table = 'inventory_out_items';

    public static function queryLegacyStockOutboundDetailList(): Builder
    {
        $query = static::query()
            ->from('inventory_out_items as ioi')
            ->join('inventory_out_orders as ioo', 'ioo.id', '=', 'ioi.inventory_out_order_id')
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'ioo.source_id')
                    ->where('ioo.source_type', '=', 'SALES');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'ioo.warehouse_id')
            ->leftJoin('products as p', 'p.id', '=', 'ioi.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'ioo.owner_user_id')
            ->leftJoin('users as source_owner_user', 'source_owner_user.id', '=', 'so.owner_user_id')
            ->leftJoin('units as unit', 'unit.unit_code', '=', 'ioi.unit_code')
            ->orderByDesc('ioo.out_date')
            ->orderByDesc('ioo.id')
            ->orderBy('ioi.id');
        TenantScope::apply($query, 'ioi.tenant_id');

        return $query
            ->selectRaw('ioi.id')
            ->selectRaw('ioo.out_no')
            ->selectRaw('COALESCE(w.name, "") as warehouse_name')
            ->selectRaw('ioo.out_date')
            ->selectRaw('COALESCE(so.sales_no, CONCAT(ioo.source_type, "#", ioo.source_id)) as source_no')
            ->selectRaw('CASE WHEN ioo.source_type = "SALES" THEN "销售出库" ELSE "其他出库" END as source_type_text')
            ->selectRaw('COALESCE(ioo.remark, "") as order_remark')
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as created_by_name')
            ->selectRaw('ioo.created_at')
            ->selectRaw('COALESCE(p.product_no, "") as product_no')
            ->selectRaw('COALESCE(p.sku_no, "") as sku_no')
            ->selectRaw('COALESCE(p.name_zh, "") as name_zh')
            ->selectRaw('COALESCE(unit.unit_name, ioi.unit_code, "") as unit_name')
            ->selectRaw('COALESCE(p.spec_zh, "") as spec_zh')
            ->selectRaw('ioi.quantity')
            ->selectRaw('COALESCE(ioi.remark, "") as item_remark');
    }
}
