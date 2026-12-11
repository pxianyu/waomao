<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dto\PaginationDTO;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\dealer\service\sales\DealerRfqService;
use app\dealer\service\sales\DealerQuotationService;
use app\dealer\service\crm\DealerPricingService;
use app\dealer\service\sales\DealerOrderService;
use app\dealer\service\auth\DealerAccountService;
use app\exception\BusinessException;
use app\merchant\controller\api\BaseController;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\auth\CurrentUserContext;
use app\validate\BaseValidate;
use support\Context;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供经销商询价及员工处理询价的接口。 */
final class DealerRfqController extends BaseController
{
    /** 按当前身份读取询价列表或单张询价及沟通历史。 */
    public function index(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $service = new DealerRfqService();
        $id = (int)$request->get('id', 0);
        if ($id > 0) {
            return $this->success(['rfq' => $service->detail($id, $account !== null)]);
        }

        $page = PaginationDTO::fromArray($request->all());
        $status = (string)$request->get('status', '');
        $keyword = trim((string)$request->get('keyword', ''));
        if ($account !== null) {
            $result = $service->dealerList($account, $page->page, $page->limit, $status, $keyword);
        } else {
            if (!CurrentUserContext::canAny([DealerRfqService::PAGE . '.view'])) {
                throw new BusinessException('无权查看询价', 403);
            }
            $storeId = $request->get('store_id') === null ? -1 : (int)$request->get('store_id');
            $result = $service->merchantList($page->page, $page->limit, $status, $keyword, $storeId,
                $request->get('mine') === '1');
        }
        return $this->success($result);
    }

    /** 返回询价中心获授权的渠道、经销商或商品选项。 */
    public function metadata(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        if ($account === null && !CurrentUserContext::canAny([DealerRfqService::PAGE . '.view', DealerRfqService::PAGE . '.create'])) {
            throw new BusinessException('无权查询询价选项', 403);
        }
        $storeId = $request->get('store_id') === null ? -1 : (int)$request->get('store_id');
        if ($account !== null) {
            if ($storeId < 0) {
                return $this->success(['channels' => (new DealerAccountService())->channels($account->tenant_id, $account->customer_id)]);
            }
            $channel = (new DealerOrderService())->channel($account, $storeId, 'order');
            return $this->success((new DealerPricingService())->catalog(
                $account->tenant_id, $account->customer_id, $channel,
                PaginationDTO::fromArray($request->all()), trim((string)$request->get('keyword', '')), 0
            ));
        }
        $channels = (new DealerQuotationService())->merchantChannels(DealerRfqService::PAGE);
        if ($storeId < 0) {
            return $this->success(['channels' => $channels]);
        }
        $channel = array_column($channels, null, 'id')[$storeId] ?? null;
        if ($channel === null) {
            throw new BusinessException('无权访问该询价渠道', 403);
        }
        $customerId = (int)$request->get('customer_id', 0);
        $keyword = trim((string)$request->get('keyword', ''));
        $customers = (new SalesStoreService())->dealerCustomers($storeId);
        if ($customerId === 0) {
            return $this->success(['customers' => $customers->where('name_zh', 'like', '%' . $keyword . '%')
                ->orderBy('name_zh')->limit(30)->get(['id', 'name_zh', 'customer_no'])->toArray()]);
        }
        if (!$customers->whereKey($customerId)->exists()) {
            throw new BusinessException('经销商不存在或无权查看', 403);
        }
        return $this->success((new DealerPricingService())->catalog(
            CurrentUserContext::tenantId(), $customerId, $channel,
            PaginationDTO::fromArray($request->all()), $keyword, 0
        ));
    }

    /** 让经销商提交当前渠道可售商品的询价。 */
    public function create(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'store_id' => 'required|integer|min:0',
            'request_id' => 'required|string|max:80',
            'items' => 'required|array|min:1|max:100',
            'items.*' => 'required|array:product_id,quantity',
            'items.*.product_id' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|min:1|max:999999',
            'requested_date' => 'nullable|date_format:Y-m-d',
            'customer_po_no' => 'nullable|string|max:120',
            'delivery_location' => 'nullable|string|max:255',
            'requirement' => 'nullable|string|max:3000',
        ])->goCheck();
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $id = (new DealerRfqService())->create($account, (int)$form['store_id'], trim($form['request_id']),
            $form['items'], [
                'requested_date' => $form['requested_date'] ?? '',
                'customer_po_no' => trim((string)($form['customer_po_no'] ?? '')),
                'delivery_location' => trim((string)($form['delivery_location'] ?? '')),
                'requirement' => trim((string)($form['requirement'] ?? '')),
            ]);
        return $this->success(['id' => $id], '询价已提交');
    }

    /** 追加员工或经销商对询价的沟通留言。 */
    public function message(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'required|integer|min:1',
            'message' => 'required|string|max:2000',
        ])->goCheck();
        $dealer = Context::get(DealerTokenAuthMiddleware::ACCOUNT) !== null;
        if (!$dealer && !CurrentUserContext::canAny([DealerRfqService::PAGE . '.update', DealerRfqService::PAGE . '.create'])) {
            throw new BusinessException('无权回复询价', 403);
        }
        (new DealerRfqService())->message((int)$form['id'], trim($form['message']), $dealer);
        return $this->success([], '询价留言已保存');
    }

    /** 经销商或授权业务员关闭尚未转成订单的询价。 */
    public function close(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), ['id' => 'required|integer|min:1'])->goCheck();
        $dealer = Context::get(DealerTokenAuthMiddleware::ACCOUNT) !== null;
        if (!$dealer && !CurrentUserContext::canAny([DealerRfqService::PAGE . '.update'])) {
            throw new BusinessException('无权关闭询价', 403);
        }
        (new DealerRfqService())->close((int)$form['id'], $dealer);
        return $this->success([], '询价已关闭');
    }

    /** 由经销商接受当前报价，转单沿用已有订单试算与提交接口。 */
    public function accept(Request $request): Response
    {
        $form = BaseValidate::make($request->post(), [
            'id' => 'required|integer|min:1',
            'quote_id' => 'required|integer|min:1',
        ])->goCheck();
        (new DealerRfqService())->accept((int)$form['id'], (int)$form['quote_id']);
        return $this->success([], '报价已接受，请继续提交订货');
    }

    /** 根据原询价和当前报价规则生成正式报价新版本。 */
    public function quote(Request $request): Response
    {
        if (!CurrentUserContext::canAny([DealerRfqService::PAGE . '.create', DealerRfqService::PAGE . '.update'])
            || !CurrentUserContext::canAny([
                DealerQuotationService::PAGE . '.publish', DealerQuotationService::PAGE . '.approve',
            ])) {
            throw new BusinessException('无权处理询价报价', 403);
        }
        $form = BaseValidate::make($request->post(), [
            'id' => 'required|integer|min:1',
            'valid_until' => 'required|date_format:Y-m-d',
            'terms' => 'nullable|string|max:3000',
            'items' => 'required|array|min:1|max:100',
            'items.*' => 'required|array:product_id,unit_price',
            'items.*.product_id' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|gt:0',
        ])->goCheck();
        $ids = array_column($form['items'], 'product_id');
        if (count(array_unique($ids)) !== count($ids)) {
            throw new BusinessException('同一询价商品只能填写一个报价');
        }
        $saved = (new DealerRfqService())->quote((int)$form['id'], [
            'valid_until' => $form['valid_until'],
            'terms' => trim((string)($form['terms'] ?? '')),
            'items' => $form['items'],
        ]);
        return $this->success($saved, '询价报价版本已保存');
    }
}
