<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\dealer\service\sales\DealerFulfillmentService;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\Receivable;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesStore;
use app\merchant\model\StockLedger;
use app\merchant\model\Supplier;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\finance\FinancePayableSyncService;
use support\Db;

/** 管理独立门店补货及对应的厂家和门店账务。 */
final class DealerReplenishmentService
{
    /** 从收发事件和结算记录重算授权方的期间对账。 */
    public function statement(SalesStore $store, string $from, string $to, bool $factoryVisible): array
    {
        $events = Db::table('dealer_store_replenishment_events as e')
            ->join('dealer_store_replenishments as o', static function ($join): void {
                $join->on('o.tenant_id', '=', 'e.tenant_id')->on('o.id', '=', 'e.replenishment_id');
            })->where(['o.tenant_id' => $store->tenant_id, 'o.store_id' => $store->id]);
        $base = (clone $events)->select('o.id as replenishment_id');
        $entries = (clone $base)->whereIn('e.action', ['RECEIVE', 'RETURN'])->selectRaw(
            "'STORE' AS book, e.action AS kind, DATE(e.created_at) AS day, e.id AS entry_id, COALESCE(e.shipment_id, e.id) AS batch_id,
            e.amount, IF(e.action = 'RETURN', -e.amount, e.amount) AS movement"
        );
        foreach ($factoryVisible ? ['STORE', 'FACTORY'] : ['STORE'] as $book) {
            $factory = $book === 'FACTORY';
            if ($factory) {
                $entries->unionAll((clone $base)->whereIn('e.action', ['SHIP', 'SHORT', 'RETURN'])->selectRaw(
                    "'FACTORY' AS book, e.action AS kind, DATE(e.created_at) AS day, e.id AS entry_id, COALESCE(e.shipment_id, e.id) AS batch_id,
                    e.amount, IF(e.action = 'SHIP', e.amount, -e.amount) AS movement"
                ));
            }
            $bills = $factory ? 'receivables' : 'payables';
            $paymentTable = $factory ? 'receivable_payments' : 'payable_payments';
            $billColumn = $factory ? 'receivable_id' : 'payable_id';
            $payments = (clone $base)->join($bills . ' as b', static function ($join): void {
                $join->on('b.tenant_id', '=', 'e.tenant_id')->on('b.source_id', '=', 'e.id');
            })->join($paymentTable . ' as p', static function ($join) use ($billColumn): void {
                $join->on('p.tenant_id', '=', 'b.tenant_id')->on('p.' . $billColumn, '=', 'b.id');
            })->where(['e.action' => $factory ? 'SHIP' : 'RECEIVE',
                'b.accounting_store_id' => $factory ? 0 : $store->id, 'b.source_type' => 'STORE_REPLENISHMENT']);
            if ($factory) {
                $payments->whereNull('b.deleted_at');
            } else {
                $payments->where('p.is_paid', 1);
            }
            $entries->unionAll($payments->selectRaw(
                "? AS book, IF(p.amount < 0, 'REFUND', 'PAYMENT') AS kind, p.payment_date AS day, p.id AS entry_id,
                COALESCE(e.shipment_id, e.id) AS batch_id, ABS(p.amount) AS amount, -p.amount AS movement", [$book]
            ));
        }
        $stream = Db::query()->fromSub($entries, 'movement');
        $opening = (clone $stream)->where('day', '<', $from)->groupBy('book')
            ->selectRaw("0, book, 'OPENING', NULL, 0, 0, 0, SUM(movement)");
        $period = $stream->whereBetween('day', [$from, $to])->orderBy('day')->orderBy('replenishment_id')
            ->orderBy('entry_id')->orderBy('book')->limit(5001);
        $combined = Db::query()->fromSub($period, 'period')->unionAll($opening);
        $events = Db::query()->fromSub($combined, 'statement')->orderBy('day')->orderBy('replenishment_id')
            ->orderByRaw("FIELD(kind, 'SHIP', 'RECEIVE', 'SHORT', 'RETURN', 'PAYMENT', 'REFUND')")
            ->orderBy('entry_id')->orderBy('book')->get();
        $balances = [];
        foreach ($factoryVisible ? ['STORE', 'FACTORY'] : ['STORE'] as $book) {
            $balances[$book] = ['opening' => '0.0000', 'closing' => '0.0000',
                'billed' => '0.0000', 'credited' => '0.0000', 'paid' => '0.0000', 'refunded' => '0.0000'];
        }
        $rows = [];
        foreach ($events as $row) {
            $balance = &$balances[$row->book];
            if ($row->kind === 'OPENING') {
                $balance['opening'] = $balance['closing'] = Money::format($row->movement);
                continue;
            }
            $field = match ($row->kind) {
                'SHIP', 'RECEIVE' => 'billed',
                'SHORT', 'RETURN' => 'credited',
                'PAYMENT' => 'paid',
                'REFUND' => 'refunded',
            };
            $balance[$field] = Money::add($balance[$field], $row->amount);
            $balance['closing'] = Money::add($balance['closing'], $row->movement);
            $rows[] = $row;
        }
        if (count($rows) > 5000) {
            throw new BusinessException('期间补货流水超过 5000 条，请缩短对账日期');
        }
        return ['from' => $from, 'to' => $to, 'books' => $balances, 'entries' => $rows];
    }

