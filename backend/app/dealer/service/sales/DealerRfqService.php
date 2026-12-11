<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\dealer\service\auth\DealerAccountService;
use app\dealer\service\crm\DealerPricingService;
use app\exception\BusinessException;
use app\merchant\model\Product;
use app\merchant\model\Quotation;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\system\DataScopeService;
use app\service\Money;
use support\Context;
use support\Db;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use stdClass;

/** 维护经销商询价、协商消息及其正式报价版本。 */
final class DealerRfqService
{
    /** 员工询价沿用正式报价菜单的角色与套餐权限。 */
    public const string PAGE = 'waimao.page.dealer_rfqs';

    /** 返回经销商本人在已授权渠道内的询价。 */
    public function dealerList(stdClass $account, int $page, int $limit, string $status, string $keyword): array
    {
        $channels = [];
        foreach ((new DealerAccountService())->channels($account->tenant_id, $account->customer_id) as $channel) {
            if ($account->is_main || in_array('order', $account->grants[$channel['id']] ?? [], true)) {
                $channels[] = $channel['id'];
            }
        }

        $query = Db::table('dealer_rfqs')->where([
            'tenant_id' => $account->tenant_id,
            'customer_id' => $account->customer_id,
        ])->whereIn('store_id', $channels);
        if (!$account->is_main) {
            $query->where('dealer_user_id', $account->id);
        }
        return $this->page($query, $page, $limit, $status, $keyword);
    }

    /** 返回员工当前客户和渠道权限范围内的询价。 */
    public function merchantList(int $page, int $limit, string $status, string $keyword, int $storeId, bool $mine): array
    {
        $query = $this->merchantQuery();
        if ($storeId >= 0) {
            if ($storeId > 0) {
                SalesStore::requireAccessible($storeId);
            }
            $query->where('store_id', $storeId);
        }
        if ($mine) {
            $query->where('owner_user_id', CurrentUserContext::userId());
        }
        return $this->page($query, $page, $limit, $status, $keyword);
    }

