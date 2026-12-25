<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\dealer\dto\DealerOrderDTO;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\dealer\controller\api\DealerAccountController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use app\merchant\model\Quotation;
use app\merchant\model\Product;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesStore;
use app\merchant\model\StockLedger;
use app\dealer\service\auth\DealerAccountService;
use app\dealer\service\finance\DealerCreditService;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\crm\DealerPricingService;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\finance\DealerCompensationService;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\system\DataScopeService;
use stdClass;
use support\Db;

/** 定义订货取价、提交、归属快照和商户订单范围。 */
final class DealerOrderService
{
    /** 纳入经销商有效采购统计的订单状态。 */
    public const array CONFIRMED_STATES = ['DEALER_CONFIRMED', 'DEALER_COMPLETED', 'DEALER_PARTIAL_CANCELLED'];

    /** 部分取消的订单签收后变为已完成，仍只保留实际发货数量。 */
    public const string EFFECTIVE_QUANTITY = "CASE WHEN sales_orders.sales_status_code = 'DEALER_PARTIAL_CANCELLED'
        OR (sales_orders.sales_status_code = 'DEALER_COMPLETED' AND sales_orders.shipping_status = 'PARTIAL')
        THEN sales_order_items.shipped_qty ELSE sales_order_items.quantity END";

    /** 验证当前经销商对指定渠道具备本动作权限。 */
    public function channel(stdClass $account, int $storeId, string $ability): array
    {
        $channels = array_column((new DealerAccountService())->channels($account->tenant_id, $account->customer_id), null, 'id');
        if (!isset($channels[$storeId]) || (!$account->is_main && !in_array($ability, $account->grants[$storeId] ?? [], true))) {
            throw new BusinessException('无权操作该订货业务账户', 403);
        }
        return $channels[$storeId];
    }

    /** 验证经销商对指定订单具备本动作权限，临时调货单按默认厂家直营渠道校验。 */
    public function orderChannel(stdClass $account, object $order, string $ability, ?int $storeId = null): array
    {
        $resolvedStore = $storeId ?? (method_exists($order, 'getAttribute') ? (int)$order->getAttribute('dealer_store_id') : 0);
        $snapshot = method_exists($order, 'getAttribute') ? $order->getAttribute('dealer_order_snapshot') : null;
        return $this->channel($account, is_array($snapshot) && !empty($snapshot['is_temporary_transfer']) ? 0 : $resolvedStore, $ability);
    }

    /** 履约按商品汇总，订货和购物车按商品与计价单位汇总。 */
    public function quantities(mixed $lines, bool $combine = false, bool $byUnit = false): array
    {
        if (!is_array($lines) || !array_is_list($lines) || count($lines) > 100) {
            throw new BusinessException('每张订单最多添加 100 个商品');
        }
        $quantities = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw new BusinessException('商品明细格式错误');
            }
            $id = filter_var($line['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999]]);
            $unit = $line['unit_code'] ?? '';
            if ($byUnit && (!is_string($unit) || mb_strlen($unit) > 60)) {
                throw new BusinessException('请填写有效的订货单位');
            }
            $key = $byUnit && $unit !== '' ? $id . ':' . $unit : $id;
            if (!$id || !$quantity || (!$combine && isset($quantities[$key]))) {
                throw new BusinessException('商品不可重复，订货数量须为正整数');
            }
            $quantities[$key] = ($quantities[$key] ?? 0) + $quantity;
            if ($quantities[$key] > 999999) {
                throw new BusinessException('同一商品订货数量不能超过 999999');
            }
        }
        ksort($quantities, $byUnit ? SORT_REGULAR : SORT_NUMERIC);
        return $quantities;
    }

