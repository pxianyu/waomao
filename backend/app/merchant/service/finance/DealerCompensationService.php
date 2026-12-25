<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\exception\BusinessException;
use app\service\Money;
use DateTimeImmutable;
use app\merchant\model\Product;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesStore;
use app\merchant\model\User;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\system\DataScopeService;
use Illuminate\Database\Eloquent\Builder;
use support\Db;

/** 管理订货绩效、提成规则快照、门店提成及员工工资。 */
final class DealerCompensationService
{
    public const string PAGE = 'waimao.page.dealer_compensation';

    public function ruleProducts(): Builder
    {
        $query = Product::applySystemHiddenFilter(Product::queryNotDeleted());
        $owners = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.product_list');
        DataScopeFilter::apply($query, $owners, 'products.created_by');
        return $query;
    }

    /** 按授权人员和月份汇总有效订单、发货和回款业绩。 */
    public function performance(int $userId, int $accountingId, string $month): array
    {
        $period = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$period || $period->format('Y-m') !== $month || $accountingId < 0 || $userId < 0) {
            throw new BusinessException('请选择正确的月份与账套');
        }
        $tenantId = CurrentUserContext::tenantId();
        $actor = CurrentUserContext::userId();
        $userId = $userId ?: $actor;
        $active = true;
        if ($userId !== $actor) {
            if (!CurrentUserContext::canAny([self::PAGE . '.manage'])) {
                throw new BusinessException('只能查看本人业绩', 403);
            }
            if ($accountingId > 0) {
                SalesStore::requireAccessible($accountingId, false);
            }
            $staff = Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $userId])->first(['status', 'deleted_at']);
            if (!$staff) {
                throw new BusinessException('员工不存在', 404);
            }
            $active = (int)$staff->status === 1 && $staff->deleted_at === null;
        }
        $employee = ['tenant_id' => $tenantId, 'user_id' => $userId];
        $targets = Db::table('dealer_performance_targets')->where($employee);
        $bookIds = (clone $targets)->pluck('accounting_store_id')
            ->merge(Db::table('employee_salary_profiles')->where($employee)->pluck('accounting_store_id'))
            ->merge(Db::table('payroll_slips')->where($employee)->whereNotNull('dealer_payroll_snapshot')->pluck('accounting_store_id'))
            ->merge(Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'recipient_type' => 'EMPLOYEE', 'recipient_id' => $userId,
            ])->distinct()->pluck('accounting_store_id'));
        $books = [['id' => 0, 'label' => '厂家账套']];
        $bookQuery = $userId === $actor ? SalesStore::query()->where('tenant_id', $tenantId) : SalesStore::accessible();
        foreach ($bookQuery->whereIn('sales_stores.id', $bookIds->unique()->all())->get(['id', 'name']) as $book) {
            $books[] = ['id' => (int)$book->id, 'label' => $book->name];
        }
        $target = $targets->where(['accounting_store_id' => $accountingId, 'period_month' => $month])
            ->first(['sales_target', 'collection_target']);
        $start = $period->format('Y-m-d') . ' 00:00:00';
        $end = $period->modify('first day of next month')->format('Y-m-d') . ' 00:00:00';
        $participants = "json_extract(so.dealer_order_snapshot, '$.commission.participants')";
        $scope = Db::table('sales_orders as so')->where('so.tenant_id', $tenantId)->whereNull('so.deleted_at')
            ->whereIn('so.sales_status_code', ['DEALER_CONFIRMED', 'DEALER_COMPLETED', 'DEALER_PARTIAL_CANCELLED'])
            ->where('so.dealer_order_snapshot->accounting_store_id', $accountingId)
            ->where(static function ($query) use ($userId, $participants): void {
                $query->whereRaw("JSON_CONTAINS($participants, JSON_OBJECT('type', 'EMPLOYEE', 'id', CAST(? AS UNSIGNED)))", [$userId])
                    ->orWhere(static fn ($direct) => $direct->where(['so.dealer_store_id' => 0, 'so.owner_user_id' => $userId]));
            });
        $allocated = Db::table('dealer_payment_allocations as a')->join('receivables as r', static function ($join): void {
            $join->on('r.id', '=', 'a.receivable_id')->on('r.tenant_id', '=', 'a.tenant_id');
        })->join('dealer_shipments as s', static function ($join): void {
            $join->on('s.id', '=', 'r.source_id')->on('s.tenant_id', '=', 'r.tenant_id');
        })->where(['a.tenant_id' => $tenantId, 'r.source_type' => 'DEALER_SHIPMENT'])
            ->whereNull('r.deleted_at')->where('a.created_at', '>=', $start)->where('a.created_at', '<', $end)
            ->whereIn('s.order_id', (clone $scope)->select('so.id'))
            ->selectRaw('s.order_id, SUM(a.amount) AS amount')->groupBy('s.order_id');
        $confirmed = "json_unquote(json_extract(so.dealer_order_snapshot, '$.confirmed_at'))";
        $rows = $scope->leftJoinSub($allocated, 'period_receipts', 'period_receipts.order_id', '=', 'so.id')
            ->where(static function ($query) use ($confirmed, $start, $end): void {
                $query->whereRaw("$confirmed >= ? AND $confirmed < ?", [$start, $end])->orWhereNotNull('period_receipts.order_id');
            })->selectRaw("so.dealer_store_id, so.owner_user_id, $participants AS participants,
                CASE WHEN $confirmed >= ? AND $confirmed < ? THEN so.final_amount ELSE 0 END AS sales,
                COALESCE(period_receipts.amount, 0) AS collections", [$start, $end])->cursor();
        $sales = $collections = '0.0000';
        foreach ($rows as $row) {
            $shares = [];
            foreach (json_decode($row->participants ?? '[]', true, flags: JSON_THROW_ON_ERROR) as $person) {
                if ($person['type'] === 'EMPLOYEE') {
                    $shares[$person['id']] = $person['share'];
                }
            }
            $share = $shares[$userId] ?? ($shares === [] && (int)$row->dealer_store_id === 0 && (int)$row->owner_user_id === $userId ? '100' : '0');
            $sales = Money::add($sales, bcdiv(bcmul($row->sales, $share, 8), '100', 8));
            $collections = Money::add($collections, bcdiv(bcmul($row->collections, $share, 8), '100', 8));
        }
        return [
            'month' => $month, 'user_id' => $userId, 'accounting_store_id' => $accountingId, 'books' => $books,
            'employee_active' => $active,
            'sales' => $sales, 'collections' => $collections,
            'sales_target' => $target?->sales_target, 'collection_target' => $target?->collection_target,
            'updated_at' => SalesOrder::nowString(),
        ];
    }

    /** 为目标渠道或员工保存月度考核基准。 */
    public function savePerformance(array $input): void
    {
        $tenantId = CurrentUserContext::tenantId();
        $userId = (int)($input['user_id'] ?? 0);
        $accountingId = (int)($input['accounting_store_id'] ?? -1);
        $month = (string)($input['month'] ?? '');
        $period = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$period || $period->format('Y-m') !== $month || $accountingId < 0
            || !User::queryNotDeleted()->whereKey($userId)->where('status', 1)->exists()) {
            throw new BusinessException('请选择在职员工、有效账套及月份');
        }
        if ($accountingId > 0) {
            $store = SalesStore::requireAccessible($accountingId);
            if ($store->mode !== SalesStore::INDEPENDENT || !Db::table('sales_store_users')
                ->where(['tenant_id' => $tenantId, 'store_id' => $accountingId, 'user_id' => $userId])->exists()) {
                throw new BusinessException('请选择独立门店的在职成员');
            }
        }
        $targets = [];
        foreach (['sales_target', 'collection_target'] as $field) {
            $value = trim((string)($input[$field] ?? ''));
            if ($value !== '' && !preg_match('/^\d{1,12}(?:\.\d{1,4})?$/D', $value)) {
                throw new BusinessException('请输入有效的目标金额');
            }
            $targets[$field] = $value === '' ? null : Money::format($value);
        }
        $keys = ['tenant_id' => $tenantId, 'user_id' => $userId, 'accounting_store_id' => $accountingId, 'period_month' => $month];
        Db::table('dealer_performance_targets')->upsert([$keys + $targets + [
            'updated_by' => CurrentUserContext::userId(), 'updated_at' => SalesOrder::nowString(),
        ]], array_keys($keys), [...array_keys($targets), 'updated_by', 'updated_at']);
    }

    /** 结算独立门店在指定账套和月份的未结提成。 */
    public function settleStore(int $storeId, int $accountingId, string $month, string $reference): int
    {
        $period = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$period || $period->format('Y-m') !== $month || $month >= date('Y-m')
            || !in_array($accountingId, [0, $storeId], true) || $reference === '' || mb_strlen($reference) > 120) {
            throw new BusinessException('请选择已结束的月份、门店账套，并填写结算凭据');
        }
        return Db::transaction(static function () use ($storeId, $accountingId, $month, $reference, $period): int {
            $tenantId = CurrentUserContext::tenantId();
            if (!SalesStore::accessible()->whereKey($storeId)->lockForUpdate()->first(['id'])) {
                throw new BusinessException('门店不存在或无权访问', 403);
            }
            $settlement = ['tenant_id' => $tenantId, 'store_id' => $storeId, 'accounting_store_id' => $accountingId, 'period_month' => $month];
            $existing = Db::table('dealer_store_commission_settlements')->where($settlement)->first(['id', 'reference']);
            if ($existing) {
                if ($existing->reference !== $reference) {
                    throw new BusinessException('该门店账套和期间已经结算', 409);
                }
                return (int)$existing->id;
            }
            $events = Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'recipient_type' => 'STORE', 'recipient_id' => $storeId, 'accounting_store_id' => $accountingId,
            ])->whereNull('store_settlement_id')
                ->whereBetween('created_at', [$period->format('Y-m-01') . ' 00:00:00', $period->format('Y-m-t') . ' 23:59:59']);
            $rows = (clone $events)->lockForUpdate()->get(['id', 'amount']);
            if ($rows->isEmpty()) {
                throw new BusinessException('所选期间和账套没有未结算门店佣金', 409);
            }
            $amount = '0.0000';
            foreach ($rows as $row) {
                $amount = Money::add($amount, $row->amount);
            }
            $id = (int)Db::table('dealer_store_commission_settlements')->insertGetId($settlement + [
                'amount' => $amount, 'reference' => $reference, 'created_by' => CurrentUserContext::userId(), 'created_at' => SalesOrder::nowString(),
            ]);
            $events->whereIn('id', $rows->pluck('id'))->update(['store_settlement_id' => $id]);
            return $id;
        });
    }

    /** 保存指定人员或范围的底薪及提成参与配置。 */
    public function saveSalary(array $input): int
    {
        $userId = (int)($input['user_id'] ?? 0);
        $storeId = (int)($input['accounting_store_id'] ?? 0);
        $salary = (string)($input['basic_salary'] ?? '');
        $day = (int)($input['payroll_day'] ?? 0);
        $eligible = (int)($input['dealer_commission_enabled'] ?? 0);
        $active = (int)($input['status'] ?? 1);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $salary) || $day < 1 || $day > 31
            || !in_array($active, [0, 1], true) || !in_array($eligible, [0, 1], true)
            || !User::queryNotDeleted()->whereKey($userId)->where('status', 1)->exists()) {
            throw new BusinessException('请填写在职员工、有效底薪与结算日');
        }
        $tenantId = CurrentUserContext::tenantId();
        if ($storeId !== 0) {
            $store = SalesStore::requireAccessible($storeId);
            if ($store->mode !== SalesStore::INDEPENDENT || !Db::table('sales_store_users')->where([
                'tenant_id' => $tenantId, 'store_id' => $storeId, 'user_id' => $userId,
            ])->exists()) {
                throw new BusinessException('员工须属于所选独立门店');
            }
        }
        $scope = ['tenant_id' => $tenantId, 'user_id' => $userId];
        return Db::transaction(static function () use ($scope, $storeId, $salary, $day, $eligible, $active): int {
            Db::table('users')->where(['tenant_id' => $scope['tenant_id'], 'id' => $scope['user_id']])->lockForUpdate()->first(['id']);
            $profile = Db::table('employee_salary_profiles')->where($scope);
            $previous = (clone $profile)->first(['id', 'accounting_store_id']);
            $now = SalesOrder::nowString();
            $fields = ['accounting_store_id' => $storeId, 'basic_salary' => Money::format($salary),
                'payroll_day' => $day, 'dealer_commission_enabled' => $eligible, 'status' => $active, 'updated_at' => $now];
            if ($previous) {
                $profile->update($fields);
                return (int)$previous->id;
            }
            return (int)Db::table('employee_salary_profiles')->insertGetId($scope + $fields + ['created_at' => $now]);
        });
    }

    /** 用请求编号登记工资调整，避免重复记账。 */
    public function adjustPayroll(int $id, string $month, string $amount, string $reason, string $requestId): int
    {
        $period = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$period || $period->format('Y-m') !== $month || $month > date('Y-m')
            || !preg_match('/^-?\d{1,10}(?:\.\d{1,4})?$/D', $amount) || Money::cmp($amount, '0') === 0
            || $reason === '' || mb_strlen($reason) > 255 || !preg_match('/^[a-f0-9-]{36}$/D', $requestId)) {
            throw new BusinessException('请选择更正月份并填写非零补差金额及说明');
        }
        return Db::transaction(static function () use ($id, $month, $amount, $reason, $requestId): int {
            $tenantId = CurrentUserContext::tenantId();
            $slips = Db::table('payroll_slips')->where('tenant_id', $tenantId)->whereNotNull('dealer_payroll_snapshot');
            $source = (clone $slips)->where(['id' => $id, 'status' => 'CONFIRMED'])->first(['user_id', 'accounting_store_id', 'period_month']);
            if (!$source || $month <= $source->period_month) {
                throw new BusinessException('仅可将已锁定工资的补差计入后续期间', 409);
            }
            if ($source->accounting_store_id > 0) {
                SalesStore::requireAccessible($source->accounting_store_id, false);
            }
            $employee = ['tenant_id' => $tenantId, 'user_id' => $source->user_id];
            Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $source->user_id])->lockForUpdate()->first(['id']);
            $scope = ['tenant_id' => $tenantId, 'source_slip_id' => $id, 'request_id' => $requestId];
            $existing = Db::table('dealer_payroll_adjustments')->where($scope)->lockForUpdate()->first(['id', 'target_month', 'amount', 'reason']);
            if ($existing) {
                if ($existing->target_month !== $month || Money::cmp($existing->amount, $amount) !== 0 || $existing->reason !== $reason) {
                    throw new BusinessException('同一请求编号对应不同的工资补差', 409);
                }
                return (int)$existing->id;
            }
            // 目标草案必须能按同一雇佣主体重新生成，补差才能计入工资。
            $target = Db::table('payroll_slips')->where($employee + ['period_month' => $month])
                ->lockForUpdate()->first(['status', 'accounting_store_id', 'dealer_payroll_snapshot']);
            if (($target && ($target->status === 'CONFIRMED' || $target->dealer_payroll_snapshot === null
                || (int)$target->accounting_store_id !== (int)$source->accounting_store_id))
                || !Db::table('employee_salary_profiles')->where($employee + ['accounting_store_id' => $source->accounting_store_id, 'status' => 1])->lockForUpdate()->first(['id'])) {
                throw new BusinessException('请选择同一雇佣主体尚未锁定且有有效薪资档案的期间', 409);
            }
            return (int)Db::table('dealer_payroll_adjustments')->insertGetId($scope + $employee + [
                'accounting_store_id' => $source->accounting_store_id, 'target_month' => $month, 'amount' => $amount,
                'reason' => $reason, 'created_by' => CurrentUserContext::userId(), 'created_at' => SalesOrder::nowString(),
            ]);
        });
    }

    /** 按月生成、复核或锁定工资单。 */
    public function payroll(int $userId, string $month, string $action): int
    {
        $period = DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$period || $period->format('Y-m') !== $month || $month > date('Y-m')
            || !in_array($action, ['draft', 'review', 'lock'], true)) {
            throw new BusinessException('请选择有效的工资月份和操作');
        }
        $tenantId = CurrentUserContext::tenantId();
        $actor = CurrentUserContext::userId();
        return Db::transaction(static function () use ($userId, $month, $action, $period, $tenantId, $actor): int {
            Db::table('users')->where(['tenant_id' => $tenantId, 'id' => $userId])->lockForUpdate()->first(['id']);
            $employee = ['tenant_id' => $tenantId, 'user_id' => $userId];
            $scope = $employee + ['period_month' => $month];
            $slips = Db::table('payroll_slips')->where($scope);
            $existing = (clone $slips)->lockForUpdate()->first();
            $now = SalesOrder::nowString();
            if ($existing && $existing->dealer_payroll_snapshot === null) {
                throw new BusinessException('该期间已存在其他业务生成的工资单', 409);
            }
            if ($existing && $existing->accounting_store_id > 0) {
                SalesStore::requireAccessible($existing->accounting_store_id, false);
            }
            if ($existing && $existing->status === 'CONFIRMED') {
                throw new BusinessException('工资单已锁定', 409);
            }
            $start = $period->format('Y-m-d');
            $end = $period->format('Y-m-t');
            $commissionEvents = Db::table('dealer_commission_events')->where([
                'tenant_id' => $tenantId, 'recipient_type' => 'EMPLOYEE', 'recipient_id' => $userId,
            ])->whereBetween('created_at', [$start . ' 00:00:00', $end . ' 23:59:59'])->orderBy('id');
            if ($action !== 'draft') {
                if (!$existing) {
                    throw new BusinessException('请先生成工资草案', 409);
                }
                $snapshot = json_decode($existing->dealer_payroll_snapshot, true, flags: JSON_THROW_ON_ERROR);
                $adjustmentIds = Db::table('dealer_payroll_adjustments')->where($employee + [
                    'accounting_store_id' => $existing->accounting_store_id, 'target_month' => $month,
                ])->orderBy('id')->pluck('id')->all();
                if ($adjustmentIds !== array_column($snapshot['adjustments'] ?? [], 'id')) {
                    throw new BusinessException('该期间新增了补差，请重新生成工资草案', 409);
                }
                // 草案可能早于当月最后一次发货或退货验收，锁期前须重新核对提成流水。
                $eventIds = $commissionEvents->where('accounting_store_id', $existing->accounting_store_id)->pluck('id')->all();
                if ($eventIds !== $snapshot['commission_events']) {
                    throw new BusinessException('该期间提成流水有变动，请重新生成工资草案', 409);
                }
                if ($action === 'review') {
                    if (isset($snapshot['reviewed_by'])) {
                        throw new BusinessException('工资草案已复核', 409);
                    }
                    $snapshot['reviewed_by'] = $actor;
                    $snapshot['reviewed_at'] = $now;
                    $slips->update(['updated_at' => $now, 'dealer_payroll_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
                } else {
                    if (!isset($snapshot['reviewed_by']) || $month >= date('Y-m')) {
                        throw new BusinessException('工资需先复核，且当月结束后方可锁定', 409);
                    }
                    $slips->update(['status' => 'CONFIRMED', 'confirmed_by' => $actor, 'confirmed_at' => $now, 'updated_at' => $now]);
                }
                return (int)$existing->id;
            }
            $profile = Db::table('employee_salary_profiles')->where($employee)->where('status', 1)->first();
            if (!$profile) {
                throw new BusinessException('请先设置员工薪资档案');
            }
            if ($profile->accounting_store_id > 0) {
                SalesStore::requireAccessible($profile->accounting_store_id, false);
            }
            if ($existing && (int)$existing->accounting_store_id !== (int)$profile->accounting_store_id) {
                throw new BusinessException('该期间工资草案已归属其他雇佣主体', 409);
            }
            $settlement = $period->setDate((int)$period->format('Y'), (int)$period->format('m'),
                min((int)$period->format('t'), (int)$profile->payroll_day))->format('Y-m-d');
            $commission = '0.0000';
            $events = $commissionEvents->where('accounting_store_id', $profile->accounting_store_id)->get(['id', 'amount']);
            foreach ($events as $event) {
                $commission = Money::add($commission, $event->amount);
            }
            $components = Db::table('employee_salary_components')->where($employee)->where(['status' => 1, 'is_manual' => 0])
                ->orderBy('sort')->get(['component_name', 'component_type', 'amount']);
            $earning = '0.0000';
            $deduction = '0.0000';
            foreach ($components as $component) {
                if ($component->component_type === 'EARNING') {
                    $earning = Money::add($earning, $component->amount);
                } else {
                    $deduction = Money::add($deduction, $component->amount);
                }
            }
            $adjustments = Db::table('dealer_payroll_adjustments')->where($employee + [
                'accounting_store_id' => $profile->accounting_store_id, 'target_month' => $month,
            ])->orderBy('id')->get(['id', 'source_slip_id', 'amount', 'reason'])->all();
            foreach ($adjustments as $adjustment) {
                if (Money::gt($adjustment->amount, '0')) {
                    $earning = Money::add($earning, $adjustment->amount);
                } else {
                    $deduction = Money::sub($deduction, $adjustment->amount);
                }
            }
            $gross = Money::add(Money::add($profile->basic_salary, $commission), $earning);
            $data = [
                'accounting_store_id' => $profile->accounting_store_id, 'period_start' => $start, 'period_end' => $end,
                'settlement_date' => $settlement, 'basic_salary' => $profile->basic_salary,
                'commission_amount' => $commission, 'total_earning' => $gross, 'total_deduction' => $deduction,
                'net_salary' => Money::sub($gross, $deduction), 'status' => 'DRAFT', 'updated_at' => $now,
                'dealer_payroll_snapshot' => json_encode([
                    'generated_by' => $actor, 'components' => $components, 'commission_events' => $events->pluck('id'),
                    'adjustments' => $adjustments,
                ], JSON_THROW_ON_ERROR),
            ];
            if ($existing) {
                $slips->update($data);
                return (int)$existing->id;
            }
            return (int)Db::table('payroll_slips')->insertGetId($scope + $data + ['created_at' => $now]);
        });
    }

    /** 校验生效范围、日期和计提方式后发布规则。 */
    public function publishRule(array $input): int
    {
        $tenantId = CurrentUserContext::tenantId();
        $type = $input['recipient_type'] ?? '';
        $recipient = (int)($input['recipient_id'] ?? 0);
        $customerId = (int)($input['customer_id'] ?? 0);
        $productId = (int)($input['product_id'] ?? 0);
        $method = $input['calculation'] ?? '';
        $value = (string)($input['value'] ?? '');
        $start = (string)($input['starts_on'] ?? '');
        $end = (string)($input['ends_on'] ?? '');
        foreach ([$start, $end] as $day) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
            if (!$date || $date->format('Y-m-d') !== $day) {
                throw new BusinessException('请选择规则生效及截止日期');
            }
        }
        if ($start < date('Y-m-d')) {
            throw new BusinessException('提成规则生效日期不能早于今天');
        }
        if ($end < $start) {
            throw new BusinessException('截止日期不能早于生效日期');
        }
        if (!in_array($type, ['EMPLOYEE', 'STORE'], true) || $recipient <= 0
            || !in_array($method, ['RATE', 'FIXED_PER_UNIT', 'FIXED_PER_ORDER'], true)
            || !preg_match('/^\d{1,8}(?:\.\d{1,4})?$/D', $value) || !Money::gt($value, '0')
            || ($method === 'RATE' && Money::gt($value, '100'))) {
            throw new BusinessException('请填写正确的受益方、提成类型和金额');
        }
        $recipientExists = $type === 'STORE'
            ? SalesStore::accessible()->whereKey($recipient)->exists()
            : User::queryNotDeleted()->whereKey($recipient)->where('status', 1)->exists();
        if (!$recipientExists || $customerId < 0 || $productId < 0
            || ($productId > 0 && !$this->ruleProducts()->whereKey($productId)->exists())
            || ($customerId > 0 && !Db::table('customers')->where([
                'tenant_id' => $tenantId, 'id' => $customerId, 'dealer_status' => 'ACTIVE',
            ])->whereNull('deleted_at')->exists())) {
            throw new BusinessException('受益方、经销商或商品不属于当前厂家');
        }
        $scope = [
            'tenant_id' => $tenantId, 'recipient_type' => $type, 'recipient_id' => $recipient,
            'customer_id' => $customerId, 'product_id' => $productId,
        ];
        return Db::transaction(static function () use ($tenantId, $type, $recipient, $scope, $start, $end, $method, $value): int {
            // 只有同一受益方的规则会竞争，不串行同租户其他员工或门店的配置。
            $recipientTable = $type === 'STORE' ? 'sales_stores' : 'users';
            if (!Db::table($recipientTable)->where(['tenant_id' => $tenantId, 'id' => $recipient])->lockForUpdate()->first(['id'])) {
                throw new BusinessException('提成规则受益方不存在');
            }
            if (Db::table('dealer_commission_rules')->where($scope)->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)->exists()) {
                throw new BusinessException('该受益方和商品客户范围已有有效期重叠的规则', 409);
            }
            return (int)Db::table('dealer_commission_rules')->insertGetId($scope + [
                'starts_on' => $start, 'ends_on' => $end, 'calculation' => $method,
                'value' => Money::format($value), 'created_by' => CurrentUserContext::userId(), 'created_at' => SalesOrder::nowString(),
            ]);
        });
    }

    /** 约束可参与提成的员工及其渠道授权。 */
    public function channelEmployees(int $tenantId, int $storeId, int $accountingId, bool $explicit): \Illuminate\Database\Query\Builder
    {
        $employees = Db::table('employee_salary_profiles as profile')->join('users as employee', static function ($join): void {
            $join->on('employee.id', '=', 'profile.user_id')->on('employee.tenant_id', '=', 'profile.tenant_id');
        })->where([
            'profile.tenant_id' => $tenantId, 'profile.accounting_store_id' => $accountingId,
            'profile.status' => 1, 'employee.status' => 1,
        ])->whereNull('employee.deleted_at');
        if ($storeId > 0) {
            $employees->whereIn('profile.user_id', Db::table('sales_store_users')->where([
                'tenant_id' => $tenantId, 'store_id' => $storeId,
            ])->select('user_id'));
        } elseif ($explicit) {
            DataScopeFilter::apply($employees, (new DataScopeService())->resolveAllowedUserIds(
                CurrentUserContext::userId(), 'waimao.page.dealer_orders'
            ), 'employee.id');
        }
        return $employees;
    }

    /** 把下单时有效的提成规则和分摊对象固化到订单。 */
    public function snapshot(int $tenantId, int $customerId, int $storeId, int $accountingId, int $ownerId, array $productIds, array $shares): array
    {
        $explicit = $shares !== [];
        if ($storeId === 0 && !$explicit && $ownerId > 0) {
            $shares = [$ownerId => '100'];
        }
        if (count($shares) > 20) {
            throw new BusinessException('每笔订单最多分配给 20 位销售员工');
        }
        $sum = '0';
        foreach ($shares as $employeeId => $share) {
            if (!ctype_digit((string)$employeeId) || (int)$employeeId <= 0
                || !is_scalar($share) || !preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', (string)$share) || !Money::gt($share, '0')) {
                throw new BusinessException('销售员工分配比例无效');
            }
            $sum = Money::add($sum, $share);
        }
        if (Money::gt($sum, '100')) {
            throw new BusinessException('销售员工分配比例之和不能超过 100%');
        }
        $qualified = $this->channelEmployees($tenantId, $storeId, $accountingId, $explicit)
            ->whereIn('profile.user_id', array_keys($shares))->pluck('profile.dealer_commission_enabled', 'profile.user_id')->all();
        $participants = [];
        foreach ($shares as $employeeId => $share) {
            if ($explicit && !array_key_exists($employeeId, $qualified)) {
                throw new BusinessException('销售归属员工不属于当前渠道、雇佣主体或授权范围');
            }
            if (array_key_exists($employeeId, $qualified)) {
                $participants[] = ['type' => 'EMPLOYEE', 'id' => $employeeId, 'share' => $share, 'commission' => (bool)$qualified[$employeeId]];
            }
        }
        if ($storeId > 0 && Db::table('sales_stores')->where([
            'tenant_id' => $tenantId, 'id' => $storeId, 'commission_enabled' => 1,
        ])->exists() && Db::table('sales_store_customers')->where([
            'tenant_id' => $tenantId, 'store_id' => $storeId, 'customer_id' => $customerId, 'commission_enabled' => 1,
        ])->exists()) {
            $participants[] = ['type' => 'STORE', 'id' => $storeId, 'share' => '100', 'commission' => true];
        }
        $eligible = Db::table('products')->where(['tenant_id' => $tenantId, 'dealer_commission_enabled' => 1])
            ->whereIn('id', $productIds)->pluck('id')->all();
        $current = date('Y-m-d');
        $rules = Db::table('dealer_commission_rules')->where('tenant_id', $tenantId)
            ->whereIn('recipient_id', array_column($participants, 'id'))
            ->whereIn('customer_id', [0, $customerId])->whereIn('product_id', [0, ...$eligible])
            ->where('starts_on', '<=', $current)->where('ends_on', '>=', $current)
            ->orderByDesc('customer_id')->orderByDesc('product_id')->orderByDesc('id')->get();
        $index = [];
        foreach ($rules as $rule) {
            $index[$rule->recipient_type][$rule->recipient_id][$rule->customer_id][$rule->product_id] = (array)$rule;
        }
        $applied = [];
        foreach ($participants as $person) {
            if (!$person['commission']) {
                continue;
            }
            $available = $index[$person['type']][$person['id']] ?? [];
            foreach ($eligible as $productId) {
                $rule = $available[$customerId][$productId] ?? $available[$customerId][0] ?? $available[0][$productId] ?? $available[0][0] ?? null;
                if ($rule !== null) {
                    $applied[$productId][] = $person + ['rule' => $rule];
                }
            }
        }
        return ['participants' => $participants, 'eligible_products' => $eligible, 'rules' => $applied];
    }

    /** 按冻结规则将发货批次转为可追溯的提成流水。 */
    public function recordShipment(SalesOrder $order, int $shipmentId, array $batch, string $at): void
    {
        $snapshot = $order->dealer_order_snapshot;
        $rows = $this->shipmentRows((int)$order->tenant_id, (int)$order->id, $snapshot, $shipmentId, $batch, $at);
        if ($rows !== []) {
            Db::table('dealer_commission_events')->upsert(array_values($rows), ['tenant_id', 'event_key'], ['event_key']);
        }
    }

    public function estimate(int $customerId, int $storeId, int $accountingId, int $ownerId, array $amounts, array $shares): ?array
    {
        $page = self::PAGE;
        if (!CurrentUserContext::canAny([$page . '.manage']) || !CurrentUserContext::canAny([$page . '.view'])
            || (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), $page) !== null) {
            return null;
        }
        $tenantId = CurrentUserContext::tenantId();
        $ids = array_unique(array_column($amounts['items'], 'id'));
        if ($this->ruleProducts()->whereIn('products.id', $ids)->count() !== count($ids)) {
            return null;
        }
        $commission = $this->snapshot($tenantId, $customerId, $storeId, $accountingId, $ownerId, $ids, $shares);
        $snapshot = $amounts + ['commission' => $commission, 'accounting_store_id' => $accountingId];
        $totals = ['EMPLOYEE' => '0.0000', 'STORE' => '0.0000'];
        $notes = [];
        $types = array_column($commission['participants'], 'type');
        if (!in_array('EMPLOYEE', $types, true)) {
            $notes[] = '无可计提员工，请检查销售归属及薪资档案';
        }
        if ($storeId && !in_array('STORE', $types, true)) {
            $notes[] = '请检查门店及经销商佣金开关';
        }
        foreach ($commission['participants'] as $person) {
            if (!$person['commission']) {
                $notes[] = '有员工未开启销售提成';
            }
        }
        foreach ($amounts['items'] as $item) {
            if ($item['quantity'] === ($item['gift_quantity'] ?? 0)) {
                continue;
            }
            $id = $item['id'];
            if (!in_array($id, $commission['eligible_products'])) {
                $notes[] = $item['name_zh'] . '未开启销售提成';
            } elseif (count($commission['rules'][$id] ?? []) < count(array_filter($commission['participants'], static fn ($p) => $p['commission']))) {
                $notes[] = $item['name_zh'] . '有参与方未匹配到有效规则';
            }
        }
        foreach ($this->shipmentRows($tenantId, 0, $snapshot, 0, $amounts['items'], '') as $row) {
            $type = $row['recipient_type'];
            $totals[$type] = Money::add($totals[$type], $row['amount']);
        }
        return $totals + ['notes' => array_values(array_unique($notes))];
    }

    public function shipmentRows(int $tenantId, int $orderId, array $snapshot, int $shipmentId, array $batch, string $at): array
    {
        $rules = $snapshot['commission']['rules'] ?? [];
        $rows = [];
        foreach ($batch as $line) {
            $paidQuantity = $line['quantity'] - ($line['gift_quantity'] ?? 0);
            if ($paidQuantity === 0) {
                continue;
            }
            $rateBase = $line['amount'];
            if (isset($snapshot['promotion']) && Money::gt($snapshot['discount'], '0')) {
                $net = Money::sub($snapshot['subtotal'], $snapshot['discount']);
                $rateBase = Money::format(bcdiv(bcmul($rateBase, $net, 12), $snapshot['subtotal'], 8));
            }
            foreach ($rules[$line['id']] ?? [] as $person) {
                $rule = $person['rule'];
                $base = match ($rule['calculation']) {
                    'RATE' => $rateBase,
                    'FIXED_PER_UNIT' => (string)$paidQuantity,
                    'FIXED_PER_ORDER' => '1',
                };
                $amount = match ($rule['calculation']) {
                    'RATE' => bcdiv(bcmul($base, $rule['value'], 12), '100', 8),
                    'FIXED_PER_UNIT' => bcmul($base, $rule['value'], 8),
                    'FIXED_PER_ORDER' => $rule['value'],
                };
                $event = $rule['calculation'] === 'FIXED_PER_ORDER'
                    ? [$orderId, $rule['id']]
                    : [$orderId, $rule['id'], $shipmentId, $line['id']];
                $eventKey = hash('sha256', implode(':', $event));
                $rows[$eventKey] ??= [
                    'tenant_id' => $tenantId, 'order_id' => $orderId, 'shipment_id' => $shipmentId,
                    'product_id' => $line['id'], 'recipient_type' => $person['type'], 'recipient_id' => $person['id'],
                    'rule_id' => $rule['id'], 'calculation' => $rule['calculation'], 'rule_value' => $rule['value'],
                    'calculation_base' => $base,
                    'accounting_store_id' => $snapshot['accounting_store_id'],
                    'amount' => Money::format(bcdiv(bcmul($amount, (string)$person['share'], 12), '100', 8)),
                    'event_key' => $eventKey, 'created_at' => $at,
                ];
            }
        }
        return $rows;
    }

    /** 取消余量可能使此前的部分退货变为全退，此时只需复核按单固定提成。 */
    public function reverseCommission(SalesOrder $order, ?int $returnId, ?int $shipmentId, string $at): void
    {
        $scope = ['tenant_id' => $order->tenant_id, 'order_id' => $order->id];
        $events = Db::table('dealer_commission_events')->where($scope);
        $earned = (clone $events)->whereNull('reverses_id')->where(static function ($query) use ($shipmentId): void {
            $query->where('calculation', 'FIXED_PER_ORDER');
            if ($shipmentId !== null) {
                $query->orWhere('shipment_id', $shipmentId);
            }
        })->get();
        if ($earned->isEmpty()) {
            return;
        }
        $alreadyReversed = (clone $events)->whereIn('reverses_id', $earned->pluck('id'))
            ->groupBy('reverses_id')->selectRaw('reverses_id, SUM(amount) AS amount, SUM(calculation_base) AS calculation_base')
            ->get()->keyBy('reverses_id');
        $returns = [];
        $returned = [];
        foreach (Db::table('dealer_returns')->where($scope)->whereNotNull('received_at')
            ->get(['billing_shipment_id', 'shipment_id', 'items']) as $row) {
            $billShipment = $row->billing_shipment_id ?? $row->shipment_id;
            foreach (json_decode($row->items, true, flags: JSON_THROW_ON_ERROR) as $item) {
                $product = $item['id'];
                $returns[$billShipment][$product] = ($returns[$billShipment][$product] ?? 0) + $item['quantity'];
                $returned[$product] = ($returned[$product] ?? 0) + $item['quantity'];
            }
        }
        $quantities = [];
        if ($shipmentId !== null) {
            $shipmentItems = Db::table('dealer_shipments')->where($scope + ['id' => $shipmentId])->value('items');
            foreach (json_decode($shipmentItems, true, flags: JSON_THROW_ON_ERROR) as $line) {
                $quantities[$line['id']] = $line['quantity'] - ($line['gift_quantity'] ?? 0);
            }
        }
        $source = $returnId === null ? 'cancel:' . $order->getKey() : 'return:' . $returnId;
        $snapshot = $order->dealer_order_snapshot;
        foreach ($earned as $event) {
            $base = null;
            if ($event->calculation === 'FIXED_PER_ORDER') {
                foreach ($snapshot['items'] as $item) {
                    $rules = array_column($snapshot['commission']['rules'][$item['id']] ?? [], 'rule');
                    $paid = min($item['quantity'] - ($item['gift_quantity'] ?? 0), $item['quantity'] - ($item['cancelled_quantity'] ?? 0));
                    if (in_array($event->rule_id, array_column($rules, 'id'), true)
                        && ($returned[$item['id']] ?? 0) < $paid) {
                        continue 2;
                    }
                }
                $reversal = Money::sub('0', $event->amount);
                $base = $event->calculation_base === null ? null : '-1';
            } else {
                $quantity = $returns[$shipmentId][$event->product_id] ?? 0;
                $shippedQuantity = (string)$quantities[$event->product_id];
                $reversal = Money::sub('0', bcdiv(bcmul($event->amount, (string)$quantity, 12),
                    $shippedQuantity, 8));
                if ($event->calculation_base !== null) {
                    $base = Money::sub('0', bcdiv(bcmul($event->calculation_base, (string)$quantity, 12), $shippedQuantity, 8));
                }
            }
            // 只记累计应冲金额与既有冲减之差，分次退货时不会重复扣减。
            $previous = $alreadyReversed[$event->id] ?? null;
            $reversal = Money::sub($reversal, $previous?->amount ?? '0');
            if (Money::cmp($reversal, '0') < 0) {
                $row = (array)$event;
                unset($row['id'], $row['store_settlement_id']);
                Db::table('dealer_commission_events')->insert(array_replace($row, [
                    'shipment_id' => $shipmentId ?? $event->shipment_id, 'reverses_id' => $event->id, 'amount' => $reversal,
                    'calculation_base' => $base === null ? null : Money::sub($base, $previous?->calculation_base ?? '0'),
                    'event_key' => hash('sha256', $source . ':' . $event->id), 'created_at' => $at,
                ]));
            }
        }
    }
}
