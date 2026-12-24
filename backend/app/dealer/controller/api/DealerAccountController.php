<?php

declare(strict_types=1);

namespace app\dealer\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\dealer\middleware\DealerTokenAuthMiddleware;
use app\merchant\model\Customer;
use app\merchant\model\ProductCatalog;
use app\merchant\repository\product\ProductCatalogRepository;
use app\merchant\model\SystemSetting;
use app\merchant\model\User;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\auth\DealerAccountService;
use app\dealer\validate\DealerAccountValidate;
use app\dealer\service\crm\DealerPricingService;
use app\merchant\service\crm\CustomerCrudService;
use app\merchant\service\crm\SalesStoreService;
use app\dealer\service\sales\DealerOrderService;
use app\dealer\service\sales\DealerReturnService;
use support\Context;
use support\Db;
use app\merchant\controller\api\BaseController;
use Webman\Http\Request;
use Webman\Http\Response;

/** 处理经销商登录、成员与地址，并提供商户开通审核入口。 */
final class DealerAccountController extends BaseController
{
    /** 开通审核和主账号管理共用的商户权限。 */
    public const string PAGE = 'waimao.page.dealer_accounts';

    /** 验证经销商凭据并签发独立会话。 */
    public function login(Request $request): Response
    {
        $form = DealerAccountValidate::make($request->post())->goCheck('login');
        return $this->success((new DealerAccountService())->login($form['username'], $form['password']));
    }

    /** 返回当前经销商获授权渠道的客户服务联系人。 */
    public function contact(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $storeId = filter_var($request->get('store_id', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($storeId === false) {
            throw new BusinessException('请选择有效的供货渠道', 422);
        }
        $channels = array_column((new DealerAccountService())->channels($account->tenant_id, $account->customer_id), null, 'id');
        if (!isset($channels[$storeId]) || (!$account->is_main && empty($account->grants[$storeId]))) {
            throw new BusinessException('无权查看该供货渠道的联系人', 403);
        }

        // 到门店订货时由门店接待，直营订单才联系客户档案的负责人。
        $ownerId = $storeId === 0
            ? Customer::query()->where('tenant_id', $account->tenant_id)->whereNull('deleted_at')
                ->whereKey($account->customer_id)->value('owner_user_id')
            : Db::table('sales_stores')->where(['tenant_id' => $account->tenant_id, 'id' => $storeId, 'enabled' => 1])->value('manager_id');
        $owner = User::query()->where(['tenant_id' => $account->tenant_id, 'status' => 1])
            ->whereNull('deleted_at')->whereKey($ownerId ?? 0)->first(['nickname', 'mobile']);

        return $this->success([
            'channel' => $channels[$storeId]['name'],
            'name' => $owner?->nickname,
            'phone' => $owner?->mobile,
        ]);
    }

    /** 接收经销商主动提交的开通申请。 */
    public function application(Request $request): Response
    {
        return $this->success((new DealerAccountService())->application($request->post()));
    }

    /** 按商户权限查看或审批当前渠道的开通申请。 */
    public function merchantApplication(Request $request): Response
    {
        $actor = CurrentUserContext::userId();
        $tenantId = CurrentUserContext::tenantId();
        $customerId = (int)$request->input('customer_id');
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $actor);
        $service = new DealerAccountService();
        if ($request->method() === 'GET') {
            return $this->success(['records' => Db::table('dealer_applications')
                ->where(['tenant_id' => $tenantId, 'customer_id' => $customerId])->orderByDesc('id')->limit(20)
                ->get(['id', 'status', 'name', 'username', 'phone', 'review_reason', 'expires_at', 'updated_at'])
                ->map(static function ($row) {
                    if ($row->status === 'INVITED' && $row->expires_at <= Customer::nowString()) {
                        $row->status = 'EXPIRED';
                    }
                    return $row;
                })->all()]);
        }
        return $this->success($service->processApplication($tenantId, $customerId, $actor, $request->post()));
    }

    /** 使用有效激活凭据创建经销商会话。 */
    public function activate(Request $request): Response
    {
        $form = DealerAccountValidate::make($request->post())->goCheck('activate');
        (new DealerAccountService())->activate(trim($form['invitation']), $form['password']);
        return $this->success([], '账号已开通');
    }

    /** 撤销当前经销商会话。 */
    public function logout(Request $request): Response
    {
        $authorization = (string)$request->header('authorization', '');
        if (preg_match('/^Bearer (dealer_[0-9a-f]{64})$/iD', $authorization, $matches)) {
            Db::table('dealer_sessions')->where('token_hash', hash('sha256', $matches[1]))->delete();
        }
        return $this->success();
    }

    /** 返回当前账号资料及可用渠道。 */
    public function profile(): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $channels = (new DealerAccountService())->channels($account->tenant_id, $account->customer_id);
        foreach ($channels as &$channel) {
            $channel['abilities'] = $account->is_main ? DealerAccountService::ABILITIES : ($account->grants[$channel['id']] ?? []);
        }
        unset($channel);
        $enabled = SystemSetting::dealerAfterSalesEnabled($account->tenant_id);
        $canApply = false;
        foreach ($channels as $channel) {
            if (in_array('orders', $channel['abilities'], true) && in_array('after_sales', $channel['abilities'], true)) {
                $canApply = true;
                break;
            }
        }
        return $this->success([
            'userId' => $account->id,
            'username' => $account->username,
            'nickname' => $account->name,
            'customerName' => $account->customer_name,
            'isMain' => (bool)$account->is_main,
            'afterSalesEnabled' => $enabled,
            'afterSalesVisible' => ($enabled && $canApply) || (new DealerReturnService())
                ->hasHistory((new DealerOrderService())->dealerOrders($account), $account->tenant_id),
            'announcement' => (string)Db::table('system_settings')
                ->where(['tenant_id' => $account->tenant_id, 'setting_key' => 'dealer_announcement'])->value('setting_value'),
            'tax_mode' => DealerOrderService::taxPolicy($account->tenant_id)['mode'] ?? null,
            'channels' => array_values(array_filter($channels, static fn (array $channel): bool => $channel['abilities'] !== [])),
        ]);
    }