    /** 按原入库记录办理退回，冲减库存和关联账款。 */
    public function returnStock(int $id, int $receiptId, array $quantities, string $reason, string $key, ?array $refund): int
    {
        StockLedger::readCommittedForNextTransaction();
        return Db::transaction(static function () use ($id, $receiptId, $quantities, $reason, $key, $refund): int {
            $tenantId = CurrentUserContext::tenantId();
            $order = Db::table('dealer_store_replenishments')->where(['tenant_id' => $tenantId, 'id' => $id])
                ->whereIn('store_id', SalesStore::accessible()->select('sales_stores.id'))->lockForUpdate()->first();
            if (!$order || !SalesStore::accessible()->whereKey($order->store_id)->where('mode', SalesStore::INDEPENDENT)->lockForUpdate()->first(['id'])) {
                throw new BusinessException('独立门店补货单不存在或无权操作', 403);
            }
            $scope = ['tenant_id' => $tenantId, 'replenishment_id' => $id];
            $events = Db::table('dealer_store_replenishment_events')->where($scope);
            $existing = (clone $events)->where('request_id', $key)->first();
            if ($existing) {
                $oldRefund = json_decode($existing->refund ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                if ($existing->action !== 'RETURN' || (int)$existing->shipment_id !== $receiptId || $existing->reason !== $reason
                    || array_column(json_decode($existing->items, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'id') !== $quantities
                    || ($oldRefund === null) !== ($refund === null)
                    || ($refund !== null && array_diff_assoc($refund, $oldRefund ?? []) !== [])) {
                    throw new BusinessException('同一请求编号对应不同补货操作', 409);
                }
                return (int)$existing->id;
            }
            $receipt = (clone $events)->where(['id' => $receiptId, 'action' => 'RECEIVE'])->first(['shipment_id', 'items']);
            if (!$receipt) {
                throw new BusinessException('请选择本补货单的已入库批次', 404);
            }
            $items = array_column(json_decode($receipt->items, true, flags: JSON_THROW_ON_ERROR), null, 'id');
            $remaining = array_column($items, 'quantity', 'id');
            foreach ((clone $events)->where(['action' => 'RETURN', 'shipment_id' => $receiptId])->pluck('items') as $returned) {
                foreach (json_decode($returned, true, flags: JSON_THROW_ON_ERROR) as $line) {
                    $remaining[$line['id']] -= $line['quantity'];
                }
            }
            StockLedger::lockWarehouseProducts($tenantId, $order->warehouse_id, array_keys($quantities));
            DealerFulfillmentService::assertStoreStock($tenantId, (int)$order->store_id, $quantities);
            $lines = [];
            $amount = '0.0000';
            foreach ($quantities as $productId => $quantity) {
                if ($quantity > ($remaining[$productId] ?? 0)) {
                    throw new BusinessException('退回数量超过批次可退数量，商品 ID ' . $productId, 409);
                }
                $lineAmount = Money::mul($items[$productId]['price'], $quantity);
                $amount = Money::add($amount, $lineAmount);
                $lines[] = array_replace($items[$productId], ['quantity' => $quantity, 'amount' => $lineAmount]);
            }
            $bill = ['tenant_id' => $tenantId, 'source_type' => 'STORE_REPLENISHMENT'];
            $income = Receivable::lockReplenishment((int)$receipt->shipment_id);
            $payable = Db::table('payables')->where($bill + ['source_id' => $receiptId, 'accounting_store_id' => $order->store_id]);
            $expense = $payable->lockForUpdate()->first(['id', 'paid_amount', 'total_amount']);
            if (!$expense) {
                throw new BusinessException('原供货应收或门店应付不存在', 409);
            }
            $now = SalesOrder::nowString();
            $incomeTotal = Money::sub($income->getAttribute('total_amount'), $amount);
            $expenseTotal = Money::sub($expense->total_amount, $amount);
            $received = (string)$income->getAttribute('received_amount');
            $paid = (string)$expense->paid_amount;
            $required = Money::sub($received, $incomeTotal);
            $expenseExcess = Money::sub($paid, $expenseTotal);
            if (Money::gt($expenseExcess, $required)) {
                $required = $expenseExcess;
            }
            if (Money::gt($required, '0')) {
                if ($refund === null) {
                    throw new BusinessException('原单已核销，请登记双方已确认的退款 ¥' . $required, 409);
                }
                if (Money::cmp($refund['amount'], $required) !== 0 || Money::gt($required, $received) || Money::gt($required, $paid)) {
                    throw new BusinessException('退款须为 ¥' . $required . ' 且两边均有足额原收付款记录', 409);
                }
                if ((clone $events)->where('refund->reference', $refund['reference'])->exists()) {
                    throw new BusinessException('退款流水号已在本补货单使用', 409);
                }
                $payment = ['tenant_id' => $tenantId, 'amount' => Money::sub('0', $required), 'payment_date' => $refund['date'],
                    'remark' => $refund['reference'], 'created_by' => CurrentUserContext::userId(), 'created_at' => $now];
                Db::table('payable_payments')->insert($payment + ['payable_id' => $expense->id, 'payment_type_code' => 'RETURN',
                    'is_paid' => 1, 'updated_by' => CurrentUserContext::userId(), 'updated_at' => $now]);
                $paid = Money::sub($paid, $required);
            } elseif ($refund !== null) {
                throw new BusinessException('本次退回只冲减未清余额，无需登记退款', 409);
            }
            $eventId = (int)$events->insertGetId($scope + [
                'request_id' => $key, 'action' => 'RETURN', 'shipment_id' => $receiptId, 'operator_id' => CurrentUserContext::userId(),
                'amount' => $amount, 'reason' => $reason, 'items' => json_encode($lines, JSON_THROW_ON_ERROR), 'created_at' => $now,
                'refund' => $refund === null ? null : json_encode($refund, JSON_THROW_ON_ERROR),
            ]);
            foreach ($quantities as $productId => $quantity) {
                $ledger = ['tenant_id' => $tenantId, 'product_id' => $productId, 'source_type' => 'STORE_REPLENISHMENT',
                    'source_id' => $eventId, 'occurred_at' => $now];
                Db::table('dealer_store_stock_ledgers')->insert($ledger + ['store_id' => $order->store_id, 'change_qty' => -$quantity]);
                Db::table('stock_ledgers')->insert($ledger + ['warehouse_id' => $order->warehouse_id, 'change_qty' => $quantity, 'change_type' => 'IN']);
            }
            $income->creditReplenishment($amount, $refund, CurrentUserContext::userId(), short: false);
            $payable->update(['total_amount' => $expenseTotal, 'paid_amount' => $paid, 'updated_at' => $now, 'status' =>
                Money::cmp($expenseTotal, $paid) === 0 ? 'PAID' : (new FinancePayableSyncService())->payableStatus($paid, $expenseTotal)]);
            return $eventId;
        });
    }

    /** 核销补货产生的厂家应收或门店应付。 */
    public function settleBill(int $id, int $billId, string $amount, string $reference, string $paymentDate, bool $factoryReceipt): int
    {
        return Db::transaction(static function () use ($id, $billId, $amount, $reference, $paymentDate, $factoryReceipt): int {
            $tenantId = CurrentUserContext::tenantId();
            $order = Db::table('dealer_store_replenishments')->where(['tenant_id' => $tenantId, 'id' => $id])
                ->whereIn('store_id', SalesStore::accessible()->select('sales_stores.id'))->first(['store_id']);
            if (!$order) {
                throw new BusinessException('补货单不存在或无权访问', 403);
            }
            $settled = $factoryReceipt ? 'received_amount' : 'paid_amount';
            $bills = Db::table($factoryReceipt ? 'receivables' : 'payables')->where([
                'tenant_id' => $tenantId, 'id' => $billId, 'source_type' => 'STORE_REPLENISHMENT',
                'accounting_store_id' => $factoryReceipt ? 0 : $order->store_id,
            ])->whereIn('source_id', Db::table('dealer_store_replenishment_events')->where([
                'tenant_id' => $tenantId, 'replenishment_id' => $id, 'action' => $factoryReceipt ? 'SHIP' : 'RECEIVE',
            ])->select('id'));
            if ($factoryReceipt) {
                $bills->whereNull('deleted_at');
            }
            $bill = $bills->lockForUpdate()->first([$settled, 'total_amount']);
            if (!$bill) {
                throw new BusinessException('账款单据不属于当前补货单', 404);
            }
            $paymentFields = ['tenant_id' => $tenantId, ($factoryReceipt ? 'receivable_id' : 'payable_id') => $billId];
            $payments = Db::table($factoryReceipt ? 'receivable_payments' : 'payable_payments')->where($paymentFields);
            $existing = (clone $payments)->where('remark', $reference)->first(['id', 'amount', 'payment_date']);
            if ($existing) {
                if (Money::cmp($existing->amount, $amount) !== 0 || $existing->payment_date !== $paymentDate) {
                    throw new BusinessException('该银行流水号已用于本单其他付款金额或日期', 409);
                }
                return (int)$existing->id;
            }
            $paid = Money::add($bill->{$settled}, $amount);
            if (Money::cmp($paid, $bill->total_amount) > 0) {
                throw new BusinessException('核销金额超过原单未清金额', 409);
            }
            $actor = CurrentUserContext::userId();
            $now = SalesOrder::nowString();
            $paymentId = $payments->insertGetId($paymentFields + [
                'amount' => $amount, 'payment_date' => $paymentDate, 'remark' => $reference,
                'created_by' => $actor, 'created_at' => $now,
            ] + ($factoryReceipt ? [] : ['is_paid' => 1, 'updated_by' => $actor, 'updated_at' => $now]));
            $status = $factoryReceipt
                ? (Money::cmp($paid, $bill->total_amount) === 0 ? 'RECEIVED' : 'PARTIAL')
                : (new FinancePayableSyncService())->payableStatus($paid, $bill->total_amount);
            $bills->update([$settled => $paid, 'status' => $status, 'updated_at' => $now]);
            return (int)$paymentId;
        });
    }

    /** 按独立门店和请求标识提交补货明细。 */
    public function request(int $storeId, array $quantities, string $key): int
    {
        return Db::transaction(static function () use ($storeId, $quantities, $key): int {
            $store = SalesStore::accessible()->whereKey($storeId)->where(['mode' => SalesStore::INDEPENDENT, 'enabled' => 1])
                ->lockForUpdate()->first();
            if (!$store) {
                throw new BusinessException('仅授权的独立经营门店可以申请补货', 403);
            }
            $scope = ['tenant_id' => $store->tenant_id, 'store_id' => $store->id, 'request_id' => $key];
            $existing = Db::table('dealer_store_replenishments')->where($scope)->first(['id', 'items']);
            if ($existing) {
                if ($quantities !== array_column(json_decode($existing->items, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'id')) {
                    throw new BusinessException('同一请求编号对应不同补货内容', 409);
                }
                return (int)$existing->id;
            }
            $products = Product::applySystemHiddenFilter(Product::queryNotDeleted())->where('status', 1)
                ->whereIn('id', array_keys($quantities))
                ->whereIn('id', Db::table('sales_store_products')->where(['tenant_id' => $store->tenant_id, 'store_id' => $store->id])
                    ->select('product_id'))
                ->get(['id', 'name_zh', 'product_no', 'sku_no', 'spec_zh', 'unit_code'])->keyBy('id');
            if ($products->count() !== count($quantities)) {
                throw new BusinessException('存在不属于该门店可经营范围的商品');
            }
            $lines = [];
            foreach ($quantities as $id => $quantity) {
                $lines[] = $products[$id]->toArray() + ['quantity' => $quantity];
            }
            $now = SalesOrder::nowString();
            return (int)Db::table('dealer_store_replenishments')->insertGetId($scope + [
                'requested_by' => CurrentUserContext::userId(), 'store_name' => $store->name, 'status' => 'PENDING',
                'items' => json_encode($lines, JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    /** 由厂家确定供货仓、关联往来方和补货结算价。 */
    public function confirm(int $id, int $warehouseId, int $customerId, int $supplierId, array $prices): void
    {
        StockLedger::readCommittedForNextTransaction();
        Db::transaction(static function () use ($id, $warehouseId, $customerId, $supplierId, $prices): void {
            $tenantId = CurrentUserContext::tenantId();
            $query = Db::table('dealer_store_replenishments')->where(['tenant_id' => $tenantId, 'id' => $id]);
            $supply = $query->lockForUpdate()->first();
            if (!$supply || $supply->status !== 'PENDING') {
                throw new BusinessException('补货申请不存在或已处理', 409);
            }
            if (!SalesStore::accessible()->whereKey($supply->store_id)->where(['mode' => SalesStore::INDEPENDENT, 'enabled' => 1])
                ->lockForUpdate()->first(['id'])) {
                throw new BusinessException('门店已停用或经营模式已调整', 409);
            }
            $customer = Customer::queryNotDeleted()->whereKey($customerId)->first(['id', 'name_zh']);
            $supplier = Supplier::queryNotDeleted()->whereKey($supplierId)->first(['id', 'name']);
            if (!$customer || !$supplier) {
                throw new BusinessException('请选择本厂家的内部往来客户和供应商');
            }
            $items = json_decode($supply->items, true, flags: JSON_THROW_ON_ERROR);
            $quantities = array_column($items, 'quantity', 'id');
            if (count($quantities) !== count($prices) || array_diff_key($quantities, $prices)) {
                throw new BusinessException('请填写每个补货商品的供货价');
            }
            $total = '0.0000';
            foreach ($items as &$item) {
                $item['price'] = Money::format($prices[$item['id']]);
                $item['amount'] = Money::mul($item['price'], $item['quantity']);
                $total = Money::add($total, $item['amount']);
            }
            unset($item);
            if (Money::cmp($total, '100000000000000') >= 0) {
                throw new BusinessException('补货总额超出允许范围');
            }
            StockLedger::lockWarehouseProducts($tenantId, $warehouseId, array_keys($quantities));
            StockLedger::assertSharedStock($tenantId, $warehouseId, $quantities);
            $now = SalesOrder::nowString();
            $day = date('Y-m-d');
            $actor = CurrentUserContext::userId();
            $saleId = (int)Db::table('sales_orders')->insertGetId([
                'tenant_id' => $tenantId, 'sales_no' => 'IS' . $id, 'customer_id' => $customerId,
                'order_date' => $day, 'currency_code' => 'CNY', 'sales_status_code' => 'DEALER_SUPPLY',
                'dealer_store_id' => $supply->store_id, 'total_amount' => $total, 'final_amount' => $total,
                'dealer_order_snapshot' => json_encode(['source' => 'SUPPLY', 'channel' => $supply->store_name, 'mode' => SalesStore::INDEPENDENT,
                    'customer' => $customer->name_zh, 'supplier' => $supplier->name], JSON_THROW_ON_ERROR),
                'owner_user_id' => $actor, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $purchaseId = (int)Db::table('purchase_orders')->insertGetId([
                'tenant_id' => $tenantId, 'purchase_no' => 'IP' . $id, 'sales_order_id' => $saleId,
                'supplier_id' => $supplierId, 'order_date' => $day, 'purchase_status_code' => 'CONFIRMED',
                'accounting_store_id' => $supply->store_id, 'total_amount' => $total, 'owner_user_id' => $supply->requested_by,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $reservations = $sales = $purchases = [];
            foreach ($items as $item) {
                $line = [
                    'tenant_id' => $tenantId, 'product_id' => $item['id'], 'quantity' => $item['quantity'],
                    'unit_code' => $item['unit_code'], 'unit_price' => $item['price'], 'amount' => $item['amount'], 'created_at' => $now,
                ];
                $sales[] = $line + ['sales_order_id' => $saleId, 'product_no' => $item['product_no'], 'sku_no' => $item['sku_no'],
                    'name_zh' => $item['name_zh'], 'spec_zh' => $item['spec_zh']];
                $purchases[] = $line + ['purchase_order_id' => $purchaseId];
                $reservations[] = ['tenant_id' => $tenantId, 'order_id' => $saleId, 'warehouse_id' => $warehouseId,
                    'accounting_store_id' => 0, 'product_id' => $item['id'], 'quantity' => $item['quantity']];
            }
            Db::table('sales_order_items')->insert($sales);
            Db::table('purchase_order_items')->insert($purchases);
            Db::table('dealer_stock_reservations')->insert($reservations);
            $query->update(['status' => 'CONFIRMED', 'warehouse_id' => $warehouseId, 'sales_order_id' => $saleId,
                'purchase_order_id' => $purchaseId, 'items' => json_encode($items, JSON_THROW_ON_ERROR), 'updated_at' => $now]);
        });
    }

    /** 按发货、收货或差异动作更新库存、补货进度和往来账。 */
    public function move(int $id, string $action, array $quantities, string $key, int $shipmentId, string $reason = '', ?array $refund = null): int
    {
        StockLedger::readCommittedForNextTransaction();
        return Db::transaction(static function () use ($id, $action, $quantities, $key, $shipmentId, $reason, $refund): int {
            $tenantId = CurrentUserContext::tenantId();
            $query = Db::table('dealer_store_replenishments')->where(['tenant_id' => $tenantId, 'id' => $id])
                ->whereIn('store_id', SalesStore::accessible()->select('sales_stores.id'));
            $order = $query->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('补货单不存在或无权访问', 403);
            }
            $events = Db::table('dealer_store_replenishment_events')->where(['tenant_id' => $tenantId, 'replenishment_id' => $id]);
            $previous = (clone $events)->where('request_id', $key)->first();
            if ($previous) {
                $oldRefund = json_decode($previous->refund ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                if ($previous->action !== $action || (int)$previous->shipment_id !== $shipmentId || $previous->reason !== $reason
                    || ($oldRefund === null) !== ($refund === null)
                    || ($refund !== null && array_diff_assoc($refund, $oldRefund ?? []) !== [])
                    || array_column(json_decode($previous->items, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'id') !== $quantities) {
                    throw new BusinessException('同一请求编号对应不同补货操作', 409);
                }
                return (int)$previous->id;
            }
            if ($order->status !== 'CONFIRMED') {
                throw new BusinessException('该补货单当前不可出库或收货', 409);
            }
            $ship = $action === 'SHIP';
            $cancel = $action === 'CANCEL';
            $short = $action === 'SHORT';
            if ($refund !== null && (!$short || (clone $events)->where('refund->reference', $refund['reference'])->exists())) {
                throw new BusinessException('请核对操作类型和退款流水号，流水号不可重复使用', 409);
            }
            if ($ship || $cancel) {
                StockLedger::lockWarehouseProducts($tenantId, $order->warehouse_id, array_keys($quantities), $ship);
            } elseif (!SalesStore::accessible()->whereKey($order->store_id)->where('mode', SalesStore::INDEPENDENT)->lockForUpdate()->first(['id'])) {
                throw new BusinessException('该独立门店不可收货', 403);
            }
            $inventory = Db::table('dealer_stock_reservations')->where(['tenant_id' => $tenantId, 'order_id' => $order->sales_order_id]);
            if ($ship || $cancel) {
                $available = (clone $inventory)->whereIn('product_id', array_keys($quantities))
                    ->lockForUpdate()->pluck('quantity', 'product_id')->all();
            } else {
                $batch = (clone $events)->where(['id' => $shipmentId, 'action' => 'SHIP'])->first(['items']);
                if (!$batch) {
                    throw new BusinessException('发货批次不存在');
                }
                $available = array_column(json_decode($batch->items, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'id');
                foreach ((clone $events)->where('shipment_id', $shipmentId)->whereIn('action', ['RECEIVE', 'SHORT'])->pluck('items') as $received) {
                    foreach (json_decode($received, true, flags: JSON_THROW_ON_ERROR) as $item) {
                        $available[$item['id']] -= $item['quantity'];
                    }
                }
            }
            $items = array_column(json_decode($order->items, true, flags: JSON_THROW_ON_ERROR), null, 'id');
            $lines = [];
            $amount = '0.0000';
            foreach ($quantities as $productId => $quantity) {
                if (!isset($available[$productId]) || Money::cmp($available[$productId], $quantity) < 0) {
                    throw new BusinessException('数量超过待发或该批次未收数量，商品 ID ' . $productId, 409);
                }
                $lineAmount = Money::mul($items[$productId]['price'], $quantity);
                $lines[] = array_replace($items[$productId], ['quantity' => $quantity, 'amount' => $lineAmount]);
                $amount = Money::add($amount, $lineAmount);
            }
            $now = SalesOrder::nowString();
            $eventId = (int)Db::table('dealer_store_replenishment_events')->insertGetId([
                'tenant_id' => $tenantId, 'replenishment_id' => $id, 'request_id' => $key, 'action' => $action,
                'shipment_id' => $ship || $cancel ? null : $shipmentId, 'operator_id' => CurrentUserContext::userId(),
                'refund' => $refund === null ? null : json_encode($refund, JSON_THROW_ON_ERROR),
                'amount' => $amount, 'reason' => $reason, 'items' => json_encode($lines, JSON_THROW_ON_ERROR), 'created_at' => $now,
            ]);
            $documentId = $ship ? $order->sales_order_id : $order->purchase_order_id;
            $docType = $ship ? 'sales' : 'purchase';
            $document = Db::table($docType . '_orders')->where(['tenant_id' => $tenantId, 'id' => $documentId]);
            foreach ($short ? [] : $quantities as $productId => $quantity) {
                $ledger = ['tenant_id' => $tenantId, 'product_id' => $productId, 'source_type' => 'STORE_REPLENISHMENT',
                    'source_id' => $eventId, 'change_qty' => $quantity, 'occurred_at' => $now];
                if ($ship || $cancel) {
                    $balance = Money::sub($available[$productId], $quantity);
                    $reserved = (clone $inventory)->where('product_id', $productId);
                    if (Money::gt($balance, '0')) {
                        $reserved->update(['quantity' => $balance]);
                    } else {
                        $reserved->delete();
                    }
                    if ($cancel) {
                        $value = Money::mul($items[$productId]['price'], $quantity);
                        foreach (['sales' => $order->sales_order_id, 'purchase' => $order->purchase_order_id] as $type => $parent) {
                            Db::table($type . '_order_items')->where([
                                'tenant_id' => $tenantId, $type . '_order_id' => $parent, 'product_id' => $productId,
                            ])->decrementEach(['quantity' => $quantity, 'amount' => $value]);
                        }
                        continue;
                    }
                    Db::table('stock_ledgers')->insert($ledger + ['warehouse_id' => $order->warehouse_id, 'change_type' => 'OUT']);
                } else {
                    Db::table('dealer_store_stock_ledgers')->insert($ledger + ['store_id' => $order->store_id]);
                }
                Db::table($docType . '_order_items')->where([
                    'tenant_id' => $tenantId, $docType . '_order_id' => $documentId, 'product_id' => $productId,
                ])->increment($ship ? 'shipped_qty' : 'received_qty', $quantity);
            }
            $bill = ['tenant_id' => $tenantId, 'source_type' => 'STORE_REPLENISHMENT', 'source_id' => $eventId,
                'currency_code' => 'CNY', 'total_amount' => $amount, 'due_date' => date('Y-m-d'),
                'created_at' => $now, 'updated_at' => $now];
            if ($ship) {
                StockLedger::assertSharedStock($tenantId, $order->warehouse_id, array_fill_keys(array_keys($quantities), '0'));
                Db::table('receivables')->insert($bill + [
                    'accounting_store_id' => 0, 'receivable_no' => 'ISR' . $eventId, 'customer_id' => (clone $document)->value('customer_id'),
                ]);
                $document->update(['shipping_status' => $inventory->exists() ? 'PARTIAL' : 'SHIPPED', 'updated_at' => $now]);
            } else {
                $cancelled = false;
                if ($cancel) {
                    $shipped = (clone $events)->where('action', 'SHIP')->exists();
                    $cancelled = !$shipped && !$inventory->exists();
                    $shipping = !$shipped ? 'NOT_SHIPPED' : ($inventory->exists() ? 'PARTIAL' : 'SHIPPED');
                    Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'id' => $order->sales_order_id])
                        ->decrementEach(['total_amount' => $amount, 'final_amount' => $amount], ['shipping_status' => $shipping, 'updated_at' => $now]);
                    $document->decrement('total_amount', $amount);
                } elseif ($short) {
                    $original = Receivable::lockReplenishment($shipmentId);
                    $original->creditReplenishment($amount, $refund, CurrentUserContext::userId(), short: true);
                } else {
                    Db::table('payables')->insert($bill + [
                        'accounting_store_id' => $order->store_id, 'payable_no' => 'IPP' . $eventId,
                        'supplier_id' => (clone $document)->value('supplier_id'),
                    ]);
                }
                $missing = [];
                foreach ((clone $events)->where('action', 'SHORT')->pluck('items') as $event) {
                    foreach (json_decode($event, true, flags: JSON_THROW_ON_ERROR) as $line) {
                        $missing[$line['id']] = ($missing[$line['id']] ?? 0) + $line['quantity'];
                    }
                }
                $complete = true;
                $purchaseLines = Db::table('purchase_order_items')->where(['tenant_id' => $tenantId, 'purchase_order_id' => $documentId]);
                foreach ($purchaseLines->get(['product_id', 'received_qty', 'quantity']) as $line) {
                    if (Money::cmp(Money::add($line->received_qty, $missing[$line->product_id] ?? 0), $line->quantity) < 0) {
                        $complete = false;
                        break;
                    }
                }
                $status = $complete ? 'DONE' : 'PARTIAL';
                if ($cancel && !$complete && !(clone $events)->whereIn('action', ['RECEIVE', 'SHORT'])->exists()) {
                    $status = 'CONFIRMED';
                }
                $document->update(['purchase_status_code' => $cancelled ? 'CANCELLED' : $status, 'updated_at' => $now]);
                if ($complete) {
                    $query->update(['status' => $cancelled ? 'CANCELLED' : 'COMPLETED', 'updated_at' => $now]);
                }
            }
            return $eventId;
        });
    }
}
