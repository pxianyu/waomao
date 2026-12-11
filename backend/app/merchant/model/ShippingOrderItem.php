<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class ShippingOrderItem extends BaseModel
{
    protected $table = 'shipping_order_items';

    public static function querySalesOrderQtyAgg(int $excludeShippingOrderId = 0): Builder
    {
        $query = static::query()
            ->from('shipping_order_items as soi')
            ->join('shipping_orders as sho', 'sho.id', '=', 'soi.shipping_order_id')
            ->join('sales_order_items as so_item', 'so_item.id', '=', 'soi.sales_order_item_id')
            ->whereNull('sho.deleted_at');
        TenantScope::apply($query, 'soi.tenant_id');
        if ($excludeShippingOrderId > 0) {
            $query->where('sho.id', '<>', $excludeShippingOrderId);
        }

        return $query
            ->selectRaw('so_item.sales_order_id, COALESCE(SUM(soi.quantity), 0) as shipped_qty')
            ->groupBy('so_item.sales_order_id');
    }

    public static function shippedQtyMapBySalesItemIds(array $salesOrderItemIds, int $excludeShippingOrderId = 0): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $salesOrderItemIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $query = static::query()
            ->from('shipping_order_items as soi')
            ->join('shipping_orders as sho', 'sho.id', '=', 'soi.shipping_order_id')
            ->whereNull('sho.deleted_at')
            ->whereIn('soi.sales_order_item_id', $ids);
        TenantScope::apply($query, 'soi.tenant_id');
        if ($excludeShippingOrderId > 0) {
            $query->where('sho.id', '<>', $excludeShippingOrderId);
        }

        return $query
            ->groupBy('soi.sales_order_item_id')
            ->selectRaw('soi.sales_order_item_id, COALESCE(SUM(soi.quantity), 0) as shipped_qty')
            ->get()
            ->mapWithKeys(static fn (ShippingOrderItem $item): array => [
                (int)$item->sales_order_item_id => (float)$item->shipped_qty,
            ])
            ->toArray();
    }

    public static function currentQtyMapByShippingOrderId(int $shippingOrderId): array
    {
        if ($shippingOrderId <= 0) {
            return [];
        }

        $query = static::query();
        TenantScope::apply($query);

        return $query->where('shipping_order_id', $shippingOrderId)
            ->groupBy('sales_order_item_id')
            ->selectRaw('sales_order_item_id, COALESCE(SUM(quantity), 0) as current_qty')
            ->get()
            ->mapWithKeys(static fn (ShippingOrderItem $item): array => [
                (int)$item->sales_order_item_id => (float)$item->current_qty,
            ])
            ->toArray();
    }
}