    /** 查询当前经销商账户下的成员及授权。 */
    public function members(): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        if (!$account->is_main) {
            throw new BusinessException('只有经销商主账号可以管理员工账号', 403);
        }
        return $this->success(['items' => (new DealerAccountService())->members($account->tenant_id, $account->customer_id)]);
    }

    /** 由主账号维护成员及各渠道业务权限。 */
    public function saveMember(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        if (!$account->is_main) {
            throw new BusinessException('只有经销商主账号可以管理员工账号', 403);
        }
        return $this->success((new DealerAccountService())->saveMember($account->tenant_id, $account->customer_id, $account->id, $request->post()));
    }

    /** 列出商户数据范围内已开通订货的经销商。 */
    public function merchantAccounts(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->all());
        $keyword = '%' . trim((string)$request->get('keyword', '')) . '%';
        $query = (new SalesStoreService())->dealerCustomers(0, $request->get('applications') === '1')->where(static fn ($query) =>
            $query->where('name_zh', 'like', $keyword)->orWhere('customer_no', 'like', $keyword)
        );
        $customers = (clone $query)->orderBy('id')->offset($page->offset())->limit($page->limit)
            ->get(['id', 'name_zh', 'customer_no', 'dealer_status'])->toArray();
        $accounts = Db::table('dealer_users')->where(['tenant_id' => CurrentUserContext::tenantId(), 'is_main' => 1])
            ->whereIn('customer_id', array_column($customers, 'id'))->get([
                'id', 'customer_id', 'name', 'username', 'enabled', 'invitation_expires_at',
            ])->keyBy('customer_id');
        foreach ($customers as &$customer) {
            $customer['account'] = $accounts->get($customer['id']);
        }
        unset($customer);
        return $this->success(['records' => $customers, 'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit]);
    }

    /** 为获授权的经销商建立或调整主账号。 */
    public function saveMainAccount(Request $request): Response
    {
        $customerId = (int)$request->post('customer_id');
        if (!(new SalesStoreService())->dealerCustomers()->whereKey($customerId)->exists()) {
            throw new BusinessException('经销商不存在或无权管理', 403);
        }
        return $this->success((new DealerAccountService())->saveMember(CurrentUserContext::tenantId(), $customerId, null, $request->post()));
    }

    /** 按经销商、渠道及可售范围返回适用目录和价格。 */
    public function catalog(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $storeId = (int)$request->get('store_id', -1);
        $channels = array_column((new DealerAccountService())->channels($account->tenant_id, $account->customer_id), null, 'id');
        if (!isset($channels[$storeId]) || (!$account->is_main && !in_array('catalog', $account->grants[$storeId] ?? [], true))) {
            throw new BusinessException('无权查看该业务账户的商品', 403);
        }
        $page = PaginationDTO::fromArray($request->all());
        return $this->success((new DealerPricingService())->catalog(
            $account->tenant_id, $account->customer_id, $channels[$storeId], $page,
            trim((string)$request->get('keyword', '')), (int)$request->get('product_id', 0),
            (int)$request->get('category_id', 0), (int)$request->get('brand_id', 0),
            includeOrderUnits: $request->get('include_order_units') === '1'
        ));
    }

    /** 读取当前经销商及有商品权限的供货渠道下的专属目录。 */
    public function digitalCatalogs(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        $channels = (new DealerAccountService())->channels($account->tenant_id, $account->customer_id);
        if (!$account->is_main) {
            $channels = array_filter($channels, static fn (array $channel): bool => in_array('catalog', $account->grants[$channel['id']] ?? [], true));
        }
        $channels = array_column($channels, null, 'id');
        $query = ProductCatalog::query()->from('product_catalogs as pc')
            ->where(['pc.tenant_id' => $account->tenant_id, 'pc.customer_id' => $account->customer_id])
            ->whereNull('pc.deleted_at')->whereIn('pc.store_id', array_keys($channels));
        $id = (int)$request->get('id');
        if ($id > 0) {
            $catalog = $query->where('pc.id', $id)->first();
            if ($catalog === null || $catalog->displayStatus() !== 'ACTIVE') {
                throw new BusinessException('目录已失效或无权查看', 404);
            }
            $detail = (new ProductCatalogRepository())->catalogDetails($catalog, $channels[$catalog->store_id]);
            return $this->success(['preview' => ['show_image' => (bool)$catalog->template_snapshot['show_image']]
                + array_intersect_key($detail, array_flip([
                'id', 'name', 'catalog_no', 'valid_until', 'show_price', 'status', 'products',
            ]))]);
        }
        $keyword = trim((string)$request->get('keyword'));
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }
        $query->select(['pc.id', 'pc.name', 'pc.store_id', 'pc.valid_until', 'pc.revoked_at']);
        $catalogs = new ProductCatalogRepository();
        $status = (string)$request->get('status');
        $counts = $catalogs->catalogStatusCounts($query, $account->tenant_id, $channels);
        $catalogs->filterCatalogStatus($query, $account->tenant_id, $channels, $status);
        $page = PaginationDTO::fromArray($request->get());
        $rows = $query->orderByDesc('id')->offset($page->offset())->limit($page->limit)
            ->get()
            ->map(static fn (ProductCatalog $catalog): array => [
                'id' => $catalog->id, 'name' => $catalog->name, 'channel' => $channels[$catalog->store_id]['name'],
                'status' => $catalog->displayStatus(), 'valid_until' => $catalog->valid_until,
            ])->all();
        return $this->success([
            'records' => $rows,
            'current' => $page->page,
            'size' => $page->limit,
            'total' => $counts[$status] ?? $counts['ALL'],
            'status_counts' => $counts,
        ]);
    }

    /** 按当前经销商维护收货地址和默认地址。 */
    public function addresses(Request $request): Response
    {
        $account = Context::get(DealerTokenAuthMiddleware::ACCOUNT);
        (new DealerOrderService())->channel($account, (int)$request->input('store_id', -1),
            $request->method() === 'GET' && $request->get('checkout') ? 'order' : 'address');
        $scope = ['tenant_id' => $account->tenant_id, 'customer_id' => $account->customer_id];
        $addresses = Db::table('dealer_addresses')->where($scope);
        if ($request->method() === 'GET') {
            return $this->success(['items' => $addresses->orderByDesc('id')->get(['id', 'recipient', 'phone', 'address'])->all()]);
        }
        $id = (int)$request->post('id');
        if ($request->path() === '/api/dealer/addresses/delete') {
            if ($id <= 0 || $addresses->where('id', $id)->delete() !== 1) {
                throw new BusinessException('地址不存在或无权删除', 404);
            }
            return $this->success([]);
        }
        $recipient = trim((string)$request->post('recipient'));
        $phone = trim((string)$request->post('phone'));
        $address = trim((string)$request->post('address'));
        if ($recipient === '' || mb_strlen($recipient) > 80 || !preg_match('/^\+?[0-9() -]{5,24}$/D', $phone)
            || $address === '' || mb_strlen($address) > 255) {
            throw new BusinessException('请填写收货联系人、联系电话和详细地址');
        }
        return $this->success(Db::transaction(static function () use ($scope, $addresses, $recipient, $phone, $address, $id): array {
            Db::table('customers')->where(['tenant_id' => $scope['tenant_id'], 'id' => $scope['customer_id']])->lockForUpdate()->first(['id']);
            $now = date('Y-m-d H:i:s');
            $fields = ['recipient' => $recipient, 'phone' => $phone, 'address' => $address, 'updated_at' => $now];
            if ($id > 0) {
                $existing = $addresses->where('id', $id)->lockForUpdate()->first(['id']);
                if (!$existing) {
                    throw new BusinessException('地址不存在或无权修改', 404);
                }
                $addresses->update($fields);
            } else {
                if ($addresses->count() >= 50) {
                    throw new BusinessException('每个经销商组织最多维护 50 个收货地址');
                }
                $id = (int)Db::table('dealer_addresses')->insertGetId($scope + $fields + ['created_at' => $now]);
            }
            return ['id' => $id];
        }));
    }
}