    /** 提交客户、渠道及商品快照绑定的询价。 */
    public function create(stdClass $account, int $storeId, string $requestId, array $inputLines, array $fields): int
    {
        $channel = (new DealerOrderService())->channel($account, $storeId, 'order');
        $quantities = (new DealerOrderService())->quantities($inputLines, true);
        if (count($quantities) !== count($inputLines)) {
            throw new BusinessException('询价明细不能重复商品');
        }
        $products = (new DealerPricingService())->pricedProducts($account->tenant_id, $account->customer_id, $channel)
            ->whereIn('p.id', array_keys($quantities))->get()->keyBy('id');
        if ($products->count() !== count($quantities)) {
            throw new BusinessException('有商品当前渠道不可订购', 409);
        }

        $requestHash = hash('sha256', $requestId);
        return Db::transaction(function () use ($account, $storeId, $requestHash, $quantities, $products, $fields): int {
            $customer = Db::table('customers')->where([
                'tenant_id' => $account->tenant_id,
                'id' => $account->customer_id,
                'dealer_status' => 'ACTIVE',
                'is_public_pool' => 0,
            ])->whereNull('deleted_at')->lockForUpdate()->first(['owner_user_id']);
            if ($customer === null) {
                throw new BusinessException('经销商已停用', 403);
            }
            $existing = Db::table('dealer_rfqs')->where([
                'tenant_id' => $account->tenant_id,
                'customer_id' => $account->customer_id,
                'store_id' => $storeId,
                'dealer_user_id' => $account->id,
                'request_hash' => $requestHash,
            ])->value('id');
            if ($existing) {
                $existingRfq = Db::table('dealer_rfqs')->where([
                    'tenant_id' => $account->tenant_id,
                    'id' => $existing,
                ])->first(['requested_date', 'customer_po_no', 'delivery_location', 'requirement']);
                $existingItems = Db::table('dealer_rfq_items')->where([
                    'tenant_id' => $account->tenant_id,
                    'rfq_id' => $existing,
                ])->orderBy('product_id')->get(['product_id', 'quantity'])->map(static fn ($item): array => [
                    (int)$item->product_id, (int)$item->quantity,
                ])->all();
                $newItems = [];
                foreach ($quantities as $productId => $quantity) {
                    $newItems[] = [(int)$productId, (int)$quantity];
                }
                if ($existingItems !== $newItems
                    || $existingRfq->requested_date !== ($fields['requested_date'] ?: null)
                    || $existingRfq->customer_po_no !== ($fields['customer_po_no'] ?: null)
                    || $existingRfq->delivery_location !== ($fields['delivery_location'] ?: null)
                    || $existingRfq->requirement !== ($fields['requirement'] ?: null)) {
                    throw new BusinessException('同一请求编号不能用于不同询价内容', 409);
                }
                return (int)$existing;
            }

            $now = date('Y-m-d H:i:s');
            $id = Db::table('dealer_rfqs')->insertGetId([
                'tenant_id' => $account->tenant_id,
                'customer_id' => $account->customer_id,
                'store_id' => $storeId,
                'dealer_user_id' => $account->id,
                'owner_user_id' => $customer->owner_user_id,
                'request_hash' => $requestHash,
                'status' => 'PENDING',
                'requested_date' => $fields['requested_date'] ?: null,
                'customer_po_no' => $fields['customer_po_no'] ?: null,
                'delivery_location' => $fields['delivery_location'] ?: null,
                'requirement' => $fields['requirement'] ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $rows = [];
            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId];
                $rows[] = [
                    'tenant_id' => $account->tenant_id,
                    'rfq_id' => $id,
                    'product_id' => $productId,
                    'product_no' => $product->product_no,
                    'sku_no' => $product->sku_no,
                    'name_zh' => $product->name_zh,
                    'spec_zh' => $product->spec_zh,
                    'unit_code' => $product->unit_code,
                    'quantity' => $quantity,
                    'created_at' => $now,
                ];
            }
            Db::table('dealer_rfq_items')->insert($rows);
            Db::table('dealer_rfq_messages')->insert([
                'tenant_id' => $account->tenant_id,
                'rfq_id' => $id,
                'kind' => 'MESSAGE',
                'actor_type' => 'DEALER',
                'actor_id' => $account->id,
                'message' => '已提交询价',
                'created_at' => $now,
            ]);
            return (int)$id;
        });
    }

    /** 追加一条留言，客户回复时使当前未接受报价失效。 */
    public function message(int $id, string $message, bool $dealer): void
    {
        Db::transaction(function () use ($id, $message, $dealer): void {
            $rfq = $dealer ? $this->dealerRfq($id, true) : $this->merchantRfq($id, true);
            if (!in_array($rfq->status, ['PENDING', 'QUOTED', 'NEGOTIATING'], true)) {
                throw new BusinessException('当前询价已关闭或已转单', 409);
            }
            if ($dealer && $rfq->quote_id) {
                $quote = Quotation::query()->where([
                    'tenant_id' => $rfq->tenant_id,
                    'customer_id' => $rfq->customer_id,
                ])->whereKey($rfq->quote_id)->lockForUpdate()->first();
                if ($quote?->status === 'PUBLISHED') {
                    $quote->changeDealerQuote('revoke', $rfq->dealer_user_id);
                }
            }
            $now = date('Y-m-d H:i:s');
            Db::table('dealer_rfq_messages')->insert([
                'tenant_id' => $rfq->tenant_id,
                'rfq_id' => $id,
                'kind' => 'MESSAGE',
                'actor_type' => $dealer ? 'DEALER' : 'EMPLOYEE',
                'actor_id' => $dealer ? Context::get(DealerTokenAuthMiddleware::ACCOUNT)->id : CurrentUserContext::userId(),
                'message' => $message,
                'created_at' => $now,
            ]);
            Db::table('dealer_rfqs')->where(['tenant_id' => $rfq->tenant_id, 'id' => $id])->update([
                'status' => $dealer ? 'NEGOTIATING' : 'PENDING',
                'updated_at' => $now,
            ]);
        });
    }

