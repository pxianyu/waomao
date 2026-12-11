<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\support\TenantScope;

class ShippingOrder extends BaseModel
{
    /** 系统内部客户的备注标识，用于排除普通业务查询。 */
    private const string SYSTEM_HIDDEN_CUSTOMER_REMARK = 'finance parity hidden customer';

    protected $table = 'shipping_orders';

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function serviceProvider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShippingOrderItem::class, 'shipping_order_id');
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('shipping_orders as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryWithItemCount(): Builder
    {
        return static::queryNotDeleted()->withCount('items');
    }

    public static function queryPendingSalesOrderPage(array $filters = [], ?array $allowedUserIds = null): Builder
    {
        $salesItemAgg = SalesOrderItem::query()
            ->from('sales_order_items as soi')
            ->selectRaw('soi.sales_order_id, COALESCE(SUM(soi.quantity), 0) as total_qty, COUNT(soi.id) as item_count')
            ->groupBy('soi.sales_order_id');
        $purchaseAgg = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        $shippingOrderAgg = static::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        $shippingAgg = ShippingOrderItem::querySalesOrderQtyAgg();

        $query = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'so.owner_user_id')
            ->leftJoinSub($salesItemAgg, 'si', 'si.sales_order_id', '=', 'so.id')
            ->leftJoinSub($purchaseAgg, 'po', 'po.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingOrderAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'shi', 'shi.sales_order_id', '=', 'so.id')
            ->whereNotIn('so.shipping_status', ['SHIPPING', 'SHIPPED'])
            ->whereRaw('COALESCE(si.total_qty, 0) > COALESCE(shi.shipped_qty, 0)')
            ->where(function (Builder $builder): void {
                $builder->whereNull('c.remark')
                    ->orWhere('c.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            });

        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        static::applyPendingSalesOrderFilters($query, $filters);

        return $query;
    }

    public static function queryListPage(array $filters = [], ?array $allowedUserIds = null): Builder
    {
        $itemAgg = static::queryItemAgg();
        $query = static::queryNotDeleted('sho')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'sho.sales_order_id')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'sho.owner_user_id')
            ->leftJoin('service_providers as sp', 'sp.id', '=', 'sho.service_provider_id')
            ->leftJoinSub($itemAgg, 'agg', 'agg.shipping_order_id', '=', 'sho.id')
            ->whereRaw('COALESCE(agg.total_qty, 0) > 0');

        DataScopeFilter::apply($query, $allowedUserIds, 'sho.owner_user_id');
        static::applyListFilters($query, $filters);

        return $query;
    }

    public static function queryLegacyBySalesOrderId(int $salesOrderId): Builder
    {
        return static::queryNotDeleted('sho')
            ->leftJoin('service_providers as sp', 'sp.id', '=', 'sho.service_provider_id')
            ->leftJoin('users as owner_user', 'owner_user.id', '=', 'sho.owner_user_id')
            ->where('sho.sales_order_id', $salesOrderId)
            ->orderByDesc('sho.created_at')
            ->orderByDesc('sho.id')
            ->select([
                'sho.id',
                'sho.shipping_no',
                'sho.status',
                'sho.order_date',
                'sho.transport_mode_code',
                'sho.remark',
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
                'sp.name as service_provider_type_name',
                'sp.provider_no as service_provider_no',
                'sp.name as service_provider_name',
                'sp.contact_name as service_provider_contact',
                'sp.phone as service_provider_phone',
                'sp.address as service_provider_address',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ]);
    }

    public static function queryLegacyItemsBySalesOrderId(int $salesOrderId): Builder
    {
        return static::queryNotDeleted('sho')
            ->join('shipping_order_items as soi', 'soi.shipping_order_id', '=', 'sho.id')
            ->join('sales_order_items as soi2', 'soi2.id', '=', 'soi.sales_order_item_id')
            ->leftJoin('products as p', 'p.id', '=', 'soi2.product_id')
            ->where('sho.sales_order_id', $salesOrderId)
            ->orderBy('sho.id')
            ->orderByDesc('soi.id')
            ->select([
                'sho.shipping_no',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'soi2.unit_code',
                'soi.quantity',
                'p.pic',
                'soi2.package_unit',
                'soi2.inner_qty',
                'soi2.volume_m3',
                'soi2.gross_weight',
                'soi2.net_weight',
                'soi2.box_count',
                'soi2.total_net_weight',
                'soi2.total_gross_weight',
                'soi2.total_volume_m3',
                'soi2.remark',
            ]);
    }

    public static function shippingOrderStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'CREATED' => '准备运输',
            'SHIPPING' => '运输中',
            'COMPLETED' => '已完成',
            'EXCEPTION' => '运输异常',
            default => $status,
        };
    }

    private static function queryItemAgg(): Builder
    {
        return ShippingOrderItem::query()
            ->from('shipping_order_items as soi')
            ->selectRaw('soi.shipping_order_id, COALESCE(SUM(soi.quantity), 0) as total_qty, COUNT(soi.id) as item_count')
            ->groupBy('soi.shipping_order_id');
    }

    private static function applyPendingSalesOrderFilters(Builder $query, array $filters): void
    {
        $salesNo = trim((string)($filters['bianhao'] ?? ''));
        if ($salesNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $salesNo . '%');
        }

        $customerKey = trim((string)($filters['custom_key'] ?? ''));
        if ($customerKey !== '') {
            $query->where(function (Builder $builder) use ($customerKey): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKey . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKey . '%');
            });
        }

        $otherKey = trim((string)($filters['other_key'] ?? ''));
        if ($otherKey !== '') {
            $query->where(function (Builder $builder) use ($otherKey): void {
                $builder->where('so.maitou', 'like', '%' . $otherKey . '%')
                    ->orWhere('so.remark', 'like', '%' . $otherKey . '%');

                for ($index = 1; $index <= 10; $index++) {
                    $builder->orWhere('so.shuxing' . $index, 'like', '%' . $otherKey . '%');
                }
            });
        }

        $shippingStatus = trim((string)($filters['shipping_status'] ?? ''));
        if ($shippingStatus !== '') {
            if ($shippingStatus === '未出运') {
                $query->where('so.shipping_status', 'NOT_SHIPPED');
            } elseif ($shippingStatus === '部分出运') {
                $query->where('so.shipping_status', 'PARTIAL');
            } elseif ($shippingStatus === '全部出运') {
                $query->whereIn('so.shipping_status', ['SHIPPING', 'SHIPPED']);
            }
        }

        $productKey = trim((string)($filters['p_bianhao'] ?? ''));
        if ($productKey !== '') {
            $query->whereExists(function ($subQuery) use ($productKey): void {
                $subQuery->selectRaw('1')
                    ->from('sales_order_items as soi')
                    ->leftJoin('products as p', 'p.id', '=', 'soi.product_id')
                    ->whereColumn('soi.sales_order_id', 'so.id')
                    ->where(function ($builder) use ($productKey): void {
                        $builder->where('p.product_no', 'like', '%' . $productKey . '%')
                            ->orWhere('p.sku_no', 'like', '%' . $productKey . '%')
                            ->orWhere('p.name_zh', 'like', '%' . $productKey . '%')
                            ->orWhere('p.name_en', 'like', '%' . $productKey . '%');
                    });
            });
        }

        $createUser = trim((string)($filters['create_user'] ?? ''));
        if ($createUser !== '') {
            $query->where(function (Builder $builder) use ($createUser): void {
                $builder->where('owner_user.nickname', 'like', '%' . $createUser . '%')
                    ->orWhere('owner_user.username', 'like', '%' . $createUser . '%');
            });
        }
    }

    private static function applyListFilters(Builder $query, array $filters): void
    {
        $statusView = strtoupper(trim((string)($filters['status_view'] ?? 'ALL')));
        if ($statusView !== '' && $statusView !== 'ALL') {
            $query->where('sho.status', $statusView);
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function (Builder $builder) use ($keyword): void {
                $builder->where('so.sales_no', 'like', '%' . $keyword . '%')
                    ->orWhere('sho.shipping_no', 'like', '%' . $keyword . '%');
            });
        }

        static::applyLikeFilter($query, $filters, 'bill_key', ['sho.bill_of_lading_no', 'sho.customs_declaration_no']);
        static::applyLikeFilter($query, $filters, 'ship_key', ['sho.ship_name', 'sho.voyage_no', 'sho.container_no', 'sho.seal_no']);
        static::applyLikeFilter($query, $filters, 'provider_key', ['sp.name', 'sp.contact_name', 'sp.phone', 'sho.export_company', 'sho.export_company_contact', 'sho.export_company_phone']);
        static::applyLikeFilter($query, $filters, 'consignee_key', ['sho.consignee_company', 'sho.consignee_contact', 'sho.consignee_phone', 'sho.consignee_email', 'sho.consignee_address']);
        static::applyLikeFilter($query, $filters, 'remark_key', ['sho.remark']);
    }

    private static function applyLikeFilter(Builder $query, array $filters, string $filterKey, array $columns): void
    {
        $keyword = trim((string)($filters[$filterKey] ?? ''));
        if ($keyword === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($columns, $keyword): void {
            foreach ($columns as $index => $column) {
                if ($index === 0) {
                    $builder->where($column, 'like', '%' . $keyword . '%');
                    continue;
                }
                $builder->orWhere($column, 'like', '%' . $keyword . '%');
            }
        });
    }
}
