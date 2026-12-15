<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\merchant\model\CustomerFollowLog;
use app\merchant\model\CustomerReminder;
use app\merchant\repository\crm\CustomerCareRepository;
use app\merchant\repository\crm\CustomerRepository;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use DateTimeImmutable;
use support\Db;

final class CustomerCareService
{
    private const array TIERS = ['核心客户' => 7, '高潜力客户' => 14, '稳定复购客户' => 30, '普通客户' => 30, '沉睡客户' => 90, '按需维护' => 0];
    private const array REVIEWS = ['首次交付', '七天回访', '复购计划', '周检查', '月度分析', '季度评估', '半年复盘', '风险处理', '日常维护'];

    public function record(array $input): void
    {
        $id = (int)($input['customer_id'] ?? 0);
        $plan = [];
        foreach (['tier', 'purpose', 'situation', 'need', 'solution', 'result', 'next_action', 'risk', 'opportunity',
            'preferences', 'sensitivity', 'decision_maker', 'buyer', 'competitors', 'source', 'next_date', 'method'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || mb_strlen($value) > 300) {
                throw new BusinessException('客户维护字段限300字', 422);
            }
            $plan[$key] = trim($value);
        }
        foreach (['situation', 'need', 'solution', 'result', 'next_action'] as $key) {
            if ($plan[$key] === '') {
                throw new BusinessException('请完整填写现状、需求、方案、结果和下次事项', 422);
            }
        }
        if (!isset(self::TIERS[$plan['tier']]) || !in_array($plan['purpose'], self::REVIEWS, true)
            || !in_array($plan['method'], array_column((new CustomerEngagementService())->followMethodOptions(), 'value'), true)) {
            throw new BusinessException('请选择有效的客户分级、维护节点与方式', 422);
        }
        $next = DateTimeImmutable::createFromFormat('!Y-m-d', $plan['next_date']);
        if (!$next || $next->format('Y-m-d') !== $plan['next_date'] || $next <= new DateTimeImmutable('today')) {
            throw new BusinessException('下次维护日期必须晚于今天', 422);
        }
        foreach (['cycle' => 730, 'lead' => 365, 'minutes' => 1440, 'interval' => 730] as $key => $max) {
            $number = is_bool($input[$key] ?? null) ? false : filter_var($input[$key] ?? null, FILTER_VALIDATE_INT);
            if ($number === false || $number < 0 || $number > $max) {
                throw new BusinessException('请检查采购周期、维护间隔、提前天数与耗时', 422);
            }
            $plan[$key] = $number;
        }
        if ($plan['cycle'] < 1 || $plan['lead'] >= $plan['cycle']) {
            throw new BusinessException('采购周期须大于提前天数', 422);
        }
        foreach (['cost', 'share', 'profit'] as $key) {
            $value = $input[$key] ?? '';
            if ($value === '' && $key !== 'cost') {
                continue;
            }
            if (is_bool($value) || !is_scalar($value) || !preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', (string)$value)
                || ($key !== 'profit' && (float)$value < 0) || ($key === 'share' && (float)$value > 100)) {
                throw new BusinessException('请检查维护成本、份额百分比和累计贡献利润', 422);
            }
            $plan[$key] = (string)$value;
        }
        if ((isset($plan['share']) || isset($plan['profit'])) && $plan['source'] === '') {
            throw new BusinessException('请注明采购份额或累计贡献利润的数据来源', 422);
        }
        $actor = CurrentUserContext::userId();
        Db::transaction(function () use ($id, $actor, $input, $plan): void {
            $customers = (new CustomerCareRepository())->customers();
            $customers->where('c.id', $id)->lockForUpdate();
            $customer = $customers->first();
            if (!$customer) {
                throw new BusinessException('客户不可访问', 403);
            }
            $previous = CustomerFollowLog::queryByCustomer($id)->whereNotNull('care_plan')->reorder('id', 'desc')->first();
            if ((int)($previous?->id ?? 0) !== (int)($input['version'] ?? 0)) {
                throw new BusinessException('维护计划已更新，请刷新后再填写', 409);
            }
            $old = json_decode($previous?->care_plan ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $now = CustomerFollowLog::nowString();
            if (isset($old['reminder'])) {
                CustomerReminder::queryPendingByCustomer($id)->where('id', $old['reminder'])
                    ->update(['status' => 1, 'updated_at' => $now, 'updated_by' => $actor]);
            }
            $common = TenantScopeFilter::fill(['customer_id' => $id, 'created_by' => $actor, 'updated_by' => $actor,
                'created_at' => $now, 'updated_at' => $now, 'remind_at' => $plan['next_date'] . ' 09:00:00']);
            $plan['reminder'] = CustomerReminder::query()->create($common + ['content' => $plan['next_action'], 'status' => 0])->getKey();
            $content = [$plan['purpose']];
            foreach (['现状' => 'situation', '需求' => 'need', '方案' => 'solution', '结果' => 'result',
                '风险' => 'risk', '商机' => 'opportunity', $plan['next_date'] => 'next_action'] as $label => $key) {
                if ($plan[$key] !== '') {
                    $content[] = $label . ' ' . $plan[$key];
                }
            }
            CustomerFollowLog::query()->create($common + ['follow_method_code' => $plan['method'], 'follow_at' => $now,
                'content' => implode("\n", $content), 'care_plan' => json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $customer->update(['last_follow_at' => $now, 'next_follow_at' => $common['remind_at'], 'updated_by' => $actor, 'updated_at' => $now]);
        });
    }

    public function report(int $days, int $owner, string $keyword, int $page, string $focus): array
    {
        if (!in_array($days, [30, 90, 180, 365], true) || $page < 1 || $page > 100000 || $owner < 0
            || mb_strlen($keyword) > 100 || !in_array($focus, ['all', 'due', 'risk', 'new'], true)) {
            throw new BusinessException('客户维护筛选条件无效', 422);
        }
        $today = new DateTimeImmutable('today');
        $date = static fn (int $offset): string => $today->modify("$offset days")->format('Y-m-d');
        $since = $date(1 - $days);
        $sales = CustomerRepository::dealerActivityAccess()['orders'];
        $rows = (new CustomerCareRepository())->portfolio($since, $date(1 - 2 * $days), $date(1 - 3 * $days), $owner, $keyword, $sales);
        $items = $owners = [];
        $due = $risk = $previous = $retained = $active = $repeat = $sleeping = $reactivated = $minutes = $total = 0;
        $cost = $current = $prior = '0';
        foreach ($rows as $row) {
            $plan = json_decode($row->care_plan ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $cycle = (int)($plan['cycle'] ?? 30);
            $last = substr($row->last_sale ?? '', 0, 10);
            $first = substr($row->first_sale ?? '', 0, 10);
            $follow = substr($row->follow_at ?? '', 0, 10);
            $signals = [];
            if (!empty($plan['risk'])) {
                $signals[] = $plan['risk'];
            }
            if ($last !== '' && $last < $date(-$cycle)) {
                $signals[] = '超过采购周期';
            }
            if ($sales && $row->earlier > $row->prior && $row->prior > $row->amount_now) {
                $signals[] = '连续两期采购下降';
            }
            if (($row->issues ?? 0) > 0) {
                $signals[] = '售后未完成 ' . $row->issues . ' 笔';
            }
            if (($row->inquiries ?? 0) >= 3 && !(int)$row->converted) {
                $signals[] = '本期多次询价未转单';
            }
            $tasks = [];
            if ($first !== '' && $follow < $first) {
                $tasks[] = '首次交付';
            }
            if ($first !== '' && $first <= $date(-7) && ($row->callback_at ?? '') < $this->after($first, 7)) {
                $tasks[] = '七天回访';
            }
            if ($last !== '' && $last <= $date(($plan['lead'] ?? 5) - $cycle) && ($row->planned_at ?? '') < $this->after($last, $cycle - ($plan['lead'] ?? 5))) {
                $tasks[] = '复购计划';
            }
            if ($plan && $plan['next_date'] <= $date(0)) {
                $tasks[] = $plan['next_action'];
            }
            if ($follow !== '' && $plan['interval'] > 0 && $follow <= $date(-$plan['interval'])) {
                $tasks[] = '分级维护到期';
            }
            if ($plan) {
                foreach (['monthly_at' => [30, '月度分析'], 'quarterly_at' => [90, '季度评估'], 'half_year_at' => [180, '半年复盘']] as $column => [$period, $label]) {
                    if (substr($row->{$column} ?? $row->enrolled, 0, 10) <= $date(-$period)) {
                        $tasks[] = $label;
                    }
                }
            }
            if ($signals) {
                $tasks[] = '风险处理';
            }
            if (!$plan) {
                $tasks[] = '建立维护档案';
            }
            $due += (int)(bool)$tasks;
            $risk += (int)(bool)$signals;
            $minutes += (int)$row->minutes;
            $cost = bcadd($cost, (string)($row->cost ?? 0), 2);
            if ($sales) {
                $current = bcadd($current, (string)($row->amount_now ?? 0), 4);
                $prior = bcadd($prior, (string)($row->prior ?? 0), 4);
                $previous += (int)($row->prior > 0);
                $retained += (int)($row->prior > 0 && $row->orders_now > 0);
                $active += (int)($row->orders_now > 0);
                $repeat += (int)($row->orders_now > 1);
                $dormant = $row->before_period && $row->before_period < $date(1 - $days - 2 * $cycle);
                $sleeping += (int)$dormant;
                $reactivated += (int)($dormant && $row->orders_now > 0);
            }
            if ($row->owner_user_id) {
                $owners[$row->owner_user_id] = $row->owner ?: '#' . $row->owner_user_id;
            }
            if (($focus === 'due' && !$tasks) || ($focus === 'risk' && !$signals) || ($focus === 'new' && $plan)) {
                continue;
            }
            $total++;
            $items[] = [
                'id' => $row->id, 'name' => $row->name_zh ?: $row->customer_no, 'owner' => $row->owner,
                'version' => (int)$row->latest, 'plan' => $plan ? array_diff_key($plan, ['reminder' => true]) : null, 'tasks' => $tasks, 'signals' => $signals,
                'last_follow' => $row->last_follow_at, 'last_sale' => $last,
                'forecast' => $last ? $this->after($last, $cycle) : null,
                'amount' => $sales ? ($row->amount_now ?? '0') : null,
                'growth' => $sales ? $this->growth($row->amount_now ?? '0', $row->prior ?? '0') : null,
                'cost' => $row->cost ?? '0', 'minutes' => (int)$row->minutes,
                'ltv' => isset($plan['profit']) ? bcsub($plan['profit'], (string)$row->lifetime_cost, 2) : null,
            ];
        }
        usort($items, static fn ($a, $b) => [!$a['signals'], !$a['tasks'], $a['plan']['next_date'] ?? '', $a['id']]
            <=> [!$b['signals'], !$b['tasks'], $b['plan']['next_date'] ?? '', $b['id']]);
        return [
            'since' => $since, 'today' => $date(0), 'tiers' => self::TIERS, 'purposes' => self::REVIEWS,
            'owners' => (object)$owners, 'items' => array_slice($items, ($page - 1) * 20, 20), 'total' => $total,
            'metrics' => compact('due', 'risk', 'minutes', 'cost') + ($sales ? [
                'retention' => [$retained, $previous], 'repeat' => [$repeat, $active],
                'activation' => [$reactivated, $sleeping], 'growth' => $this->growth($current, $prior),
            ] : []),
        ];
    }

    private function after(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify("+$days days")->format('Y-m-d');
    }

    private function growth(string $current, string $prior): ?float
    {
        return (float)$prior > 0 ? round(((float)$current / (float)$prior - 1) * 100, 2) : null;
    }
}
