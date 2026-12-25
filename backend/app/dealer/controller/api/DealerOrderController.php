<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\ExcelService;
use app\service\Money;
use app\merchant\service\finance\DealerCompensationService;
use Illuminate\Database\Eloquent\Builder;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\merchant\model\Product;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesStore;
use app\merchant\model\StockLedger;
use app\merchant\model\Customer;
use app\merchant\model\User;
use app\merchant\model\Warehouse;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\auth\DealerAccountService;
use app\dealer\service\crm\DealerPricingService;
use app\dealer\service\finance\DealerCreditService;
use app\merchant\service\crm\SalesStoreService;
use app\dealer\service\finance\DealerFinanceService;
use app\dealer\service\sales\DealerCartImportService;
use app\dealer\service\sales\DealerOrderService;
use app\dealer\service\sales\DealerFulfillmentService;
use app\dealer\service\sales\DealerReturnService;
use app\dealer\service\sales\DealerQuotationService;
use app\merchant\service\system\DataScopeService;
use app\merchant\repository\support\DataScopeFilter;
use app\dealer\support\DealerEvidence;
use app\merchant\support\PublicImageUrl;
use support\Context;
use support\Db;
use app\merchant\controller\api\BaseController;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;
use app\dealer\dto\DealerOrderDTO;
use app\dealer\validate\DealerOrderValidate;
use app\validate\BaseValidate;

/** 处理经销商订货及商户侧审核、履约、售后与经营查询。 */
final class DealerOrderController extends BaseController
{
    /** 保存或读取按经销商和渠道隔离的订货车，明细重新校验商品可售性。 */
    public function cart(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $storeId = (int)$request->input('store_id', -1);
        $service = new DealerOrderService();
        $channel = $service->channel($account, $storeId, 'order');
        $key = ['tenant_id' => $account->tenant_id, 'dealer_user_id' => $account->id, 'store_id' => $storeId];
        if ($request->method() === 'POST') {
            $action = $request->post('action');
            if ($action === 'preview_import') {
                $file = $request->file('file');
                $text = $request->post('text', '');
                if (!is_string($text) || ($file !== null && !$file instanceof UploadFile)) {
                    throw new BusinessException('请上传一个订货文件或粘贴文本');
                }
                $import = new DealerCartImportService();
                $rows = $import->read($text, $file);
                return $this->success($import->preview($account, $channel, $rows, (string)$request->post('planning') === '1'));
            }
            if ($action === 'import') {
                (new DealerCartImportService())->add($account, $channel, $service->quantities($request->post('items'), byUnit: true),
                    (string)$request->post('preview_key'));
                return $this->success([], '已加入订货车');
            }
            $items = $service->quantities($request->post('items'), true, true);
            $saved = Db::table('dealer_carts')->where($key)->value('items');
            $previous = $saved === null ? [] : json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
            $changed = array_filter($items, static fn (int $quantity, int|string $id): bool => $quantity !== ($previous[$id] ?? null), ARRAY_FILTER_USE_BOTH);
            if ($changed !== []) {
                $review = (new DealerCartImportService())->quote($account, $channel, $changed, array_diff_key($items, $changed));
                if ($review['errors'] !== []) {
                    throw new BusinessException(reset($review['errors']), 409);
                }
            }
            Db::table('dealer_carts')->upsert(
                [$key + ['items' => json_encode((object)$items, JSON_THROW_ON_ERROR)]], array_keys($key), ['items']
            );
        } else {
            $saved = Db::table('dealer_carts')->where($key)->value('items');
            $items = $saved === null ? [] : json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
        }
        $lines = $service->orderLines($items);
        if ($request->method() !== 'GET' || $request->get('details') !== '1') {
            return $this->success(['items' => $lines]);
        }

        $pricingService = new DealerPricingService();
        $products = $items === [] ? collect() : $pricingService
            ->pricedProducts($account->tenant_id, $account->customer_id, $channel)
            ->whereIn('p.id', array_column($lines, 'product_id'))->addSelect('p.pic')->get()->keyBy('id');
        $subtotal = '0.0000';
        foreach ($lines as &$line) {
            $product = $products->get($line['product_id']);
            $line['product'] = $product ? $product->only([
                'id', 'product_no', 'sku_no', 'name_zh', 'spec_zh', 'unit_code',
                'price', 'suggested_retail_price', 'dealer_min_quantity', 'dealer_order_multiple', 'dealer_max_quantity',
            ]) + ['image_url' => PublicImageUrl::normalize((string)$product->pic)] : null;
            $line['amount'] = null;
            if ($product && (!isset($line['unit_code']) || in_array($line['unit_code'], array_column($product->dealer_order_units ?? [], 'unit_code'), true))) {
                $pricing = Product::dealerPriceForQuantity($pricingService->priceProduct($product, $line['unit_code'] ?? null), $line['quantity']);
                $line['unit_factor'] = $pricing['unit_factor'] ?? 1;
                $line['product']['price'] = $pricing['price'];
                $line['product']['price_tier_min_quantity'] = $pricing['price_tier_min_quantity'] ?? null;
                $line['amount'] = Money::mul($pricing['price'], $line['quantity']);
                $subtotal = Money::add($subtotal, $line['amount']);
            } else {
                $line['product'] = null;
            }
        }
        unset($line);
        return $this->success(['items' => $lines, 'subtotal' => $subtotal]);
    }

    /** 使用当前渠道、经销商价格和订货数量生成结算试算凭据。 */
    public function preview(Request $request): Response
    {
        $form = DealerOrderDTO::fromArray($request->post(), 'preview');
        $storeId = $form->storeId;
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $service = new DealerOrderService();
        $channel = $service->channel($account, $storeId, 'order');
        $quoteId = $form->quoteId;
        if ($quoteId > 0) {
            $service->channel($account, $storeId, 'quotation');
        }
        $amounts = $service->preview($account->tenant_id, $account->customer_id, $channel,
            $service->quantities($form->items, true, true), $quoteId);
        $accountingStoreId = $channel['mode'] === SalesStore::INDEPENDENT ? $storeId : 0;
        $credit = (new DealerCreditService())->summary((int)$account->tenant_id, (int)$account->customer_id, $accountingStoreId);
        $credit['can_submit'] = !$credit['enabled']
            || ((!$credit['block_overdue'] || Money::cmp($credit['overdue_amount'], '0') === 0)
                && Money::cmp($credit['available_amount'], $amounts['total']) >= 0);
        return $this->success($service->publicAmounts($amounts) + [
            'preview_key' => $service->previewKey($account->tenant_id, $account->customer_id, $channel, $amounts),
            'credit' => $credit,
        ]);
    }

    /** 校验试算凭据并提交自主订货单。 */
    public function submit(Request $request): Response
    {
        $form = DealerOrderDTO::fromArray($request->post(), 'submit');
        return $this->success((new DealerOrderService())->submit(
            Context::get(DealerTokenAuthMiddleware::ACCOUNT), $form
        ), '订单已提交');
    }

