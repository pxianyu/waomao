<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\dealer\dto\DealerOrderDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesStore;
use app\merchant\model\StockLedger;
use app\merchant\model\SystemSetting;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\finance\DealerCompensationService;
use stdClass;
use Illuminate\Database\Eloquent\Builder;
use support\Db;

/** 处理售后申请及收货、换货、退款状态变化。 */
final class DealerReturnService
{
    /** 申请、筛选和导出使用同一组售后类型。 */
    public const array KIND_LABELS = [
        'RETURN' => '常规退货',
        'QUALITY' => '质量退货',
        'REFUND_ONLY' => '仅退款',
        'EXCHANGE' => '换货',
        'SHORT' => '少发补货',
        'DAMAGED' => '破损补发',
    ];

    /** 允许生成补发批次的售后类型。 */
    public const array REPLACEMENT_KINDS = ['SHORT', 'DAMAGED'];

    /** 换货验收后登记整批换出单，标准订货订单负责履约与账务。 */
    public const string EXCHANGE_READY = 'EXCHANGE_READY';
    /** 已登记换出订货单，签收后完成售后。 */
    public const string EXCHANGE_ORDERED = 'EXCHANGE_ORDERED';

    protected static function syncPayment(SalesOrder $order): void
    {
        $order->setAttribute('payment_status', SalesOrder::dealerPaymentStatus($order));
        $order->save();
    }

