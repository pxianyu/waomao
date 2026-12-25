<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SalesStore;
use app\merchant\model\User;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\finance\DealerCompensationService;
use app\service\ExcelService;
use support\Db;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供厂家和门店的业绩、提成及工资 HTTP 入口。 */
final class DealerCompensationController extends BaseController
{
    /** 薪酬页面和关联操作使用的商户权限前缀。 */
    public const string PAGE = DealerCompensationService::PAGE;

    /** 按授权范围查询薪资档案、规则、工资单或提成流水。 */
    public function index(Request $request): Response
    {
        $tenantId = CurrentUserContext::tenantId();
        $manage = CurrentUserContext::canAny([self::PAGE . '.manage']);
        $userId = CurrentUserContext::userId();
        $kind = $request->get('kind', 'events');
        $export = $request->get('format') === 'xlsx';
        if ($export && !in_array($kind, ['events', 'slips'], true)) {
            throw new BusinessException('请选择提成明细或工资单导出');
        }
        if ($export && !CurrentUserContext::canAny([self::PAGE . '.view'])) {
            throw new BusinessException('无权查看薪资和提成', 403);
        }
        $mine = in_array($kind, ['slips', 'events'], true) && $request->get('mine') === '1';
        $month = (string)$request->get('month', '');
        $date = $month !== '' ? \DateTimeImmutable::createFromFormat('!Y-m', $month) : null;
        if ($month !== '' && (!$date || $date->format('Y-m') !== $month)) {
            throw new BusinessException('请选择正确的月份');
        }
        $storeId = (int)$request->get('store_id');
        if ($kind === 'store_summary') {
            if (!$manage && !CurrentUserContext::canAny([self::PAGE . '.store_view'])) {
                throw new BusinessException('无权读取门店佣金', 403);
            }
            $date ??= new \DateTimeImmutable('first day of this month');
            $stores = SalesStore::accessible();
            if ($storeId > 0) {
                SalesStore::requireAccessible($storeId, false);
                $stores->whereKey($storeId);
            }
            $events = Db::table('dealer_commission_events as event')->join('sales_stores as store', static function ($join): void {
                $join->on('store.tenant_id', '=', 'event.tenant_id')->on('store.id', '=', 'event.recipient_id');
            })->where(['event.tenant_id' => $tenantId, 'event.recipient_type' => 'STORE'])
                ->whereIn('event.recipient_id', $stores->select('sales_stores.id'))
                ->whereBetween('event.created_at', [$date->format('Y-m-01 00:00:00'), $date->format('Y-m-t 23:59:59')]);
            $rows = $events->groupBy('event.recipient_id', 'store.name', 'event.accounting_store_id')
                    ->selectRaw('event.recipient_id AS store_id, store.name, event.accounting_store_id,
                        SUM(event.amount) AS earned,
                        SUM(IF(event.store_settlement_id IS NULL, 0, event.amount)) AS settled,
                        SUM(IF(event.store_settlement_id IS NULL, event.amount, 0)) AS outstanding')
                    ->orderBy('store.name')->orderBy('event.accounting_store_id')->get();
            return $this->success(['month' => $date->format('Y-m'), 'records' => $rows]);
        }
        [$query, $fields] = match ($kind) {
            'events' => [Db::table('dealer_commission_events')->where('tenant_id', $tenantId), [
                'id', 'order_id', 'shipment_id', 'product_id', 'accounting_store_id', 'recipient_type',
                'recipient_id', 'rule_id', 'calculation', 'rule_value', 'calculation_base', 'amount', 'store_settlement_id', 'reverses_id', 'created_at',
            ]],
            'store_settlements' => [Db::table('dealer_store_commission_settlements')->where('tenant_id', $tenantId)
                ->whereIn('store_id', SalesStore::accessible()->select('sales_stores.id')), [
                'id', 'store_id', 'accounting_store_id', 'period_month', 'amount', 'reference', 'created_at',
            ]],
            'slips' => [Db::table('payroll_slips')->where('tenant_id', $tenantId)->whereNotNull('dealer_payroll_snapshot'), [
                'id', 'user_id', 'accounting_store_id', 'period_month', 'basic_salary', 'commission_amount',
                'total_earning', 'total_deduction', 'net_salary', 'status', 'confirmed_at',
            ]],
            'adjustments' => [Db::table('dealer_payroll_adjustments')->where('tenant_id', $tenantId), [
                'id', 'user_id', 'accounting_store_id', 'source_slip_id', 'target_month', 'amount', 'reason', 'created_at',
            ]],
            'profiles' => [Db::table('employee_salary_profiles')->where('tenant_id', $tenantId), [
                'id', 'user_id', 'accounting_store_id', 'basic_salary', 'payroll_day', 'dealer_commission_enabled', 'status',
            ]],
            'rules' => [Db::table('dealer_commission_rules')->where('tenant_id', $tenantId), [
                'id', 'recipient_type', 'recipient_id', 'customer_id', 'product_id', 'calculation', 'value', 'starts_on', 'ends_on',
            ]],
            default => throw new BusinessException('统计类型无效'),
        };
        $storeEvents = $kind === 'events' && !$mine && $storeId > 0;
        if ($storeEvents) {
            if (!$manage && !CurrentUserContext::canAny([self::PAGE . '.store_view'])) {
                throw new BusinessException('无权读取门店佣金', 403);
            }
            SalesStore::requireAccessible($storeId, false);
            $query->where(['recipient_type' => 'STORE', 'recipient_id' => $storeId,
                'accounting_store_id' => (int)$request->get('accounting_store_id')]);
            $date ??= new \DateTimeImmutable('first day of this month');
        } elseif ($mine) {
            $query->where($kind === 'slips' ? ['user_id' => $userId, 'status' => 'CONFIRMED']
                : ['recipient_type' => 'EMPLOYEE', 'recipient_id' => $userId]);
            if ($request->get('accounting_store_id') !== null) {
                $query->where('accounting_store_id', (int)$request->get('accounting_store_id'));
            }
        } elseif (!$manage) {
            if (in_array($kind, ['profiles', 'rules', 'adjustments'], true)) {
                throw new BusinessException('无权读取薪资配置', 403);
            }
            if ($kind === 'events') {
                $query->where(static function ($query) use ($userId): void {
                    $query->where(['recipient_type' => 'EMPLOYEE', 'recipient_id' => $userId]);
                    if (CurrentUserContext::canAny([self::PAGE . '.store_view'])) {
                        $query->orWhere(static function ($query): void {
                            $query->where('recipient_type', 'STORE')->whereIn('recipient_id', SalesStore::accessible()->select('sales_stores.id'));
                        });
                    }
                });
            } elseif ($kind === 'store_settlements') {
                if (!CurrentUserContext::canAny([self::PAGE . '.store_view'])) {
                    throw new BusinessException('无权读取门店结算', 403);
                }
            } else {
                $query->where('user_id', $userId)->where('status', 'CONFIRMED');
            }
        }
        if ($manage && !$mine && !$storeEvents && in_array($kind, ['events', 'slips', 'profiles', 'adjustments'], true)) {
            $query->where(static fn ($scope) => $scope->where('accounting_store_id', 0)
                ->orWhereIn('accounting_store_id', SalesStore::accessible()->select('sales_stores.id')));
        }
        if ($date !== null) {
            if ($kind === 'slips' || $kind === 'store_settlements') {
                $query->where('period_month', $month);
            } elseif ($kind === 'adjustments') {
                $query->where('target_month', $month);
            } elseif ($kind === 'events') {
                $query->whereBetween('created_at', [$date->format('Y-m-d') . ' 00:00:00', $date->format('Y-m-t') . ' 23:59:59']);
            }
        }
        if ($kind === 'events') {
            // 客户和商品名称使用成交快照，改名后仍可核对历史提成。
            $orders = Db::table('sales_orders')->whereColumn('sales_orders.tenant_id', 'dealer_commission_events.tenant_id')
                ->whereColumn('sales_orders.id', 'dealer_commission_events.order_id');
            if ($manage && !$mine && !$storeEvents && !CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
                // 共享账套只合并记账，门店人员仍按原订单渠道查看提成。
                $query->whereExists((clone $orders)->where(static function ($channels): void {
                    $channels->whereIn('dealer_store_id', SalesStore::accessible()->select('sales_stores.id'));
                    if (CurrentUserContext::canAny(['waimao.page.dealer_orders.direct'])) {
                        $channels->orWhere('dealer_store_id', 0);
                    }
                }));
            }
            $items = Db::table('sales_order_items')
                ->whereColumn('sales_order_items.tenant_id', 'dealer_commission_events.tenant_id')
                ->whereColumn('sales_order_items.sales_order_id', 'dealer_commission_events.order_id')
                ->whereColumn('sales_order_items.product_id', 'dealer_commission_events.product_id');
            $keyword = trim((string)$request->get('keyword', ''));
            if ($keyword !== '') {
                $term = '%' . $keyword . '%';
                $query->where(static function ($filter) use ($orders, $items, $term, $keyword): void {
                    $filter->whereExists((clone $orders)->where(static fn ($order) =>
                        $order->where('sales_no', 'like', $term)->orWhere('dealer_order_snapshot->customer', 'like', $term)))
                        ->orWhereExists((clone $items)->where(static fn ($item) =>
                            $item->where('name_zh', 'like', $term)->orWhere('sku_no', 'like', $term)));
                    if (ctype_digit($keyword)) {
                        $filter->orWhere('shipment_id', $keyword)->orWhere('rule_id', $keyword);
                    }
                });
            }
            match ($request->get('event_type', '')) {
                '' => null,
                'EARNED' => $query->whereNull('reverses_id'),
                'REVERSED' => $query->whereNotNull('reverses_id'),
                default => throw new BusinessException('请选择有效的提成类型'),
            };
            $settlementId = (int)$request->get('store_settlement_id');
            if ($settlementId > 0) {
                $query->where('store_settlement_id', $settlementId);
            }
            $list = (clone $query)->select($fields)->addSelect([
                'sales_no' => (clone $orders)->select('sales_no'),
                'customer_name' => (clone $orders)->select('dealer_order_snapshot->customer'),
                'product_name' => (clone $items)->select('name_zh')->orderBy('id')->limit(1),
                'employee_name' => Db::table('users')->selectRaw("COALESCE(NULLIF(nickname, ''), username)")
                    ->where('dealer_commission_events.recipient_type', 'EMPLOYEE')
                    ->whereColumn('users.tenant_id', 'dealer_commission_events.tenant_id')
                    ->whereColumn('users.id', 'dealer_commission_events.recipient_id'),
                'store_name' => Db::table('sales_stores')->select('name')
                    ->where('dealer_commission_events.recipient_type', 'STORE')
                    ->whereColumn('sales_stores.tenant_id', 'dealer_commission_events.tenant_id')
                    ->whereColumn('sales_stores.id', 'dealer_commission_events.recipient_id'),
                'accounting_store_name' => Db::table('sales_stores')->select('name')
                    ->whereColumn('sales_stores.tenant_id', 'dealer_commission_events.tenant_id')
                    ->whereColumn('sales_stores.id', 'dealer_commission_events.accounting_store_id'),
            ]);
            if ($export) {
                $rows = $list->lazyByIdDesc()->map(static fn (object $row): array => [
                    $row->sales_no ?? $row->order_id, $row->shipment_id, $row->created_at,
                    $row->customer_name, $row->product_name, $row->recipient_type === 'STORE' ? '门店' : '员工',
                    ($row->recipient_type === 'STORE' ? $row->store_name : $row->employee_name) ?? $row->recipient_id,
                    (int)$row->accounting_store_id === 0 ? '厂家账套' : ($row->accounting_store_name ?? $row->accounting_store_id),
                    $row->reverses_id === null ? '发货计提' : '售后冲减', $row->rule_id,
                    match ($row->calculation) {
                        'RATE' => '按比例', 'FIXED_PER_UNIT' => '按件固定额', 'FIXED_PER_ORDER' => '按单固定额',
                    },
                    $row->calculation_base, $row->rule_value, $row->reverses_id, $row->store_settlement_id, $row->amount,
                ]);
                return ExcelService::download('提成明细.xlsx', ['订单编号', '发货批次', '计提时间', '经销商', '商品', '受益类型',
                    '受益方', '账套', '流水类型', '规则版本', '计提方式', '计提基数', '规则数值', '原计提流水', '门店结算编号', '金额'], $rows);
            }
        } else {
            $list = (clone $query)->select($fields);
        }
        if ($kind === 'rules') {
            $list->addSelect([
                'employee_name' => User::queryNotDeleted()->selectRaw("COALESCE(NULLIF(nickname, ''), username)")
                    ->where('dealer_commission_rules.recipient_type', 'EMPLOYEE')
                    ->whereColumn('users.id', 'dealer_commission_rules.recipient_id'),
                'store_name' => SalesStore::accessible()->select('name')
                    ->where('dealer_commission_rules.recipient_type', 'STORE')
                    ->whereColumn('sales_stores.id', 'dealer_commission_rules.recipient_id'),
                'customer_name' => (new SalesStoreService())->dealerCustomers()->select('name_zh')
                    ->whereColumn('customers.id', 'dealer_commission_rules.customer_id'),
                'product_name' => (new DealerCompensationService())->ruleProducts()->select('name_zh')
                    ->whereColumn('products.id', 'dealer_commission_rules.product_id'),
            ]);
        }
        if (in_array($kind, ['slips', 'profiles', 'adjustments'], true)) {
            $table = $query->from;
            $list->addSelect([
                'employee_name' => Db::table('users')->selectRaw("COALESCE(NULLIF(nickname, ''), username)")
                    ->whereColumn('users.tenant_id', "$table.tenant_id")->whereColumn('users.id', "$table.user_id"),
                'accounting_store_name' => Db::table('sales_stores')->select('name')
                    ->whereColumn('sales_stores.tenant_id', "$table.tenant_id")
                    ->whereColumn('sales_stores.id', "$table.accounting_store_id"),
            ]);
        }
        if ($kind === 'slips' && $manage && !$mine) {
            $list->addSelect('dealer_payroll_snapshot->reviewed_at as reviewed_at')
                ->selectRaw('period_month < ? AS period_closed', [date('Y-m')]);
        }
        if ($export) {
            $rows = $list->lazyByIdDesc()->map(static fn (object $row): array => [
                $row->period_month, $row->employee_name ?? $row->user_id,
                (int)$row->accounting_store_id === 0 ? '厂家账套' : ($row->accounting_store_name ?? $row->accounting_store_id),
                $row->basic_salary, $row->commission_amount, $row->total_earning, $row->total_deduction, $row->net_salary,
                match (true) {
                    $row->status === 'CONFIRMED' => '已锁定',
                    !$row->reviewed_at => '草案',
                    (bool)$row->period_closed => '待锁定',
                    default => '已复核 · 待月结',
                },
            ]);
            return ExcelService::download('月度薪酬统计.xlsx',
                ['月份', '员工', '雇佣主体', '底薪', '员工提成', '应发', '扣款', '实发', '状态'], $rows);
        }
        $page = PaginationDTO::fromArray($request->all());
        $list->orderByDesc('id')->offset($page->offset())->limit($page->limit);
        $rows = $list->get()->all();
        $result = ['records' => $rows, 'total' => $query->count(), 'current' => $page->page, 'size' => $page->limit];
        if ($kind === 'events' && $mine) {
            $result['summary'] = $query->selectRaw('COALESCE(SUM(amount), 0) AS net,
                COALESCE(SUM(CASE WHEN amount > 0 THEN amount END), 0) AS earned,
                COALESCE(SUM(CASE WHEN amount < 0 THEN amount END), 0) AS reversed')->first();
        }
        return $this->success($result);
    }

    /** 返回当前操作员可选用的员工、渠道、客户和商品。 */
    public function options(Request $request): Response
    {
        $keyword = '%' . trim((string)$request->get('keyword', '')) . '%';
        $history = $request->get('kind') === 'performance_employee';
        if ($history && !CurrentUserContext::canAny([self::PAGE . '.manage'])) {
            throw new BusinessException('需要业绩管理权限', 403);
        }
        if ($history || $request->get('kind') === 'employee') {
            $query = $history ? Db::table('users')->where('tenant_id', CurrentUserContext::tenantId())
                : User::queryNotDeleted()->where('status', 1);
            $suffix = $history ? "CONCAT(' #', id, IF(deleted_at IS NOT NULL, '（已删除）', IF(status = 1, '', '（已停用）')))" : "''";
            $employees = $query
                ->where(static fn ($q) => $q->where('username', 'like', $keyword)->orWhere('nickname', 'like', $keyword))
                ->selectRaw("id, CONCAT(IF(COALESCE(nickname, '') IN ('', username), username, CONCAT(nickname, ' · ', username)), $suffix) AS label")
                ->orderBy('username')->limit(30)->get();
            return $this->success(['items' => $employees]);
        }
        [$query, $key] = match ($request->get('kind')) {
            'store' => [SalesStore::accessible()->where('enabled', 1), 'name'],
            'independent' => [SalesStore::accessible()->where('enabled', 1)->where('mode', SalesStore::INDEPENDENT), 'name'],
            'customer' => [(new SalesStoreService())->dealerCustomers(), 'name_zh'],
            'product' => [(new DealerCompensationService())->ruleProducts()->where('status', 1), 'name_zh'],
            default => throw new BusinessException('选项类型无效'),
        };
        return $this->success(['items' => $query->where($key, 'like', $keyword)->orderBy($key)->limit(30)->get(['id', $key . ' as label'])->all()]);
    }

    /** 提交员工薪资档案与适用渠道配置。 */
    public function salary(Request $request): Response
    {
        return $this->success(['id' => (new DealerCompensationService())->saveSalary($request->post())], '薪资档案已保存');
    }

    /** 查询所选月份、员工和账套的业绩指标。 */
    public function performance(Request $request): Response
    {
        return $this->success((new DealerCompensationService())->performance(
            (int)$request->get('user_id'), (int)$request->get('accounting_store_id'), (string)$request->get('month', date('Y-m'))
        ));
    }

    /** 登记指定人员与月份的考核目标。 */
    public function savePerformance(Request $request): Response
    {
        (new DealerCompensationService())->savePerformance($request->post());
        return $this->success([], '月度业绩目标已保存');
    }

    /** 提交按商品、经销商或账户范围生效的提成规则。 */
    public function rule(Request $request): Response
    {
        return $this->success(['id' => (new DealerCompensationService())->publishRule($request->post())], '提成规则已发布');
    }

    /** 分发工资单审批、金额调整和独立门店提成结算动作。 */
    public function payroll(Request $request): Response
    {
        $service = new DealerCompensationService();
        if ($request->post('action') === 'settle_store') {
            return $this->success(['id' => $service->settleStore((int)$request->post('store_id'), (int)$request->post('accounting_store_id', -1),
                (string)$request->post('month'), trim((string)$request->post('reference')))], '工资单处理完成');
        }
        if ($request->post('action') === 'adjust') {
            return $this->success(['id' => $service->adjustPayroll((int)$request->post('id'), (string)$request->post('month'),
                (string)$request->post('amount'), trim((string)$request->post('reason')), (string)$request->post('request_id'))], '工资单处理完成');
        }
        return $this->success(['id' => $service->payroll((int)$request->post('user_id'), (string)$request->post('month'), (string)$request->post('action'))], '工资单处理完成');
    }
}
