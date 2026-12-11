<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class InventoryInOrder extends BaseModel
{
    protected $table = 'inventory_in_orders';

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
            ->from('inventory_in_orders as iio')
            ->leftJoin('purchase_orders as po', function ($join): void {
                $join->on('po.id', '=', 'iio.source_id')
                    ->where('iio.source_type', '=', 'PURCHASE');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'iio.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'iio.owner_user_id')
            ->leftJoin('users as source_owner_user', 'source_owner_user.id', '=', 'po.owner_user_id')
            ->selectRaw('iio.id')
            ->selectRaw('iio.in_no')
            ->selectRaw('COALESCE(w.name, "") as warehouse_name')
            ->selectRaw('iio.in_date')
            ->selectRaw('CASE WHEN iio.source_type = "PURCHASE" THEN COALESCE(po.purchase_no, "") ELSE "" END as source_no')
            ->selectRaw('CASE WHEN iio.source_type = "PURCHASE" THEN "采购入库" ELSE "其他入库" END as source_type_text')
            ->selectRaw('COALESCE(iio.remark, "") as remark')
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as created_by_name')
            ->selectRaw('COALESCE(u.nickname, u.username, source_owner_user.nickname, source_owner_user.username, "") as updated_by_name')
            ->selectRaw('iio.created_at')
            ->selectRaw('iio.updated_at');
        TenantScope::apply($query, 'iio.tenant_id');

        foreach (self::CUSTOM_ATTR_KEYS as $fieldKey) {
            $query->selectRaw('COALESCE(iio.' . $fieldKey . ', "") as ' . $fieldKey);
        }

        return $query;
    }

    public static function queryLegacyByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        $query = static::query()
            ->from('inventory_in_orders as io')
            ->leftJoin('purchase_orders as po', function ($join): void {
                $join->on('po.id', '=', 'io.source_id')
                    ->where('io.source_type', '=', 'PURCHASE');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'io.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'io.owner_user_id')
            ->leftJoin('users as source_owner_user', 'source_owner_user.id', '=', 'po.owner_user_id')
            ->where('io.source_type', 'PURCHASE')
            ->where('io.source_id', $purchaseOrderId)
            ->orderByDesc('io.id')
            ->select([
                'io.id',
                'io.in_no',
                'io.in_date',
                'io.status',
                'io.remark',
                'po.purchase_no as source_no',
                'w.name as warehouse_name',
                'io.created_at',
            ])
            ->selectRaw('COALESCE(u.nickname, source_owner_user.nickname, "") as owner_nickname')
            ->selectRaw('COALESCE(u.username, source_owner_user.username, "") as owner_username');
        TenantScope::apply($query, 'io.tenant_id');

        return $query;
    }
}