    /** 将购物车和快订存储键还原为客户端明细。 */
    public function orderLines(array $quantities): array
    {
        $lines = [];
        foreach ($quantities as $key => $quantity) {
            $parts = explode(':', (string)$key, 2);
            $line = ['product_id' => (int)$parts[0], 'quantity' => $quantity];
            if (isset($parts[1])) {
                $line['unit_code'] = $parts[1];
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /** 以渠道取价、订货门槛和报价约束计算金额。 */
    public function preview(int $tenantId, int $customerId, array $channel, array $quantities, int $quoteId, bool $exchange = false): array
    {
        $lines = $this->orderLines($quantities);
        if (($quoteId > 0 || $exchange) && array_column($lines, 'unit_code') !== []) {
            throw new BusinessException('报价转单及换出单按来源明细单位订货', 422);
        }
        if ($quoteId > 0) {
            $quote = Quotation::query()->where([
                'tenant_id' => $tenantId, 'customer_id' => $customerId, 'dealer_store_id' => $channel['id'],
            ])->whereKey($quoteId)->whereNull('deleted_at')->where('valid_until', '>=', date('Y-m-d'))
                ->addSelect(['dealer_order_id' => Quotation::dealerOrderMatch()->select('sales_orders.id')->limit(1)])
                ->where('status', 'ACCEPTED')->first();
            if (!$quote || $quote->dealer_quote_snapshot['mode'] !== $channel['mode']) {
                throw new BusinessException('报价未被接受、已过期或不属于当前渠道', 409);
            }
            if ($quote->dealer_order_id !== null) {
                throw new BusinessException('该报价已转为订单', 409);
            }
            $snapshot = $quote->dealer_quote_snapshot;
            $quantities = array_column($snapshot['lines'], 'quantity', 'id');
            $lines = $this->orderLines($quantities);
        }
        if ($quantities === []) {
            throw new BusinessException('请至少选择一个商品');
        }
        $pricing = new DealerPricingService();
        $productIds = array_unique(array_column($lines, 'product_id'));
        $products = $pricing->pricedProducts($tenantId, $customerId, $channel)
            ->whereIn('p.id', $productIds)->get()->keyBy('id');
        if ($products->count() !== count($productIds)) {
            throw new BusinessException('有商品已下架、无有效价格或不在渠道商品范围', 409);
        }
        if ($quoteId > 0) {
            foreach ($snapshot['lines'] as $line) {
                $product = $products[$line['id']];
                if ($line['unit_code'] !== $product->unit_code) {
                    throw new BusinessException('商品基本单位已变更，请联系供货方重新报价', 409);
                }
                Product::assertDealerQuantity($product->getAttributes(), $line['quantity']);
            }
            return [
                'items' => $snapshot['lines'], 'subtotal' => $quote->total_amount,
                'fees' => $quote->other_fee_amount, 'discount' => $quote->discount_amount, 'total' => $quote->final_amount,
                'quote_id' => $quoteId, 'quote_version' => $snapshot['version'], 'tax' => $snapshot['tax'] ?? null,
            ];
        }
        ['items' => $items, 'quantities' => $quantities, 'subtotal' => $subtotal] = $this->priceLines($products, $lines, true);
        $date = date('Y-m-d');
        $levelId = $products->first()->dealer_level_id;
        $activities = Db::table('dealer_promotions')->where(['tenant_id' => $tenantId, 'enabled' => 1])
            ->where('minimum_amount', '<=', $subtotal)->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->where(static fn ($query) => $query->whereNull('store_id')->orWhere('store_id', $channel['id']))
            ->where(static fn ($query) => $query->whereNull('level_id')->orWhere('level_id', $levelId))
            ->orderByDesc('minimum_amount')->orderBy('id');
        if ($exchange) {
            $activities->whereNull('gift_product_id');
        }
        $activity = $activities->first(['id', 'name', 'discount_amount', 'gift_product_id', 'gift_quantity']);
        $gift = null;
        if ($activity?->gift_product_id !== null) {
            $giftId = (int)$activity->gift_product_id;
            $giftQuantity = (int)$activity->gift_quantity;
            $product = $products->get($giftId) ?? $pricing->pricedProducts($tenantId, $customerId, $channel)
                ->where('p.id', $giftId)->first();
            $accountingId = $channel['mode'] === SalesStore::INDEPENDENT ? $channel['id'] : 0;
            $combined = ($quantities[$giftId] ?? 0) + $giftQuantity;
            if ($product === null || (new DealerFulfillmentService())->stockShortages($tenantId, $accountingId, [$giftId => $combined]) !== []) {
                $activity = null;
            } else {
                $items[$giftId] ??= array_replace($pricing->priceProduct($product), ['price' => '0.0000', 'amount' => '0.0000']);
                $items[$giftId]['quantity'] = $combined;
                $items[$giftId]['gift_quantity'] = $giftQuantity;
                $gift = ['name' => $items[$giftId]['name_zh'], 'quantity' => $giftQuantity, 'unit' => $items[$giftId]['unit_code']];
            }
        }
        $discount = $activity->discount_amount ?? '0.0000';
        $tax = self::calculateTax(self::taxPolicy($tenantId), $subtotal, '0', $discount);
        $total = Money::sub($subtotal, $discount);
        if (($tax['mode'] ?? null) === 'EXCLUSIVE') {
            $total = Money::add($total, $tax['amount']);
        }
        if (Money::cmp($total, '100000000000000') >= 0) {
            throw new BusinessException('订单金额超出允许范围');
        }
        $result = ['items' => array_values($items), 'subtotal' => $subtotal, 'total' => $total, 'fees' => '0.0000', 'discount' => $discount, 'quote_id' => null, 'tax' => $tax];
        if ($activity !== null) {
            $result['promotion'] = ['id' => $activity->id, 'name' => $activity->name];
            if ($gift !== null) {
                $result['promotion']['gift'] = $gift;
            }
        }
        return $result;
    }

    /** 用当前渠道价对各订货单位计价，同 SKU 汇总为一个履约行。 */
    public function priceLines(Collection $products, array $lines, bool $freezeSchedule = false): array
    {
        $pricing = new DealerPricingService();
        $items = [];
        $quantities = [];
        $pricedLines = [];
        $subtotal = '0.0000';
        foreach ($lines as $line) {
            $productId = $line['product_id'];
            $quantity = $line['quantity'];
            if (isset($line['unit_code']) && $line['unit_code'] === $products[$productId]->unit_code) {
                throw new BusinessException('基本单位请直接按商品数量订货', 422);
            }
            $product = Product::dealerPriceForQuantity($pricing->priceProduct($products[$productId], $line['unit_code'] ?? null), $quantity, $freezeSchedule);
            unset($product['pic']);
            $baseQuantity = $quantity * ($product['unit_factor'] ?? 1);
            if ($baseQuantity > 999999) {
                throw new BusinessException('换算后订货数量不能超过 999999', 422);
            }
            Product::assertDealerQuantity($products[$productId]->getAttributes(), $baseQuantity);
            $amount = Money::mul($product['price'], $quantity);
            if (isset($product['unit_factor'])) {
                $product['order_quantity'] = $quantity;
                $product['order_price'] = $product['price'];
                $product['price'] = bcdiv($product['price'], (string)$product['unit_factor'], 16);
            }
            $quantities[$productId] = ($quantities[$productId] ?? 0) + $baseQuantity;
            $pricedLines[$productId][] = $product + ['quantity' => $baseQuantity, 'amount' => $amount];
            $subtotal = Money::add($subtotal, $amount);
        }
        foreach ($pricedLines as $productId => $parts) {
            if (count($parts) === 1) {
                $items[$productId] = $parts[0];
                continue;
            }
            if ($quantities[$productId] > 999999) {
                throw new BusinessException('同一商品换算后的订货数量不能超过 999999', 422);
            }
            Product::assertDealerQuantity($products[$productId]->getAttributes(), $quantities[$productId]);
            // 同 SKU 共用一条库存行，保留各订货单位的独立成交快照。
            $item = $parts[0];
            unset($item['order_unit'], $item['order_quantity'], $item['order_price'], $item['unit_factor']);
            $amount = '0.0000';
            foreach ($parts as $part) {
                $amount = Money::add($amount, $part['amount']);
                $item['order_lines'][] = [
                    'unit_code' => $part['order_unit'] ?? $part['unit_code'],
                    'unit_factor' => $part['unit_factor'] ?? 1,
                    'order_quantity' => $part['order_quantity'] ?? $part['quantity'],
                    'order_price' => $part['order_price'] ?? $part['price'], 'amount' => $part['amount'],
                    'suggested_retail_price' => $part['suggested_retail_price'],
                    'price_rule_version' => $part['price_rule_version'],
                    'price_source' => $part['price_source'],
                    'price_tier_min_quantity' => $part['price_tier_min_quantity'] ?? null,
                ];
            }
            $items[$productId] = array_replace($item, ['quantity' => $quantities[$productId], 'amount' => $amount,
                'price' => bcdiv($amount, (string)$quantities[$productId], 16)]);
        }
        return ['items' => $items, 'quantities' => $quantities, 'subtotal' => $subtotal];
    }

    public static function priceReason(array $item): string
    {
        if (isset($item['gift_quantity']) && $item['gift_quantity'] === $item['quantity']) {
            return '促销赠品';
        }
        $reasons = [];
        foreach ($item['order_lines'] ?? [$item] as $line) {
            $source = match ($line['price_source'] ?? '') {
                'CUSTOMER' => '经销商专属价', 'LEVEL' => '等级价', 'STANDARD' => '标准价',
                'CUSTOMER_TIER' => '经销商专属阶梯价', 'LEVEL_TIER' => '等级阶梯价',
                'STANDARD_TIER' => '标准阶梯价', 'TYPE_TIER' => '类型阶梯价',
                default => '订单成交价',
            };
            $unit = $line['order_unit'] ?? $line['unit_code'];
            $tier = isset($line['price_tier_min_quantity']) ? ' · ' . $line['price_tier_min_quantity'] . ' ' . $unit . '起' : '';
            $reasons[] = (isset($item['order_lines']) ? $unit . '：' : '') . $source . $tier;
        }
        return implode('；', $reasons);
    }

    /** 读取对应租户的订单计税规则。 */
    public static function taxPolicy(int $tenantId): ?array
    {
        $setting = Db::table('system_settings')->where(['tenant_id' => $tenantId, 'setting_key' => 'dealer_tax'])->value('setting_value');
        return $setting ? json_decode($setting, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /** 按结算金额及计税模式计算税费。 */
    public static function calculateTax(?array $policy, string $subtotal, string $fees, string $discount): ?array
    {
        if ($policy === null) {
            return null;
        }
        $base = Money::sub(Money::add($subtotal, $policy['tax_fees'] ? $fees : '0'), $discount);
        $denominator = $policy['mode'] === 'INCLUSIVE' ? Money::add('100', $policy['rate']) : '100';
        $amount = Money::format(bcdiv(bcmul($base, $policy['rate'], 8), $denominator, 8), $policy['scale']);
        return array_replace($policy, ['amount' => Money::format($amount)]);
    }

    /** 按累计已交付的基础单位分摊整包金额，最后一批结清尾差。 */
    public static function paidLineAmount(array $line, int $quantity): string
    {
        if (!isset($line['unit_factor']) && !isset($line['order_lines'])) {
            return Money::mul($line['price'], $quantity);
        }
        $paid = $line['quantity'] - ($line['gift_quantity'] ?? 0);
        return Money::format(bcdiv(bcmul($line['amount'], (string)$quantity, 12), (string)$paid, 12));
    }

    /** 生成与取价结果和渠道绑定的试算校验凭据。 */
    public function previewKey(int $tenantId, int $customerId, array $channel, array $amounts): string
    {
        return hash('sha256', json_encode([$tenantId, $customerId, $channel, $amounts], JSON_THROW_ON_ERROR));
    }

    /** 返回前端结算要展示的订单金额。 */
    public function publicAmounts(array $amounts): array
    {
        $amounts['items'] = array_map(static function (array $item): array {
            unset($item['price_source'], $item['price_rule_version'], $item['price_starts_on'], $item['price_ends_on'], $item['quantity_price_schedule'], $item['quantity_price_basis']);
            if (isset($item['order_lines'])) {
                foreach ($item['order_lines'] as &$line) {
                    unset($line['price_rule_version'], $line['price_source'], $line['price_tier_min_quantity']);
                }
                unset($line);
            }
            return $item;
        }, $amounts['items']);
        return $amounts;
    }

    /** 原子写入幂等订货单、归属与价格快照。 */
    public function submit(stdClass $account, DealerOrderDTO $order, ?int $employeeId = null): array
    {
        $storeId = $order->storeId;
        $key = $order->requestId;
        $recipient = trim($order->recipient);
        $phone = trim($order->phone);
        $address = trim($order->address);
        $remark = trim($order->remark);
        $delivery = $order->delivery;
        $requestedDate = trim($order->requestedDate);
        if ($requestedDate !== '') {
            $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $requestedDate);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $requestedDate) {
                throw new BusinessException('请选择有效的期望交货日期');
            }
        }
        if (!preg_match('/^[a-zA-Z0-9_-]{16,80}$/D', $key) || !in_array($delivery, ['DELIVERY', 'PICKUP'], true)
            || $recipient === '' || mb_strlen($recipient) > 80 || !preg_match('/^\+?[0-9() -]{5,24}$/D', $phone)
            || ($delivery === 'DELIVERY' && $address === '') || mb_strlen($address) > 255 || mb_strlen($remark) > 1000) {
            throw new BusinessException('请填写有效的联系人、联系电话及交货资料');
        }
        $quantities = $this->quantities($order->items, true, true);
        $quoteId = $order->quoteId;
        $reorderId = $quoteId === 0 ? $order->reorderId : 0;
        $tenantId = (int)$account->tenant_id;
        $customerId = (int)$account->customer_id;
        $requestKey = hash('sha256', implode(':', [$customerId, $storeId, $employeeId === null ? 'dealer' : 'employee', $employeeId ?? $account->id, $key]));
        $shares = $employeeId !== null ? $order->salesShares : [];
        ksort($shares);
        $requestContent = [
            $quantities, $quoteId, $reorderId, $order->previewKey, $delivery, $recipient, $phone, $address, $remark, $shares, $requestedDate,
        ];
        if ($order->exchangeReturnId !== null) {
            $requestContent[] = $order->exchangeReturnId;
        }
        if ($order->customerPoNo !== '') {
            $requestContent['customer_po_no'] = $order->customerPoNo;
        }
        $requestHash = hash('sha256', json_encode($requestContent, JSON_THROW_ON_ERROR));
        StockLedger::readCommittedForNextTransaction();
        return Db::transaction(function () use ($account, $storeId, $employeeId, $tenantId, $customerId, $requestKey, $requestHash, $quantities, $quoteId, $reorderId, $order, $delivery, $recipient, $phone, $address, $remark, $shares, $requestedDate): array {
            $exchange = null;
            $returnService = new DealerReturnService();
            if ($order->exchangeReturnId !== null) {
                $exchange = $returnService->exchangeForOrder($order->exchangeReturnId, true);
            }
            $customer = Db::table('customers')->where(['tenant_id' => $tenantId, 'id' => $customerId, 'dealer_status' => 'ACTIVE', 'is_public_pool' => 0])
                ->whereNull('deleted_at')->lockForUpdate()->first(['name_zh', 'owner_user_id', 'created_by']);
            if (!$customer) {
                throw new BusinessException('经销商已停用', 403);
            }
            if ($employeeId === null) {
                $liveAccount = Db::table('dealer_users')->where([
                    'tenant_id' => $tenantId, 'customer_id' => $customerId, 'id' => $account->id, 'enabled' => 1,
                ])->first(['is_main', 'grants']);
                if (!$liveAccount) {
                    throw new BusinessException('经销商账号已停用', 403);
                }
                $account = clone $account;
                $account->is_main = $liveAccount->is_main;
                $account->grants = json_decode($liveAccount->grants, true, flags: JSON_THROW_ON_ERROR);
            }
            $store = null;
            if ($storeId > 0) {
                $store = Db::table('sales_stores')->where(['tenant_id' => $tenantId, 'id' => $storeId])->lockForUpdate()->first(['id', 'name', 'mode', 'enabled']);
                if (!$store || !$store->enabled) {
                    throw new BusinessException('门店不存在或已停用', 403);
                }
                if ($employeeId !== null) {
                    SalesStore::requireAccessible($storeId);
                }
            }
            $storeService = new SalesStoreService();
            if ($employeeId !== null && !$storeService->assistedDealerCustomers($storeId)->whereKey($customerId)->exists()) {
                throw new BusinessException('经销商未启用或未获渠道授权', 403);
            }
            $temporaryTransfer = $employeeId !== null && $storeService->isTemporaryTransfer($tenantId, $storeId, $customerId);
            $channel = $temporaryTransfer
                ? ['id' => $storeId, 'name' => (string)$store->name, 'mode' => (string)$store->mode, 'temporary_transfer' => true]
                : $this->channel($account, $storeId, 'order');
            $orders = SalesOrder::query()->where('tenant_id', $tenantId)->whereNotNull('dealer_store_id');
            $existing = (clone $orders)->where('dealer_request_key', $requestKey)->first();
            if ($existing) {
                if (($existing->dealer_order_snapshot['request_hash'] ?? null) !== $requestHash) {
                    throw new BusinessException('同一请求编号对应不同订货内容', 409);
                }
                return ['id' => $existing->id, 'sales_no' => $existing->sales_no, 'status' => $existing->sales_status_code];
            }
            if ($exchange !== null) {
                $returnService->checkExchangeOrder($exchange['original'], $exchange['return'], $order, $quantities, $channel);
            }
            if ($delivery === 'DELIVERY' && $order->addressId !== null) {
                $savedAddress = Db::table('dealer_addresses')->where([
                    'tenant_id' => $tenantId, 'customer_id' => $customerId, 'id' => $order->addressId,
                ])->lockForUpdate()->first(['recipient', 'phone', 'address']);
                if (!$savedAddress || $savedAddress->recipient !== $recipient || $savedAddress->phone !== $phone
                    || $savedAddress->address !== $address) {
                    throw new BusinessException('常用地址已变更或删除，请重新核对收货信息', 409);
                }
            }
            $customerPoNo = $order->customerPoNo;
            if ($quoteId > 0) {
                $quote = Quotation::query()->where(['tenant_id' => $tenantId, 'customer_id' => $customerId, 'dealer_store_id' => $storeId])
                    ->whereKey($quoteId)->lockForUpdate()->first();
                if ($employeeId === null && !$account->is_main && !in_array('quotation', $account->grants[$storeId] ?? [], true)) {
                    throw new BusinessException('无权使用当前报价下单', 403);
                }
                if ((clone $orders)->where(['customer_id' => $customerId, 'dealer_store_id' => $storeId, 'quotation_id' => $quoteId])->exists()) {
                    throw new BusinessException('该报价已转为订单', 409);
                }
                $rfqId = (int)($quote?->dealer_quote_snapshot['rfq_id'] ?? 0);
                if ($customerPoNo === '' && $rfqId > 0) {
                    $customerPoNo = (string)Db::table('dealer_rfqs')->where([
                        'tenant_id' => $tenantId, 'id' => $rfqId, 'customer_id' => $customerId, 'store_id' => $storeId,
                    ])->value('customer_po_no');
                }
            }
            if ($reorderId > 0) {
                $originals = $employeeId === null
                    ? $this->dealerOrders($account, $storeId)
                    : $this->merchantOrders()->where(['dealer_store_id' => $storeId, 'customer_id' => $customerId]);
                if (!$originals->whereKey($reorderId)->exists()) {
                    throw new BusinessException('原订单不属于当前业务账户或无权复购', 403);
                }
            }
            $amounts = $this->preview($tenantId, $customerId, $channel, $quantities, $quoteId, $exchange !== null);
            if (!hash_equals($this->previewKey($tenantId, $customerId, $channel, $amounts), $order->previewKey)) {
                throw new BusinessException('商品、价格或报价已变化，请重新预览订单', 409);
            }
            $accountingStoreId = $channel['mode'] === SalesStore::INDEPENDENT ? $storeId : 0;
            if ($employeeId === null && $quoteId === 0 && $reorderId === 0) {
                $cart = Db::table('dealer_carts')->where(['tenant_id' => $tenantId, 'dealer_user_id' => $account->id, 'store_id' => $storeId]);
                $saved = $cart->lockForUpdate()->value('items');
                $remaining = $saved === null ? [] : json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
                if ($order->fromCart && array_diff_assoc($quantities, $remaining) !== []) {
                    throw new BusinessException('所选商品或数量已变化，请返回订货车重新核对', 409);
                }
                foreach (array_intersect_key($quantities, $remaining) as $lineKey => $quantity) {
                    $remaining[$lineKey] -= $quantity;
                    if ($remaining[$lineKey] <= 0) {
                        unset($remaining[$lineKey]);
                    }
                }
                if ($saved !== null && $remaining === []) {
                    $cart->delete();
                } elseif ($remaining !== []) {
                    $cart->update(['items' => json_encode((object)$remaining, JSON_THROW_ON_ERROR)]);
                }
            }
            $credit = (new DealerCreditService())->reserveOrder($tenantId, $customerId, $accountingStoreId, $amounts['total']);
            $snapshot = $amounts + [
                'customer' => $customer->name_zh, 'customer_owner_id' => $customer->owner_user_id,
                'customer_developer_id' => $customer->created_by, 'channel' => $channel['name'],
                'mode' => $channel['mode'], 'accounting_store_id' => $accountingStoreId,
                'source' => $employeeId === null ? 'SELF' : 'ASSISTED',
                'is_temporary_transfer' => $temporaryTransfer,
                'dealer_user_id' => $employeeId === null ? $account->id : null, 'employee_id' => $employeeId,
                'delivery' => $delivery, 'recipient' => $recipient, 'phone' => $phone, 'address' => $address,
                'requested_date' => $requestedDate ?: null,
                'customer_po_no' => $customerPoNo !== '' ? $customerPoNo : null,
                'settlement' => $credit === null ? 'OFFLINE' : 'CREDIT', 'reorder_id' => $reorderId ?: null, 'history' => [],
                'request_hash' => $requestHash,
            ];
            if ($credit !== null) {
                $snapshot['credit'] = $credit;
            }
            if ($exchange !== null) {
                $snapshot['exchange_return_id'] = $order->exchangeReturnId;
                $snapshot['exchange_original_no'] = $exchange['original']->sales_no;
                $snapshot['exchange_credit'] = $exchange['return']->amount;
                $snapshot['exchange_difference'] = Money::sub($amounts['total'], $exchange['return']->amount);
            }
            $snapshot['commission'] = (new DealerCompensationService())->snapshot(
                $tenantId, $customerId, $storeId, $snapshot['accounting_store_id'], (int)$customer->owner_user_id,
                array_column($amounts['items'], 'id'), $shares
            );
            $order = SalesOrder::query()->create([
                'tenant_id' => $tenantId, 'customer_id' => $customerId, 'quotation_id' => $quoteId ?: null,
                'sales_no' => 'DO' . strtoupper(bin2hex(random_bytes(8))), 'order_date' => date('Y-m-d'),
                'currency_code' => 'CNY', 'sales_status_code' => 'DEALER_PENDING', 'total_amount' => $amounts['subtotal'],
                'final_amount' => $amounts['total'], 'discount_amount' => $amounts['discount'],
                'other_fee_amount' => $amounts['fees'], 'owner_user_id' => ($storeId === 0 || $temporaryTransfer) ? $customer->owner_user_id : null,
                'remark' => $remark, 'dealer_store_id' => $storeId, 'dealer_order_snapshot' => $snapshot, 'dealer_request_key' => $requestKey,
            ]);
            $rows = [];
            foreach ($amounts['items'] as $line) {
                $rows[] = [
                    'tenant_id' => $tenantId, 'sales_order_id' => $order->id, 'product_id' => $line['id'],
                    'product_no' => $line['product_no'], 'sku_no' => $line['sku_no'], 'name_zh' => $line['name_zh'],
                    'spec_zh' => $line['spec_zh'], 'unit_code' => $line['unit_code'], 'unit_price' => $line['price'],
                    'quantity' => $line['quantity'], 'gift_quantity' => $line['gift_quantity'] ?? 0,
                    'amount' => $line['amount'], 'created_at' => SalesOrder::nowString(),
                ];
            }
            Db::table('sales_order_items')->insert($rows);
            if ($quoteId > 0) {
                (new DealerRfqService())->convertQuote($tenantId, $quoteId, (int)$order->id);
            }
            if ($exchange !== null) {
                $now = SalesOrder::nowString();
                $history = json_decode($exchange['return']->history, true, flags: JSON_THROW_ON_ERROR);
                $history[] = ['action' => 'exchange_ordered', 'order_id' => $order->id, 'operator_id' => $employeeId, 'at' => $now];
                Db::table('dealer_returns')->where(['tenant_id' => $tenantId, 'id' => $exchange['return']->id])
                    ->update([
                        'exchange_order_id' => $order->id, 'status' => DealerReturnService::EXCHANGE_ORDERED,
                        'history' => json_encode($history, JSON_THROW_ON_ERROR), 'updated_at' => $now,
                    ]);
            }
            if ($employeeId === null && $quoteId === 0) {
                $settings = Db::table('system_settings')->where('tenant_id', $tenantId)
                    ->whereIn('setting_key', ['dealer_auto_confirm_limit', 'dealer_auto_confirm_warehouse'])
                    ->pluck('setting_value', 'setting_key');
                $limit = $settings['dealer_auto_confirm_limit'] ?? '';
                $warehouse = (int)($settings['dealer_auto_confirm_warehouse'] ?? 0);
                if ($limit !== '' && Money::cmp($amounts['total'], $limit) <= 0
                    && ($snapshot['accounting_store_id'] > 0 || $warehouse > 0)) {
                    try {
                        (new DealerFulfillmentService())->confirm($order->id, $warehouse, '符合自主订货免审规则', $order);
                    } catch (BusinessException $exception) {
                        // Order remains pending when the configured fulfillment stock cannot be reserved.
                        $order->refresh();
                        $snapshot['history'][] = ['action' => 'auto_confirm_deferred', 'reason' => $exception->getMessage(), 'at' => SalesOrder::nowString()];
                        $order->dealer_order_snapshot = $snapshot;
                        $order->save();
                    }
                }
            }
            return ['id' => $order->id, 'sales_no' => $order->sales_no, 'status' => $order->sales_status_code];
        });
    }

    /** 约束当前经销商能查询的订单。 */
    public function dealerOrders(stdClass $account, ?int $storeId = null): Builder
    {
        $orders = SalesOrder::query()->where(['tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id])
            ->whereNull('deleted_at')->where('sales_status_code', '<>', 'DEALER_SUPPLY');
        if ($storeId !== null) {
            $this->channel($account, $storeId, 'orders');
            return $orders->where(static function (Builder $scope) use ($storeId): void {
                $scope->where('dealer_store_id', $storeId);
                if ($storeId === 0) {
                    $scope->orWhere('dealer_order_snapshot->is_temporary_transfer', true);
                }
            });
        }
        $granted = [];
        foreach ((new DealerAccountService())->channels($account->tenant_id, $account->customer_id) as $channel) {
            if ($account->is_main || in_array('orders', $account->grants[$channel['id']] ?? [], true)) {
                $granted[] = $channel['id'];
            }
        }
        $canSeeTransfers = in_array(0, $granted, true);
        return $orders->where(static function (Builder $scope) use ($granted, $canSeeTransfers): void {
            $scope->whereIn('dealer_store_id', $granted);
            if ($canSeeTransfers) {
                $scope->orWhere('dealer_order_snapshot->is_temporary_transfer', true);
            }
        });
    }

    /** 按订货日统计有效商品，按发货日统计正常发货批次。 */
    public function purchaseStatistics(stdClass $account, int $storeId, string $from, string $to, PaginationDTO $page): array
    {
        $orders = $this->dealerOrders($account, $storeId);
        $period = (clone $orders)->whereBetween('order_date', [$from, $to])
            ->whereIn('sales_status_code', self::CONFIRMED_STATES);
        $quantity = self::EFFECTIVE_QUANTITY;
        $lines = Db::table('sales_order_items')->joinSub(
            (clone $period)->select('id', 'tenant_id', 'sales_status_code', 'shipping_status')->toBase(),
            'sales_orders', static function ($join): void {
                $join->on('sales_orders.id', '=', 'sales_order_items.sales_order_id')
                    ->on('sales_orders.tenant_id', '=', 'sales_order_items.tenant_id');
            }
        )->where('sales_order_items.tenant_id', $account->tenant_id)->whereRaw("($quantity) > 0");
        $products = (clone $lines)->groupBy('product_id', 'unit_code')
            ->selectRaw("product_id, unit_code, MAX(name_zh) AS name,
                SUM($quantity) AS quantity,
                SUM(COALESCE(ROUND(amount * LEAST(($quantity), sales_order_items.quantity - gift_quantity)
                    / NULLIF(sales_order_items.quantity - gift_quantity, 0), 4), 0)) AS subtotal");
        $summary = Db::query()->fromSub(clone $products, 'products')
            ->selectRaw('COUNT(*) AS product_count, SUM(subtotal) AS amount')->first();
        $shipped = Db::table('dealer_shipments')->where('tenant_id', $account->tenant_id)
            ->whereIn('order_id', $orders->select('id'))->whereNull('replacement_return_id')
            ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->sum('amount');

        return [
            'from' => $from, 'to' => $to, 'order_count' => $period->count(),
            'order_amount' => Money::format($summary->amount ?? 0),
            'shipped_amount' => Money::format($shipped),
            'total' => (int)$summary->product_count,
            'records' => $products->orderByDesc('subtotal')->orderBy('product_id')->orderBy('unit_code')
                ->offset($page->offset())->limit($page->limit)->get(),
        ];
    }

    /** 取消订单尚未履约部分并释放对应库存预占。 */
    public function cancelRemaining(SalesOrder $order, int $operator, string $reason, bool $dealer, string $decision): void
    {
        if (!in_array($order->sales_status_code, ['DEALER_PENDING', 'DEALER_CONFIRMED'], true)
            || $order->shipping_status === 'SHIPPED') {
            throw new BusinessException('当前订单没有可取消的待发数量', 409);
        }
        $snapshot = $order->dealer_order_snapshot;
        if (($snapshot['revisions'][array_key_last($snapshot['revisions'] ?? [])]['status'] ?? null) === 'PENDING') {
            throw new BusinessException('请先处理该订单的变更申请', 409);
        }
        $pending = ($snapshot['cancel_request']['status'] ?? null) === 'PENDING';
        $now = SalesOrder::nowString();
        if ($dealer && $order->sales_status_code === 'DEALER_CONFIRMED') {
            if ($pending) {
                throw new BusinessException('该订单已有待审核的取消申请', 409);
            }
            $snapshot['cancel_request'] = ['status' => 'PENDING', 'reason' => $reason, 'requested_at' => $now];
            $snapshot['history'][] = ['action' => 'request_cancel', 'actor' => $operator, 'reason' => $reason, 'at' => $now];
            $order->dealer_order_snapshot = $snapshot;
            $order->save();
            return;
        }
        if (!$dealer && $decision !== '' && !$pending) {
            throw new BusinessException('该取消申请已处理或不存在', 409);
        }
        if ($pending) {
            $snapshot['cancel_request']['status'] = $decision === 'reject' ? 'REJECTED' : 'APPROVED';
            $snapshot['cancel_request']['review_reason'] = $reason;
            $snapshot['cancel_request']['reviewed_at'] = $now;
            if ($decision === 'reject') {
                $snapshot['history'][] = ['action' => 'reject_cancel', 'actor' => $operator, 'reason' => $reason, 'at' => $now];
                $order->dealer_order_snapshot = $snapshot;
                $order->save();
                return;
            }
        }
        if ($order->sales_status_code === 'DEALER_CONFIRMED') {
            if ((int)$snapshot['accounting_store_id'] === 0) {
                StockLedger::lockWarehouseProducts($order->tenant_id, $snapshot['warehouse_id'], array_column($snapshot['items'], 'id'));
            } else {
                Db::table('sales_stores')->where(['tenant_id' => $order->tenant_id, 'id' => $snapshot['accounting_store_id']])
                    ->lockForUpdate()->first(['id']);
            }
            Db::table('dealer_stock_reservations')->where(['tenant_id' => $order->tenant_id, 'order_id' => $order->id])->delete();
        }
        $shipped = false;
        foreach ($snapshot['items'] as &$item) {
            $shippedQuantity = $item['shipped_quantity'] ?? 0;
            $item['cancelled_quantity'] = $item['quantity'] - $shippedQuantity;
            $shipped = $shipped || $shippedQuantity > 0;
        }
        unset($item);
        $snapshot['history'][] = [
            'action' => 'cancel_remaining', 'actor' => $operator, 'actor_type' => $dealer ? 'DEALER' : 'EMPLOYEE',
            'reason' => $reason, 'at' => SalesOrder::nowString(),
        ];
        $order->dealer_order_snapshot = $snapshot;
        $order->sales_status_code = $shipped ? 'DEALER_PARTIAL_CANCELLED' : 'DEALER_CANCELLED';
        if ($shipped) {
            $this->syncReceipt($order);
            $order->setAttribute('payment_status', SalesOrder::dealerPaymentStatus($order));
        }
        $order->save();
    }

    public function syncReceipt(SalesOrder $order): void
    {
        $order->syncDealerReceipt();
        $exchangeId = $order->dealer_order_snapshot['exchange_return_id'] ?? null;
        if ($exchangeId !== null && $order->getAttribute('sales_status_code') === 'DEALER_COMPLETED') {
            Db::table('dealer_returns')->where([
                'tenant_id' => $order->tenant_id, 'id' => $exchangeId, 'exchange_order_id' => $order->id,
                'status' => DealerReturnService::EXCHANGE_ORDERED,
            ])->update(['status' => 'COMPLETED', 'updated_at' => SalesOrder::nowString()]);
        }
    }

    /** 以历史快照组装订单详情和付款状态。 */
    public function view(SalesOrder $order): array
    {
        $snapshot = $order->dealer_order_snapshot;
        $revisions = [];
        foreach ($snapshot['revisions'] ?? [] as $index => $revision) {
            $revisions[] = [
                'version' => $index + 1, 'status' => $revision['status'], 'reason' => $revision['reason'],
                'review_reason' => $revision['review_reason'] ?? null, 'requested_at' => $revision['requested_at'],
                'previous_total' => $revision['previous_total'], 'total' => $revision['total'],
                'previous_items' => array_map(static fn ($item) => array_intersect_key($item, array_flip(['id', 'name_zh', 'unit_code', 'quantity'])), $revision['previous_items']),
                'items' => array_map(static fn ($item) => array_intersect_key($item, array_flip(['id', 'name_zh', 'unit_code', 'quantity'])), $revision['items']),
            ];
        }
        return $order->only(['id', 'dealer_store_id', 'sales_no', 'order_date', 'sales_status_code', 'shipping_status', 'receipt_status', 'payment_status', 'remark'])
            + ['revisions' => $revisions, 'is_temporary_transfer' => (bool)($snapshot['is_temporary_transfer'] ?? false)]
            + array_intersect_key($snapshot, array_flip(['customer', 'channel', 'mode', 'source', 'delivery', 'recipient', 'phone',
                'address', 'settlement', 'requested_date', 'customer_po_no', 'cancel_request', 'exchange_return_id', 'exchange_original_no',
                'exchange_credit', 'exchange_difference']))
            + $this->publicAmounts(array_intersect_key($snapshot, array_flip(['items', 'total', 'subtotal', 'fees', 'discount', 'quote_id', 'tax', 'promotion'])));
    }

    /** 按登录商户、渠道和销售数据范围约束订单。 */
    public function merchantOrders(): Builder
    {
        $allowedStaff = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.dealer_orders');
        return SalesOrder::query()->where('tenant_id', CurrentUserContext::tenantId())->whereNull('deleted_at')
            ->whereNotNull('dealer_store_id')->where('sales_status_code', '<>', 'DEALER_SUPPLY')->where(static function (Builder $query) use ($allowedStaff): void {
                $query->whereIn('dealer_store_id', SalesStore::accessible()->select('sales_stores.id'));
                if (CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
                    $query->orWhere(static function (Builder $direct) use ($allowedStaff): void {
                        $direct->where('dealer_store_id', 0);
                        DataScopeFilter::apply($direct, $allowedStaff, 'sales_orders.owner_user_id');
                    });
                }
            });
    }

    public function setupProgress(): array
    {
        if (!(int)CurrentUserContext::user()?->getAttribute('is_super')) {
            return [];
        }
        $tenant = CurrentUserContext::tenantId();
        $checks = [
            'DmsStores' => static fn () => SalesStore::accessible()->where('enabled', 1)->exists(),
            'DmsStaff' => static fn () => \app\merchant\model\User::queryNotDeleted()->where(['status' => 1, 'is_super' => 0])->exists(),
            'DmsRoles' => static fn () => \app\merchant\model\Role::queryNotDeleted()->where('status', 1)
                ->where('code', '<>', 'TENANT_ADMIN_' . $tenant)->exists(),
            'DmsProducts' => static fn () => (new DealerCompensationService())->ruleProducts()
                ->where('products.status', 1)->where('dealer_standard_price', '>', 0)->exists(),
            'DmsDealers' => static fn () => (new \app\merchant\repository\crm\CustomerCareRepository())->customers()
                ->where('c.dealer_status', 'ACTIVE')->exists(),
            'DmsCompensationProfiles' => static fn () => CurrentUserContext::canAny(['waimao.page.dealer_compensation.manage'])
                && Db::table('employee_salary_profiles')->where(['tenant_id' => $tenant, 'status' => 1])->exists()
                && Db::table('dealer_commission_rules')->where('tenant_id', $tenant)
                    ->where('starts_on', '<=', date('Y-m-d'))->where('ends_on', '>=', date('Y-m-d'))->exists(),
            'DmsOrders' => fn () => $this->merchantOrders()->whereIn('sales_status_code', self::CONFIRMED_STATES)->exists(),
        ];
        $progress = [];
        foreach ($checks as $name => $check) {
            if (CurrentUserContext::canAny(['waimao.menu.' . $name])) {
                $progress[$name] = $check();
            }
        }
        return $progress;
    }

    /** 统一工作台计数和列表的待发货规则，排除有待处理变更的订单。 */
    public function awaitingShipment(Builder $orders, bool $overdue = false): Builder
    {
        return $orders->where('sales_status_code', 'DEALER_CONFIRMED')
            ->whereIn('shipping_status', ['NOT_SHIPPED', 'PARTIAL'])
            ->whereRaw("COALESCE(dealer_order_snapshot->>'$.cancel_request.status', '') <> 'PENDING'")
            ->whereRaw("NOT COALESCE(JSON_CONTAINS(dealer_order_snapshot, JSON_OBJECT('status', 'PENDING'), '$.revisions'), 0)")
            ->when($overdue, static fn (Builder $query) => $query
                ->where('dealer_order_snapshot->requested_date', '<', date('Y-m-d'))
                ->whereRaw("JSON_TYPE(dealer_order_snapshot->'$.requested_date') = 'STRING'"));
    }

    /** 应用渠道、客户和销售归属维度的额外筛选。 */
    public function filterMerchantOrders(Builder $orders, int $storeId, int $customerId, int $employeeId): Builder
    {
        return $orders->when($storeId >= 0, static fn (Builder $query) => $query->where('dealer_store_id', $storeId))
            ->when($customerId > 0, static fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($employeeId > 0, static function (Builder $query) use ($employeeId): void {
                $query->where(static function (Builder $assigned) use ($employeeId): void {
                    $assigned->where(static function (Builder $direct) use ($employeeId): void {
                        $direct->where('sales_orders.owner_user_id', $employeeId)
                            ->where(static fn (Builder $scope) => $scope->where('dealer_store_id', 0)->orWhere('dealer_order_snapshot->is_temporary_transfer', true))
                            ->whereRaw(
                                "NOT COALESCE(JSON_CONTAINS(dealer_order_snapshot, JSON_OBJECT('type', 'EMPLOYEE'), '$.commission.participants'), 0)"
                            );
                    })->orWhereRaw(
                        "JSON_CONTAINS(dealer_order_snapshot, JSON_OBJECT('type', 'EMPLOYEE', 'id', CAST(? AS UNSIGNED)), '$.commission.participants')",
                        [$employeeId]
                    );
                });
            });
    }

    /** 按统计期间汇总经销商拓展和报价活动。 */
    public function merchantActivity(int $storeId, int $customerId, int $employeeId, array $bounds): array
    {
        $tenantId = CurrentUserContext::tenantId();
        $dealers = [];
        $dealerLevels = [];
        if (CurrentUserContext::canAny([DealerAccountController::PAGE . '.view'])) {
            if ($storeId <= 0 && CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
                $approval = Db::table('dealer_applications')->where(['tenant_id' => $tenantId, 'status' => 'APPROVED'])
                    ->selectRaw('tenant_id AS approval_tenant_id, customer_id, MIN(updated_at) AS approved_at')->groupBy('tenant_id', 'customer_id');
                $dealers[] = (new SalesStoreService())->dealerCustomers()->leftJoinSub($approval, 'first_approval', static function ($join): void {
                    $join->on('first_approval.approval_tenant_id', '=', 'customers.tenant_id')->on('first_approval.customer_id', '=', 'customers.id');
                })->when($customerId > 0, static fn (Builder $q) => $q->where('customers.id', $customerId))
                    ->when($employeeId > 0, static fn (Builder $q) => $q->where('customers.created_by', $employeeId))
                    ->selectRaw("0 AS store_id, '厂家直营' AS channel, COUNT(*) AS active_dealers,
                        COUNT(CASE WHEN COALESCE(first_approval.approved_at, customers.created_at) BETWEEN ? AND ? THEN 1 END) AS new_dealers", $bounds)
                    ->toBase()->first();
                $directCustomers = (new SalesStoreService())->dealerCustomers()
                    ->when($customerId > 0, static fn (Builder $q) => $q->where('customers.id', $customerId))
                    ->when($employeeId > 0, static fn (Builder $q) => $q->where('customers.created_by', $employeeId));
                $directLevels = Db::table('dealer_price_levels')->where(['tenant_id' => $tenantId, 'store_id' => 0])
                    ->select('id', 'name')->selectRaw('tenant_id AS tenant_key');
                $directCustomers->leftJoinSub($directLevels, 'level', static function ($join): void {
                    $join->on('level.tenant_key', '=', 'customers.tenant_id')
                        ->on('level.id', '=', 'customers.dealer_price_level_id');
                });
                $dealerLevels = (clone $directCustomers)->groupBy('level.name')->selectRaw(
                    "0 AS store_id, '厂家直营' AS channel, COALESCE(level.name, '商品标准价') AS level, COUNT(*) AS dealers"
                )->toBase()->get()->all();
            }
            if ($storeId !== 0) {
                $firstLinks = Db::table('sales_store_customer_changes')->where('tenant_id', $tenantId)
                    ->whereRaw("JSON_TYPE(`before`) = 'NULL' AND JSON_TYPE(`after`) = 'OBJECT'")
                    ->selectRaw('tenant_id, store_id, customer_id, MIN(id) AS first_id')->groupBy('tenant_id', 'store_id', 'customer_id');
                $stores = SalesStore::accessible()->when($storeId > 0, static fn (Builder $q) => $q->whereKey($storeId));
                $byStore = Db::table('sales_store_customers as link')->where('link.tenant_id', $tenantId)
                    ->whereIn('link.store_id', $stores->select('sales_stores.id'))
                    ->join('sales_stores as store', static function ($join): void {
                        $join->on('store.tenant_id', '=', 'link.tenant_id')->on('store.id', '=', 'link.store_id');
                    })->join('customers as dealer', static function ($join): void {
                        $join->on('dealer.tenant_id', '=', 'link.tenant_id')->on('dealer.id', '=', 'link.customer_id');
                    })->leftJoinSub($firstLinks, 'origin', static function ($join): void {
                        $join->on('origin.tenant_id', '=', 'link.tenant_id')->on('origin.store_id', '=', 'link.store_id')
                            ->on('origin.customer_id', '=', 'link.customer_id');
                    })->leftJoin('sales_store_customer_changes as first_change', static function ($join): void {
                        $join->on('first_change.tenant_id', '=', 'link.tenant_id')->on('first_change.id', '=', 'origin.first_id');
                    })->where(['dealer.dealer_status' => 'ACTIVE', 'dealer.is_public_pool' => 0])->whereNull('dealer.deleted_at')
                    ->when($customerId > 0, static fn ($q) => $q->where('link.customer_id', $customerId))
                    ->when($employeeId > 0, static fn ($q) => $q->where('first_change.user_id', $employeeId))
                    ->selectRaw('link.store_id, store.name AS channel, COUNT(*) AS active_dealers,
                        COUNT(CASE WHEN first_change.created_at BETWEEN ? AND ? THEN 1 END) AS new_dealers', $bounds)
                    ->groupBy('link.store_id', 'store.name')->orderBy('store.name')->get()->all();
                array_push($dealers, ...$byStore);
                $storeLevels = Db::table('sales_store_customers as link')->where('link.tenant_id', $tenantId)
                    ->whereIn('link.store_id', $stores->select('sales_stores.id'))
                    ->join('sales_stores as store', static function ($join): void {
                        $join->on('store.tenant_id', '=', 'link.tenant_id')->on('store.id', '=', 'link.store_id');
                    })->join('customers as dealer', static function ($join): void {
                        $join->on('dealer.tenant_id', '=', 'link.tenant_id')->on('dealer.id', '=', 'link.customer_id');
                    })->where(['dealer.dealer_status' => 'ACTIVE', 'dealer.is_public_pool' => 0])->whereNull('dealer.deleted_at')
                    ->leftJoin('dealer_price_levels as level', static function ($join): void {
                        $join->on('level.tenant_id', '=', 'link.tenant_id')->on('level.id', '=', 'link.level_id')
                            ->on('level.store_id', '=', 'link.store_id');
                    })->when($customerId > 0, static fn ($q) => $q->where('dealer.id', $customerId));
                if ($employeeId > 0) {
                    $storeLevels->joinSub($firstLinks, 'level_origin', static function ($join): void {
                        $join->on('level_origin.tenant_id', '=', 'link.tenant_id')->on('level_origin.store_id', '=', 'link.store_id')
                            ->on('level_origin.customer_id', '=', 'link.customer_id');
                    })->join('sales_store_customer_changes as level_first_change', static function ($join): void {
                        $join->on('level_first_change.tenant_id', '=', 'level_origin.tenant_id')
                            ->on('level_first_change.id', '=', 'level_origin.first_id');
                    })->where('level_first_change.user_id', $employeeId);
                }
                array_push($dealerLevels, ...(clone $storeLevels)->groupBy('link.store_id', 'store.name', 'level.name')
                    ->selectRaw("link.store_id, store.name AS channel, COALESCE(level.name, '商品标准价') AS level, COUNT(*) AS dealers")
                    ->orderBy('link.store_id')->orderBy('level')->get()->all());
            }
        }
        $quotes = [];
        if (CurrentUserContext::canAny([DealerQuotationService::PAGE . '.view'])) {
            $converted = $this->filterMerchantOrders($this->merchantOrders(), $storeId, $customerId, 0)
                ->whereNotNull('quotation_id')->whereNotIn('sales_status_code', ['DEALER_CANCELLED', 'DEALER_REJECTED'])
                ->select('quotation_id')->distinct();
            $quotes = (new DealerQuotationService())->publishedQuotes($storeId, $customerId, $employeeId, $bounds)
                ->leftJoinSub($converted, 'conversion', 'conversion.quotation_id', '=', 'quotations.id')
                ->selectRaw("quotations.dealer_store_id AS store_id,
                    MAX(JSON_UNQUOTE(JSON_EXTRACT(quotations.dealer_quote_snapshot, '$.channel'))) AS channel,
                    COUNT(*) AS published_quotes,
                    COUNT(CASE WHEN JSON_CONTAINS(JSON_EXTRACT(quotations.dealer_quote_snapshot, '$.history'), JSON_OBJECT('action', 'accept')) THEN 1 END) AS accepted_quotes,
                    COUNT(conversion.quotation_id) AS converted_quotes")
                ->groupBy('quotations.dealer_store_id')->orderBy('quotations.dealer_store_id')->toBase()->get()->all();
        }
        usort($dealerLevels, static fn ($left, $right): int =>
            [$left->channel, $left->level] <=> [$right->channel, $right->level]);
        return ['dealer_activity' => $dealers, 'dealer_levels' => $dealerLevels, 'quote_activity' => $quotes];
    }
}
