<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Product;
use app\merchant\model\SalesOrder;
use app\merchant\model\StockLedger;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\finance\DealerCompensationService;
use app\dealer\service\finance\DealerCreditService;
use support\Db;

/** 事务化处理订单变更、确认、库存预占和发货。 */
final class DealerFulfillmentService
{
    /** 根据审核动作处理待变更明细及其库存占用。 */
    public function revise(SalesOrder $order, array $quantities, string $reason, int $actor, string $action, int $expectedVersion): void
    {
        $snapshot = $order->dealer_order_snapshot;
        if (isset($snapshot['promotion'])) {
            throw new BusinessException('优惠订单请取消后重新订货，重新匹配活动', 409);
        }
        if (array_column($snapshot['items'], 'order_unit') !== [] || array_column($snapshot['items'], 'order_lines') !== []) {
            throw new BusinessException('按辅助单位下单的订单，请取消后重新订货', 409);
        }
        if (isset($snapshot['exchange_return_id'])) {
            throw new BusinessException('换出订单的商品和差价已确认，请取消后重新登记', 409);
        }
        if ($order->sales_status_code !== 'DEALER_CONFIRMED' || $order->shipping_status !== 'NOT_SHIPPED'
            || $order->quotation_id || ($snapshot['cancel_request']['status'] ?? null) === 'PENDING') {
            throw new BusinessException('仅未发货且未使用正式报价的已确认订单可调整订购数量', 409);
        }
        $version = array_key_last($snapshot['revisions'] ?? []);
        $revision = $version === null ? null : $snapshot['revisions'][$version];
        $pending = ($revision['status'] ?? null) === 'PENDING';
        $now = SalesOrder::nowString();
        if ($action === 'request') {
            if ($pending) {
                throw new BusinessException('该订单已有待审核变更', 409);
            }
            $original = array_column($snapshot['items'], 'quantity', 'id');
            if ($quantities === [] || array_diff_key($quantities, $original) || $quantities == $original) {
                throw new BusinessException('请调整原订单商品的订购数量，并至少保留一个商品');
            }
            $items = [];
            $subtotal = '0.0000';
            foreach ($snapshot['items'] as $line) {
                $quantity = $quantities[$line['id']] ?? 0;
                if (!$quantity) {
                    continue;
                }
                Product::assertDealerQuantity($line, $quantity);
                $line = Product::dealerPriceForQuantity($line, $quantity, true);
                $amount = Money::mul($line['price'], $quantity);
                $items[] = array_replace($line, ['quantity' => $quantity, 'amount' => $amount]);
                $subtotal = Money::add($subtotal, $amount);
            }
            $tax = DealerOrderService::calculateTax($snapshot['tax'] ?? null, $subtotal, '0', '0');
            $total = ($tax['mode'] ?? null) === 'EXCLUSIVE' ? Money::add($subtotal, $tax['amount']) : $subtotal;
            if (Money::cmp($total, '100000000000000') >= 0) {
                throw new BusinessException('调整后订单金额超出允许范围');
            }
            $snapshot['revisions'][] = [
                'status' => 'PENDING', 'dealer_user_id' => $actor, 'reason' => $reason, 'requested_at' => $now,
                'previous_items' => $snapshot['items'], 'previous_total' => $snapshot['total'],
                'items' => $items, 'subtotal' => $subtotal, 'total' => $total, 'tax' => $tax,
            ];
        } else {
            if (!$pending || $version + 1 !== $expectedVersion) {
                throw new BusinessException('该变更已处理，请重新打开订单', 409);
            }
            if ($action === 'approve') {
                $tenantId = (int)$order->tenant_id;
                $accountingId = (int)$snapshot['accounting_store_id'];
                (new DealerCreditService())->reviseOrder(
                    (int)$order->tenant_id, (int)$order->customer_id, $snapshot['credit'] ?? [],
                    (string)$snapshot['total'], (string)$revision['total']
                );
                if ($order->dealer_store_id > 0 && !Db::table('sales_stores')->where([
                    'tenant_id' => $tenantId, 'id' => $order->dealer_store_id, 'mode' => $snapshot['mode'], 'enabled' => 1,
                ])->lockForUpdate()->first(['id'])) {
                    throw new BusinessException('订单所属门店已停用或调整经营主体', 409);
                }
                $original = array_column($snapshot['items'], 'quantity', 'id');
                $quantities = array_column($revision['items'], 'quantity', 'id');
                $delta = [];
                foreach ($original as $productId => $quantity) {
                    $delta[$productId] = ($quantities[$productId] ?? 0) - $quantity;
                }
                if ($accountingId === 0) {
                    foreach (SalesOrder::warehouseBatches($snapshot, $delta) as $warehouse => $batch) {
                        StockLedger::lockWarehouseProducts($tenantId, $warehouse, array_keys($batch));
                        StockLedger::assertSharedStock($tenantId, $warehouse, $batch);
                    }
                } else {
                    $reserved = Db::table('dealer_stock_reservations')->where(['tenant_id' => $tenantId, 'accounting_store_id' => $accountingId])
                        ->whereIn('product_id', array_keys($delta))->lockForUpdate()->get(['product_id', 'quantity']);
                    foreach ($reserved as $line) {
                        $delta[$line->product_id] = Money::add($delta[$line->product_id], $line->quantity);
                    }
                    $stock = Db::table('dealer_store_stock_ledgers')->where(['tenant_id' => $tenantId, 'store_id' => $accountingId])
                        ->whereIn('product_id', array_keys($delta))->groupBy('product_id')->selectRaw('product_id, SUM(change_qty) as quantity')
                        ->pluck('quantity', 'product_id');
                    foreach ($delta as $productId => $quantity) {
                        if (Money::cmp($stock[$productId] ?? '0', $quantity) < 0) {
                            throw new BusinessException('本门店库存不足，商品 ID ' . $productId, 409);
                        }
                    }
                }
                $scope = ['tenant_id' => $tenantId, 'order_id' => $order->id];
                Db::table('dealer_stock_reservations')->where($scope)->whereNotIn('product_id', array_keys($quantities))->delete();
                $lines = Db::table('sales_order_items')->where(['tenant_id' => $tenantId, 'sales_order_id' => $order->id]);
                (clone $lines)->whereNotIn('product_id', array_keys($quantities))->delete();
                foreach ($revision['items'] as $line) {
                    Db::table('dealer_stock_reservations')->where($scope + ['product_id' => $line['id']])->update(['quantity' => $line['quantity']]);
                    (clone $lines)->where('product_id', $line['id'])->update([
                        'quantity' => $line['quantity'], 'unit_price' => $line['price'], 'amount' => $line['amount'],
                    ]);
                }
                $snapshot['items'] = $revision['items'];
                $snapshot['subtotal'] = $order->total_amount = $revision['subtotal'] ?? $revision['total'];
                $snapshot['total'] = $order->final_amount = $revision['total'];
                $snapshot['tax'] = $revision['tax'] ?? null;
            }
            $snapshot['revisions'][$version]['status'] = $action === 'approve' ? 'APPROVED' : 'REJECTED';
            $snapshot['revisions'][$version]['review_reason'] = $reason;
            $snapshot['revisions'][$version]['reviewed_by'] = $actor;
            $snapshot['revisions'][$version]['reviewed_at'] = $now;
        }
        $order->dealer_order_snapshot = $snapshot;
        $order->save();
    }

