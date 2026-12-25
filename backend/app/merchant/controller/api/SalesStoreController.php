<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\SalesStore;
use app\merchant\model\Supplier;
use app\merchant\model\User;
use app\merchant\model\Warehouse;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\dealer\service\crm\DealerPricingService;
use app\dealer\service\sales\DealerOrderService;
use app\merchant\service\sales\DealerReplenishmentService;
use app\merchant\service\product\SupplierService;
use support\Db;
use support\validation\Validator;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供门店设置、经销商归属和门店补货的后台入口。 */
final class SalesStoreController extends BaseController
{
    /** 在当前操作者的门店范围内查询渠道列表。 */
    public function index(Request $request): Response
    {
        $page = PaginationDTO::fromArray($request->all());
        $query = SalesStore::accessible();
        if ($request->get('mode') === SalesStore::INDEPENDENT) {
            $query->where('mode', SalesStore::INDEPENDENT);
        }
        return $this->paginated(
            (clone $query)->orderBy('id')->offset($page->offset())->limit($page->limit)->get()->toArray(),
            $query->count(),
            $page
        );
    }

    /** 查询已授权门店及当前成员、商品等配置。 */
    public function detail(Request $request): Response
    {
        $store = SalesStore::requireAccessible((int)$request->get('id'), false);
        $key = ['tenant_id' => $store->tenant_id, 'store_id' => $store->id];
        return $this->success([
            'store' => $store->toArray() + (CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])
                ? ['receipt_account' => $store->receipt_account] : []),
            'member_ids' => Db::table('sales_store_users')->where($key)->pluck('user_id')->all(),
            'product_ids' => Db::table('sales_store_products')->where($key)->pluck('product_id')->all(),
        ]);
    }

    /** 按授权返回补货列表、收发事件、对账或选择项。 */
    public function replenishments(Request $request): Response
    {
        $store = SalesStore::requireAccessible((int)$request->get('store_id'), false);
        $tenantId = (int)$store->tenant_id;
        $keyword = '%' . trim((string)$request->get('keyword')) . '%';
        $mode = $request->get('kind');
        if ($mode === 'statement') {
            if ($store->mode !== SalesStore::INDEPENDENT || !CurrentUserContext::canAny([SalesStore::PAGE . '.replenish_settle'])) {
                throw new BusinessException('无权查看独立门店补货对账单', 403);
            }
            $from = (string)$request->get('from', date('Y-m-01'));
            $to = (string)$request->get('to', date('Y-m-d'));
            foreach ([$from, $to] as $day) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
                if (!$date || $date->format('Y-m-d') !== $day || $from > $to) {
                    throw new BusinessException('请选择有效的对账期间');
                }
            }
            return $this->success((new DealerReplenishmentService())->statement($store, $from, $to,
                CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])));
        }
        if ($mode === 'product') {
            return $this->success(['items' => Product::applySystemHiddenFilter(Product::queryNotDeleted())->where('status', 1)
                ->whereIn('id', Db::table('sales_store_products')->where(['tenant_id' => $tenantId, 'store_id' => $store->id])
                    ->select('product_id'))->where('name_zh', 'like', $keyword)->orderBy('name_zh')->limit(30)
                ->get(['id', 'name_zh as label'])->all()]);
        }
        if ($mode === 'supplier' || $mode === 'customer' || $mode === 'warehouse') {
            if (!CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
                throw new BusinessException('需要厂家供货权限', 403);
            }
            return $this->success(['items' => match ($mode) {
                'supplier' => Supplier::queryNotDeleted()->where('name', 'like', $keyword)->orderBy('name')->limit(30)
                    ->get(['id', 'name as label'])->all(),
                'customer' => Customer::queryNotDeleted()->where('name_zh', 'like', $keyword)->orderBy('name_zh')->limit(30)
                    ->get(['id', 'name_zh as label'])->all(),
                'warehouse' => Warehouse::enabledOptions(),
            }]);
        }
        $page = PaginationDTO::fromArray($request->all());
        $query = Db::table('dealer_store_replenishments')->where(['tenant_id' => $tenantId, 'store_id' => $store->id]);
        $id = (int)$request->get('id');
        if ($id > 0) {
            $row = $query->where('id', $id)->first();
            if (!$row) {
                throw new BusinessException('补货单不存在', 404);
            }
            $row->items = json_decode($row->items, true, flags: JSON_THROW_ON_ERROR);
            $row->events = Db::table('dealer_store_replenishment_events')->where(['tenant_id' => $tenantId, 'replenishment_id' => $id])
                ->orderBy('id')->get(['id', 'action', 'shipment_id', 'items', 'amount', 'reason', 'refund', 'created_at'])->map(static function ($event) {
                    $event->items = json_decode($event->items, true, flags: JSON_THROW_ON_ERROR);
                    $event->refund = json_decode($event->refund ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                    return $event;
                })->all();
            if (CurrentUserContext::canAny([SalesStore::PAGE . '.replenish_settle'])) {
                $row->payables = Db::table('payables')->where([
                    'tenant_id' => $tenantId, 'accounting_store_id' => $store->id, 'source_type' => 'STORE_REPLENISHMENT',
                ])->whereIn('source_id', array_column($row->events, 'id'))->orderBy('id')
                    ->get(['id', 'source_id', 'payable_no', 'total_amount', 'paid_amount', 'status']);
                $payments = Db::table('payable_payments')->where('tenant_id', $tenantId)
                    ->whereIn('payable_id', $row->payables->pluck('id'))->orderBy('id')
                    ->get(['id', 'payable_id', 'amount', 'payment_date', 'remark'])->groupBy('payable_id');
                foreach ($row->payables as $bill) {
                    $bill->payments = $payments->get($bill->id, []);
                }
                if (CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
                    $row->receivables = Db::table('receivables')->where([
                        'tenant_id' => $tenantId, 'accounting_store_id' => 0, 'source_type' => 'STORE_REPLENISHMENT',
                    ])->whereNull('deleted_at')->whereIn('source_id', array_column($row->events, 'id'))->orderBy('id')
                        ->get(['id', 'source_id', 'receivable_no', 'total_amount', 'received_amount', 'status']);
                }
            } else {
                foreach ($row->events as $event) {
                    unset($event->refund);
                }
            }
            return $this->success(['order' => $row]);
        }
        return $this->success(['records' => (clone $query)->orderByDesc('id')->offset($page->offset())->limit($page->limit)
            ->get(['id', 'status', 'sales_order_id', 'purchase_order_id', 'created_at'])->all(), 'total' => $query->count()]);
    }

    /** 按补货动作检查厂家或门店权限后执行仓储和账务处理。 */
    public function replenish(Request $request): Response
    {
        $action = (string)$request->post('action');
        $id = (int)$request->post('id');
        if (in_array($action, ['confirm', 'ship', 'cancel', 'short', 'return', 'receive_payment', 'create_supplier'], true) && !CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
            throw new BusinessException('需要厂家供货权限', 403);
        }
        if ($action === 'create_supplier') {
            $store = SalesStore::requireAccessible((int)$request->post('store_id'));
            if ($store->mode !== SalesStore::INDEPENDENT) {
                throw new BusinessException('仅独立门店需要维护内部供货供应商');
            }
            $input = ['name' => $request->post('name')];
            Validator::make($input, ['name' => 'required|string|max:180'], [
                'name.required' => '请填写供应商名称',
                'name.string' => '供应商名称须为文本',
                'name.max' => '供应商名称最多 180 字',
            ])->validate();
            $name = trim($input['name']);
            $supplierId = (new SupplierService())->save(['name' => $name]);
            return $this->success(['id' => $supplierId, 'label' => $name], '内部供应商已新增');
        }
        $service = new DealerReplenishmentService();
        if ($action === 'settle' || $action === 'receive_payment') {
            if (!CurrentUserContext::canAny([SalesStore::PAGE . '.replenish_settle'])) {
                throw new BusinessException('无权核销独立门店应付', 403);
            }
            $amount = (string)$request->post('amount');
            $reference = trim((string)$request->post('reference'));
            $paymentDate = (string)$request->post('payment_date');
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $paymentDate);
            if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $amount) || !Money::gt($amount, '0')
                || $reference === '' || mb_strlen($reference) > 120 || !$date
                || $date->format('Y-m-d') !== $paymentDate || $paymentDate > date('Y-m-d')) {
                throw new BusinessException('请填写付款日期、正数金额和银行流水号');
            }
            $factoryReceipt = $action === 'receive_payment';
            return $this->success(['id' => $service->settleBill($id, (int)$request->post($factoryReceipt ? 'receivable_id' : 'payable_id'),
                $amount, $reference, $paymentDate, $factoryReceipt)], '补货操作已登记');
        }
        if ($action === 'confirm') {
            $prices = $request->post('prices', []);
            if (!is_array($prices) || count($prices) > 100) {
                throw new BusinessException('请填写各商品供货价');
            }
            foreach ($prices as $price) {
                if (!is_scalar($price) || !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', (string)$price) || !Money::gt($price, '0')) {
                    throw new BusinessException('供货价须为正数且最多四位小数');
                }
            }
            $service->confirm($id, (int)$request->post('warehouse_id'), (int)$request->post('customer_id'), (int)$request->post('supplier_id'), $prices);
            return $this->success(['id' => $id], '补货操作已登记');
        }
        $key = (string)$request->post('request_id');
        $quantities = (new DealerOrderService())->quantities($request->post('items', []));
        if (!preg_match('/^[a-f0-9-]{36}$/D', $key) || $quantities === []) {
            throw new BusinessException('请填写补货商品数量和请求编号');
        }
        $reason = trim((string)$request->post('reason'));
        if (in_array($action, ['short', 'return', 'cancel'], true) && ($reason === '' || mb_strlen($reason) > 255)) {
            throw new BusinessException('请填写双方确认的操作原因，最多 255 字');
        }
        $refund = null;
        if (in_array($action, ['short', 'return'], true) && $request->post('refund') !== null) {
            if (!CurrentUserContext::canAny([SalesStore::PAGE . '.replenish_settle'])) {
                throw new BusinessException('无权登记补货退款', 403);
            }
            $input = $request->post('refund');
            if (!is_array($input)) {
                throw new BusinessException('请填写有效的退款信息');
            }
            $amount = (string)($input['amount'] ?? '');
            $reference = trim((string)($input['reference'] ?? ''));
            $date = (string)($input['date'] ?? '');
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $amount) || !Money::gt($amount, '0')
                || $reference === '' || mb_strlen($reference) > 120 || !$parsed
                || $parsed->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
                throw new BusinessException('请填写已确认的退款日期、金额和银行流水号');
            }
            $refund = ['amount' => Money::format($amount), 'reference' => $reference, 'date' => $date];
        }
        return $this->success(['id' => match ($action) {
            'request' => $service->request((int)$request->post('store_id'), $quantities, $key),
            'ship' => $service->move($id, 'SHIP', $quantities, $key, 0),
            'cancel' => $service->move($id, 'CANCEL', $quantities, $key, 0, $reason),
            'receive' => $service->move($id, 'RECEIVE', $quantities, $key, (int)$request->post('shipment_id')),
            'short' => $service->move($id, 'SHORT', $quantities, $key, (int)$request->post('shipment_id'), $reason, $refund),
            'return' => $service->returnStock($id, (int)$request->post('shipment_id'), $quantities, $reason, $key, $refund),
            default => throw new BusinessException('补货操作无效'),
        }], '补货操作已登记');
    }

    /** 提供门店配置所需的当前租户员工和商品。 */
    public function options(Request $request): Response
    {
        $keyword = '%' . trim((string)$request->get('keyword', '')) . '%';
        $ids = $this->parseIds($request->get('ids', []));
        $kind = $request->get('kind');
        if ($kind !== 'customer' && !CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
            throw new BusinessException('无权查看厂家员工或商品选项', 403);
        }
        [$query, $label] = match ($kind) {
            'employee' => [User::queryNotDeleted()->where('status', 1), 'username'],
            'product' => [Product::applySystemHiddenFilter(Product::queryNotDeleted())->where('status', 1), 'name_zh'],
            'customer' => [(new SalesStoreService())->dealerCustomers(), 'name_zh'],
            default => throw new BusinessException('选项类型无效'),
        };
        if ($ids !== []) {
            return $this->success(['items' => $query->whereIn('id', (array)$ids)->get(['id', $label . ' as label'])->all()]);
        }
        return $this->success(['items' => $query->where($label, 'like', $keyword)->orderBy('id')->limit(30)->get(['id', $label . ' as label'])->all()]);
    }

    /** 校验账套类型、门店配置及成员名单后保存。 */
    public function save(Request $request): Response
    {
        if (!CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
            throw new BusinessException('需要厂家门店管理权限', 403);
        }
        $fields = [
            'name' => trim((string)$request->post('name', '')),
            'mode' => (string)$request->post('mode', ''),
            'enabled' => (int)$request->post('enabled'),
            'address' => trim((string)$request->post('address', '')),
            'contact' => trim((string)$request->post('contact', '')),
            'manager_id' => (int)$request->post('manager_id'),
            'commission_enabled' => (int)$request->post('commission_enabled'),
            'customer_pricing_enabled' => (int)$request->post('customer_pricing_enabled'),
        ];
        if ($fields['name'] === '' || mb_strlen($fields['name']) > 120 || mb_strlen($fields['address']) > 255
            || mb_strlen($fields['contact']) > 120 || !in_array($fields['mode'], [SalesStore::SHARED, SalesStore::INDEPENDENT], true)) {
            throw new BusinessException('请填写有效的门店名称、经营模式和联系信息');
        }
        if ($fields['mode'] === SalesStore::SHARED) {
            $fields['receipt_account'] = null;
        } elseif (array_key_exists('receipt_account', $request->post())) {
            $receipt = $request->post('receipt_account');
            $fields['receipt_account'] = null;
            if ($receipt !== null) {
                if (!is_array($receipt)) {
                    throw new BusinessException('请填写收款户名、银行和账号');
                }
                $account = [];
                foreach (['name' => 180, 'bank' => 180, 'number' => 80] as $field => $length) {
                    $value = $receipt[$field] ?? null;
                    if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $length) {
                        throw new BusinessException('请填写有效的收款户名、银行和账号');
                    }
                    $account[$field] = trim($value);
                }
                $fields['receipt_account'] = $account;
            }
        }

        return $this->success(['id' => (new SalesStoreService())->save(
            (int)$request->post('id'),
            $fields,
            $this->parseIds($request->post('member_ids', [])),
            $this->parseIds($request->post('product_ids', []))
        )], '门店已保存');
    }

    /** 分页查询属于当前门店的经销商关系。 */
    public function customers(Request $request): Response
    {
        $store = SalesStore::requireAccessible((int)$request->get('store_id'), false);
        $page = PaginationDTO::fromArray($request->all());
        $query = Customer::queryNotDeleted('c')
            ->join('sales_store_customers as relation', static function ($join) use ($store): void {
                $join->on('relation.customer_id', '=', 'c.id')
                    ->where('relation.tenant_id', $store->tenant_id)->where('relation.store_id', $store->id);
            })
            ->where('c.name_zh', 'like', '%' . trim((string)$request->get('keyword', '')) . '%');

        return $this->success([
            'records' => (clone $query)->orderBy('c.id')->offset($page->offset())->limit($page->limit)
                ->get(['c.id', 'c.name_zh', 'c.customer_no', 'c.dealer_status', 'relation.level_id', 'relation.commission_enabled'])->all(),
            'total' => $query->count(),
            'current' => $page->page,
            'size' => $page->limit,
        ]);
    }

    /** 保存当前门店与经销商的授权关系或价格等级。 */
    public function saveCustomer(Request $request): Response
    {
        $store = SalesStore::requireAccessible((int)$request->post('store_id'));
        $reason = trim((string)$request->post('reason', ''));
        if ($reason === '' || mb_strlen($reason) > 255 || (int)$request->post('customer_id') <= 0) {
            throw new BusinessException('请选择经销商并填写变更原因');
        }
        $settings = [
            'level_id' => (int)$request->post('level_id') ?: null,
            'commission_enabled' => (int)$request->post('commission_enabled', 1),
        ];
        $attachOnly = $request->post('attach_only') === true;
        (new SalesStoreService())->saveCustomer(
            $store,
            (int)$request->post('customer_id'),
            !$attachOnly && (int)$request->post('remove') === 1 ? null : $settings,
            $reason,
            $attachOnly
        );
        return $this->success([], '门店经销商关系已保存');
    }

    /** 列出当前门店对应账套可选用的经销商等级。 */
    public function customerLevels(Request $request): Response
    {
        $store = SalesStore::requireAccessible((int)$request->get('store_id'));
        return $this->success(['items' => $store->mode === SalesStore::INDEPENDENT
            ? (new DealerPricingService())->levelOptions((int)$store->id)
            : []]);
    }
}
