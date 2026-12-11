<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\support\TenantScope;

class PurchaseOrder extends BaseModel
{
    /** 系统内部客户的备注标识，用于排除普通业务查询。 */
    private const string SYSTEM_HIDDEN_CUSTOMER_REMARK = 'finance parity hidden customer';

    protected $table = 'purchase_orders';

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('purchase_orders as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at')->where($alias . '.accounting_store_id', 0);
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at')->where('purchase_orders.accounting_store_id', 0);
    }

    public static function queryWithItemCount(): Builder
    {
        return static::queryNotDeleted()->withCount('items');
    }

    public static function queryRecycleBase(): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('purchase_orders as po')
            ->leftJoin('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'po.sales_order_id');
                if ($tenantId > 0) {
                    $join->where('so.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('customers as sales_customer', function ($join) use ($tenantId): void {
                $join->on('sales_customer.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('sales_customer.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'po.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as deleted_user', function ($join) use ($tenantId): void {
                $join->on('deleted_user.id', '=', 'po.deleted_by');
                if ($tenantId > 0) {
                    $join->where('deleted_user.tenant_id', '=', $tenantId);
                }
            })
            ->where(function (Builder $builder): void {
                $builder->whereNull('sales_customer.remark')
                    ->orWhere('sales_customer.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            });

        TenantScope::apply($query, 'po.tenant_id');
        return $query;
    }

    public static function queryListPage(array $filters = [], ?array $allowedUserIds = null): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $itemAgg = PurchaseOrderItem::query()
            ->selectRaw('purchase_order_id, SUM(quantity) as total_qty, SUM(received_qty) as received_qty, SUM(amount) as detail_amount, COUNT(id) as item_count')
            ->groupBy('purchase_order_id');
        TenantScope::apply($itemAgg);

        $query = static::queryNotDeleted('po')
            ->leftJoin('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'po.sales_order_id');
                if ($tenantId > 0) {
                    $join->where('so.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'po.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('customers as sales_customer', function ($join) use ($tenantId): void {
                $join->on('sales_customer.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('sales_customer.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoinSub($itemAgg, 'poi', 'poi.purchase_order_id', '=', 'po.id')
            ->where(function (Builder $builder): void {
                $builder->whereNull('sales_customer.remark')
                    ->orWhere('sales_customer.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            })
            ->select([
                'po.id',
                'po.purchase_no',
                'po.sales_order_id',
                'po.supplier_id',
                'po.order_date',
                'po.expected_delivery_date',
                'po.purchase_status_code',
                'po.total_amount',
                'po.paid_amount',
                'po.remark',
                'po.folder_path',
                'po.created_at',
                'so.sales_no',
                's.supplier_no',
                's.name as supplier_name',
                'owner_user.nickname as created_by_name',
                'owner_user.username as created_by_username',
                'poi.total_qty',
                'poi.item_count',
                'poi.received_qty',
                'po.other_fee_amount',
                'po.discount_amount',
            ])
            ->selectRaw('COALESCE(poi.detail_amount, 0) as detail_amount');

        DataScopeFilter::apply($query, $allowedUserIds, 'po.owner_user_id');
        static::applyListFilters($query, $filters);
        return $query;
    }

    public static function queryPendingInboundList(): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $itemAgg = PurchaseOrderItem::query()
            ->selectRaw('purchase_order_id, SUM(quantity) as total_qty, SUM(received_qty) as received_qty, SUM(amount) as detail_amount')
            ->groupBy('purchase_order_id');
        TenantScope::apply($itemAgg);

        return static::queryNotDeleted('po')
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'po.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoinSub($itemAgg, 'poi', 'poi.purchase_order_id', '=', 'po.id')
            ->whereIn('po.purchase_status_code', ['ORDERED', '已下单'])
            ->select([
                'po.id',
                'po.purchase_no',
                'po.purchase_status_code',
                'po.order_date',
                'po.expected_delivery_date',
                'po.paid_amount',
                'po.total_amount',
                'po.other_fee_amount',
                'po.discount_amount',
                'po.remark',
                'po.shuxing1',
                'po.shuxing2',
                'po.shuxing3',
                'po.shuxing4',
                'po.shuxing5',
                'po.shuxing6',
                'po.shuxing7',
                'po.shuxing8',
                'po.shuxing9',
                'po.shuxing10',
                'po.created_at',
                'po.updated_at',
                's.name as supplier_name',
                'owner_user.nickname as created_by_name',
                'owner_user.username as created_by_username',
                'poi.total_qty',
                'poi.received_qty',
                'poi.detail_amount',
            ]);
    }

    public static function applyListFilters(Builder $query, array $filters): void
    {
        $keyword = trim((string)($filters['bianhao'] ?? ''));
        if ($keyword !== '') {
            $query->where(function (Builder $builder) use ($keyword): void {
                $builder->where('po.purchase_no', 'like', '%' . $keyword . '%')
                    ->orWhere('so.sales_no', 'like', '%' . $keyword . '%');
            });
        }

        $supplierKeyword = trim((string)($filters['supplier_key'] ?? ''));
        if ($supplierKeyword !== '') {
            $query->where(function (Builder $builder) use ($supplierKeyword): void {
                $builder->where('s.supplier_no', 'like', '%' . $supplierKeyword . '%')
                    ->orWhere('s.name', 'like', '%' . $supplierKeyword . '%');
            });
        }

        $orderDate = trim((string)($filters['djdate'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('po.order_date', $orderDate);
        }

        $startDate = trim((string)($filters['riqi1'] ?? ''));
        if ($startDate !== '') {
            $query->whereDate('po.order_date', '>=', $startDate);
        }

        $endDate = trim((string)($filters['riqi2'] ?? ''));
        if ($endDate !== '') {
            $query->whereDate('po.order_date', '<=', $endDate);
        }

        $paymentStatus = trim((string)($filters['fukuan_status'] ?? ''));
        if ($paymentStatus !== '') {
            static::applyPaymentStatusFilter($query, $paymentStatus);
        }

        $statusView = strtoupper(trim((string)($filters['status_view'] ?? '')));
        if ($statusView === '' || $statusView === 'ALL') {
            return;
        }

        match ($statusView) {
            'ORDERED' => $query->whereNotIn('po.purchase_status_code', ['DONE', 'FINISHED', 'CLOSED', '已收货', '已完成', '已结束'])
                ->where(static function (Builder $builder): void {
                    $builder->whereNull('po.paid_amount')->orWhere('po.paid_amount', '<=', 0);
                }),
            'PREPAID' => $query->where('po.paid_amount', '>', 0)
                ->whereColumn('po.paid_amount', '<', 'po.total_amount'),
            'PAID' => $query->where('po.total_amount', '>', 0)
                ->whereColumn('po.paid_amount', '>=', 'po.total_amount'),
            'RECEIVED' => $query->whereIn('po.purchase_status_code', ['DONE', 'RECEIVED', '已收货', '已完成']),
            'FINISHED' => $query->whereIn('po.purchase_status_code', ['FINISHED', 'CLOSED', '已结束']),
            default => null,
        };
    }

    public static function purchaseStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'PENDING' => '未采购',
            'ORDERED' => '已下单',
            'DONE', 'RECEIVED' => '已收货',
            'FINISHED', 'CLOSED' => '已结束',
            default => $status,
        };
    }

    public static function paymentStatusText(mixed $paidAmount, mixed $totalAmount): string
    {
        if (!Money::gt($paidAmount, '0')) {
            return '未付款';
        }
        if (Money::gt($totalAmount, '0') && Money::cmp($paidAmount, $totalAmount) >= 0) {
            return '全部付款';
        }
        return '部分付款';
    }

    public static function amountQtySummary(float $amount, float $totalQty): string
    {
        return static::formatNumber($amount) . '/' . (string)(int)round($totalQty);
    }

    public static function productSummaryText(float $totalQty, int $itemCount): string
    {
        return static::formatNumber($totalQty) . '/' . (string)max(0, $itemCount);
    }

    public static function formatNumber(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    public static function formatMoney(mixed $value): string
    {
        $text = rtrim(rtrim(Money::format($value), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    public static function queryLegacyBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        return static::queryNotDeleted('po')
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'po.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->where('po.sales_order_id', $salesOrderId)
            ->orderByDesc('po.id')
            ->select([
                'po.id',
                'po.purchase_no',
                'po.order_date',
                'po.expected_delivery_date',
                'po.purchase_status_code',
                'po.total_amount',
                'po.paid_amount',
                'po.remark',
                'po.created_at',
                'po.updated_at',
                's.name as supplier_name',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ]);
    }

    public static function queryLegacyItemsBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::queryNotDeleted('po')
            ->join('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'poi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('po.sales_order_id', $salesOrderId)
            ->orderBy('po.id');
        TenantScope::apply($query, 'poi.tenant_id');

        return $query
            ->orderBy('poi.id')
            ->select([
                'po.purchase_no',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.unit_code as product_unit_code',
                'poi.unit_code',
                'poi.quantity',
            ]);
    }

    public static function queryLegacyDetail(int $purchaseOrderId, bool $includeDeleted = false): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = $includeDeleted
            ? static::query()->from('purchase_orders as po')
            : static::queryNotDeleted('po');
        if ($includeDeleted) {
            TenantScope::apply($query, 'po.tenant_id');
            $query->where('po.accounting_store_id', 0);
        }

        return $query
            ->leftJoin('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'po.sales_order_id');
                if ($tenantId > 0) {
                    $join->where('so.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'po.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->where('po.id', $purchaseOrderId)
            ->select([
                'po.*',
                'so.sales_no',
                'so.currency_code as sales_currency_code',
                's.supplier_no',
                's.name as supplier_name',
                's.bank_name',
                's.bank_account',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
            ]);
    }

    private static function applyPaymentStatusFilter(Builder $query, string $paymentStatus): void
    {
        match ($paymentStatus) {
            '无', '未付款' => $query->where(static function (Builder $builder): void {
                $builder->whereNull('po.paid_amount')->orWhere('po.paid_amount', '<=', 0);
            }),
            '付预付款', '部分付款' => $query->where('po.paid_amount', '>', 0)->whereColumn('po.paid_amount', '<', 'po.total_amount'),
            '已付尾款', '全部付款' => $query->where('po.total_amount', '>', 0)->whereColumn('po.paid_amount', '>=', 'po.total_amount'),
            default => null,
        };
    }
}