    /** 查询当前经销商在获授权渠道内的订单。 */
    public function dealerList(Request $request): Response
    {
        $service = new DealerOrderService();
        $storeId = (int)$request->get('store_id', -1);
        $orders = $service->dealerOrders(Context::get(DealerTokenAuthMiddleware::ACCOUNT), $storeId >= 0 ? $storeId : null);
        $query = $this->orderFilters($orders, $request);
        if ($id = (int)$request->get('id')) {
            $query->whereKey($id);
        }
        $page = PaginationDTO::fromArray($request->all());
        $rows = (clone $query)->orderByDesc('id')->offset($page->offset())->limit($page->limit)->get()
            ->map(static fn (SalesOrder $order): array => $service->view($order))->all();
        return $this->success(['records' => $rows, 'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit]);
    }

    /** 按接单渠道统计已确认的采购商品和实际发货，采购未发部分取消后扣减相应数量。 */
    public function purchaseStatistics(Request $request): Response
    {
        $filters = BaseValidate::make($request->get() + ['from' => date('Y-m-01'), 'to' => date('Y-m-d')], [
            'store_id' => 'required|integer|min:0',
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ], ['*' => '请选择有效的接单渠道和统计日期'])->goCheck();
        return $this->success((new DealerOrderService())->purchaseStatistics(
            Context::get(DealerTokenAuthMiddleware::ACCOUNT),
            (int)$filters['store_id'],
            $filters['from'],
            $filters['to'],
            PaginationDTO::fromArray($request->get(), 10),
        ));
    }

    /** 查询商户数据范围内的订货订单及处理队列。 */
    public function merchantList(Request $request): Response
    {
        $service = new DealerOrderService();
        $query = $this->orderFilters($service->merchantOrders(), $request);
        if ($request->get('shipped') === '1') {
            $query->whereIn('shipping_status', ['PARTIAL', 'SHIPPED']);
        }
        if ($id = (int)$request->get('id')) {
            $query->whereKey($id);
        }
        $page = PaginationDTO::fromArray($request->all());
        $actor = CurrentUserContext::userId();
        $rows = (clone $query)->orderByDesc('id')->offset($page->offset())->limit($page->limit)->get()
            ->map(static fn (SalesOrder $order): array => $service->view($order) + [
                'customer_id' => (int)$order->customer_id,
                'submitted_by_self' => (int)$order->dealer_order_snapshot['employee_id'] === $actor,
            ])->all();
        return $this->success(['records' => $rows, 'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit]
            + ($request->get('with_channels') === '1'
                ? ['channels' => (new DealerQuotationService())->merchantChannels('waimao.page.dealer_orders')]
                : []));
    }

    /** 按当前订单筛选导出订单或实际发货明细。 */
    public function export(Request $request): Response
    {
        $service = new DealerOrderService();
        try {
            $query = $this->orderFilters($service->merchantOrders(), $request);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 422);
        }
        $document = $request->get('document', 'orders');
        $format = $request->get('format', 'csv');
        if (!in_array($document, ['orders', 'shipments'], true) || !in_array($format, ['csv', 'xlsx'], true)) {
            return response('请选择有效的单据和导出格式', 422);
        }
        $shipments = $document === 'shipments';
        if ($shipments) {
            $query = Db::table('dealer_shipments as batch')->join('sales_orders as so', static function ($join): void {
                $join->on('so.id', '=', 'batch.order_id')->on('so.tenant_id', '=', 'batch.tenant_id');
            })->where('batch.tenant_id', CurrentUserContext::tenantId())->whereIn('batch.order_id', $query->select('sales_orders.id'));
        }
        $idColumn = $shipments ? 'batch.id' : 'sales_orders.id';
        if ((clone $query)->limit(5001)->get([$idColumn])->count() > 5000) {
            return response('本次超过 5000 条单据，请缩小筛选范围', 422);
        }
        $header = $shipments
            ? ['订单编号', '经销商', '接单渠道', '发货批次', '批次类型', '发货时间', '签收时间', '承运商', '运单号', '商品货号', '商品', '单位', '本批数量', '本批商品金额', '赠品数量']
            : ['订单编号', '经销商', '接单渠道', '日期', '状态', '来源', '商品货号', '商品', '单位', '订购数量', '已发数量', '取消数量', '单价', '行金额', '订单总额', '客户采购单号', '赠品数量', '订货单位', '付费订货数量', '订货单价'];
        if ($shipments) {
            $query->select('batch.*', 'so.sales_no', 'so.dealer_order_snapshot');
        }

        $rows = (static function () use ($query, $idColumn, $shipments, $service): \Generator {
            foreach ($query->orderByDesc($idColumn)->limit(5000)->cursor() as $record) {
                if ($shipments) {
                    $snapshot = json_decode($record->dealer_order_snapshot, true, flags: JSON_THROW_ON_ERROR);
                    $prefix = [$record->sales_no, $snapshot['customer'], $snapshot['channel'], $record->id, $record->replacement_return_id ? '补发' : '发货',
                        $record->created_at, $record->received_at, $record->carrier, $record->tracking_no];
                    $items = json_decode($record->items, true, flags: JSON_THROW_ON_ERROR);
                    $sku = array_column($snapshot['items'], 'sku_no', 'id');
                } else {
                    $order = $service->view($record);
                    $source = !empty($order['is_temporary_transfer']) ? 'TEMPORARY_TRANSFER' : $order['source'];
                    $prefix = [$order['sales_no'], $order['customer'], $order['channel'], $order['order_date'], $order['sales_status_code'], $source];
                    $items = $order['items'];
                }
                foreach ($items as $item) {
                    $line = [$shipments ? $sku[$item['id']] : $item['sku_no'], $item['name_zh'], $item['unit_code'], $item['quantity']];
                    $cells = $shipments ? [...$prefix, ...$line, $item['amount']]
                        : [...$prefix, ...$line, $item['shipped_quantity'] ?? 0, $item['cancelled_quantity'] ?? 0, $item['price'], $item['amount'], $order['total'], $order['customer_po_no'] ?? ''];
                    $cells[] = $item['gift_quantity'] ?? 0;
                    if (!$shipments) {
                        if (isset($item['order_lines'])) {
                            $cells[] = implode(' / ', array_column($item['order_lines'], 'unit_code'));
                            $cells[] = implode(' / ', array_column($item['order_lines'], 'order_quantity'));
                            $cells[] = implode(' / ', array_column($item['order_lines'], 'order_price'));
                            yield $cells;
                            continue;
                        }
                        $cells[] = $item['order_unit'] ?? $item['unit_code'];
                        $cells[] = $item['order_quantity'] ?? $item['quantity'] - ($item['gift_quantity'] ?? 0);
                        $cells[] = $item['order_price'] ?? $item['price'];
                    }
                    yield $cells;
                }
            }
        })();
        $name = $shipments ? '经销商发货明细' : '经销商订单明细';
        return ExcelService::download($name . '.' . $format, $header, $rows);
    }

    /** 在调用方已限定的订单范围内应用查询与履约筛选。 */
    public function orderFilters(Builder $query, Request $request): Builder
    {
        $keyword = trim((string)$request->get('keyword'));
        if ($keyword !== '') {
            $query->where(static fn (Builder $search) => $search->where('sales_no', 'like', '%' . $keyword . '%')
                ->orWhere('dealer_order_snapshot->customer', 'like', '%' . $keyword . '%')
                ->orWhere('dealer_order_snapshot->channel', 'like', '%' . $keyword . '%')
                ->orWhere('dealer_order_snapshot->customer_po_no', 'like', '%' . $keyword . '%'));
        }
        $status = (string)$request->get('status');
        if ($status !== '') {
            $query->where('sales_status_code', $status);
        }
        $confirmed = $request->get('confirmed') === '1';
        if ($confirmed) {
            $query->whereIn('sales_status_code', DealerOrderService::CONFIRMED_STATES);
        }
        if ($request->get('awaiting_shipment') === '1') {
            (new DealerOrderService())->awaitingShipment($query, $request->get('overdue') === '1');
        }
        if ($request->get('after_sales') === '1') {
            $query->whereExists(static function ($returns): void {
                $returns->from('dealer_returns')
                    ->whereColumn('dealer_returns.tenant_id', 'sales_orders.tenant_id')
                    ->whereColumn('dealer_returns.order_id', 'sales_orders.id');
            });
        }
        $source = (string)$request->get('source');
        if ($source !== '') {
            $query->where('dealer_order_snapshot->source', $source);
        }
        $transfer = (string)$request->get('temporary_transfer', '');
        if ($transfer === '1') {
            $query->where('dealer_order_snapshot->is_temporary_transfer', true);
        } elseif ($transfer === '0') {
            $query->whereRaw("COALESCE(JSON_EXTRACT(dealer_order_snapshot, '$.is_temporary_transfer'), CAST('false' AS JSON)) = CAST('false' AS JSON)");
        }
        if (($quoteId = (int)$request->get('quote_id')) > 0) {
            $query->where('quotation_id', $quoteId);
        }
        $storeId = (int)$request->get('store_id', -1);
        if (Context::get(DealerTokenAuthMiddleware::ACCOUNT) === null) {
            (new DealerOrderService())->filterMerchantOrders($query, $storeId, (int)$request->get('customer_id'), (int)$request->get('employee_id'));
        }
        if ($request->get('product_id') !== null) {
            $query->whereExists(static function ($lines) use ($request, $confirmed): void {
                $lines->from('sales_order_items')->whereColumn('sales_order_items.tenant_id', 'sales_orders.tenant_id')
                    ->whereColumn('sales_order_items.sales_order_id', 'sales_orders.id')
                    ->where('sales_order_items.product_id', (int)$request->get('product_id'));
                if ($confirmed) {
                    $lines->whereRaw('(' . DealerOrderService::EFFECTIVE_QUANTITY . ') > 0');
                    $unit = $request->get('unit_code');
                    if (is_string($unit)) {
                        $lines->where('sales_order_items.unit_code', $unit === '' ? null : $unit);
                    }
                }
            });
        }
        $from = (string)$request->get('from');
        $to = (string)$request->get('to');
        foreach ([$from, $to] as $day) {
            if ($day !== '') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
                if (!$date || $date->format('Y-m-d') !== $day) {
                    throw new BusinessException('请选择有效的订单日期');
                }
            }
        }
        if ($from !== '' && $to !== '' && $from > $to) {
            throw new BusinessException('结束日期不能早于开始日期');
        }
        return $query->when($from !== '', static fn (Builder $q) => $q->where('order_date', '>=', $from))
            ->when($to !== '', static fn (Builder $q) => $q->where('order_date', '<=', $to));
    }

    /** 按员工权限和经销商渠道核对采购明细，不占用库存或订货车。 */
    public function assistedImport(Request $request): Response
    {
        $input = DealerOrderValidate::make($request->post())->goCheck('assistedImport');
        $storeId = (int)$input['store_id'];
        $customerId = (int)$input['customer_id'];
        $channels = (new DealerQuotationService())->merchantChannels('waimao.page.dealer_orders');
        $channel = array_column($channels, null, 'id')[$storeId] ?? null;
        $storeService = new SalesStoreService();
        if ($channel === null || !$storeService->assistedDealerCustomers($storeId)->whereKey($customerId)->exists()) {
            throw new BusinessException('经销商未启用或未获渠道授权', 403);
        }
        if ($storeService->isTemporaryTransfer(CurrentUserContext::tenantId(), $storeId, $customerId)) {
            $channel['temporary_transfer'] = true;
        }

        $file = $request->file('file');
        if ($file !== null && !$file instanceof UploadFile) {
            throw new BusinessException('请上传一个采购单文件');
        }
        $import = new DealerCartImportService();
        return $this->success($import->preview((object)[
            'tenant_id' => CurrentUserContext::tenantId(), 'customer_id' => $customerId,
            'id' => CurrentUserContext::userId(),
        ], $channel, $import->read($input['text'] ?? '', $file), useCart: false));
    }

    /** 试算或提交代客订货，按当前员工及渠道核对经销商归属。 */
    public function assisted(Request $request): Response
    {
        $submit = $request->post('submit') === true;
        $form = DealerOrderDTO::fromArray($request->post(), $submit ? 'assistedSubmit' : 'assistedPreview');
        $storeId = $form->storeId;
        $customerId = $form->customerId;
        if ($storeId === 0 && !CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
            throw new BusinessException('无权处理直营订货', 403);
        }
        $store = $storeId === 0 ? null : SalesStore::requireAccessible($storeId);
        $storeService = new SalesStoreService();
        $buyer = $storeService->assistedDealerCustomers($storeId)->whereKey($customerId)->first();
        if (!$buyer) {
            throw new BusinessException('经销商未启用或未获渠道授权', 403);
        }
        $tenantId = CurrentUserContext::tenantId();
        $temporaryTransfer = $storeService->isTemporaryTransfer($tenantId, $storeId, $customerId);
        $service = new DealerOrderService();
        $actor = CurrentUserContext::userId();
        if ($submit) {
            return $this->success($service->submit((object)[
                'tenant_id' => $tenantId, 'customer_id' => $customerId, 'is_main' => true,
            ], $form, $actor));
        }
        $channel = ['id' => $storeId, 'name' => $store?->name ?? '厂家直营', 'mode' => $store?->mode ?? SalesStore::SHARED]
            + ($temporaryTransfer ? ['temporary_transfer' => true] : []);
        $quantities = $service->quantities($form->items, true, true);
        $exchangeAmounts = [];
        if ($form->exchangeReturnId !== null) {
            $returns = new DealerReturnService();
            $exchange = $returns->exchangeForOrder($form->exchangeReturnId);
            $returns->checkExchangeOrder($exchange['original'], $exchange['return'], $form, $quantities, $channel);
            $exchangeAmounts['exchange_credit'] = $exchange['return']->amount;
        }
        $amounts = $service->preview($tenantId, $customerId, $channel, $quantities, $form->quoteId, $exchangeAmounts !== []);
        if ($exchangeAmounts !== []) {
            $exchangeAmounts['exchange_difference'] = Money::sub($amounts['total'], $exchangeAmounts['exchange_credit']);
        }
        $accountingStoreId = $store?->accountingStoreId() ?? 0;
        $credit = (new DealerCreditService())->summary($tenantId, $customerId, $accountingStoreId);
        $credit['can_submit'] = !$credit['enabled']
            || ((!$credit['block_overdue'] || Money::cmp($credit['overdue_amount'], '0') === 0)
                && Money::cmp($credit['available_amount'], $amounts['total']) >= 0);
        return $this->success($service->publicAmounts($amounts) + $exchangeAmounts
            + [
                'preview_key' => $service->previewKey($tenantId, $customerId, $channel, $amounts),
                'credit' => $credit,
                'price_reasons' => array_map(static function (array $item) use ($form): string {
                    if ($form->quoteId) {
                        return '报价单锁定价';
                    }
                    if (isset($item['order_lines'])) {
                        return '各订货单位独立计价';
                    }
                    $source = match ($item['price_source'] ?? '') {
                        'CUSTOMER' => '经销商专属价', 'LEVEL' => '等级价', 'STANDARD' => '标准价',
                        'CUSTOMER_TIER' => '经销商专属阶梯价', 'LEVEL_TIER' => '等级阶梯价',
                        'STANDARD_TIER' => '标准阶梯价', 'TYPE_TIER' => '类型阶梯价',
                        default => '订单成交价',
                    };
                    return $source . (isset($item['price_tier_min_quantity']) ? ' · ' . $item['price_tier_min_quantity'] . ' 起' : '');
                }, array_column($amounts['items'], null, 'id')),
                'commission_estimate' => (new DealerCompensationService())->estimate(
                    $customerId, $storeId, $accountingStoreId, (int)$buyer->getAttribute('owner_user_id'), $amounts, $form->salesShares
                ),
                'is_temporary_transfer' => $temporaryTransfer,
            ]);
    }

    /** 登记审核拒绝原因并按订单状态释放占用。 */
    public function reject(Request $request): Response
    {
        $reason = trim((string)$request->post('reason'));
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessException('请填写审核拒绝理由');
        }
        return $this->success(Db::transaction(static function () use ($request, $reason): array {
            $order = (new DealerOrderService())->merchantOrders()->whereKey((int)$request->post('id'))->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权操作', 403);
            }
            $order->rejectDealerOrder(CurrentUserContext::userId(), $reason);
            return ['status' => $order->sales_status_code];
        }));
    }

    /** 返回订单履约可选的仓库。 */
    public function warehouses(): Response
    {
        return $this->success(['items' => Warehouse::enabledOptions()]);
    }

    /** 审核待确认订单并计算库存预占。 */
    public function confirm(Request $request): Response
    {
        $reason = trim((string)$request->post('reason'));
        if (mb_strlen($reason) > 500) {
            throw new BusinessException('审核说明最多 500 字');
        }
        (new DealerFulfillmentService())->confirm((int)$request->post('id'), (int)$request->post('warehouse_id'), $reason);
        return $this->success([], '订单已确认并预占库存');
    }

    /** 登记发货批次，交由履约服务同步库存和账务。 */
    public function ship(Request $request): Response
    {
        $items = (new DealerOrderService())->quantities($request->post('items'));
        $key = (string)$request->post('request_id');
        $carrier = trim((string)$request->post('carrier'));
        $tracking = trim((string)$request->post('tracking_no'));
        if ($items === [] || !preg_match('/^[a-zA-Z0-9_-]{16,80}$/D', $key)
            || mb_strlen($carrier) > 100 || mb_strlen($tracking) > 100 || ($carrier === '') !== ($tracking === '')) {
            throw new BusinessException('请填写本次发货数量，承运商与运单号需同时填写');
        }
        return $this->success((new DealerFulfillmentService())->ship((int)$request->post('id'), $items, $key, $carrier, $tracking), '发货已登记');
    }

    /** 按订单查看实际发货批次。 */
    public function shipments(Request $request): Response
    {
        $service = new DealerOrderService();
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $orders = $account === null ? $service->merchantOrders() : $service->dealerOrders($account);
        $order = $orders->whereKey((int)$request->get('id'))->first();
        if (!$order) {
            throw new BusinessException('订单不存在或无权查看', 403);
        }
        $shipments = Db::table('dealer_shipments')->where(['tenant_id' => $order->tenant_id, 'order_id' => $order->id])
            ->orderBy('id')->get(['id', 'replacement_return_id', 'carrier', 'tracking_no', 'items', 'created_at', 'received_at']);
        return $this->success(['items' => $shipments->map(static function ($row) use ($service): array {
            $lines = $service->publicAmounts(['items' => json_decode($row->items, true, flags: JSON_THROW_ON_ERROR)]);
            $row->items = $lines['items'];
            return (array)$row;
        })->all()]);
    }

    /** 记录签收并更新订单履约状态。 */
    public function receive(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        return $this->success(Db::transaction(static function () use ($account, $request): array {
            $order = SalesOrder::query()->where([
                'tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id,
            ])->whereNotNull('dealer_store_id')->where('sales_status_code', '<>', 'DEALER_SUPPLY')
                ->whereNull('deleted_at')->whereKey((int)$request->post('id'))->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权签收', 403);
            }
            (new DealerOrderService())->orderChannel($account, $order, 'receipt');
            $shipments = Db::table('dealer_shipments')->where(['tenant_id' => $account->tenant_id, 'order_id' => $order->id]);
            $shipment = (clone $shipments)->where('id', (int)$request->post('shipment_id'));
            $batch = (clone $shipment)->first(['replacement_return_id']);
            if ($batch === null) {
                throw new BusinessException('发货批次不存在');
            }
            $now = SalesOrder::nowString();
            $shipment->whereNull('received_at')->update(['received_at' => $now, 'received_by' => $account->id]);
            if ($batch->replacement_return_id !== null) {
                Db::table('dealer_returns')->where(['tenant_id' => $account->tenant_id, 'order_id' => $order->id,
                    'id' => $batch->replacement_return_id, 'status' => 'RESHIPPED'])
                    ->update(['status' => 'COMPLETED', 'updated_at' => $now]);
                return ['status' => $order->sales_status_code];
            }
            if (($order->shipping_status === 'SHIPPED' || $order->sales_status_code === 'DEALER_PARTIAL_CANCELLED')
                && !(clone $shipments)->whereNull('replacement_return_id')->whereNull('received_at')->exists()) {
                $order->sales_status_code = 'DEALER_COMPLETED';
                $order->receipt_status = 'RECEIVED';
                $exchangeId = $order->dealer_order_snapshot['exchange_return_id'] ?? null;
                if ($exchangeId !== null) {
                    Db::table('dealer_returns')->where([
                        'tenant_id' => $account->tenant_id, 'id' => $exchangeId, 'exchange_order_id' => $order->id,
                        'status' => DealerReturnService::EXCHANGE_ORDERED,
                    ])->update(['status' => 'COMPLETED', 'updated_at' => $now]);
                }
            } else {
                $order->receipt_status = 'PARTIAL';
            }
            $order->save();
            return ['status' => $order->sales_status_code];
        }), '已确认收货');
    }

    /** 按当前身份处理取消申请与审核。 */
    public function cancel(Request $request): Response
    {
        $reason = trim((string)$request->post('reason'));
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessException('请填写取消原因');
        }
        StockLedger::readCommittedForNextTransaction();
        return $this->success(Db::transaction(static function () use ($request, $reason): array {
            $service = new DealerOrderService();
            $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
            $dealer = $account !== null;
            $orders = $dealer ? $service->dealerOrders($account) : $service->merchantOrders();
            $order = $orders->whereKey((int)$request->post('id'))->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权取消', 403);
            }
            if ($dealer) {
                $service->orderChannel($account, $order, 'order');
            }
            $decision = (string)$request->post('decision', '');
            if (($dealer && $decision !== '') || !in_array($decision, ['', 'approve', 'reject'], true)) {
                throw new BusinessException('无效的取消审核操作');
            }
            $service->cancelRemaining($order, $dealer ? $account->id : CurrentUserContext::userId(), $reason, $dealer, $decision);
            return ['status' => $order->sales_status_code, 'cancel_request' => $order->dealer_order_snapshot['cancel_request'] ?? null];
        }));
    }

    /** 按当前身份申请订单修改或处理变更审核。 */
    public function revise(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $action = $account === null ? $request->post('action') : 'request';
        $reason = trim((string)$request->post('reason'));
        if (!in_array($action, $account === null ? ['approve', 'reject'] : ['request'], true)
            || $reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessException('请填写有效的变更说明');
        }
        StockLedger::readCommittedForNextTransaction();
        return $this->success(Db::transaction(static function () use ($account, $request, $action, $reason): array {
            $service = new DealerOrderService();
            $orders = $account === null ? $service->merchantOrders() : $service->dealerOrders($account);
            $order = $orders->whereKey((int)$request->post('id'))->lockForUpdate()->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权变更', 403);
            }
            $quantities = [];
            if ($account !== null) {
                $service->orderChannel($account, $order, 'order');
                $quantities = $service->quantities($request->post('items', []));
            }
            (new DealerFulfillmentService())->revise($order, $quantities, $reason,
                $account === null ? CurrentUserContext::userId() : (int)$account->id, $action, (int)$request->post('version'));
            return $service->view($order);
        }));
    }

    /** 按授权订单和统计日期查询订货、发货及核销，并单独汇总当前余额。 */
    public function report(Request $request): Response
    {
        $kind = $request->get('options');
        if ($request->path() === '/api/dealer-orders/report' && $kind !== null) {
            $orders = (new DealerOrderService())->merchantOrders();
            $term = '%' . trim((string)$request->get('keyword')) . '%';
            if ($kind === 'setup') {
                return $this->success(['progress' => (object)(new DealerOrderService())->setupProgress()]);
            }
            if ($kind === 'channel') {
                return $this->success(['items' => (new DealerQuotationService())->merchantChannels('waimao.page.dealer_orders')]);
            }
            if ($kind === 'customer') {
                return $this->success(['items' => Customer::queryNotDeleted()->whereIn('id', $orders->select('customer_id'))
                    ->where('name_zh', 'like', $term)->orderBy('name_zh')->limit(30)->get(['id', 'name_zh as name'])]);
            }
            if ($kind === 'employee') {
                $users = User::queryNotDeleted()->where('username', 'like', $term);
                DataScopeFilter::apply($users, (new DataScopeService())->resolveAllowedUserIds(
                    CurrentUserContext::userId(), 'waimao.page.dealer_orders'
                ), 'users.id');
                return $this->success(['items' => $users->orderBy('username')->limit(30)->get(['id', 'username as name'])]);
            }
            if ($kind === 'product') {
                $lines = Db::table('sales_order_items')->where('tenant_id', CurrentUserContext::tenantId())
                    ->whereIn('sales_order_id', $orders->select('id'))
                    ->where(static fn ($query) => $query->where('name_zh', 'like', $term)->orWhere('product_no', 'like', $term));
                return $this->success(['items' => $lines->groupBy('product_id')->selectRaw('product_id as id, MAX(name_zh) as name')
                    ->orderBy('name')->limit(30)->get()]);
            }
            throw new BusinessException('请选择有效的经营统计维度');
        }
        $from = (string)$request->get('from', date('Y-m-01'));
        $to = (string)$request->get('to', date('Y-m-d'));
        foreach ([$from, $to] as $day) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
            if (!$date || $date->format('Y-m-d') !== $day) {
                throw new BusinessException('请选择有效的统计日期');
            }
        }
        if ($from > $to) {
            throw new BusinessException('统计结束日期不能早于开始日期');
        }
        $statement = $request->get('statement') === '1';
        $bounds = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $storeId = (int)$request->get('store_id', -1);
        $service = new DealerOrderService();
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $productId = $account === null && !$statement ? (int)$request->get('product_id') : 0;
        $billingOrders = null;
        $statementBook = null;
        if ($account !== null) {
            $channel = $service->channel($account, $storeId, 'bill');
            $billingOrders = SalesOrder::query()->where([
                'tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id,
            ])->whereNull('deleted_at')->where('sales_status_code', '<>', 'DEALER_SUPPLY');
            $orders = (clone $billingOrders)->where(static function (Builder $scope) use ($storeId): void {
                $scope->where('dealer_store_id', $storeId);
                if ($storeId === 0) {
                    $scope->orWhere('dealer_order_snapshot->is_temporary_transfer', true);
                }
            });
            if ($channel['mode'] === SalesStore::SHARED) {
                $shared = array_filter((new DealerAccountService())->channels($account->tenant_id, $account->customer_id),
                    static fn (array $item): bool => $item['mode'] === SalesStore::SHARED
                        && ($account->is_main || in_array('bill', $account->grants[$item['id']] ?? [], true)));
                $billingOrders->where(static function (Builder $scope) use ($shared, $storeId): void {
                    $scope->whereIn('dealer_store_id', array_column($shared, 'id'))
                        ->where('dealer_order_snapshot->accounting_store_id', 0);
                    if ($storeId === 0) {
                        $scope->orWhere('dealer_order_snapshot->is_temporary_transfer', true);
                    }
                });
            } else {
                $billingOrders->where('dealer_store_id', $storeId)
                    ->where('dealer_order_snapshot->accounting_store_id', $storeId);
            }
        } else {
            if ($statement) {
                $customerId = (int)$request->get('customer_id');
                $statementBook = (int)$request->get('accounting_store_id', -1);
                if ($customerId <= 0 || $statementBook < 0) {
                    throw new BusinessException('请选择经销商与对账账套');
                }
                if ($statementBook > 0) {
                    SalesStore::requireAccessible($statementBook, false);
                }
                $orders = $service->merchantOrders()->where('customer_id', $customerId);
                if (!(clone $orders)->exists()) {
                    throw new BusinessException('经销商不在可对账范围', 403);
                }
            } else {
                $orders = $service->filterMerchantOrders($service->merchantOrders(), $storeId,
                    (int)$request->get('customer_id'), (int)$request->get('employee_id'));
            }
        }
        if ($productId > 0) {
            $orders->whereExists(static function ($lines) use ($productId): void {
                $lines->from('sales_order_items')->whereColumn('sales_order_items.tenant_id', 'sales_orders.tenant_id')
                    ->whereColumn('sales_order_items.sales_order_id', 'sales_orders.id')->where('product_id', $productId);
            });
        }
        $orderIds = (clone $orders)->select('id');
        $tenantId = (int)($account?->tenant_id ?? CurrentUserContext::tenantId());
        $bills = Db::table('receivables as r')->join('dealer_shipments as s', static function ($join): void {
            $join->on('s.id', '=', 'r.source_id')->on('s.tenant_id', '=', 'r.tenant_id');
        })->join('sales_orders as so', static function ($join): void {
            $join->on('so.id', '=', 's.order_id')->on('so.tenant_id', '=', 's.tenant_id');
        })->where(['r.tenant_id' => $tenantId, 'r.source_type' => 'DEALER_SHIPMENT'])
            ->whereNull('r.deleted_at')->whereIn('s.order_id', $billingOrders === null ? $orderIds : $billingOrders->select('id'));
        if ($statement) {
            if ($statementBook !== null) {
                $bills->where('r.accounting_store_id', $statementBook);
            }
            return $this->success(['from' => $from, 'to' => $to, 'updated_at' => SalesOrder::nowString()]
                + (new DealerFinanceService())->statement($bills, $bounds[0], $bounds[1]));
        }
        $period = (clone $orders)->whereBetween('order_date', [$from, $to]);
        $channelRows = $period->groupBy('dealer_store_id')->selectRaw(
            "dealer_store_id, max(json_unquote(json_extract(dealer_order_snapshot, '$.channel'))) as channel,
             count(*) as submitted_orders,
             sum(final_amount) as submitted_amount,
             sum(sales_status_code = 'DEALER_CANCELLED') as cancelled_orders,
             sum(sales_status_code in ('DEALER_CONFIRMED','DEALER_COMPLETED','DEALER_PARTIAL_CANCELLED')) as confirmed_orders,
             count(distinct case when sales_status_code in ('DEALER_CONFIRMED','DEALER_COMPLETED','DEALER_PARTIAL_CANCELLED') then customer_id end) as ordering_dealers,
             sum(case when sales_status_code in ('DEALER_CONFIRMED','DEALER_COMPLETED','DEALER_PARTIAL_CANCELLED') then final_amount else 0 end) as confirmed_amount"
        )->get()->toArray();
        if ($account === null && $channelRows !== []) {
            $repeatCustomers = (clone $orders)->whereBetween('order_date', [$from, $to])
                ->whereIn('sales_status_code', ['DEALER_CONFIRMED', 'DEALER_COMPLETED', 'DEALER_PARTIAL_CANCELLED'])
                ->select('dealer_store_id', 'customer_id')->groupBy('dealer_store_id', 'customer_id')
                ->havingRaw('COUNT(*) > 1');
            $repeatCounts = Db::query()->fromSub($repeatCustomers, 'repeat_customers')
                ->groupBy('dealer_store_id')->selectRaw('dealer_store_id, COUNT(*) AS dealers')
                ->pluck('dealers', 'dealer_store_id');
            foreach ($channelRows as &$row) {
                $row['repeat_dealers'] = (int)$repeatCounts->get($row['dealer_store_id'], 0);
            }
            unset($row);
        }
        $periodIds = (clone $orders)->whereBetween('order_date', [$from, $to])
            ->whereNotIn('sales_status_code', ['DEALER_CANCELLED', 'DEALER_REJECTED'])->select('id');
        $quantities = Db::table('sales_order_items')->where('tenant_id', $tenantId)->whereIn('sales_order_id', $periodIds)
            ->when($productId > 0, static fn ($query) => $query->where('product_id', $productId))
            ->groupBy('product_id', 'unit_code')
            ->selectRaw('product_id, unit_code, max(name_zh) as name, sum(quantity) as quantity, sum(amount) as subtotal')
            ->orderByDesc('subtotal')->orderBy('product_id')->limit(100)->get();
        $shipments = Db::table('dealer_shipments')->where('tenant_id', $tenantId)->whereIn('order_id', $orderIds);
        $shipments->whereBetween('created_at', $bounds);
        $shipped = (clone $shipments)->groupBy('accounting_store_id')
            ->selectRaw('accounting_store_id, count(*) as shipments, sum(amount) as gross_shipped_amount')->get();
        $shippedQuantities = [];
        $affectedQuantities = [];
        if ($request->get('products') === '1') {
            $batches = (clone $shipments)->select('id', 'tenant_id', 'order_id', 'replacement_return_id');
            $sharedOut = Db::table('stock_ledgers')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT', 'change_type' => 'OUT'])
                ->select('tenant_id', 'source_id', 'product_id')->selectRaw('change_qty as quantity');
            $storeOut = Db::table('dealer_store_stock_ledgers')->where(['tenant_id' => $tenantId, 'source_type' => 'DEALER_SHIPMENT'])
                ->where('change_qty', '<', 0)->select('tenant_id', 'source_id', 'product_id')->selectRaw('-change_qty as quantity');
            $shippedQuantities = Db::query()->fromSub($batches, 'batch')->joinSub($sharedOut->unionAll($storeOut), 'stock', static function ($join): void {
                $join->on('stock.tenant_id', '=', 'batch.tenant_id')->on('stock.source_id', '=', 'batch.id');
            })->join('sales_order_items as line', static function ($join): void {
                $join->on('line.tenant_id', '=', 'batch.tenant_id')->on('line.sales_order_id', '=', 'batch.order_id')
                    ->on('line.product_id', '=', 'stock.product_id');
            })->when($productId > 0, static fn ($query) => $query->where('line.product_id', $productId))
                ->groupBy('line.product_id', 'line.unit_code')->selectRaw(
                'line.product_id, line.unit_code, max(line.name_zh) as name,
                sum(if(batch.replacement_return_id is null, stock.quantity, 0)) as quantity,
                sum(if(batch.replacement_return_id is not null, stock.quantity, 0)) as replaced_quantity'
            )->orderByDesc('quantity')->orderBy('line.product_id')->limit(100)->get();

            $cancellations = (clone $orders)->whereBetween('order_date', [$from, $to])
                ->whereIn('sales_status_code', ['DEALER_CANCELLED', 'DEALER_PARTIAL_CANCELLED', 'DEALER_COMPLETED'])
                ->selectRaw("'cancelled_quantity' AS kind, JSON_EXTRACT(dealer_order_snapshot, '$.items') AS product_lines")->toBase();
            $acceptedReturns = Db::table('dealer_returns')->where('tenant_id', $tenantId)->whereIn('order_id', $orderIds)
                ->whereBetween('received_at', $bounds)->whereIn('kind', ['RETURN', 'QUALITY', 'EXCHANGE'])
                ->selectRaw("'returned_quantity' AS kind, items AS product_lines");
            foreach ($cancellations->unionAll($acceptedReturns)->cursor() as $event) {
                foreach (json_decode($event->product_lines, true, flags: JSON_THROW_ON_ERROR) as $line) {
                    if ($productId > 0 && (int)$line['id'] !== $productId) {
                        continue;
                    }
                    $quantity = (int)($line[$event->kind === 'cancelled_quantity' ? 'cancelled_quantity' : 'quantity'] ?? 0);
                    if ($quantity === 0) {
                        continue;
                    }
                    $key = $line['id'] . ':' . $line['unit_code'];
                    $affectedQuantities[$key] ??= [
                        'product_id' => $line['id'], 'unit_code' => $line['unit_code'], 'name' => $line['name_zh'],
                        'cancelled_quantity' => 0, 'returned_quantity' => 0,
                    ];
                    $affectedQuantities[$key][$event->kind] += $quantity;
                }
            }
            usort($affectedQuantities, static fn (array $left, array $right): int =>
                [$left['name'], $left['unit_code'], $left['product_id']] <=> [$right['name'], $right['unit_code'], $right['product_id']]);
        }
        $afterSales = Db::table('dealer_returns as rt')->join('sales_orders as so', static function ($join): void {
            $join->on('so.id', '=', 'rt.order_id')->on('so.tenant_id', '=', 'rt.tenant_id');
        })->where('rt.tenant_id', $tenantId)->whereIn('rt.order_id', $orderIds)
            ->where(static function ($query) use ($bounds): void {
                $query->whereBetween('rt.received_at', $bounds)->orWhereBetween('rt.refunded_at', $bounds);
            })->groupBy('so.dealer_store_id')->selectRaw(
                'so.dealer_store_id,
                sum(case when rt.received_at between ? and ? then 1 else 0 end) as accepted_returns,
                sum(case when rt.received_at between ? and ? then rt.amount else 0 end) as credited_amount,
                sum(case when rt.refunded_at between ? and ? then rt.refund_amount else 0 end) as refunded_amount',
                [...$bounds, ...$bounds, ...$bounds]
            )->get();
        $balances = (clone $bills)->groupBy('r.accounting_store_id')->selectRaw(
            'r.accounting_store_id, sum(r.total_amount) as receivable, sum(r.received_amount) as received,
             sum(r.total_amount - r.received_amount) as outstanding,
             sum(case when r.due_date < ? then r.total_amount - r.received_amount else 0 end) as overdue,
             sum(case when r.due_date >= ? then r.total_amount - r.received_amount else 0 end) as not_due,
             sum(case when datediff(?, r.due_date) between 1 and 30 then r.total_amount - r.received_amount else 0 end) as overdue_1_30,
             sum(case when datediff(?, r.due_date) between 31 and 60 then r.total_amount - r.received_amount else 0 end) as overdue_31_60,
             sum(case when datediff(?, r.due_date) between 61 and 90 then r.total_amount - r.received_amount else 0 end) as overdue_61_90,
             sum(case when datediff(?, r.due_date) > 90 then r.total_amount - r.received_amount else 0 end) as overdue_over_90,
             sum(case when r.due_date is null then r.total_amount - r.received_amount else 0 end) as no_due_date', array_fill(0, 6, date('Y-m-d'))
        )->get();
        $page = PaginationDTO::fromArray($request->all());
        $billDetails = clone $bills;
        if ($account === null && $request->get('outstanding') === '1') {
            $billDetails->whereColumn('r.total_amount', '>', 'r.received_amount');
        }
        $count = (clone $billDetails)->count();
        $records = $billDetails->orderByDesc('r.id')->offset($page->offset())->limit($page->limit)->get([
            'r.id', 'r.customer_id', 'r.accounting_store_id', 'r.receivable_no', 'r.total_amount', 'r.received_amount',
            'r.due_date', 'r.created_at', 's.order_id', 'so.dealer_store_id', 'so.sales_no',
        ]);
        $allocations = Db::table('dealer_payment_allocations as a')->join('receivables as r', static function ($join): void {
            $join->on('r.id', '=', 'a.receivable_id')->on('r.tenant_id', '=', 'a.tenant_id');
        })->join('dealer_shipments as s', static function ($join): void {
            $join->on('s.id', '=', 'r.source_id')->on('s.tenant_id', '=', 'r.tenant_id');
        })->where(['a.tenant_id' => $tenantId, 'r.source_type' => 'DEALER_SHIPMENT'])
            ->whereNull('r.deleted_at')->whereBetween('a.created_at', $bounds)
            ->whereIn('s.order_id', $billingOrders === null ? $orderIds : $billingOrders->select('id'))
            ->groupBy('r.accounting_store_id')->selectRaw('r.accounting_store_id, sum(a.amount) as allocated_amount')->get();
        $report = [
            'from' => $from, 'to' => $to, 'channels' => $channelRows, 'quantities' => $quantities,
            'shipments' => $shipped, 'shipped_quantities' => $shippedQuantities, 'after_sales' => $afterSales, 'balances' => $balances,
            'affected_quantities' => $affectedQuantities,
            'bills' => $records, 'bill_count' => $count, 'allocations' => $allocations, 'updated_at' => SalesOrder::nowString(),
        ];
        if ($account !== null) {
            return $this->success($report);
        }
        if ($request->get('workbench') === '1') {
            $periodOrders = (clone $orders)->whereBetween('order_date', [$from, $to])
                ->whereIn('sales_status_code', ['DEALER_CONFIRMED', 'DEALER_COMPLETED', 'DEALER_PARTIAL_CANCELLED']);
            $monthly = $request->get('trend_period') === 'month';
            return $this->success($report + [
                'trend' => (clone $periodOrders)->selectRaw(
                    ($monthly ? "DATE_FORMAT(order_date, '%Y-%m-01')" : 'order_date') . ' as day, sum(final_amount) as amount'
                )->groupBy('day')->orderBy('day')->get(),
                'queue' => [
                    'review' => (clone $orders)->where('sales_status_code', 'DEALER_PENDING')->count(),
                    'ship' => $service->awaitingShipment(clone $orders)->count(),
                    'overdue' => $service->awaitingShipment(clone $orders, true)->count(),
                    'receivables' => (clone $bills)->whereColumn('r.total_amount', '>', 'r.received_amount')->count(),
                ],
            ]);
        }
        return $this->success($report + ($productId > 0 ? ['dealer_activity' => [], 'quote_activity' => []] : $service->merchantActivity(
            $storeId, (int)$request->get('customer_id'), (int)$request->get('employee_id'), $bounds
        )));
    }

    /** 查看获授权订单的售后记录及凭证。 */
    public function returns(Request $request): Response
    {
        $service = new DealerOrderService();
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        if ($account === null && ($exchangeId = (int)$request->get('exchange_id')) > 0) {
            $exchange = (new DealerReturnService())->exchangeForOrder($exchangeId);
            $original = $exchange['original'];
            return $this->success([
                'id' => $exchangeId, 'original_no' => $original->sales_no,
                'store_id' => $original->dealer_store_id, 'customer_id' => $original->customer_id,
                'customer' => $original->dealer_order_snapshot['customer'], 'credit' => $exchange['return']->amount,
                'delivery' => $original->dealer_order_snapshot['delivery'], 'recipient' => $original->dealer_order_snapshot['recipient'],
                'phone' => $original->dealer_order_snapshot['phone'], 'address' => $original->dealer_order_snapshot['address'],
            ]);
        }
        $orders = $account === null ? $service->merchantOrders() : $service->dealerOrders($account);
        $id = $request->get('order_id');
        $list = $id === null && $request->get('attachment_id') === null;
        if (!$list) {
            $order = $orders->whereKey((int)$id)->first();
            if (!$order) {
                throw new BusinessException('订单不存在或无权查看售后', 403);
            }
        }
        $returns = $this->returnListQuery($orders, $account?->tenant_id ?? CurrentUserContext::tenantId(), $request);
        if ($attachmentId = (int)$request->get('attachment_id')) {
            if ($account !== null) {
                $targetOrder = $order;
                $service->orderChannel($account, $targetOrder, 'after_sales', (int)$targetOrder->dealer_store_id);
            }
            $attachment = $returns->where('r.id', $attachmentId)->value('r.attachment');
            if ($attachment === null) {
                throw new BusinessException('售后凭证图片不存在或无权查看', 404);
            }
            return $this->success(['attachment' => $attachment]);
        }
        $returns->orderByDesc('r.id')->selectRaw('r.attachment IS NOT NULL AS has_attachment')
            ->addSelect(['r.id', 'r.order_id', 'r.shipment_id', 'r.kind', 'r.reason', 'r.status', 'r.items', 'r.amount', 'r.refund_amount',
                'r.created_at', 'r.dealer_user_id', 'r.exchange_order_id', 'exchange.sales_no as exchange_order_no',
                'exchange.sales_status_code as exchange_order_status', 'exchange.final_amount as exchange_order_total']);
        if ($list) {
            $page = PaginationDTO::fromArray($request->all());
            $total = (clone $returns)->count();
            $returns->addSelect(['o.sales_no', 'o.dealer_order_snapshot->customer as customer', 'o.dealer_order_snapshot->channel as channel'])
                ->offset($page->offset())->limit($page->limit);
        }
        $rows = $returns->get()->map(static function ($row): array {
            $row->items = json_decode($row->items, true, flags: JSON_THROW_ON_ERROR);
            $row->exchange_difference = $row->exchange_order_total === null ? null : Money::sub($row->exchange_order_total, $row->amount);
            $row->source = (int)$row->dealer_user_id === 0 ? 'ASSISTED' : 'SELF';
            unset($row->dealer_user_id);
            return (array)$row;
        })->all();
        return $list ? $this->paginated($rows, $total, $page) : $this->success(['items' => $rows, 'sales_no' => $order->sales_no]);
    }

    /** 列表和导出以同一订单范围和售后条件查询成交快照。 */
    public function returnListQuery(Builder $orders, int $tenantId, Request $request): \Illuminate\Database\Query\Builder
    {
        if (($storeId = (int)$request->get('store_id', -1)) >= 0) {
            $orders->where('dealer_store_id', $storeId);
        }
        $returns = Db::table('dealer_returns as r')
            ->joinSub($orders->select(['id', 'tenant_id', 'sales_no', 'dealer_order_snapshot']), 'o', static function ($join): void {
                $join->on('o.tenant_id', '=', 'r.tenant_id')->on('o.id', '=', 'r.order_id');
            })->leftJoin('sales_orders as exchange', static function ($join): void {
                $join->on('exchange.tenant_id', '=', 'r.tenant_id')->on('exchange.customer_id', '=', 'r.customer_id')
                    ->on('exchange.id', '=', 'r.exchange_order_id')->whereNull('exchange.deleted_at');
            })->where('r.tenant_id', $tenantId);
        if (($status = $request->get('status', '')) !== '') {
            $statuses = match ($status) {
                'PROCESSING' => ['PENDING', 'APPROVED', 'REFUND_PENDING', 'REPLACEMENT_PENDING', 'RESHIPPED',
                    DealerReturnService::EXCHANGE_READY, DealerReturnService::EXCHANGE_ORDERED],
                'PENDING', 'APPROVED', 'REJECTED', 'REFUND_PENDING', 'COMPLETED', 'REPLACEMENT_PENDING', 'RESHIPPED' => [$status],
                DealerReturnService::EXCHANGE_READY, DealerReturnService::EXCHANGE_ORDERED => [$status],
                default => throw new BusinessException('请选择有效的售后状态'),
            };
            $returns->whereIn('r.status', $statuses);
        }
        if (($kind = $request->get('kind', '')) !== '') {
            if (!isset(DealerReturnService::KIND_LABELS[$kind])) {
                throw new BusinessException('请选择有效的售后类型');
            }
            $returns->where('r.kind', $kind);
        }
        $keyword = trim((string)$request->get('keyword', ''));
        if (str_starts_with($keyword, '#') && ctype_digit(substr($keyword, 1))) {
            $returns->where('r.id', substr($keyword, 1));
        } elseif ($keyword !== '') {
            $term = '%' . $keyword . '%';
            $returns->where(static function ($filter) use ($keyword, $term): void {
                $filter->where('o.sales_no', 'like', $term)->orWhere('o.dealer_order_snapshot->customer', 'like', $term)
                    ->orWhereRaw("JSON_SEARCH(r.items, 'one', ?, NULL, '$[*].name_zh') IS NOT NULL", [$term]);
                if (ctype_digit($keyword)) {
                    $filter->orWhere('r.id', $keyword);
                }
            });
        }
        $month = (string)$request->get('month', '');
        if ($month !== '') {
            $period = \DateTimeImmutable::createFromFormat('!Y-m', $month);
            if (!$period || $period->format('Y-m') !== $month) {
                throw new BusinessException('请选择有效的售后月份');
            }
            $returns->whereBetween('r.created_at', [$period->format('Y-m-d 00:00:00'), $period->format('Y-m-t 23:59:59')]);
        }
        return $returns;
    }

    /** 导出当前商户筛选范围内的售后明细。 */
    public function returnsExport(Request $request): Response
    {
        $returns = $this->returnListQuery((new DealerOrderService())->merchantOrders(), CurrentUserContext::tenantId(), $request);
        if ((clone $returns)->limit(5001)->get(['r.id'])->count() > 5000) {
            throw new BusinessException('本次超过 5000 条售后，请缩小筛选范围');
        }

        $rows = (static function () use ($returns): \Generator {
            foreach ($returns->select(['r.id', 'r.kind', 'r.reason', 'r.status', 'r.items', 'r.amount', 'r.refund_amount', 'r.created_at',
                'o.sales_no', 'o.dealer_order_snapshot', 'exchange.sales_no as exchange_order_no', 'exchange.final_amount as exchange_order_total'])
                ->orderByDesc('r.id')->limit(5000)->cursor() as $return) {
                $snapshot = json_decode($return->dealer_order_snapshot, true, flags: JSON_THROW_ON_ERROR);
                $items = json_decode($return->items, true, flags: JSON_THROW_ON_ERROR);
                $skuNumbers = array_column($snapshot['items'] ?? [], 'sku_no', 'id');
                $kind = DealerReturnService::KIND_LABELS[$return->kind];
                $status = match ($return->status) {
                    'PENDING' => '待审核', 'APPROVED' => '待验收', 'REJECTED' => '已拒绝',
                    'REFUND_PENDING' => '待退款', 'COMPLETED' => '已完成',
                    'REPLACEMENT_PENDING' => '待补发', 'RESHIPPED' => '补发待签收',
                    DealerReturnService::EXCHANGE_READY => '待登记换出单', DealerReturnService::EXCHANGE_ORDERED => '换出单待履约',
                };
                foreach ($items as $index => $item) {
                    yield [
                        $return->id,
                        $return->sales_no,
                        $snapshot['customer'] ?? '',
                        $snapshot['channel'] ?? '',
                        $kind,
                        $skuNumbers[$item['id']] ?? '',
                        $item['name_zh'] ?? '',
                        $item['unit_code'] ?? '',
                        $item['quantity'] ?? 0,
                        $status,
                        $return->reason,
                        $index === 0 ? ($return->amount ?? '0.0000') : '',
                        $index === 0 ? ($return->refund_amount ?? '0.0000') : '',
                        $return->created_at,
                        $index === 0 ? $return->exchange_order_no : '',
                        $index === 0 && $return->exchange_order_total !== null ? Money::sub($return->exchange_order_total, $return->amount) : '',
                    ];
                }
            }
        })();

        return ExcelService::download('经销商售后明细.xlsx',
            ['售后编号', '订单编号', '经销商', '接单渠道', '售后类型', '商品货号', '商品', '单位', '数量', '状态', '原因', '售后金额', '退款金额', '申请时间', '换出单号', '换货差额'],
            $rows
        );
    }

    /** 提交关联发货批次与数量的售后申请。 */
    public function requestReturn(Request $request): Response
    {
        $reason = trim((string)$request->post('reason'));
        $key = (string)$request->post('request_id');
        $kind = (string)$request->post('kind', 'RETURN');
        $items = (new DealerOrderService())->quantities($request->post('items', []));
        if ($reason === '' || mb_strlen($reason) > 500 || $items === [] || !preg_match('/^[a-zA-Z0-9_-]{16,80}$/D', $key)
            || !isset(DealerReturnService::KIND_LABELS[$kind])) {
            throw new BusinessException('请选择售后类型并填写商品、数量和原因');
        }
        $attachment = $request->post('attachment');
        DealerEvidence::validate($attachment);
        return $this->success(['id' => (new DealerReturnService())->apply(Context::get(DealerTokenAuthMiddleware::ACCOUNT),
            (int)$request->post('order_id'), (int)$request->post('shipment_id'), $key, $kind, $reason, $items, $attachment)], '售后申请已提交');
    }

    /** 执行售后审核、收货、补发或退款。 */
    public function changeReturn(Request $request): Response
    {
        $action = (string)$request->post('action');
        $reason = trim((string)$request->post('reason'));
        if (!in_array($action, ['approve', 'reject', 'receive', 'refund', 'replace'], true) || $reason === '' || mb_strlen($reason) > 500) {
            throw new BusinessException('请选择售后操作并填写说明');
        }
        $ability = match ($action) { 'refund' => 'settle', 'replace' => 'ship', default => 'approve' };
        if (!CurrentUserContext::canAny(['waimao.page.dealer_orders.' . $ability])) {
            throw new BusinessException('无权执行该售后操作', 403);
        }
        $good = (new DealerOrderService())->quantities($request->post('good', []));
        $carrier = trim((string)$request->post('carrier'));
        $tracking = trim((string)$request->post('tracking_no'));
        if ($action === 'replace' && ($carrier === '' || $tracking === '' || mb_strlen($carrier) > 100 || mb_strlen($tracking) > 100)) {
            throw new BusinessException('请填写补发承运商和运单号');
        }
        (new DealerReturnService())->change((int)$request->post('id'), $action, $reason, $good, $carrier, $tracking);
        return $this->success([], '售后已更新');
    }
}
