<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use app\exception\BusinessException;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\support\TenantScope;
use support\Db;

/** 保存销售单及订货业务冻结的渠道、金额与审核记录。 */
class SalesOrder extends BaseModel
{
    public const array DEALER_OPEN_STATES = ['DEALER_PENDING', 'DEALER_CONFIRMED'];

    /** 筛选列表和回收站时使用的内部客户标记。 */
    private const string SYSTEM_HIDDEN_CUSTOMER_REMARK = 'finance parity hidden customer';

    /** 前端展示的外贸销售单阶段名称。 */
    private const array EXPLICIT_ORDER_STAGES = ['已下单', '付预付款', '已排货', '已付尾款', '运输中', '已收货', '已结束'];

    /** 与阶段筛选和展示名称对应的业务编码。 */
    private const array EXPLICIT_ORDER_STAGE_CODES = ['ORDERED', 'PREPAID', 'SCHEDULED', 'PAID', 'SHIPPING', 'RECEIVED', 'FINISHED'];

    protected $table = 'sales_orders';
    protected $casts = ['dealer_order_snapshot' => 'array'];

    public function cancelDealerRemainder(array $snapshot, int $operator, bool $dealer, string $reason, string $at): void
    {
        $shipped = false;
        foreach ($snapshot['items'] as &$item) {
            $quantity = $item['shipped_quantity'] ?? 0;
            $item['cancelled_quantity'] = $item['quantity'] - $quantity;
            $shipped = $shipped || $quantity > 0;
        }
        unset($item);
        $snapshot['history'][] = [
            'action' => 'cancel_remaining', 'actor' => $operator, 'actor_type' => $dealer ? 'DEALER' : 'EMPLOYEE',
            'reason' => $reason, 'at' => $at,
        ];
        $this->setAttribute('dealer_order_snapshot', $snapshot);
        $this->setAttribute('sales_status_code', $shipped ? 'DEALER_PARTIAL_CANCELLED' : 'DEALER_CANCELLED');
    }

    public function syncDealerReceipt(): void
    {
        $batches = Db::table('dealer_shipments')->where(['tenant_id' => $this->getAttribute('tenant_id'), 'order_id' => $this->getKey()])
            ->whereNull('replacement_return_id')->pluck('received_at');
        $received = $batches->filter()->count();
        if ($received === 0) {
            return;
        }
        $closed = $this->getAttribute('shipping_status') === 'SHIPPED' || $this->getAttribute('sales_status_code') === 'DEALER_PARTIAL_CANCELLED';
        if ($closed && $received === $batches->count()) {
            $this->setAttribute('sales_status_code', 'DEALER_COMPLETED');
            $this->setAttribute('receipt_status', 'RECEIVED');
        } elseif ($this->getAttribute('sales_status_code') !== 'DEALER_COMPLETED') {
            $this->setAttribute('receipt_status', 'PARTIAL');
        }
    }

    public static function dealerPaymentStatus(self $order): string
    {
        $bills = Db::table('receivables as r')->join('dealer_shipments as s', static function ($join): void {
            $join->on('r.tenant_id', '=', 's.tenant_id')->on('r.source_id', '=', 's.id');
        })->where(['r.tenant_id' => $order->getAttribute('tenant_id'), 'r.customer_id' => $order->getAttribute('customer_id'),
            's.order_id' => $order->getKey(), 'r.source_type' => 'DEALER_SHIPMENT'])
            ->whereNull('r.deleted_at')->whereNull('s.replacement_return_id')->lockForUpdate()
            ->get(['r.total_amount', 'r.received_amount']);
        $paid = $billed = '0.0000';
        foreach ($bills as $bill) {
            $paid = Money::add($paid, $bill->received_amount);
            $billed = Money::add($billed, $bill->total_amount);
        }
        $closed = $order->getAttribute('shipping_status') === 'SHIPPED'
            || in_array($order->getAttribute('sales_status_code'), ['DEALER_PARTIAL_CANCELLED', 'DEALER_COMPLETED'], true);
        return $closed && Money::cmp($paid, $billed) === 0
            ? 'PAID' : (Money::gt($paid, '0') ? 'PARTIAL' : 'UNPAID');
    }

