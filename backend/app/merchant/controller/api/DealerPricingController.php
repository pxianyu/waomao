<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\crm\DealerPricingService;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\validate\DealerPricingValidate;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供商户按接单渠道管理经销商等级、专属价和低价审批的入口。 */
final class DealerPricingController extends BaseController
{
    /** 返回可访问的渠道，以及每个渠道当前允许的等级和审批操作。 */
    public function channels(): Response
    {
        $canManageStores = CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all']);
        $stores = SalesStore::accessible()->where('enabled', true)->orderBy('name')->get([
            'id', 'name', 'mode', 'customer_pricing_enabled',
        ])->map(static fn (SalesStore $store): array => $store->toArray() + [
            'manage_levels' => $canManageStores && $store->mode === SalesStore::INDEPENDENT,
            'review_prices' => $canManageStores,
        ])->all();
        return $this->success(['items' => $this->canUseDirectPrice()
            ? [['id' => 0, 'name' => '厂家直营', 'mode' => SalesStore::SHARED, 'customer_pricing_enabled' => 1, 'manage_levels' => true], ...$stores]
            : $stores]);
    }

    /** 共享门店使用厂家等级，独立门店使用自己的账套等级。 */
    public function levels(Request $request): Response
    {
        $store = $this->pricingStore((int)$request->get('store_id'));
        return $this->success(['items' => (new DealerPricingService())->levels($store?->accountingStoreId() ?? 0)]);
    }

    /** 在授权渠道内按经销商名称和编号分页检索。 */
    public function customers(Request $request): Response
    {
        $storeId = (int)$request->get('store_id');
        $this->pricingStore($storeId);
        $page = PaginationDTO::fromArray($request->all());
        $keyword = '%' . trim((string)$request->get('keyword', '')) . '%';
        $query = (new SalesStoreService())->dealerCustomers($storeId)
            ->where(static fn ($query) => $query->where('name_zh', 'like', $keyword)->orWhere('customer_no', 'like', $keyword));
        return $this->success([
            'records' => (clone $query)->orderBy('id')->offset($page->offset())->limit($page->limit)
                ->get(['id', 'customer_no', 'name_zh'])->all(),
            'total' => $query->count(),
            'current' => $page->page,
            'size' => $page->limit,
        ]);
    }

    /** 在有管理权限的账套内维护经销商等级。 */
    public function saveLevel(Request $request): Response
    {
        $form = DealerPricingValidate::make($request->post())->goCheck('saveLevel');
        return $this->success(['id' => (new DealerPricingService())->saveLevel(
            (int)($form['id'] ?? 0),
            $this->levelStoreId((int)($form['store_id'] ?? 0)),
            $form['name'],
            (int)($form['sort'] ?? 0),
            (int)($form['status'] ?? 1),
            CurrentUserContext::userId()
        )], '经销商等级已保存');
    }

    /** 在有管理权限的账套内移除可删除的等级。 */
    public function deleteLevel(Request $request): Response
    {
        (new DealerPricingService())->deleteLevel(
            (int)$request->post('id', 0),
            $this->levelStoreId((int)$request->post('store_id'))
        );
        return $this->success([], '经销商等级已删除');
    }

