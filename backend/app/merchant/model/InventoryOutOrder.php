<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class InventoryOutOrder extends BaseModel
{
    protected $table = 'inventory_out_orders';

    /** 当前业务可配置的自定义属性字段。 */
    private const array CUSTOM_ATTR_KEYS = [
        'attr1',
        'attr2',
        'attr3',
        'attr4',
        'attr5',
        'attr6',
        'attr7',
        'attr8',
        'attr9',
        'attr10',
    ];

    public static function queryList(): Builder
    {
        $query = static::query()
            ->from('inventory_out_orders as ioo')
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'ioo.source_id')
                    ->where('ioo.source_type', '=', 'SALES');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'ioo.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'ioo.owner_user_id')
            ->leftJoin('users as source_owner_user', 'source_owner_user.id', '=', 'so.owner_user_id')
            ->selectRaw('ioo.id')
            ->selectRaw('ioo.out_no')
            ->selectRaw('COALESCE(w.name, "") as warehouse_name')
            ->selectRaw('ioo.out_date')
            ->selectRaw('CASE WHEN ioo.source_type = "SALES" THEN COALESCE(so.sales_no, "") ELSE "" END as source_no')
            ->selectRaw('CASE WHEN ioo.source_type = "SALES" THEN "销售出库" ELSE "其他出库" END as source_type_text')
            ->selectRaw('COALESCE(ioo.remark, "") as remark')
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as created_by_name')
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as updated_by_name')
            ->selectRaw('ioo.created_at')
            ->selectRaw('ioo.updated_at');
        TenantScope::apply($query, 'ioo.tenant_id');

        foreach (self::CUSTOM_ATTR_KEYS as $fieldKey) {
            $query->selectRaw('COALESCE(ioo.' . $fieldKey . ', "") as ' . $fieldKey);
        }

        return $query;
    }

    public static function queryLegacyBySalesOrderId(int $salesOrderId): Builder
    {
        $query = static::query()
            ->from('inventory_out_orders as io')
            ->leftJoin('sales_orders as so', function ($join): void {
                $join->on('so.id', '=', 'io.source_id')
                    ->where('io.source_type', '=', 'SALES');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'io.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'io.owner_user_id')
            ->leftJoin('users as source_owner_user', 'source_owner_user.id', '=', 'so.owner_user_id')
            ->where('io.source_type', 'SALES')
            ->where('io.source_id', $salesOrderId)
            ->orderByDesc('io.id')
            ->select([
                'io.id',
                'io.out_no',
                'io.out_date',
                'io.status',
                'io.remark',
                'io.created_at',
                'w.name as warehouse_name',
            ])
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as created_by_name');
        TenantScope::apply($query, 'io.tenant_id');

        return $query;
    }

    public static function queryLegacyItemsBySalesOrderId(int $salesOrderId): Builder
    {
        $query = static::query()
            ->from('inventory_out_orders as io')
            ->join('inventory_out_items as ioi', 'ioi.inventory_out_order_id', '=', 'io.id')
            ->leftJoin('products as p', 'p.id', '=', 'ioi.product_id')
            ->where('io.source_type', 'SALES')
            ->where('io.source_id', $salesOrderId)
            ->orderBy('io.id')
            ->orderBy('ioi.id')
            ->select([
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.spec_zh',
                'ioi.unit_code',
                'ioi.quantity',
                'ioi.remark',
            ]);
        TenantScope::apply($query, 'io.tenant_id');

        return $query;
    }
}