    /** 拒绝待审核订货单并记录理由，禁止代客下单人自审。 */
    public function rejectDealerOrder(int $actor, string $reason): void
    {
        if ($this->sales_status_code !== 'DEALER_PENDING') {
            throw new BusinessException('只有待审核订单可以拒绝', 409);
        }
        $snapshot = $this->dealer_order_snapshot;
        if ((int)$snapshot['employee_id'] === $actor) {
            throw new BusinessException('代客下单人不能审核自己的订单', 403);
        }
        $snapshot['history'][] = ['action' => 'reject', 'employee_id' => $actor, 'reason' => $reason, 'at' => self::nowString()];
        $this->dealer_order_snapshot = $snapshot;
        $this->sales_status_code = 'DEALER_REJECTED';
        $this->save();
    }

    public static function warehouseBatches(array $snapshot, array $quantities): array
    {
        $batches = [];
        foreach ($quantities as $product => $quantity) {
            $warehouse = $snapshot['warehouses'][$product] ?? $snapshot['warehouse_id'];
            $batches[$warehouse][$product] = $quantity;
        }
        ksort($batches, SORT_NUMERIC);
        return $batches;
    }

    public function confirmDealerOrder(?int $actor, int $warehouseId, array $warehouses, string $reason): void
    {
        if ($this->sales_status_code !== 'DEALER_PENDING') {
            throw new BusinessException('只有待审核订单可以确认', 409);
        }
        $snapshot = $this->dealer_order_snapshot;
        if ($actor !== null && (int)$snapshot['employee_id'] === $actor) {
            throw new BusinessException('代客下单人不能审核自己的订单', 403);
        }
        $snapshot['warehouse_id'] = $warehouseId;
        if ($warehouses !== []) {
            if ($warehouseId <= 0 || isset($snapshot['exchange_return_id'])
                || array_diff_key($warehouses, array_column($snapshot['items'], null, 'id'))) {
                throw new BusinessException('请仅为普通共享库存订单内的商品指定分仓');
            }
            foreach ($warehouses as $id) {
                if (!is_int($id) || $id <= 0) {
                    throw new BusinessException('请选择有效的发货仓库');
                }
            }
            $snapshot['warehouses'] = $warehouses;
        }
        $snapshot['confirmed_at'] = self::nowString();
        $snapshot['history'][] = ['action' => 'confirm', 'employee_id' => $actor, 'reason' => $reason, 'at' => self::nowString()];
        $this->dealer_order_snapshot = $snapshot;
        $this->sales_status_code = 'DEALER_CONFIRMED';
        $this->save();
    }