    /** 审核待确认订单的履约数量，保存每个发货仓的预占。 */
    public function confirm(int $orderId, int $warehouseId, string $reason, array $warehouses, ?SalesOrder $submitted): void
    {
        if ($submitted === null) {
            StockLedger::readCommittedForNextTransaction();
        }
        Db::transaction(static function () use ($orderId, $warehouseId, $reason, $warehouses, $submitted): void {
            $order = $submitted ?? (new DealerOrderService())->merchantOrders()->whereKey($orderId)->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权审核', 403);
            }
            $tenantId = (int)$order->tenant_id;
            $snapshot = $order->dealer_order_snapshot;
            $accountingId = (int)$snapshot['accounting_store_id'];
            (new DealerCreditService())->confirmOrder((int)$order->tenant_id, (int)$order->customer_id, $snapshot['credit'] ?? []);
            if ($order->dealer_store_id > 0 && !Db::table('sales_stores')->where([
                'tenant_id' => $tenantId, 'id' => $order->dealer_store_id, 'mode' => $snapshot['mode'], 'enabled' => 1,
            ])->lockForUpdate()->first(['id'])) {
                throw new BusinessException('订单所属门店已停用或调整经营主体', 409);
            }
            $warehouseId = $accountingId === 0 ? $warehouseId : 0;
            $order->confirmDealerOrder($submitted === null ? CurrentUserContext::userId() : null, $warehouseId, $warehouses, $reason);
            $requested = array_column($snapshot['items'], 'quantity', 'id');
            $reservation = ['tenant_id' => $tenantId, 'order_id' => $orderId, 'accounting_store_id' => $accountingId];
            $rows = [];
            foreach (SalesOrder::warehouseBatches($order->getAttribute('dealer_order_snapshot'), $requested) as $warehouse => $batch) {
                if ($accountingId === 0) {
                    StockLedger::lockWarehouseProducts($tenantId, $warehouse, array_keys($batch));
                    StockLedger::assertSharedStock($tenantId, $warehouse, $batch);
                } else {
                    self::assertStoreStock($tenantId, $accountingId, $batch);
                }
                foreach ($batch as $productId => $quantity) {
                    $rows[] = $reservation + ['warehouse_id' => $warehouse, 'product_id' => $productId, 'quantity' => $quantity];
                }
            }
            Db::table('dealer_stock_reservations')->insert($rows);
        });
    }

    /** 校验渠道仓在当前操作中的可用库存。 */
    public static function assertStoreStock(int $tenantId, int $storeId, array $requested): void
    {
        $products = array_keys($requested);
        $reserved = Db::table('dealer_stock_reservations')->where([
            'tenant_id' => $tenantId, 'accounting_store_id' => $storeId,
        ])->whereIn('product_id', $products)->groupBy('product_id')->lockForUpdate()
            ->selectRaw('product_id, SUM(quantity) as quantity')->pluck('quantity', 'product_id');
        $stock = Db::table('dealer_store_stock_ledgers')->where(['tenant_id' => $tenantId, 'store_id' => $storeId])
            ->whereIn('product_id', $products)->groupBy('product_id')->lockForUpdate()
            ->selectRaw('product_id, SUM(change_qty) as quantity')->pluck('quantity', 'product_id');
        foreach ($requested as $productId => $quantity) {
            if (Money::cmp(Money::sub($stock[$productId] ?? '0', $reserved[$productId] ?? '0'), $quantity) < 0) {
                throw new BusinessException('本门店库存不足，商品 ID ' . $productId, 409);
            }
        }
    }

    /** 提示单品当前缺货，正式预占仍在订单确认时执行。 */
    public function stockShortages(int $tenantId, int $accountingStoreId, array $requested): array
    {
        if ($requested === []) {
            return [];
        }
        $products = array_keys($requested);
        $reserved = Db::table('dealer_stock_reservations')->where([
            'tenant_id' => $tenantId, 'accounting_store_id' => $accountingStoreId,
        ])->whereIn('product_id', $products)->groupBy('warehouse_id', 'product_id')
            ->selectRaw('warehouse_id, product_id, SUM(quantity) as quantity')->get()
            ->groupBy('warehouse_id')->map(static fn ($rows) => $rows->pluck('quantity', 'product_id'));
        $stock = $accountingStoreId === 0
            ? Db::table('stock_ledgers as sl')->where('sl.tenant_id', $tenantId)->whereIn('sl.product_id', $products)
                ->whereIn('sl.warehouse_id', Db::table('warehouses')->where(['tenant_id' => $tenantId, 'status' => 1])
                    ->whereNull('deleted_at')->select('id'))
                ->groupBy('sl.warehouse_id', 'sl.product_id')->select(['sl.warehouse_id', 'sl.product_id'])
                ->selectRaw(StockLedger::stockQtyExpression() . ' as quantity')->get()
            : Db::table('dealer_store_stock_ledgers')->where(['tenant_id' => $tenantId, 'store_id' => $accountingStoreId])
                ->whereIn('product_id', $products)->groupBy('product_id')
                ->selectRaw('0 as warehouse_id, product_id, SUM(change_qty) as quantity')->get();
        foreach ($stock as $line) {
            $productId = $line->product_id;
            $held = $reserved[$line->warehouse_id][$productId] ?? '0';
            if (isset($requested[$productId]) && Money::cmp(Money::sub($line->quantity, $held), $requested[$productId]) >= 0) {
                unset($requested[$productId]);
            }
        }
        return array_keys($requested);
    }

    /** 完成实际出库，记录发货及其应收和提成。 */
    public function ship(int $orderId, array $quantities, string $requestId, string $carrier, string $trackingNo): array
    {
        StockLedger::readCommittedForNextTransaction();
        return Db::transaction(static function () use ($orderId, $quantities, $requestId, $carrier, $trackingNo): array {
            $order = (new DealerOrderService())->merchantOrders()->whereKey($orderId)->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权发货', 403);
            }
            $tenantId = (int)$order->tenant_id;
            $shipmentKey = ['tenant_id' => $tenantId, 'order_id' => $orderId, 'request_id' => $requestId];
            $existing = Db::table('dealer_shipments')->where($shipmentKey)->lockForUpdate()->first(['id', 'carrier', 'tracking_no', 'items']);
            if ($existing !== null) {
                $shipped = array_column(json_decode($existing->items, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'id');
                if ($shipped !== $quantities || $existing->carrier !== $carrier || $existing->tracking_no !== $trackingNo) {
                    throw new BusinessException('同一请求编号对应不同发货内容', 409);
                }
                return ['id' => $existing->id, 'shipping_status' => $order->shipping_status];
            }
            if ($order->sales_status_code !== 'DEALER_CONFIRMED' || !in_array($order->shipping_status, ['NOT_SHIPPED', 'PARTIAL'], true)) {
                throw new BusinessException('该订单当前无法发货', 409);
            }
            $snapshot = $order->dealer_order_snapshot;
            if (isset($snapshot['exchange_return_id']) && $quantities != array_column($snapshot['items'], 'quantity', 'id')) {
                throw new BusinessException('换出商品请按换出订单一次发齐', 409);
            }
            if (($snapshot['cancel_request']['status'] ?? null) === 'PENDING') {
                throw new BusinessException('请先处理该订单的取消申请', 409);
            }
            if (($snapshot['revisions'][array_key_last($snapshot['revisions'] ?? [])]['status'] ?? null) === 'PENDING') {
                throw new BusinessException('请先处理该订单的变更申请', 409);
            }
            $accountingId = (int)$snapshot['accounting_store_id'];
            $batches = SalesOrder::warehouseBatches($snapshot, $quantities);
            if (count($batches) !== 1) {
                throw new BusinessException('同一发货批次只能使用一个仓库，请按仓库分批发货', 409);
            }
            $warehouseId = (int)array_key_first($batches);
            if ($accountingId === 0) {
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, array_keys($quantities));
            } else {
                Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $accountingId])->lockForUpdate()->first(['id']);
            }
            $reserved = Db::table('dealer_stock_reservations')->where(['tenant_id' => $tenantId, 'order_id' => $orderId]);
            $remaining = (clone $reserved)->where(['warehouse_id' => $warehouseId, 'accounting_store_id' => $accountingId])
                ->whereIn('product_id', array_keys($quantities))
                ->lockForUpdate()->pluck('quantity', 'product_id')->all();
            $lines = array_column($snapshot['items'], null, 'id');
            $batch = [];
            $amount = '0.0000';
            foreach ($quantities as $productId => $quantity) {
                if (!isset($remaining[$productId]) || Money::cmp($remaining[$productId], $quantity) < 0) {
                    throw new BusinessException('发货量超过待发数量，商品 ID ' . $productId, 409);
                }
                $remaining[$productId] = Money::sub($remaining[$productId], $quantity);
                $line = $lines[$productId];
                // 同 SKU 分批时，先交付付费件，再交付赠品。
                $paidRemaining = max(0, $line['quantity'] - ($line['gift_quantity'] ?? 0) - ($line['shipped_quantity'] ?? 0));
                $paidQuantity = min($quantity, $paidRemaining);
                $lineAmount = Money::mul($line['price'], $paidQuantity);
                if (isset($line['unit_factor']) || isset($line['order_lines'])) {
                    $paidBefore = min($line['quantity'] - ($line['gift_quantity'] ?? 0), $line['shipped_quantity'] ?? 0);
                    $lineAmount = Money::sub(
                        DealerOrderService::paidLineAmount($line, $paidBefore + $paidQuantity),
                        DealerOrderService::paidLineAmount($line, $paidBefore)
                    );
                    $line['price'] = $paidQuantity === 0 ? '0.0000' : bcdiv($lineAmount, (string)$paidQuantity, 16);
                    unset($line['unit_factor'], $line['order_quantity'], $line['order_price'], $line['order_unit'], $line['order_lines']);
                }
                $line['quantity'] = $quantity;
                $line['amount'] = $lineAmount;
                if (isset($line['gift_quantity'])) {
                    $line['gift_quantity'] = $quantity - $paidQuantity;
                }
                $batch[] = $line;
                $amount = Money::add($amount, $lineAmount);
            }
            $now = SalesOrder::nowString();
            $shipmentId = Db::table('dealer_shipments')->insertGetId($shipmentKey + [
                'warehouse_id' => $warehouseId, 'accounting_store_id' => $accountingId, 'operator_id' => CurrentUserContext::userId(),
                'carrier' => $carrier, 'tracking_no' => $trackingNo, 'amount' => $amount,
                'items' => json_encode($batch, JSON_THROW_ON_ERROR), 'created_at' => $now,
            ]);
            (new DealerCompensationService())->recordShipment($order, $shipmentId, $batch, $now);
            foreach ($quantities as $productId => $quantity) {
                if ($remaining[$productId] === '0.0000') {
                    (clone $reserved)->where('product_id', $productId)->delete();
                    unset($remaining[$productId]);
                } else {
                    (clone $reserved)->where('product_id', $productId)->update(['quantity' => $remaining[$productId]]);
                }
                Db::table('sales_order_items')->where(['tenant_id' => $tenantId, 'sales_order_id' => $orderId, 'product_id' => $productId])
                    ->increment('shipped_qty', $quantity);
                $ledger = ['tenant_id' => $tenantId, 'product_id' => $productId, 'source_type' => 'DEALER_SHIPMENT',
                    'source_id' => $shipmentId, 'occurred_at' => $now];
                if ($accountingId === 0) {
                    Db::table('stock_ledgers')->insert($ledger + ['warehouse_id' => $warehouseId, 'change_type' => 'OUT', 'change_qty' => $quantity]);
                } else {
                    Db::table('dealer_store_stock_ledgers')->insert($ledger + ['store_id' => $accountingId, 'change_qty' => -$quantity]);
                }
            }
            if ($accountingId === 0) {
                StockLedger::assertSharedStock($tenantId, $warehouseId, array_fill_keys(array_keys($quantities), '0'));
            }
            $previous = '0.0000';
            $priorShipments = Db::table('dealer_shipments')->where(['tenant_id' => $tenantId, 'order_id' => $orderId])
                ->where('id', '<>', $shipmentId)->lockForUpdate()->pluck('amount');
            foreach ($priorShipments as $priorShipment) {
                $previous = Money::add($previous, $priorShipment);
            }
            $total = $order->final_amount;
            $subtotal = $order->total_amount;
            $grossShipped = Money::add($previous, $amount);
            $accrued = Money::format(bcdiv(bcmul($grossShipped, $total, 12), $subtotal, 8));
            $priorAccrued = Money::format(bcdiv(bcmul((string)$previous, $total, 12), $subtotal, 8));
            $receivable = Money::sub($accrued, $priorAccrued);
            if (Money::gt($receivable, '0')) {
                Db::table('receivables')->insert([
                    'tenant_id' => $tenantId, 'accounting_store_id' => $accountingId, 'receivable_no' => 'DS' . $shipmentId,
                    'source_type' => 'DEALER_SHIPMENT', 'source_id' => $shipmentId, 'customer_id' => $order->customer_id,
                    'currency_code' => 'CNY', 'total_amount' => $receivable, 'status' => 'UNRECEIVED',
                    'due_date' => !empty($snapshot['credit']['enabled'])
                        ? date('Y-m-d', strtotime('+' . (int)$snapshot['credit']['payment_terms_days'] . ' days'))
                        : date('Y-m-d'),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            foreach ($snapshot['items'] as &$item) {
                if (isset($quantities[$item['id']])) {
                    $item['shipped_quantity'] = ($item['shipped_quantity'] ?? 0) + $quantities[$item['id']];
                }
            }
            unset($item);
            $order->dealer_order_snapshot = $snapshot;
            $order->shipping_status = (clone $reserved)->lockForUpdate()->first(['product_id']) === null ? 'SHIPPED' : 'PARTIAL';
            if ($order->shipping_status === 'SHIPPED' && !Money::gt($receivable, '0')) {
                $order->payment_status = SalesOrder::dealerPaymentStatus($order);
            }
            $order->save();
            return ['id' => $shipmentId, 'shipping_status' => $order->shipping_status];
        });
    }
}