    /** 通过既有正式报价工作流生成新询价版本。 */
    public function quote(int $id, array $input): array
    {
        return Db::transaction(function () use ($id, $input): array {
            $rfq = $this->merchantRfq($id, true);
            if (!in_array($rfq->status, ['PENDING', 'QUOTED', 'NEGOTIATING'], true)) {
                throw new BusinessException('当前询价已关闭或已转单', 409);
            }
            $sourceItems = Db::table('dealer_rfq_items')->where(['tenant_id' => $rfq->tenant_id, 'rfq_id' => $id])
                ->get(['product_id', 'quantity']);
            $requestedPrices = array_column($input['items'], 'unit_price', 'product_id');
            if (count($requestedPrices) !== $sourceItems->count()
                || array_diff(array_map('intval', array_keys($requestedPrices)), $sourceItems->pluck('product_id')->map(static fn ($id): int => (int)$id)->all()) !== []) {
                throw new BusinessException('请为每个询价商品填写报价');
            }
            $items = $sourceItems->map(static fn ($item): array => [
                'product_id' => (int)$item->product_id,
                'quantity' => (int)$item->quantity,
            ])->all();
            $oldQuote = $rfq->quote_id ? Quotation::query()->where('tenant_id', $rfq->tenant_id)
                ->whereKey($rfq->quote_id)->lockForUpdate()->first() : null;
            if ($oldQuote?->status === 'ACCEPTED') {
                throw new BusinessException('已接受的询价报价不能覆盖', 409);
            }
            if ($oldQuote && in_array($oldQuote->status, ['DRAFT', 'PENDING', 'PUBLISHED'], true)) {
                $oldQuote->changeDealerQuote('revoke', CurrentUserContext::userId());
            }
            $saved = (new DealerQuotationService())->save([
                'store_id' => (int)$rfq->store_id,
                'customer_id' => (int)$rfq->customer_id,
                'valid_until' => $input['valid_until'],
                'fees' => '0',
                'discount' => '0',
                'terms' => trim($input['terms']),
                'items' => $items,
            ]);
            $quote = Quotation::query()->where([
                'tenant_id' => $rfq->tenant_id,
                'customer_id' => $rfq->customer_id,
                'quotation_no' => $saved['quotation_no'],
            ])->lockForUpdate()->first();
            if (!$quote) {
                throw new BusinessException('询价正式报价保存失败', 500);
            }
            $snapshot = $quote->dealer_quote_snapshot;
            $channel = ['id' => (int)$rfq->store_id,
                'mode' => $rfq->store_id > 0 ? SalesStore::requireAccessible((int)$rfq->store_id)->mode : SalesStore::SHARED];
            $products = (new DealerPricingService())->pricedProducts(
                (int)$rfq->tenant_id, (int)$rfq->customer_id, $channel
            )->whereIn('p.id', array_keys($requestedPrices))->get()->keyBy('id');
            if ($products->count() !== count($requestedPrices)) {
                throw new BusinessException('询价商品已停售或渠道授权已变更', 409);
            }
            $subtotal = '0.0000';
            foreach ($snapshot['lines'] as &$line) {
                $product = $products->get((int)$line['id']);
                $floor = Product::dealerPriceForQuantity(
                    (new DealerPricingService())->priceProduct($product), $line['quantity']
                );
                $unitPrice = (string)($requestedPrices[$line['id']] ?? '');
                if (!preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $unitPrice)
                    || Money::cmp($unitPrice, $floor['price']) < 0) {
                    throw new BusinessException('报价不能低于当前渠道有效价格', 422);
                }
                $line['price'] = Money::format($unitPrice);
                $line['amount'] = Money::mul($unitPrice, $line['quantity']);
                $subtotal = Money::add($subtotal, $line['amount']);
                Db::table('quotation_items')->where(['tenant_id' => $rfq->tenant_id, 'quotation_id' => $quote->id,
                    'product_id' => $line['id']])->update([
                    'unit_price' => $line['price'], 'amount' => $line['amount'], 'sales_price' => $line['price'],
                ]);
            }
            unset($line);
            $tax = DealerOrderService::calculateTax(DealerOrderService::taxPolicy((int)$rfq->tenant_id), $subtotal, '0', '0');
            $total = ($tax['mode'] ?? null) === 'EXCLUSIVE' ? Money::add($subtotal, $tax['amount']) : $subtotal;
            $quote->total_amount = $subtotal;
            $quote->final_amount = $total;
            $quote->discount_amount = '0.0000';
            $snapshot['tax'] = $tax;
            $snapshot['rfq_id'] = $id;
            $snapshot['rfq_version'] = (int)$rfq->quote_version + 1;
            $quote->dealer_quote_snapshot = $snapshot;
            $quote->save();
            if ($quote->status === 'DRAFT') {
                $quote->changeDealerQuote('publish', CurrentUserContext::userId());
            }
            $version = (int)$rfq->quote_version + 1;
            $now = date('Y-m-d H:i:s');
            Db::table('dealer_rfqs')->where(['tenant_id' => $rfq->tenant_id, 'id' => $id])->update([
                'quote_id' => $quote->id,
                'quote_version' => $version,
                'status' => 'QUOTED',
                'updated_at' => $now,
            ]);
            Db::table('dealer_rfq_messages')->insert([
                'tenant_id' => $rfq->tenant_id,
                'rfq_id' => $id,
                'kind' => 'QUOTE',
                'actor_type' => 'EMPLOYEE',
                'actor_id' => CurrentUserContext::userId(),
                'version' => $version,
                'quote_id' => $quote->id,
                'snapshot' => json_encode(['quote' => $quote->dealer_quote_snapshot, 'total' => $quote->final_amount], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            return ['quote_id' => (int)$quote->id, 'quotation_no' => $quote->quotation_no, 'status' => $quote->status];
        });
    }

    /** 关闭尚未转成订单的询价并撤销当前报价。 */
    public function close(int $id, bool $dealer): void
    {
        Db::transaction(function () use ($id, $dealer): void {
            $rfq = $dealer ? $this->dealerRfq($id, true) : $this->merchantRfq($id, true);
            if (in_array($rfq->status, ['CONVERTED', 'CLOSED'], true)) {
                throw new BusinessException('当前询价不可关闭', 409);
            }
            if ($rfq->quote_id) {
                $quote = Quotation::query()->where(['tenant_id' => $rfq->tenant_id, 'customer_id' => $rfq->customer_id])
                    ->whereKey($rfq->quote_id)->lockForUpdate()->first();
                if ($quote && in_array($quote->status, ['DRAFT', 'PENDING', 'PUBLISHED'], true)) {
                    $quote->changeDealerQuote('revoke', $dealer
                        ? Context::get(DealerTokenAuthMiddleware::ACCOUNT)->id
                        : CurrentUserContext::userId());
                }
            }
            $now = date('Y-m-d H:i:s');
            Db::table('dealer_rfqs')->where(['tenant_id' => $rfq->tenant_id, 'id' => $id])->update([
                'status' => 'CLOSED',
                'closed_by' => $dealer ? Context::get(DealerTokenAuthMiddleware::ACCOUNT)->id : CurrentUserContext::userId(),
                'closed_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /** 经销商接受当前询价正式报价，后续使用普通结算流程转成订单。 */
    public function accept(int $id, int $quoteId): void
    {
        Db::transaction(function () use ($id, $quoteId): void {
            $rfq = $this->dealerRfq($id, true);
            if ($rfq->status !== 'QUOTED' || (int)$rfq->quote_id !== $quoteId) {
                throw new BusinessException('该报价已更新或当前询价不可接受', 409);
            }
            $quote = Quotation::query()->where([
                'tenant_id' => $rfq->tenant_id,
                'customer_id' => $rfq->customer_id,
                'dealer_store_id' => $rfq->store_id,
            ])->whereKey($quoteId)->lockForUpdate()->first();
            if (!$quote || $quote->status !== 'PUBLISHED' || $quote->valid_until < date('Y-m-d')
                || (int)($quote->dealer_quote_snapshot['rfq_id'] ?? 0) !== $id
                || (int)($quote->dealer_quote_snapshot['rfq_version'] ?? 0) !== (int)$rfq->quote_version) {
                throw new BusinessException('询价报价已过期或已被新版本替换', 409);
            }
            $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
            $quote->changeDealerQuote('accept', $account->id);
            Db::table('dealer_rfq_messages')->insert([
                'tenant_id' => $rfq->tenant_id,
                'rfq_id' => $id,
                'kind' => 'MESSAGE',
                'actor_type' => 'DEALER',
                'actor_id' => $account->id,
                'message' => '已接受报价，待按报价提交订货单',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        });
    }

    /** 在订单事务内将已接受的 RFQ 绑定到唯一正式订单。 */
    public function convertQuote(int $tenantId, int $quoteId, int $orderId): void
    {
        $quote = Quotation::query()->where('tenant_id', $tenantId)->whereKey($quoteId)->lockForUpdate()->first();
        $rfqId = (int)($quote?->dealer_quote_snapshot['rfq_id'] ?? 0);
        if ($rfqId === 0) {
            return;
        }
        $rfq = Db::table('dealer_rfqs')->where(['tenant_id' => $tenantId, 'id' => $rfqId])->lockForUpdate()->first();
        if (!$rfq || $rfq->status !== 'QUOTED' || (int)$rfq->quote_id !== $quoteId || (int)$rfq->order_id > 0) {
            throw new BusinessException('询价不是当前有效报价或已转成订单', 409);
        }
        Db::table('dealer_rfqs')->where(['tenant_id' => $tenantId, 'id' => $rfqId])->update([
            'status' => 'CONVERTED',
            'order_id' => $orderId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** 按当前身份的数据范围装配询价、商品和消息。 */
    public function detail(int $id, bool $dealer): array
    {
        $rfq = $dealer ? $this->dealerRfq($id, false) : $this->merchantRfq($id, false);
        $rfq->items = Db::table('dealer_rfq_items')->where(['tenant_id' => $rfq->tenant_id, 'rfq_id' => $id])->get()->all();
        if (!$dealer) {
            $channel = ['id' => (int)$rfq->store_id,
                'mode' => $rfq->store_id > 0 ? SalesStore::requireAccessible((int)$rfq->store_id)->mode : SalesStore::SHARED];
            $products = (new DealerPricingService())->pricedProducts((int)$rfq->tenant_id, (int)$rfq->customer_id, $channel)
                ->whereIn('p.id', array_column($rfq->items, 'product_id'))->get()->keyBy('id');
            foreach ($rfq->items as $item) {
                $product = $products->get((int)$item->product_id);
                if ($product) {
                    $item->unit_price = Product::dealerPriceForQuantity(
                        (new DealerPricingService())->priceProduct($product), (int)$item->quantity
                    )['price'];
                }
            }
        }
        $rfq->messages = Db::table('dealer_rfq_messages')->where(['tenant_id' => $rfq->tenant_id, 'rfq_id' => $id])
            ->orderBy('id')->get()->map(static function ($message): array {
                if ($message->snapshot !== null) {
                    $message->snapshot = json_decode($message->snapshot, true, flags: JSON_THROW_ON_ERROR);
                }
                return (array)$message;
            })->all();
        $rfq->current_quote = $rfq->quote_id ? Quotation::query()->where('tenant_id', $rfq->tenant_id)
            ->whereKey($rfq->quote_id)->first() : null;
        if ($rfq->current_quote) {
            $rfq->current_quote = (new DealerQuotationService())->view($rfq->current_quote);
            $rfq->current_quote['id'] = (int)$rfq->quote_id;
            if ($rfq->status === 'QUOTED' && $rfq->current_quote['status'] === 'EXPIRED') {
                $rfq->status = 'EXPIRED';
            }
        }
        return (array)$rfq;
    }

    /** 约束当前商户员工可读取及更新的询价。 */
    public function merchantRfq(int $id, bool $lock): stdClass
    {
        $query = $this->merchantQuery()->where('id', $id);
        $rfq = $lock ? $query->lockForUpdate()->first() : $query->first();
        if (!$rfq) {
            throw new BusinessException('询价不存在或无权访问', 404);
        }
        return $rfq;
    }

    /** 列表和详情共享询价的渠道及客户数据范围。 */
    public function merchantQuery(): Builder
    {
        $query = Db::table('dealer_rfqs')->where('tenant_id', CurrentUserContext::tenantId());
        $allowedStores = SalesStore::accessible()->select('sales_stores.id');
        $direct = CurrentUserContext::canAny([self::PAGE . '.direct']);
        $query->where(static function ($scope) use ($allowedStores, $direct): void {
            $scope->whereIn('store_id', $allowedStores);
            if ($direct) {
                $scope->orWhere(static function ($scope): void {
                    $customers = (new SalesStoreService())->dealerCustomers()->select('customers.id');
                    $scope->where('store_id', 0)->whereIn('customer_id', $customers);
                });
            }
        });
        $allowedUsers = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.custom_list');
        if ($allowedUsers !== null) {
            $query->whereIn('owner_user_id', $allowedUsers);
        }
        return $query;
    }

    /** 约束经销商主账号及获授权子账号的询价范围。 */
    public function dealerRfq(int $id, bool $lock): stdClass
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $channels = [];
        foreach ((new DealerAccountService())->channels($account->tenant_id, $account->customer_id) as $channel) {
            if ($account->is_main || in_array('order', $account->grants[$channel['id']] ?? [], true)) {
                $channels[] = $channel['id'];
            }
        }
        $query = Db::table('dealer_rfqs')->where([
            'tenant_id' => $account->tenant_id,
            'customer_id' => $account->customer_id,
            'id' => $id,
        ])->whereIn('store_id', $channels);
        if (!$account->is_main) {
            $query->where('dealer_user_id', $account->id);
        }
        $rfq = $lock ? $query->lockForUpdate()->first() : $query->first();
        if (!$rfq) {
            throw new BusinessException('询价不存在或无权访问', 404);
        }
        return $rfq;
    }

    /** 已过期由当前正式报价计算，保留询价原状态供重新报价。 */
    public function page(Builder $query, int $page, int $limit, string $status, string $keyword): array
    {
        $expired = Quotation::query()->filterDealerQuoteStatus('EXPIRED')
            ->select(['id as expired_quote_id', 'tenant_id as expired_quote_tenant_id']);
        $query->leftJoinSub($expired, 'expired_quotes', static function (JoinClause $join): void {
            $join->on('expired_quotes.expired_quote_id', '=', 'dealer_rfqs.quote_id')
                ->on('expired_quotes.expired_quote_tenant_id', '=', 'dealer_rfqs.tenant_id')
                ->where('dealer_rfqs.status', 'QUOTED');
        });
        if ($status === 'EXPIRED') {
            $query->whereNotNull('expired_quotes.expired_quote_id');
        } elseif ($status !== '') {
            $query->where('dealer_rfqs.status', $status)->whereNull('expired_quotes.expired_quote_id');
        }
        if ($keyword !== '') {
            $query->where(static function ($filter) use ($keyword): void {
                $filter->where('customer_po_no', 'like', '%' . $keyword . '%')
                    ->orWhere('requirement', 'like', '%' . $keyword . '%')
                    ->orWhere('dealer_rfqs.id', ctype_digit($keyword) ? (int)$keyword : 0);
            });
        }
        $total = (clone $query)->count();
        $rfqs = $query->orderByDesc('dealer_rfqs.id')->offset(($page - 1) * $limit)->limit($limit)
            ->get(['dealer_rfqs.*', 'expired_quotes.expired_quote_id']);
        $lines = $rfqs->isEmpty() ? collect() : Db::table('dealer_rfq_items')
            ->where('tenant_id', $rfqs->first()->tenant_id)->whereIn('rfq_id', $rfqs->pluck('id'))
            ->orderBy('id')->get()->groupBy('rfq_id');
        $items = $rfqs
            ->map(static function ($rfq) use ($lines): array {
                $row = (array)$rfq;
                if ($rfq->expired_quote_id !== null) {
                    $row['status'] = 'EXPIRED';
                }
                unset($row['expired_quote_id']);
                $row['items'] = $lines->get($rfq->id, collect())->all();
                return $row;
            })->all();
        return ['records' => $items, 'total' => $total, 'current' => $page, 'size' => $limit];
    }
}