    /** 查询指定日期和渠道的商品等级价或经销商专属价。 */
    public function prices(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->all());
        $store = $this->pricingStore((int)$request->get('store_id'));
        $result = (new DealerPricingService())->priceRows(
            $page,
            $store,
            (int)$request->get('level_id'),
            (int)$request->get('customer_id'),
            trim((string)$request->get('keyword', '')),
            (string)$request->get('on', date('Y-m-d'))
        );
        return $this->success(['records' => $result['items'], 'total' => $result['total'], 'current' => $page->page, 'size' => $page->limit]);
    }

    /** 校验渠道定价权限后保存等级价或经销商专属价。 */
    public function savePrices(Request $request): Response
    {
        $form = DealerPricingValidate::make($request->post())->goCheck('savePrices');
        $customerId = (int)($form['customer_id'] ?? 0);
        $storeId = (int)($form['store_id'] ?? 0);
        $store = $this->pricingStore($storeId);
        if ($customerId === 0) {
            $this->levelStoreId($storeId);
        } elseif ($store && !$store->customer_pricing_enabled) {
            throw new BusinessException('门店未获专属价设置权限', 403);
        }
        return $this->success((new DealerPricingService())->savePrices(
            $store,
            (int)($form['level_id'] ?? 0),
            $customerId,
            $form['items'],
            CurrentUserContext::userId()
        ));
    }

    /** 列出特定门店提交过的低价申请。 */
    public function approvals(Request $request): Response
    {
        $store = SalesStore::requireAccessible((int)$request->get('store_id'));
        $page = PaginationDTO::fromArray($request->all());
        $query = Db::table('dealer_price_approvals as a')->join('customers as c', static function ($join): void {
            $join->on('a.tenant_id', '=', 'c.tenant_id')->on('a.customer_id', '=', 'c.id');
        })->where(['a.tenant_id' => $store->tenant_id, 'a.store_id' => $store->id]);
        $rows = (clone $query)->orderByDesc('a.id')->offset($page->offset())->limit($page->limit)
            ->get(['a.id', 'a.customer_id', 'c.name_zh as customer', 'a.status', 'a.items', 'a.reason', 'a.created_at'])
            ->map(static function ($row): object {
                $row->items = json_decode($row->items, true, flags: JSON_THROW_ON_ERROR);
                return $row;
            })->all();
        return $this->success(['records' => $rows, 'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit]);
    }

    /** 由厂家管理员审批待处理申请，禁止申请人自审。 */
    public function reviewPrice(Request $request): Response
    {
        if (!CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
            throw new BusinessException('只有厂家管理员可以审核门店低价申请', 403);
        }
        $form = DealerPricingValidate::make($request->post())->goCheck('reviewPrice');
        $id = (int)$form['id'];
        $decision = $form['decision'];
        $reason = trim($form['reason']);
        Db::transaction(static function () use ($id, $decision, $reason): void {
            $tenantId = CurrentUserContext::tenantId();
            $actor = CurrentUserContext::userId();
            Db::table('waimao_tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
            $query = Db::table('dealer_price_approvals')->where(['tenant_id' => $tenantId, 'id' => $id]);
            $row = $query->lockForUpdate()->first();
            if (!$row || $row->status !== 'PENDING' || (int)$row->requested_by === $actor) {
                throw new BusinessException('审批单已处理或不能审核自己的申请', 409);
            }
            if ($decision === 'approve') {
                $store = SalesStore::requireAccessible((int)$row->store_id);
                (new DealerPricingService())->savePrices($store, 0, (int)$row->customer_id,
                    json_decode($row->items, true, flags: JSON_THROW_ON_ERROR), $actor);
            }
            $query->update(['status' => $decision === 'approve' ? 'APPROVED' : 'REJECTED',
                'reviewed_by' => $actor, 'reason' => $reason, 'updated_at' => date('Y-m-d H:i:s')]);
        });
        return $this->success([], '价格审核结果已保存');
    }

    /** 检查门店归属和直营价盘权限，直营渠道以空模型表示。 */
    private function pricingStore(int $storeId): ?SalesStore
    {
        if ($storeId !== 0) {
            return SalesStore::requireAccessible($storeId);
        }
        if (!$this->canUseDirectPrice()) {
            throw new BusinessException('门店员工只能访问获授权门店价盘', 403);
        }
        return null;
    }

    /** 判断当前角色是否获授厂家直营定价入口。 */
    private function canUseDirectPrice(): bool
    {
        return CurrentUserContext::canAny(['waimao.page.dealer_price_list.direct_price']);
    }

    /** 确认当前操作员可以修改直营或独立门店的等级配置。 */
    private function levelStoreId(int $storeId): int
    {
        $store = $this->pricingStore($storeId);
        if ($store && ($store->mode !== SalesStore::INDEPENDENT || !CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all']))) {
            throw new BusinessException('门店价格等级由厂家管理，且仅独立账套设置独立等级', 403);
        }
        return $storeId;
    }
}