    /** 先按原单数据权限定位换货申请，写入时保持原单到售后单的加锁顺序。 */
    public function exchangeForOrder(int $id, bool $lock = false): array
    {
        if (!CurrentUserContext::canAny(['waimao.menu.DmsAfterSales']) || !CurrentUserContext::canAny(['waimao.page.dealer_orders.create'])) {
            throw new BusinessException('无权登记换出订单', 403);
        }
        $tenantId = CurrentUserContext::tenantId();
        $returns = Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'id' => $id, 'kind' => 'EXCHANGE']);
        $orders = (new DealerOrderService())->merchantOrders()->whereIn('id', (clone $returns)->select('order_id'));
        if ($lock) {
            $orders->lockForUpdate();
            $returns->lockForUpdate();
        }
        $original = $orders->first();
        if (!$original) {
            throw new BusinessException('换货申请不存在或无权处理', 403);
        }
        return [
            'original' => $original,
            'return' => $returns->first(),
        ];
    }

    /** 核对换出单仍在同一账套，同一申请只保留一张有效换出单。 */
    public function checkExchangeOrder(SalesOrder $original, stdClass $return, DealerOrderDTO $form, array $quantities, array $channel): void
    {
        $book = $channel['mode'] === SalesStore::INDEPENDENT ? $form->storeId : 0;
        if ((int)$original->customer_id !== $form->customerId || (int)$original->dealer_store_id !== $form->storeId
            || (int)$return->accounting_store_id !== $book || $form->quoteId > 0 || $form->reorderId > 0) {
            throw new BusinessException('换出单必须沿用原单的经销商、供货渠道及账套', 409);
        }
        if ($return->status === self::EXCHANGE_ORDERED) {
            $canReplace = SalesOrder::query()->where('tenant_id', $original->tenant_id)->whereKey($return->exchange_order_id)
                ->whereIn('sales_status_code', ['DEALER_REJECTED', 'DEALER_CANCELLED'])->exists();
            if (!$canReplace) {
                throw new BusinessException('该售后单已有有效的换出订单', 409);
            }
        } elseif ($return->status !== self::EXCHANGE_READY) {
            throw new BusinessException('换货需先完成原商品验收及应退款项处理', 409);
        }
        $returned = json_decode($return->items, true, flags: JSON_THROW_ON_ERROR);
        if (array_sum($quantities) !== array_sum(array_column($returned, 'quantity'))) {
            throw new BusinessException('换出总件数须等于已验收的原商品件数', 422);
        }
    }

    /** 判断当前账号的订单范围内是否有可继续访问的售后。 */
    public function hasHistory(Builder $orders, int $tenantId): bool
    {
        return Db::table('dealer_returns')->where('tenant_id', $tenantId)
            ->whereIn('order_id', $orders->select('sales_orders.id'))->exists();
    }

    /** 将申请开关和可见历史投影到商户导航，独立于角色和套餐配置。 */
    public function merchantAccess(): array
    {
        $tenantId = CurrentUserContext::tenantId();
        $allowed = CurrentUserContext::canAny(['waimao.menu.DmsAfterSales'])
            && CurrentUserContext::canAny(['waimao.page.dealer_orders.view']);
        $enabled = $allowed && SystemSetting::dealerAfterSalesEnabled($tenantId);
        return [
            'afterSalesEnabled' => $enabled,
            'afterSalesVisible' => $enabled || ($allowed && $this->hasHistory((new DealerOrderService())->merchantOrders(), $tenantId)),
        ];
    }

    /** 验证退换数量与原发货批次后登记申请。 */
    public function apply(?stdClass $account, int $orderId, int $shipmentId, string $key, string $kind, string $reason, array $quantities, ?string $attachment): int
    {
        return Db::transaction(static function () use ($account, $orderId, $shipmentId, $key, $kind, $reason, $quantities, $attachment): int {
            $orders = new DealerOrderService();
            $query = $account === null
                ? $orders->merchantOrders()
                : SalesOrder::query()->where(['tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id])
                    ->whereNotNull('dealer_store_id')->where('sales_status_code', '<>', 'DEALER_SUPPLY')->whereNull('deleted_at');
            $order = $query->whereKey($orderId)->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权申请售后', 403);
            }
            if ($account !== null) {
                $orders->orderChannel($account, $order, 'after_sales');
            }
            $shipments = Db::table('dealer_shipments')->where(['tenant_id' => $order->tenant_id, 'order_id' => $orderId]);
            $shipment = (clone $shipments)->where('id', $shipmentId)->first();
            if (!$shipment || ($shipment->received_at === null && !in_array($kind, self::REPLACEMENT_KINDS, true))) {
                throw new BusinessException('请选择已签收的发货批次');
            }
            $returns = Db::table('dealer_returns')->where(['tenant_id' => $order->tenant_id, 'order_id' => $orderId]);
            $existing = (clone $returns)->where('request_id', $key)->first(['id', 'shipment_id', 'kind', 'reason', 'items', 'attachment']);
            if ($existing) {
                $prior = array_column(json_decode($existing->items, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'id');
                if ((int)$existing->shipment_id !== $shipmentId || $existing->kind !== $kind || $existing->reason !== $reason
                    || $prior !== $quantities || $existing->attachment !== $attachment) {
                    throw new BusinessException('同一请求编号对应不同的售后内容', 409);
                }
                return (int)$existing->id;
            }
            if (!SystemSetting::dealerAfterSalesEnabled((int)$order->tenant_id)) {
                throw new BusinessException('供货方已关闭新增售后申请，请联系业务员', 409);
            }
            $lines = array_column(json_decode($shipment->items, true, flags: JSON_THROW_ON_ERROR), null, 'id');
            $billingShipmentId = $shipmentId;
            $prices = array_column($lines, 'price', 'id');
            if ($shipment->replacement_return_id !== null) {
                $billingShipmentId = (int)(clone $returns)->where('id', $shipment->replacement_return_id)
                    ->value(Db::raw('COALESCE(billing_shipment_id, shipment_id)'));
                $pricedItems = (clone $shipments)->where('id', $billingShipmentId)->value('items');
                $prices = array_column(json_decode($pricedItems, true, flags: JSON_THROW_ON_ERROR), 'price', 'id');
            }
            $available = [];
            foreach ($lines as $line) {
                $available[$line['id']] = $line['quantity'] - ($line['gift_quantity'] ?? 0);
            }
            foreach ((clone $returns)->where('shipment_id', $shipmentId)->where('status', '<>', 'REJECTED')->pluck('items') as $items) {
                foreach (json_decode($items, true, flags: JSON_THROW_ON_ERROR) as $line) {
                    $available[$line['id']] -= $line['quantity'];
                }
            }
            $items = [];
            foreach ($quantities as $productId => $quantity) {
                if ($quantity > ($available[$productId] ?? 0)) {
                    throw new BusinessException('申请数量超过该批次剩余可售后数量', 409);
                }
                $items[] = ['id' => $productId, 'quantity' => $quantity, 'name_zh' => $lines[$productId]['name_zh'],
                    'unit_code' => $lines[$productId]['unit_code'], 'price' => $prices[$productId]];
            }
            $now = SalesOrder::nowString();
            // 员工代办归属真实经办人，避免把售后登记误记到经销商账号。
            $history = $account === null
                ? [['action' => 'applied_by_staff', 'reason' => $reason, 'operator_id' => CurrentUserContext::userId(), 'at' => $now]]
                : [];
            return (int)Db::table('dealer_returns')->insertGetId([
                'tenant_id' => $order->tenant_id, 'customer_id' => $order->customer_id, 'order_id' => $orderId,
                'shipment_id' => $shipmentId, 'dealer_user_id' => $account?->id ?? 0, 'accounting_store_id' => $shipment->accounting_store_id,
                'billing_shipment_id' => $billingShipmentId, 'kind' => $kind,
                'request_id' => $key, 'reason' => $reason, 'status' => 'PENDING', 'items' => json_encode($items, JSON_THROW_ON_ERROR),
                'history' => json_encode($history, JSON_THROW_ON_ERROR), 'attachment' => $attachment, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    /** 处理售后状态变化及其库存、应收和退款流水。 */
    public function change(int $id, string $action, string $reason, array $good, string $carrier, string $tracking): void
    {
        StockLedger::readCommittedForNextTransaction();
        Db::transaction(static function () use ($id, $action, $reason, $good, $carrier, $tracking): void {
            $tenantId = CurrentUserContext::tenantId();
            $query = Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'id' => $id]);
            $order = (new DealerOrderService())->merchantOrders()->whereIn('id', (clone $query)->select('order_id'))->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('售后单不存在或无权处理', 403);
            }
            $return = $query->lockForUpdate()->first();
            $required = ['approve' => 'PENDING', 'reject' => 'PENDING', 'receive' => 'APPROVED',
                'refund' => 'REFUND_PENDING', 'replace' => 'REPLACEMENT_PENDING'];
            if ($action === 'replace') {
                if ($return->kind === 'EXCHANGE') {
                    throw new BusinessException('换货须通过关联的换出订单发货', 409);
                }
                $shipment = Db::table('dealer_shipments')->where([
                    'tenant_id' => $tenantId, 'order_id' => $order->id, 'replacement_return_id' => $id,
                ])->first(['carrier', 'tracking_no']);
                if ($shipment !== null) {
                    $history = json_decode($return->history, true, flags: JSON_THROW_ON_ERROR);
                    if ($shipment->carrier !== $carrier || $shipment->tracking_no !== $tracking
                        || $history[array_key_last($history)]['reason'] !== $reason) {
                        throw new BusinessException('本售后单已补发，登记的补发内容不同', 409);
                    }
                    return;
                }
            }
            if ($return->status !== $required[$action]) {
                throw new BusinessException('当前售后状态无法执行此操作', 409);
            }
            $now = SalesOrder::nowString();
            $history = json_decode($return->history, true, flags: JSON_THROW_ON_ERROR);
            $history[] = ['action' => $action, 'reason' => $reason, 'operator_id' => CurrentUserContext::userId(), 'at' => $now];
            $update = ['history' => json_encode($history, JSON_THROW_ON_ERROR), 'updated_at' => $now];
            $refundOnly = $return->kind === 'REFUND_ONLY';
            if ($action === 'reject' || ($action === 'approve' && !$refundOnly)) {
                $approved = in_array($return->kind, self::REPLACEMENT_KINDS, true) ? 'REPLACEMENT_PENDING' : 'APPROVED';
                $query->update($update + ['status' => $action === 'approve' ? $approved : 'REJECTED']);
                return;
            }
            if ($action === 'replace') {
                $items = json_decode($return->items, true, flags: JSON_THROW_ON_ERROR);
                $quantities = array_column($items, 'quantity', 'id');
                $accountingId = (int)$return->accounting_store_id;
                $warehouseId = (int)Db::table('dealer_shipments')->where([
                    'tenant_id' => $tenantId, 'order_id' => $order->id, 'id' => $return->shipment_id,
                ])->value('warehouse_id');
                if ($accountingId === 0) {
                    StockLedger::lockWarehouseProducts($tenantId, $warehouseId, array_keys($quantities));
                    StockLedger::assertSharedStock($tenantId, $warehouseId, $quantities);
                } else {
                    $store = Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $accountingId])
                        ->lockForUpdate()->first(['id']);
                    if ($store === null) {
                        throw new BusinessException('原订单独立账套不存在', 409);
                    }
                    DealerFulfillmentService::assertStoreStock($tenantId, $accountingId, $quantities);
                }
                $shipmentId = Db::table('dealer_shipments')->insertGetId([
                    'tenant_id' => $tenantId, 'order_id' => $order->id, 'accounting_store_id' => $accountingId,
                    'warehouse_id' => $warehouseId, 'operator_id' => CurrentUserContext::userId(),
                    'replacement_return_id' => $id, 'request_id' => bin2hex(random_bytes(32)),
                    'carrier' => $carrier, 'tracking_no' => $tracking, 'amount' => '0.0000', 'created_at' => $now,
                    'items' => json_encode(array_map(static fn (array $item): array => array_replace(
                        $item, ['price' => '0.0000', 'amount' => '0.0000']
                    ), $items), JSON_THROW_ON_ERROR),
                ]);
                foreach ($quantities as $productId => $quantity) {
                    $ledger = ['tenant_id' => $tenantId, 'product_id' => $productId, 'source_type' => 'DEALER_SHIPMENT',
                        'source_id' => $shipmentId, 'occurred_at' => $now];
                    if ($accountingId === 0) {
                        Db::table('stock_ledgers')->insert($ledger + ['warehouse_id' => $warehouseId, 'change_type' => 'OUT', 'change_qty' => $quantity]);
                    } else {
                        Db::table('dealer_store_stock_ledgers')->insert($ledger + ['store_id' => $accountingId, 'change_qty' => -$quantity]);
                    }
                }
                $query->update($update + ['status' => 'RESHIPPED']);
                return;
            }
            $billingShipmentId = (int)($return->billing_shipment_id ?? $return->shipment_id);
            $bills = Db::table('receivables')->where([
                'tenant_id' => $tenantId, 'customer_id' => $order->customer_id, 'accounting_store_id' => $return->accounting_store_id,
                'source_type' => 'DEALER_SHIPMENT', 'source_id' => $billingShipmentId,
            ])->whereNull('deleted_at');
            $bill = $bills->lockForUpdate()->first(['id', 'total_amount', 'received_amount']);
            if ($action === 'refund') {
                if (!$bill || Money::cmp($bill->received_amount, $return->refund_amount) < 0) {
                    throw new BusinessException('原账单已调整，请核对本次退款与原收款余额', 409);
                }
                $total = Money::sub($bill->total_amount, $return->refund_amount);
                $paid = Money::sub($bill->received_amount, $return->refund_amount);
                $bills->update(['total_amount' => $total, 'received_amount' => $paid, 'updated_at' => $now]);
                self::syncPayment($order);
                $query->update($update + [
                    'status' => $return->kind === 'EXCHANGE' ? self::EXCHANGE_READY : 'COMPLETED', 'refunded_at' => $now,
                ]);
                return;
            }
            $items = json_decode($return->items, true, flags: JSON_THROW_ON_ERROR);
            // 仅退款由审核直接确认冲账，库存仍以原发货为准。
            if ($refundOnly) {
                $good = [];
            }
            $requested = array_column($items, 'quantity', 'id');
            foreach ($good as $productId => $quantity) {
                if (!isset($requested[$productId]) || $quantity > $requested[$productId]) {
                    throw new BusinessException('良品数量不得超过本次退货数量');
                }
            }
            $shipment = Db::table('dealer_shipments')->where(['tenant_id' => $tenantId, 'order_id' => $order->id,
                'id' => $billingShipmentId])->first(['warehouse_id', 'amount', 'items']);
            $previous = Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'order_id' => $order->id])
                ->whereRaw('COALESCE(billing_shipment_id, shipment_id) = ?', [$billingShipmentId]);
            $previousAmount = '0.0000';
            $returnedQuantities = [];
            foreach ((clone $previous)->whereNotNull('received_at')->get(['items', 'amount']) as $prior) {
                $previousAmount = Money::add($previousAmount, $prior->amount);
                foreach (json_decode($prior->items, true, flags: JSON_THROW_ON_ERROR) as $line) {
                    $returnedQuantities[$line['id']] = ($returnedQuantities[$line['id']] ?? 0) + $line['quantity'];
                }
            }
            foreach ($items as &$item) {
                if (!$refundOnly) {
                    $item['good'] = $good[$item['id']] ?? 0;
                }
                $returnedQuantities[$item['id']] = ($returnedQuantities[$item['id']] ?? 0) + $item['quantity'];
            }
            unset($item);
            // 以发货批次实际行金额累计分摊，最后一件退清包装换算尾差。
            $gross = '0.0000';
            foreach (json_decode($shipment->items, true, flags: JSON_THROW_ON_ERROR) as $line) {
                $quantity = $returnedQuantities[$line['id']] ?? 0;
                if ($quantity > 0) {
                    $paid = $line['quantity'] - ($line['gift_quantity'] ?? 0);
                    $gross = Money::add($gross, bcdiv(bcmul($line['amount'], (string)$quantity, 12), (string)$paid, 12));
                }
            }
            $fullBill = $bill ? Money::add($bill->total_amount, $previousAmount) : '0.0000';
            $pendingRefund = '0.0000';
            $pendingRows = $previous->where('status', 'REFUND_PENDING')->pluck('refund_amount');
            foreach ($pendingRows as $pending) {
                $pendingRefund = Money::add($pendingRefund, $pending);
            }
            $fullBill = Money::sub($fullBill, $pendingRefund);
            $earned = Money::cmp($shipment->amount, '0') === 0 ? '0.0000'
                : Money::format(bcdiv(bcmul($gross, $fullBill, 12), $shipment->amount, 8));
            $credit = Money::sub($earned, $previousAmount);
            $unpaid = $bill ? Money::sub($bill->total_amount, $bill->received_amount) : '0.0000';
            $applied = Money::gt($credit, $unpaid) ? $unpaid : $credit;
            $refund = Money::sub($credit, $applied);
            if ($bill && Money::gt($applied, '0')) {
                $total = Money::sub($bill->total_amount, $applied);
                $status = Money::cmp($total, $bill->received_amount) === 0 ? 'RECEIVED'
                    : (Money::gt($bill->received_amount, '0') ? 'PARTIAL' : 'UNRECEIVED');
                $bills->update(['total_amount' => $total, 'status' => $status, 'updated_at' => $now]);
                self::syncPayment($order);
            }
            if ($good !== []) {
                if ((int)$return->accounting_store_id === 0) {
                    StockLedger::lockWarehouseProducts($tenantId, $shipment->warehouse_id, array_keys($good), false);
                } else {
                    Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $return->accounting_store_id])
                        ->lockForUpdate()->first(['id']);
                }
                foreach ($good as $productId => $quantity) {
                    $ledger = ['tenant_id' => $tenantId, 'product_id' => $productId, 'source_type' => 'DEALER_RETURN',
                        'source_id' => $id, 'change_qty' => $quantity, 'occurred_at' => $now];
                    if ((int)$return->accounting_store_id === 0) {
                        Db::table('stock_ledgers')->insert($ledger + ['warehouse_id' => $shipment->warehouse_id, 'change_type' => 'IN']);
                    } else {
                        Db::table('dealer_store_stock_ledgers')->insert($ledger + ['store_id' => $return->accounting_store_id]);
                    }
                }
            }
            $settled = $return->kind === 'EXCHANGE' ? self::EXCHANGE_READY : 'COMPLETED';
            $query->update($update + [
                'status' => Money::gt($refund, '0') ? 'REFUND_PENDING' : $settled,
                // 账单与提成用受理时间记账，实物入库以库存流水为准。
                'items' => json_encode($items, JSON_THROW_ON_ERROR), 'amount' => $credit, 'refund_amount' => $refund, 'received_at' => $now,
            ]);
            (new DealerCompensationService())->reverseCommission($order, $id, $billingShipmentId, $now);
        });
    }
}