    /** 关联销售单的订货或交易客户。 */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** 关联销售单业绩与查阅权限所依据的负责人。 */
    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** 关联销售单商品行及成交快照。 */
    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class, 'sales_order_id');
    }

    /** 关联依据销售单生成的采购单。 */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'sales_order_id');
    }

    /** 关联外贸销售单的出运记录。 */
    public function shippingOrder(): HasOne
    {
        return $this->hasOne(ShippingOrder::class, 'sales_order_id');
    }

    /** 限定当前租户未删除的外贸销售单，订货单由独立入口查询。 */
    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('sales_orders as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at')->whereNull($alias . '.dealer_store_id');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at')->whereNull('dealer_store_id');
    }

    /** 按需包含已删除的外贸销售单，用于既有业务查询和回收站。 */
    public static function queryLegacy(?string $alias = null, bool $includeDeleted = false): Builder
    {
        if (!$includeDeleted) {
            return static::queryNotDeleted($alias);
        }

        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('sales_orders as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.dealer_store_id');
        }
        TenantScope::apply($query);
        return $query->whereNull('dealer_store_id');
    }

    /** 限定指定客户的有效外贸销售单。 */
    public static function queryByCustomer(int $customerId): Builder
    {
        return static::queryNotDeleted('so')->where('so.customer_id', $customerId);
    }

    /** 为列表读取有效销售单和明细行数。 */
    public static function queryWithItemCount(): Builder
    {
        return static::queryNotDeleted()->withCount('items');
    }

    /** 为回收站查询提供订单、客户及删除操作人关联。 */
    public static function queryRecycleBase(): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('sales_orders as so')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('c.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'so.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as deleted_user', function ($join) use ($tenantId): void {
                $join->on('deleted_user.id', '=', 'so.deleted_by');
                if ($tenantId > 0) {
                    $join->where('deleted_user.tenant_id', '=', $tenantId);
                }
            })
            ->where(function (Builder $builder): void {
                $builder->whereNull('c.remark')
                    ->orWhere('c.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            });

        TenantScope::apply($query, 'so.tenant_id');
        return $query->whereNull('so.dealer_store_id');
    }

    /** 为销售单列表联查客户、负责人和状态所需汇总。 */
    public static function queryListPage(array $filters = [], ?array $allowedUserIds = null): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $itemAgg = SalesOrderItem::query()
            ->selectRaw('sales_order_id, SUM(quantity) as total_qty, COUNT(*) as item_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($itemAgg);

        $purchaseAgg = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($purchaseAgg);

        $purchaseQtyAgg = PurchaseOrder::query()
            ->from('purchase_orders as po')
            ->leftJoin('purchase_order_items as poi', function ($join) use ($tenantId): void {
                $join->on('poi.purchase_order_id', '=', 'po.id');
                if ($tenantId > 0) {
                    $join->where('poi.tenant_id', '=', $tenantId);
                }
            })
            ->whereNull('po.deleted_at')
            ->selectRaw('po.sales_order_id, COALESCE(SUM(poi.quantity), 0) as purchase_total_qty')
            ->groupBy('po.sales_order_id');
        TenantScope::apply($purchaseQtyAgg, 'po.tenant_id');

        $shippingAgg = ShippingOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($shippingAgg);

        $query = static::queryNotDeleted('so')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('c.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'so.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoinSub($itemAgg, 'soi', 'soi.sales_order_id', '=', 'so.id')
            ->leftJoinSub($purchaseAgg, 'po', 'po.sales_order_id', '=', 'so.id')
            ->leftJoinSub($purchaseQtyAgg, 'poq', 'poq.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sho', 'sho.sales_order_id', '=', 'so.id')
            ->where(function (Builder $builder): void {
                $builder->whereNull('c.remark')
                    ->orWhere('c.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            });

        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        static::applyListFilters($query, $filters);
        return $query;
    }

    /** 列出当前租户与员工范围内仍有出库任务的销售单。 */
    public static function queryPendingOutboundList(): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $salesItemAgg = SalesOrderItem::query()
            ->selectRaw('sales_order_id, SUM(quantity) as total_qty')
            ->groupBy('sales_order_id');
        TenantScope::apply($salesItemAgg);

        $purchaseAgg = PurchaseOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as purchase_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($purchaseAgg);

        $shippingAgg = ShippingOrder::query()
            ->whereNull('deleted_at')
            ->selectRaw('sales_order_id, COUNT(*) as shipping_order_count')
            ->groupBy('sales_order_id');
        TenantScope::apply($shippingAgg);

        $outAgg = InventoryOutOrder::query()
            ->from('inventory_out_orders as ioo')
            ->leftJoin('inventory_out_items as ioi', function ($join) use ($tenantId): void {
                $join->on('ioi.inventory_out_order_id', '=', 'ioo.id');
                if ($tenantId > 0) {
                    $join->where('ioi.tenant_id', '=', $tenantId);
                }
            })
            ->where('ioo.source_type', 'SALES')
            ->selectRaw('ioo.source_id as sales_order_id, SUM(COALESCE(ioi.quantity, 0)) as out_qty')
            ->groupBy('ioo.source_id');
        TenantScope::apply($outAgg, 'ioo.tenant_id');

        return static::queryNotDeleted('so')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('c.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as owner_user', function ($join) use ($tenantId): void {
                $join->on('owner_user.id', '=', 'so.owner_user_id');
                if ($tenantId > 0) {
                    $join->where('owner_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoinSub($salesItemAgg, 'soi', 'soi.sales_order_id', '=', 'so.id')
            ->leftJoinSub($purchaseAgg, 'poa', 'poa.sales_order_id', '=', 'so.id')
            ->leftJoinSub($shippingAgg, 'sha', 'sha.sales_order_id', '=', 'so.id')
            ->leftJoinSub($outAgg, 'oa', 'oa.sales_order_id', '=', 'so.id')
            ->where(function (Builder $builder): void {
                $builder->whereNull('c.remark')
                    ->orWhere('c.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
            })
            ->whereRaw('COALESCE(soi.total_qty, 0) > COALESCE(oa.out_qty, 0)')
            ->select([
                'so.id',
                'so.sales_no',
                'so.sales_status_code',
                'so.shipping_status',
                'so.receipt_status',
                'so.payment_status',
                'so.order_date',
                'so.delivery_date',
                'so.trade_term_code',
                'so.currency_code',
                'so.receipt_method_code',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.transport_method_code',
                'so.other_fee_amount',
                'so.discount_amount',
                'so.total_amount',
                'so.final_amount',
                'so.maitou',
                'so.remark',
                'so.shuxing1',
                'so.shuxing2',
                'so.shuxing3',
                'so.shuxing4',
                'so.shuxing5',
                'so.shuxing6',
                'so.shuxing7',
                'so.shuxing8',
                'so.shuxing9',
                'so.shuxing10',
                'so.created_at',
                'so.updated_at',
                'c.name_zh as customer_name',
                'owner_user.nickname as created_by_name',
                'owner_user.username as created_by_username',
                'soi.total_qty',
                'poa.purchase_count',
                'sha.shipping_order_count',
                'oa.out_qty',
            ]);
    }

    /** 应用销售页的搜索条件、订单状态和经营日期范围。 */
    public static function applyListFilters(Builder $query, array $filters): void
    {
        $salesNo = trim((string)($filters['bianhao'] ?? ''));
        if ($salesNo !== '') {
            $query->where('so.sales_no', 'like', '%' . $salesNo . '%');
        }

        $customerKeyword = trim((string)($filters['custom_key'] ?? ''));
        if ($customerKeyword !== '') {
            $query->where(function (Builder $builder) use ($customerKeyword): void {
                $builder->where('c.customer_no', 'like', '%' . $customerKeyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $customerKeyword . '%');
            });
        }

        $orderDate = trim((string)($filters['djdate'] ?? ''));
        if ($orderDate !== '') {
            $query->whereDate('so.order_date', $orderDate);
        }

        $startDate = trim((string)($filters['riqi1'] ?? ''));
        if ($startDate !== '') {
            $query->whereDate('so.order_date', '>=', $startDate);
        }

        $endDate = trim((string)($filters['riqi2'] ?? ''));
        if ($endDate !== '') {
            $query->whereDate('so.order_date', '<=', $endDate);
        }

        $ownerName = trim((string)($filters['owner_name'] ?? ''));
        if ($ownerName !== '') {
            $query->where(function (Builder $builder) use ($ownerName): void {
                $builder->where('owner_user.nickname', 'like', '%' . $ownerName . '%')
                    ->orWhere('owner_user.username', 'like', '%' . $ownerName . '%');
            });
        }

        self::applyAdvancedStatusFilter($query, 'sales_status_text', (string)($filters['sales_status_text'] ?? ''));
        self::applyAdvancedStatusFilter($query, 'receipt_status_text', (string)($filters['receipt_status_text'] ?? ''));
        self::applyAdvancedStatusFilter($query, 'shipping_status_text', (string)($filters['shipping_status_text'] ?? ''));
        self::applyProcurementStatusFilter($query, (string)($filters['procurement_status_text'] ?? ''));

        $deliveryDate = trim((string)($filters['delivery_date'] ?? ''));
        if ($deliveryDate !== '') {
            $query->whereDate('so.delivery_date', $deliveryDate);
        }

        self::applyLikeFilter($query, 'so.trade_term_code', (string)($filters['trade_term_code'] ?? ''));
        self::applyLikeFilter($query, 'so.currency_code', (string)($filters['currency_code'] ?? ''));
        self::applyLikeFilter($query, 'so.receipt_method_code', (string)($filters['receipt_method_code'] ?? ''));
        self::applyLikeFilter($query, 'so.loading_port_code', (string)($filters['loading_port_code'] ?? ''));
        self::applyLikeFilter($query, 'so.destination_port_code', (string)($filters['destination_port_code'] ?? ''));
        self::applyLikeFilter($query, 'so.transport_method_code', (string)($filters['transport_method_code'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing1', (string)($filters['shuxing1'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing2', (string)($filters['shuxing2'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing3', (string)($filters['shuxing3'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing4', (string)($filters['shuxing4'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing5', (string)($filters['shuxing5'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing6', (string)($filters['shuxing6'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing7', (string)($filters['shuxing7'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing8', (string)($filters['shuxing8'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing9', (string)($filters['shuxing9'] ?? ''));
        self::applyLikeFilter($query, 'so.shuxing10', (string)($filters['shuxing10'] ?? ''));
        self::applyLikeFilter($query, 'so.maitou', (string)($filters['maitou'] ?? ''));
        self::applyLikeFilter($query, 'so.remark', (string)($filters['remark'] ?? ''));

        $statusView = strtoupper(trim((string)($filters['status_view'] ?? '')));
        if ($statusView === '' || $statusView === 'ALL') {
            return;
        }

        self::applyStatusViewFilter($query, $statusView);
    }

    /** 按员工及期间取出用于单据提成计算的销售金额。 */
    public static function queryCommissionSources(array $payload): Builder
    {
        $tenantId = TenantScope::currentTenantId();

        return static::queryNotDeleted('so')
            ->join('sales_order_items as soi', function ($join) use ($tenantId): void {
                $join->on('soi.sales_order_id', '=', 'so.id');
                if ($tenantId > 0) {
                    $join->where('soi.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('receivables as r', function ($join) use ($tenantId): void {
                $join->on('r.source_id', '=', 'so.id')->where('r.source_type', '=', 'SALES');
                if ($tenantId > 0) {
                    $join->where('r.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('product_commission_rules as pcr', function ($join) use ($tenantId): void {
                $join->on('pcr.user_id', '=', 'so.owner_user_id')
                    ->on('pcr.product_id', '=', 'soi.product_id')
                    ->where('pcr.status', '=', 1);
                if ($tenantId > 0) {
                    $join->where('pcr.tenant_id', '=', $tenantId);
                }
            })
            ->where('so.owner_user_id', $payload['user_id'])
            ->whereBetween('so.order_date', [$payload['period_start'], $payload['period_end']]);
    }

    /** 按下单日期汇总外贸销售单的折合人民币金额。 */
    public static function queryRmbAmountByOrderDate(string $startDate, string $endDate): Builder
    {
        return static::queryNotDeleted()
            ->whereBetween('order_date', [$startDate, $endDate])
            ->selectRaw('COALESCE(SUM(final_amount * exchange_rate),0) as total_rmb');
    }

    /** 转换外贸出运状态供列表和单据使用。 */
    public static function shippingStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'NOT_SHIPPED' => '未出运',
            'PARTIAL' => '部分出运',
            'SHIPPING' => '全部出运',
            'SHIPPED' => '全部出运',
            default => $status,
        };
    }

    /** 以明确的阶段为先，结合出运和尾款推导历史销售单的进度。 */
    public static function orderStageText(
        string $salesStatus,
        string $shippingStatus,
        string $paymentStatus,
        int $purchaseCount,
        int $shippingOrderCount
    ): string {
        $salesStatus = trim($salesStatus);
        $explicitStage = self::normalizeStageStatusView($salesStatus);
        if ($explicitStage !== null) {
            return self::statusViewLabel($explicitStage);
        }

        $normalizedSalesStatus = strtoupper($salesStatus);
        $normalizedShippingStatus = strtoupper(trim($shippingStatus));
        if ($normalizedShippingStatus === 'SHIPPED') {
            if ($normalizedSalesStatus === 'DONE') {
                return '已结束';
            }
            return '已收货';
        }
        if ($normalizedShippingStatus === 'SHIPPING') {
            return '运输中';
        }
        $normalizedPaymentStatus = strtoupper(trim($paymentStatus));
        if ($normalizedShippingStatus === 'PARTIAL' && $normalizedPaymentStatus === 'PAID') {
            return '运输中';
        }
        if ($normalizedSalesStatus === 'DONE') {
            return '已结束';
        }
        if ($normalizedPaymentStatus === 'PAID') {
            return '已付尾款';
        }
        if ($normalizedPaymentStatus === 'PARTIAL') {
            return '付预付款';
        }
        if ($shippingOrderCount > 0) {
            return '已排货';
        }
        if ($purchaseCount > 0) {
            return '已下单';
        }
        return '已下单';
    }

    /** 将外贸销售单的存储状态转换成列表名称。 */
    public static function salesStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'DRAFT' => '草稿',
            'PROCESSING' => '执行中',
            'DONE' => '已结束',
            '已结束' => '已结束',
            default => $status,
        };
    }

    /** 将回款状态转换成未收款、部分收款或全部收款。 */
    public static function receiptStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'UNRECEIVED' => '未收款',
            'PARTIAL' => '部分收款',
            'RECEIVED' => '全部收款',
            default => $status,
        };
    }

    /** 将销售单付款进度转换成单据显示名称。 */
    public static function paymentStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'UNPAID' => '无',
            'PARTIAL' => '付预付款',
            'PAID' => '已付尾款',
            default => $status,
        };
    }

    /** 优先采用手动采购状态，其余按订单采购量与需求量计算。 */
    public static function procurementStatusCode(
        int $purchaseCount,
        float $purchaseTotalQty,
        float $salesTotalQty,
        ?string $override = null
    ): string {
        $overrideCode = self::normalizeProcurementStatus($override);
        if ($overrideCode !== null) {
            return $overrideCode;
        }

        if ($purchaseCount <= 0) {
            return 'PENDING';
        }
        if ($salesTotalQty > 0 && $purchaseTotalQty >= $salesTotalQty) {
            return 'DONE';
        }
        if ($purchaseTotalQty > 0) {
            return 'PARTIAL';
        }
        return 'ORDERED';
    }

    /** 根据采购量及手工标记生成列表状态名称。 */
    public static function procurementStatusText(
        int $purchaseCount,
        float $purchaseTotalQty,
        float $salesTotalQty,
        ?string $override = null
    ): string {
        return self::procurementStatusLabel(
            self::procurementStatusCode($purchaseCount, $purchaseTotalQty, $salesTotalQty, $override)
        );
    }

    /** 转换存储的采购状态编码和业务名称。 */
    public static function procurementStatusLabel(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'PENDING', '未采购' => '未采购',
            'PARTIAL', '部分采购' => '部分采购',
            'DONE', '全部采购', '已采购' => '全部采购',
            'ORDERED', '已下单' => '已下单',
            default => trim($status),
        };
    }

    /** 将已支持的采购状态归一到业务编码。 */
    public static function normalizeProcurementStatus(?string $status): ?string
    {
        $normalized = strtoupper(trim((string)$status));
        return match ($normalized) {
            '', null => null,
            'PENDING', '未采购' => 'PENDING',
            'PARTIAL', '部分采购' => 'PARTIAL',
            'DONE', '全部采购', '已采购' => 'DONE',
            'ORDERED', '已下单' => 'ORDERED',
            default => null,
        };
    }

    /** 生成销售列表中的商品总数量和行数摘要。 */
    public static function productSummaryText(float $totalQty, int $itemCount): string
    {
        return static::formatNumber($totalQty) . '/' . max(0, $itemCount);
    }

    /** 为销售单统一使用操作者昵称及登录名作为展示名称。 */
    public static function displayName(string $nickname, string $username, string $fallback = ''): string
    {
        $name = trim($nickname);
        if ($name !== '') {
            return $name === '系统管理员' ? '管理员' : $name;
        }
        $name = trim($username);
        if ($name !== '') {
            return $name === '系统管理员' ? '管理员' : $name;
        }
        $name = trim($fallback);
        return $name === '系统管理员' ? '管理员' : $name;
    }

    /** 转换人民币和美元的显示名称。 */
    public static function currencyText(string $currencyCode): string
    {
        return match (strtoupper(trim($currencyCode))) {
            'USD' => '美元',
            'CNY', 'RMB' => '人民币',
            default => trim($currencyCode),
        };
    }

    /** 将四位小数精度应用于数量显示并省去尾零。 */
    public static function formatNumber(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    /** 用统一的计算精度生成外贸单据显示金额。 */
    public static function formatMoney(mixed $value): string
    {
        $text = rtrim(rtrim(Money::format($value), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    /** 使用列表搜索词限制指定检索字段。 */
    private static function applyLikeFilter(Builder $query, string $column, string $value): void
    {
        $value = trim($value);
        if ($value === '') {
            return;
        }

        $query->where($column, 'like', '%' . $value . '%');
    }

    /** 把可选的订单进度筛选条件应用到列表查询。 */
    private static function applyAdvancedStatusFilter(Builder $query, string $filterKey, string $keyword): void
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return;
        }

        if ($filterKey === 'sales_status_text') {
            $statusView = self::normalizeStageStatusView($keyword);
            if ($statusView !== null) {
                self::applyStatusViewFilter($query, $statusView);
                return;
            }
            self::applyLikeFilter($query, 'so.sales_status_code', $keyword);
            return;
        }

        $codes = match ($filterKey) {
            'receipt_status_text' => self::matchingStatusCodes($keyword, [
                'UNRECEIVED' => '未收款',
                'PARTIAL' => '部分收款',
                'RECEIVED' => '全部收款',
            ]),
            'shipping_status_text' => self::matchingStatusCodes($keyword, [
                'NOT_SHIPPED' => '未出运',
                'PARTIAL' => '部分出运',
                'SHIPPING' => '运输中',
                'SHIPPED' => '全部出运',
            ]),
            default => [],
        };

        if ($codes === []) {
            return;
        }

        $column = $filterKey === 'receipt_status_text' ? 'so.receipt_status' : 'so.shipping_status';
        $query->whereIn($column, $codes);
    }

    /** 查找能够匹配所选进度的历史状态编码。 */
    private static function matchingStatusCodes(string $keyword, array $map): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return [];
        }

        $upper = strtoupper($keyword);
        $matched = [];
        foreach ($map as $code => $label) {
            if (str_contains($code, $upper) || str_contains($label, $keyword)) {
                $matched[] = $code;
            }
        }

        return $matched;
    }

    /** 将阶段输入归一到列表识别的阶段编码。 */
    private static function normalizeStageStatusView(string $keyword): ?string
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return null;
        }

        $upper = strtoupper($keyword);
        foreach (self::statusViewLabels() as $code => $label) {
            if ($upper === $code || str_contains($label, $keyword)) {
                return $code;
            }
        }

        return null;
    }

    /** 提供外贸销售单进度编码与页面标签的对应关系。 */
    private static function statusViewLabels(): array
    {
        return [
            'ORDERED' => '已下单',
            'PREPAID' => '付预付款',
            'SCHEDULED' => '已排货',
            'PAID' => '已付尾款',
            'SHIPPING' => '运输中',
            'RECEIVED' => '已收货',
            'FINISHED' => '已结束',
        ];
    }

    /** 将阶段编码转换成列表上展示的中文进度。 */
    private static function statusViewLabel(string $statusView): string
    {
        return self::statusViewLabels()[$statusView] ?? $statusView;
    }

    /** 以与行状态一致的规则筛选采购进度。 */
    private static function applyProcurementStatusFilter(Builder $query, string $keyword): void
    {
        $statusCode = self::normalizeProcurementStatus($keyword);
        if ($statusCode === null) {
            return;
        }

        $query->where(function (Builder $builder) use ($statusCode): void {
            $builder->where('so.procurement_status_override', $statusCode)
                ->orWhere(function (Builder $derived) use ($statusCode): void {
                    $derived->where(function (Builder $override): void {
                        $override->whereNull('so.procurement_status_override')
                            ->orWhere('so.procurement_status_override', '');
                    });

                    match ($statusCode) {
                        'PENDING' => $derived->whereRaw('COALESCE(po.purchase_count, 0) <= 0'),
                        'PARTIAL' => $derived->whereRaw('COALESCE(po.purchase_count, 0) > 0')
                            ->whereRaw('COALESCE(poq.purchase_total_qty, 0) > 0')
                            ->whereRaw('COALESCE(poq.purchase_total_qty, 0) < COALESCE(soi.total_qty, 0)'),
                        'DONE' => $derived->whereRaw('COALESCE(po.purchase_count, 0) > 0')
                            ->whereRaw('COALESCE(poq.purchase_total_qty, 0) >= COALESCE(soi.total_qty, 0)'),
                        'ORDERED' => $derived->whereRaw('COALESCE(po.purchase_count, 0) > 0')
                            ->whereRaw('COALESCE(poq.purchase_total_qty, 0) <= 0'),
                        default => null,
                    };
                });
        });
    }

    /** 用页面进度选项联查出运、付款及订单实际状态。 */
    private static function applyStatusViewFilter(Builder $query, string $statusView): void
    {
        $explicit = array_merge(self::EXPLICIT_ORDER_STAGE_CODES, self::EXPLICIT_ORDER_STAGES);

        match ($statusView) {
            'ORDERED' => $query->where(function (Builder $builder) use ($explicit): void {
                $builder->whereIn('so.sales_status_code', ['ORDERED', '已下单'])
                    ->orWhere(function (Builder $derived) use ($explicit): void {
                        $derived->whereNotIn('so.sales_status_code', array_merge($explicit, ['DONE']))
                            ->where('so.shipping_status', 'NOT_SHIPPED')
                            ->whereRaw('COALESCE(sho.shipping_order_count, 0) <= 0')
                            ->where('so.payment_status', 'UNPAID');
                    });
            }),
            'PREPAID' => $query->where(function (Builder $builder) use ($explicit): void {
                $builder->whereIn('so.sales_status_code', ['PREPAID', '付预付款'])
                    ->orWhere(function (Builder $derived) use ($explicit): void {
                        $derived->whereNotIn('so.sales_status_code', array_merge($explicit, ['DONE']))
                            ->where('so.payment_status', 'PARTIAL')
                            ->whereNotIn('so.shipping_status', ['SHIPPING', 'SHIPPED']);
                    });
            }),
            'SCHEDULED' => $query->where(function (Builder $builder) use ($explicit): void {
                $builder->whereIn('so.sales_status_code', ['SCHEDULED', '已排货'])
                    ->orWhere(function (Builder $derived) use ($explicit): void {
                        $derived->whereNotIn('so.sales_status_code', array_merge($explicit, ['DONE']))
                            ->whereRaw('COALESCE(sho.shipping_order_count, 0) > 0')
                            ->where('so.payment_status', 'UNPAID')
                            ->where('so.shipping_status', 'NOT_SHIPPED');
                    });
            }),
            'PAID' => $query->where(function (Builder $builder) use ($explicit): void {
                $builder->whereIn('so.sales_status_code', ['PAID', '已付尾款'])
                    ->orWhere(function (Builder $derived) use ($explicit): void {
                        $derived->whereNotIn('so.sales_status_code', array_merge($explicit, ['DONE']))
                            ->where('so.payment_status', 'PAID')
                            ->whereNotIn('so.shipping_status', ['PARTIAL', 'SHIPPING', 'SHIPPED']);
                    });
            }),
            'SHIPPING' => $query->where(function (Builder $builder) use ($explicit): void {
                $builder->whereIn('so.sales_status_code', ['SHIPPING', '运输中'])
                    ->orWhere(function (Builder $derived) use ($explicit): void {
                        $derived->whereNotIn('so.sales_status_code', $explicit)
                            ->where(function (Builder $shippingBuilder): void {
                                $shippingBuilder->where('so.shipping_status', 'SHIPPING')
                                    ->orWhere(function (Builder $partialBuilder): void {
                                        $partialBuilder->where('so.shipping_status', 'PARTIAL')
                                            ->where('so.payment_status', 'PAID');
                                    });
                            });
                    });
            }),
            'RECEIVED' => $query->where(function (Builder $builder) use ($explicit): void {
                $builder->whereIn('so.sales_status_code', ['RECEIVED', '已收货'])
                    ->orWhere(function (Builder $derived) use ($explicit): void {
                        $derived->whereNotIn('so.sales_status_code', array_merge($explicit, ['DONE']))
                            ->where('so.shipping_status', 'SHIPPED');
                    });
            }),
            'FINISHED' => $query->where(function (Builder $builder): void {
                $builder->whereIn('so.sales_status_code', ['FINISHED', '已结束'])
                    ->orWhere(function (Builder $derived): void {
                        $derived->where('so.sales_status_code', 'DONE')
                            ->where(function (Builder $endedBuilder): void {
                                $endedBuilder->where('so.shipping_status', 'SHIPPED')
                                    ->orWhere(function (Builder $otherDoneBuilder): void {
                                        $otherDoneBuilder->whereNotIn('so.shipping_status', ['SHIPPING'])
                                            ->where(function (Builder $partialGuard): void {
                                                $partialGuard->where('so.shipping_status', '!=', 'PARTIAL')
                                                    ->orWhere('so.payment_status', '!=', 'PAID');
                                            });
                                    });
                            });
                    });
            }),
            default => null,
        };
    }
}
