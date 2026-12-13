<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\merchant\model\Quotation;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\auth\DealerAccountService;
use app\dealer\service\crm\DealerPricingService;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\finance\DealerCompensationService;
use app\dealer\service\sales\DealerOrderService;
use app\dealer\service\sales\DealerQuotationService;
use app\dealer\service\sales\DealerQuotationTemplateService;
use app\dealer\service\sales\DealerQuotationDocumentService;
use app\service\ExcelService;
use app\validate\BaseValidate;
use support\Context;
use support\Db;
use app\merchant\controller\api\BaseController;
use Webman\Http\Request;
use Webman\Http\Response;

/** 处理商户报价、公共分享和经销商接受报价。 */
final class DealerQuotationController extends BaseController
{
    /** 按商户权限和筛选条件查看或导出报价。 */
    public function merchantList(Request $request): Response
    {
        $service = new DealerQuotationService();
        $query = $service->merchantQuotes();
        $dealerOrder = Quotation::dealerOrderMatch()->select('sales_orders.id')->limit(1);
        $export = $request->path() === '/api/dealer-quotes/export';
        $id = (int)$request->get('id');
        if ($id > 0 && !$export) {
            $quote = $query->addSelect(['dealer_order_id' => $dealerOrder])->whereKey($id)->first();
            if (!$quote) {
                throw new BusinessException('报价不存在或无权查看', 404);
            }
            return $this->success(['quote' => $service->view($quote) + [
                'customer_id' => (int)$quote->customer_id,
                'is_owner' => (int)$quote->owner_user_id === CurrentUserContext::userId(),
            ]]);
        }
        $from = (string)$request->get('from');
        $to = (string)$request->get('to');
        if ($from !== '' || $to !== '') {
            foreach ([$from, $to] as $day) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
                if (!$date || $date->format('Y-m-d') !== $day) {
                    throw new BusinessException('请选择正确的报价发布日期');
                }
            }
            if ($from > $to) {
                throw new BusinessException('报价结束日期不能早于开始日期');
            }
            $query = $service->publishedQuotes((int)$request->get('store_id', -1), (int)$request->get('customer_id'),
                (int)$request->get('employee_id'), [$from . ' 00:00:00', $to . ' 23:59:59']);
        }
        $page = PaginationDTO::fromArray($request->all());
        $keyword = trim((string)$request->get('keyword', ''));
        if ($keyword !== '') {
            $query->where(static fn ($search) => $search
                ->where('quotation_no', 'like', '%' . $keyword . '%')
                ->orWhere('dealer_quote_snapshot->customer', 'like', '%' . $keyword . '%'));
        }
        $actor = CurrentUserContext::userId();
        if ($request->get('mine') === '1') {
            $query->where('owner_user_id', $actor);
        }
        $query->filterDealerQuoteStatus((string)$request->get('status', ''));
        $total = $query->count();
        $query->addSelect(['dealer_order_id' => $dealerOrder])->orderByDesc('id');
        if ($export) {
            if ($total > 5000) {
                throw new BusinessException('本次超过 5000 条报价，请缩小筛选范围', 422);
            }
            $rows = (static function () use ($query, $service): \Generator {
                foreach ($query->limit(5000)->cursor() as $quote) {
                    $view = $service->view($quote);
                    $status = match ($view['status']) {
                        'DRAFT' => '草稿', 'PENDING' => '待审批', 'PUBLISHED' => '已发布', 'ACCEPTED' => '已接受',
                        'CONVERTED' => '已转单', 'DECLINED' => '已拒绝', 'REVOKED' => '已撤销', 'EXPIRED' => '已过期',
                    };
                    yield [$view['quotation_no'], $view['customer'], $view['channel'], $view['currency_code'],
                        $view['quote_date'], $view['valid_until'], $status, $view['total_amount'], $view['other_fee_amount'],
                        $view['discount_amount'], $view['tax']['amount'] ?? '0.0000', $view['final_amount']];
                }
            })();
            return ExcelService::download('经销商报价.xlsx', ['报价编号', '经销商', '渠道', '币种', '报价日期', '有效期至',
                '状态', '商品小计', '运费及杂费', '折扣', '税额', '价税合计'], $rows);
        }
        $records = $query->offset($page->offset())->limit($page->limit)
            ->get()->map(static fn (Quotation $quote) => $service->view($quote) + [
                'customer_id' => (int)$quote->customer_id,
                'is_owner' => (int)$quote->owner_user_id === $actor,
            ])->all();
        return $this->success(['records' => $records, 'total' => $total, 'current' => $page->page, 'size' => $page->limit]);
    }

    /** 按渠道和客户授权提供报价与代客下单的选项。 */
    public function metadata(Request $request): Response
    {
        $service = new DealerQuotationService();
        $assisted = $request->path() === '/api/dealer-orders/options';
        $channels = $service->merchantChannels($assisted ? 'waimao.page.dealer_orders' : DealerQuotationService::PAGE);
        $storeId = (int)$request->get('store_id', -1);
        if ($storeId === -1) {
            $result = ['channels' => $channels];
            if (!$assisted) {
                $days = (int)Db::table('system_settings')->where([
                    'tenant_id' => CurrentUserContext::tenantId(), 'setting_key' => 'dealer_quote_valid_days',
                ])->value('setting_value');
                $result['default_valid_until'] = $days > 0 ? date('Y-m-d', strtotime('+' . $days . ' days')) : '';
                $templates = (new DealerQuotationTemplateService())->templates()
                    ->where('dealer_quote_format->enabled', true)->orderBy('template_name')
                    ->get(['id', 'template_name as name', 'dealer_quote_default']);
                $result['templates'] = [['id' => 0, 'name' => DealerQuotationTemplateService::STANDARD_NAME], ...$templates->map(
                    static fn ($template): array => ['id' => $template->id, 'name' => $template->name]
                )->all()];
                $result['default_template_id'] = $templates->firstWhere('dealer_quote_default', true)?->id ?? 0;
            }
            return $this->success($result);
        }
        $channel = array_column($channels, null, 'id')[$storeId] ?? null;
        if ($channel === null) {
            throw new BusinessException('无权访问该渠道', 403);
        }
        $customerId = (int)$request->get('customer_id');
        $keyword = trim((string)$request->get('keyword', ''));
        if ($assisted && $request->get('kind') === 'employee') {
            $employees = (new DealerCompensationService())->channelEmployees(
                CurrentUserContext::tenantId(), $storeId, $channel['mode'] === SalesStore::INDEPENDENT ? $storeId : 0, true
            );
            return $this->success(['employees' => $employees->where(static function ($query) use ($keyword): void {
                $query->where('employee.nickname', 'like', '%' . $keyword . '%')->orWhere('employee.username', 'like', '%' . $keyword . '%');
            })->orderBy('employee.id')->limit(30)->get([
                'employee.id', Db::raw("COALESCE(NULLIF(employee.nickname, ''), employee.username) AS name"),
            ])->all()]);
        }
        $storeService = new SalesStoreService();
        $customers = $assisted ? $storeService->assistedDealerCustomers($storeId) : $storeService->dealerCustomers($storeId);
        if ($customerId === 0) {
            $rows = $customers->where(static function ($query) use ($keyword): void {
                $query->where('name_zh', 'like', '%' . $keyword . '%')->orWhere('customer_no', $keyword);
            })->orderBy('name_zh')->limit(30)->get(['id', 'name_zh', 'customer_no']);
            if ($assisted && $storeId > 0) {
                $linked = Db::table('sales_store_customers')->where([
                    'tenant_id' => CurrentUserContext::tenantId(),
                    'store_id' => $storeId,
                ])->whereIn('customer_id', $rows->pluck('id')->all())->pluck('customer_id')->flip()->all();
                $items = $rows->map(static fn ($row): array => [
                    'id' => (int)$row->id,
                    'name_zh' => (string)$row->name_zh,
                    'customer_no' => (string)$row->customer_no,
                    'is_temporary_transfer' => !isset($linked[$row->id]),
                ])->sortBy([['is_temporary_transfer', 'asc'], ['name_zh', 'asc']])->values()->all();
                return $this->success(['customers' => $items]);
            }
            return $this->success(['customers' => $rows->toArray()]);
        }
        if (!$customers->whereKey($customerId)->exists()) {
            throw new BusinessException('经销商不存在或无权查看', 403);
        }
        if ($assisted && $storeService->isTemporaryTransfer(CurrentUserContext::tenantId(), $storeId, $customerId)) {
            $channel['temporary_transfer'] = true;
        }
        if ($assisted && $request->get('kind') === 'addresses') {
            $addresses = Db::table('dealer_addresses')->where([
                'tenant_id' => CurrentUserContext::tenantId(), 'customer_id' => $customerId,
            ])->orderByDesc('id')->get(['id', 'recipient', 'phone', 'address'])->all();
            return $this->success(['addresses' => $addresses]);
        }
        $filters = BaseValidate::make($request->get(), [
            'product_ids' => 'sometimes|array|max:100',
            'product_ids.*' => 'required|integer|min:1',
        ])->goCheck();
        return $this->success((new DealerPricingService())->catalog(CurrentUserContext::tenantId(), $customerId, $channel,
            PaginationDTO::fromArray($request->all()), $keyword, 0, brandId: (int)$request->get('brand_id', 0),
            includeOrderUnits: true, productIds: $filters['product_ids'] ?? []));
    }

    /** 保存报价草稿和可追溯的商品、税费快照。 */
    public function save(Request $request): Response
    {
        return $this->success((new DealerQuotationService())->save($request->post()), '报价草稿已保存');
    }

    /** 读取报价邮件、下载 PDF 或生成无需服务器发信的邮件草稿。 */
    public function document(Request $request): Response
    {
        $form = BaseValidate::make($request->all(), [
            'id' => 'required|integer|min:1',
            'template_id' => 'nullable|integer|min:0',
        ])->goCheck();
        $service = new DealerQuotationService();
        $quote = $service->merchantQuotes()->find((int)$form['id']);
        $documents = new DealerQuotationDocumentService();
        if ($request->method() === 'GET' && $request->get('format') === 'mail-history') {
            if (!$quote) {
                throw new BusinessException('报价不存在或无权查看', 404);
            }
            return $this->success(['records' => $documents->mailHistory($quote)]);
        }
        if (!$quote || !in_array($quote->status, ['PUBLISHED', 'ACCEPTED'], true) || $quote->valid_until < date('Y-m-d')) {
            throw new BusinessException('仅可下载有权查看且有效的正式报价', 404);
        }
        $name = preg_replace('/[^A-Za-z0-9_-]/', '-', $quote->quotation_no);
        if ($request->method() === 'GET' && $request->get('format') === 'pdf') {
            return response($documents->pdf($service->view($quote)), 200, [
                'Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store',
                'Content-Disposition' => 'attachment; filename="' . $name . '.pdf"',
            ]);
        }
        $snapshot = $quote->dealer_quote_snapshot;
        $templates = new DealerQuotationTemplateService();
        $template = isset($form['template_id'])
            ? $templates->select((int)$form['template_id'], $snapshot['manufacturer'])
            : ($snapshot['template'] ?? $templates->standard($snapshot['manufacturer']));
        if ($request->method() === 'POST') {
            $mail = BaseValidate::make($request->post(), [
                'to' => 'required|email:rfc|max:254',
                'cc' => 'nullable|email:rfc|max:254',
                'subject' => 'required|string|max:400',
                'body' => 'required|string|max:40000',
                'pdf' => 'required|boolean',
                'xlsx' => 'required|boolean',
            ], ['*' => '请检查邮件地址、主题和正文'])->goCheck();
            if (preg_match('/[\r\n]/', $mail['subject']) || (!$mail['pdf'] && !$mail['xlsx'])) {
                throw new BusinessException('邮件主题须为单行，并选择至少一种报价附件', 422);
            }
            return response($documents->draft($quote, $mail, $template, $name), 200, [
                'Content-Type' => 'message/rfc822', 'Cache-Control' => 'no-store',
                'Content-Disposition' => 'attachment; filename="' . $name . '.eml"',
            ]);
        }
        $options = $templates->templates()->where('dealer_quote_format->enabled', true)
            ->orderBy('template_name')->get(['id', 'template_name as name'])->toArray();
        return $this->success($documents->mailFields($quote, $template) + [
            'templates' => [['id' => 0, 'name' => DealerQuotationTemplateService::STANDARD_NAME], ...$options],
        ]);
    }

    /** 发布或撤销报价，并在发布时校验配置与草稿是否一致。 */
    public function change(Request $request): Response
    {
        return $this->success(Db::transaction(static function () use ($request): array {
            $action = (string)$request->post('action');
            $service = new DealerQuotationService();
            $quote = $service->merchantQuotes()->whereKey((int)$request->post('id'))->lockForUpdate()->first();
            $actor = CurrentUserContext::userId();
            $approve = CurrentUserContext::canAny([DealerQuotationService::PAGE . '.approve']);
            if (!$quote || !in_array($action, ['publish', 'revoke'], true)
                || ((int)$quote->owner_user_id !== $actor && !$approve)
                || ($action === 'publish' && $quote->status === 'PENDING' && !$approve)) {
                throw new BusinessException('无权发布或撤销该报价', 403);
            }
            if ($action === 'publish') {
                $storeId = (int)$quote->dealer_store_id;
                $channel = array_column($service->merchantChannels(), null, 'id')[$storeId] ?? null;
                if ($channel === null || $channel['mode'] !== $quote->dealer_quote_snapshot['mode']
                    || !(new SalesStoreService())->dealerCustomers($storeId)->whereKey($quote->customer_id)->exists()) {
                    throw new BusinessException('经营模式或经销商渠道授权已变更', 409);
                }
                $snapshotTax = $quote->dealer_quote_snapshot['tax'] ?? null;
                unset($snapshotTax['amount']);
                if ($snapshotTax != DealerOrderService::taxPolicy(CurrentUserContext::tenantId())) {
                    throw new BusinessException('计税设置已变更，请更新报价草稿', 409);
                }
                $lines = $quote->dealer_quote_snapshot['lines'];
                $pricing = new DealerPricingService();
                $current = $pricing->pricedProducts(CurrentUserContext::tenantId(), $quote->customer_id, $channel)
                    ->whereIn('p.id', array_column($lines, 'id'))->get()->keyBy('id');
                if ($current->count() !== count($lines)) {
                    throw new BusinessException('商品或适用价格已变更，请更新报价草稿', 409);
                }
                $selection = [];
                foreach (DealerQuotationService::displayLines($lines) as $line) {
                    $selection[] = ['product_id' => $line['id'], 'quantity' => $line['quantity'],
                        'unit_code' => ($line['unit_factor'] ?? 1) > 1 ? $line['unit_code'] : null];
                }
                $quoted = array_map(static fn (array $line): array => array_diff_key($line, ['image_url' => true]), $lines);
                try {
                    $repriced = (new DealerOrderService())->priceLines($current, $selection)['items'];
                } catch (BusinessException) {
                    throw new BusinessException('商品或适用价格已变更，请更新报价草稿', 409);
                }
                if (array_values($repriced) != $quoted) {
                    throw new BusinessException('商品或适用价格已变更，请更新报价草稿', 409);
                }
            }
            return ['share' => $quote->changeDealerQuote($action, $actor)];
        }));
    }

    /** 返回当前经销商在获授权渠道收到的报价，或下载指定的有效正式报价。 */
    public function dealerList(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $channels = (new DealerAccountService())->channels($account->tenant_id, $account->customer_id);
        $allowed = [];
        foreach ($channels as $channel) {
            if ($account->is_main || in_array('quotation', $account->grants[$channel['id']] ?? [], true)) {
                $allowed[] = $channel['id'];
            }
        }
        $page = PaginationDTO::fromArray($request->all());
        $query = Quotation::query()->where(['tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id])
            ->whereNull('deleted_at')->whereIn('dealer_store_id', $allowed)
            ->whereNotNull('dealer_quote_snapshot->published_at')
            ->whereIn('status', ['PUBLISHED', 'ACCEPTED', 'DECLINED', 'REVOKED']);
        $id = (int)$request->get('id');
        if ($id > 0) {
            $query->whereKey($id);
        }
        if (($keyword = trim((string)$request->get('keyword', ''))) !== '') {
            $query->where('quotation_no', 'like', '%' . $keyword . '%');
        }
        $query->filterDealerQuoteStatus((string)$request->get('status', ''));
        $service = new DealerQuotationService();
        $format = $request->get('format');
        if ($format !== null) {
            if ($id <= 0 || !in_array($format, ['pdf', 'xlsx'], true)) {
                throw new BusinessException('请选择报价及文件格式', 422);
            }
            $quote = $query->whereIn('status', ['PUBLISHED', 'ACCEPTED'])->where('valid_until', '>=', date('Y-m-d'))->first();
            if (!$quote) {
                throw new BusinessException('仅可下载有权查看且有效的正式报价', 404);
            }
            $document = $service->view($quote);
            $documents = new DealerQuotationDocumentService();
            $name = preg_replace('/[^A-Za-z0-9_-]/', '-', $quote->quotation_no);
            return response($format === 'pdf' ? $documents->pdf($document) : $documents->xlsx($document), 200, [
                'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-store',
                'Content-Disposition' => 'attachment; filename="' . $name . '.' . $format . '"',
            ]);
        }
        $total = (clone $query)->count();
        if ($total === 0 && $id > 0) {
            throw new BusinessException('报价不存在或无权查看', 404);
        }
        $quotes = $query->addSelect(['dealer_order_id' => Quotation::dealerOrderMatch()->select('sales_orders.id')->limit(1)])
            ->orderByDesc('id')->offset($page->offset())->limit($page->limit)->get()
            ->map(static fn (Quotation $quote) => $service->view($quote))->all();
        return $this->success(['records' => $quotes, 'total' => $total, 'current' => $page->page, 'size' => $page->limit]);
    }

    /** 记录经销商对有效报价的处理结果。 */
    public function dealerChange(Request $request): Response
    {
        return $this->success(Db::transaction(static function () use ($request): array {
            $action = (string)$request->post('action');
            $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
            $quote = Quotation::query()->where(['tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id])
                ->whereNotNull('dealer_store_id')->whereNull('deleted_at')->whereKey((int)$request->post('id'))
                ->lockForUpdate()->first();
            $allowed = array_column((new DealerAccountService())->channels($account->tenant_id, $account->customer_id), null, 'id');
            $storeId = $quote?->dealer_store_id;
            if (!$quote || !isset($allowed[$storeId]) || !in_array($action, ['accept', 'decline'], true)
                || (!$account->is_main && !in_array('quotation', $account->grants[$storeId] ?? [], true))) {
                throw new BusinessException('报价不存在或无权办理', 403);
            }
            $quote->changeDealerQuote($action, $account->id);
            return ['status' => $quote->status];
        }));
    }

    /** 通过报价分享凭据读取可公开展示的报价内容。 */
    public function shared(Request $request): Response
    {
        $share = (string)$request->post('share');
        $quote = preg_match('/^[0-9a-f]{64}$/D', $share)
            ? Quotation::query()->where('dealer_share_hash', hash('sha256', $share))->whereNull('deleted_at')
                ->whereIn('status', ['PUBLISHED', 'ACCEPTED'])->where('valid_until', '>=', date('Y-m-d'))->first()
            : null;
        if (!$quote) {
            return $this->error('分享链接已失效', 404)->withHeader('Cache-Control', 'no-store');
        }
        $customerEnabled = Db::table('customers')->where([
            'tenant_id' => $quote->tenant_id, 'id' => $quote->customer_id, 'dealer_status' => 'ACTIVE', 'is_public_pool' => 0,
        ])->whereNull('deleted_at')->exists();
        $channels = (new DealerAccountService())->channels((int)$quote->tenant_id, (int)$quote->customer_id);
        if (!$customerEnabled || !in_array((int)$quote->dealer_store_id, array_column($channels, 'id'), true)) {
            return $this->error('分享链接已失效', 404)->withHeader('Cache-Control', 'no-store');
        }
        return $this->success((new DealerQuotationService())->view($quote))->withHeader('Cache-Control', 'no-store');
    }

}
