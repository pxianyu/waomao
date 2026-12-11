<?php

declare(strict_types=1);

namespace app\merchant\service\workbench;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Quotation;
use app\merchant\model\Customer;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\model\SystemSetting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DataScopeService;
use app\merchant\model\WorkTask;
use support\Db;

class WorkbenchDashboardService
{
    /** 工作台当前使用的默认展示有效期。 */
    private const string DEFAULT_EXPIRE_DATE = '2027/12/31';

    public function dashboardExpireDate(): string
    {
        $value = trim((string)SystemSetting::query()
            ->whereIn('setting_key', ['dashboard.expire_date', 'system.dashboard_expire_date'])
            ->orderByDesc('id')
            ->value('setting_value'));

        if ($value === '') {
            return self::DEFAULT_EXPIRE_DATE;
        }

        try {
            return Carbon::parse($value)->format('Y/m/d');
        } catch (\Throwable) {
            return str_replace('-', '/', $value);
        }
    }

    public function dashboardMetrics(int $currentUserId, string $scope, string $period, string $rangeText = ''): array
    {
        [$startDate, $endDate] = $this->resolvePeriodRange($period, $rangeText);
        $ownerIds = $this->resolveOwnerIds($currentUserId, $scope);
        $startDateTime = $startDate . ' 00:00:00';
        $endDateTime = $endDate . ' 23:59:59';

        $customerCount = $this->countCustomers($ownerIds, $startDateTime, $endDateTime);
        $quotationCount = $this->countQuotations($ownerIds, $startDateTime, $endDateTime);
        $orderCount = $this->countSalesOrders($ownerIds, $startDate, $endDate);
        $shippingCount = $this->countShippingOrders($ownerIds, $startDateTime, $endDateTime);
        $orderAmountRmb = $this->sumOrderAmountRmb($ownerIds, $startDate, $endDate);
        $receiptAmountRmb = $this->sumReceiptAmountRmb($ownerIds, $startDate, $endDate);

        return [
            'scope' => $this->normalizeScope($scope),
            'period' => $this->normalizePeriod($period),
            'range_start' => $startDate,
            'range_end' => $endDate,
            'new_customer_count' => $customerCount,
            'new_quotation_count' => $quotationCount,
            'new_order_count' => $orderCount,
            'new_shipping_count' => $shippingCount,
            'order_amount_rmb' => Money::format($orderAmountRmb, 2),
            'receipt_amount_rmb' => Money::format($receiptAmountRmb, 2),
        ];
    }

    public function scheduleList(PaginationDTO $pageQuery, int $currentUserId, string $scope, string $period, string $rangeText = ''): array
    {
        [$startDate, $endDate] = $this->resolvePeriodRange($period, $rangeText);
        $ownerIds = $this->resolveOwnerIds($currentUserId, $scope);
        $query = WorkTask::queryScheduleList($ownerIds, $startDate, $endDate);
        $total = (int)(clone $query)->count();
        $rows = $query->orderBy('due_at', 'asc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'title', 'content', 'due_at'])
            ->toArray();

        $items = array_map(function (array $row): array {
            $dueAt = (string)($row['due_at'] ?? '');
            $date = substr($dueAt, 0, 10);
            return [
                'id' => (int)($row['id'] ?? 0),
                'title' => (string)($row['title'] ?? ''),
                'content' => (string)($row['content'] ?? ''),
                'date' => $date,
                'start_time' => $dueAt,
                'end_time' => $dueAt,
                'riqi' => $date,
            ];
        }, $rows);

        return ['items' => $items, 'total' => $total];
    }

    public function saveSchedule(int $scheduleId, int $currentUserId, string $date, string $title, string $content): array
    {
        if ($currentUserId <= 0) {
            throw new BusinessException('当前用户不存在');
        }
        $normalizedDate = $this->normalizeDate($date);
        $titleText = trim($title);
        if ($titleText === '') {
            throw new BusinessException('日程标题不能为空');
        }

        if ($scheduleId > 0) {
            $model = WorkTask::queryScheduleList([$currentUserId])->where('id', $scheduleId)->first();
            if ($model === null) {
                throw new BusinessException('日程不存在或无权限');
            }
            $model->fill([
                'title' => mb_substr($titleText, 0, 180),
                'content' => trim($content),
                'due_at' => $normalizedDate . ' 00:00:00',
                'updated_at' => WorkTask::nowString(),
            ])->save();
            return $model->toArray();
        }

        $model = WorkTask::query()->create(TenantScopeFilter::fill([
            'title' => mb_substr($titleText, 0, 180),
            'content' => trim($content),
            'owner_user_id' => $currentUserId,
            'assign_user_id' => $currentUserId,
            'status' => WorkTask::STATUS_CLOSED,
            'priority' => 2,
            'due_at' => $normalizedDate . ' 00:00:00',
            'created_at' => WorkTask::nowString(),
            'updated_at' => WorkTask::nowString(),
        ]));
        return $model->toArray();
    }

    public function deleteSchedule(int $scheduleId, int $currentUserId): bool
    {
        if ($scheduleId <= 0 || $currentUserId <= 0) {
            return false;
        }
        $query = WorkTask::queryScheduleList([$currentUserId])->where('id', $scheduleId);
        return (bool)$query->update([
            'deleted_at' => WorkTask::nowString(),
            'updated_at' => WorkTask::nowString(),
        ]);
    }

    private function countCustomers(?array $ownerIds, string $startDateTime, string $endDateTime): int
    {
        $query = Customer::queryNotDeleted()->whereBetween('created_at', [$startDateTime, $endDateTime]);
        $this->applyOwnerFilter($query, 'owner_user_id', $ownerIds);
        return (int)$query->count();
    }

    private function countQuotations(?array $ownerIds, string $startDateTime, string $endDateTime): int
    {
        $query = Quotation::queryNotDeleted()->whereBetween('created_at', [$startDateTime, $endDateTime]);
        $this->applyOwnerFilter($query, 'owner_user_id', $ownerIds);
        return (int)$query->count();
    }

    private function countSalesOrders(?array $ownerIds, string $startDate, string $endDate): int
    {
        $query = SalesOrder::queryNotDeleted()->whereBetween('order_date', [$startDate, $endDate]);
        $this->applyOwnerFilter($query, 'owner_user_id', $ownerIds);
        return (int)$query->count();
    }

    private function countShippingOrders(?array $ownerIds, string $startDateTime, string $endDateTime): int
    {
        return (int)ShippingOrder::queryListPage([], $ownerIds)
            ->whereBetween('sho.created_at', [$startDateTime, $endDateTime])
            ->count('sho.id');
    }

    private function sumOrderAmountRmb(?array $ownerIds, string $startDate, string $endDate): string
    {
        $query = SalesOrder::queryNotDeleted()->whereBetween('order_date', [$startDate, $endDate]);
        $this->applyOwnerFilter($query, 'owner_user_id', $ownerIds);
        return Money::format($query->sum(Db::raw('final_amount * exchange_rate')));
    }

    private function sumReceiptAmountRmb(?array $ownerIds, string $startDate, string $endDate): string
    {
        $query = ReceivablePayment::queryByPaymentDateRange($startDate, $endDate)
            ->join('receivables as r', 'r.id', '=', 'receivable_payments.receivable_id');
        $this->applyOwnerFilter($query, 'r.owner_user_id', $ownerIds);
        return Money::format($query->sum(Db::raw('receivable_payments.amount * receivable_payments.exchange_rate')));
    }

    private function applyOwnerFilter(Builder $query, string $ownerField, ?array $ownerIds): void
    {
        if ($ownerIds === null) {
            return;
        }
        if ($ownerIds === []) {
            $query->whereRaw('1 = 0');
            return;
        }
        $query->whereIn($ownerField, $ownerIds);
    }

    private function resolveOwnerIds(int $currentUserId, string $scope): ?array
    {
        $scopeValue = $this->normalizeScope($scope);
        if ($scopeValue === 'self') {
            return $currentUserId > 0 ? [$currentUserId] : [];
        }
        return (new DataScopeService())->resolveAllowedUserIds($currentUserId);
    }

    private function resolvePeriodRange(string $period, string $rangeText): array
    {
        $normalizedPeriod = $this->normalizePeriod($period);
        if ($normalizedPeriod === 'custom') {
            return $this->parseRangeText($rangeText);
        }

        $today = Carbon::today();
        if ($normalizedPeriod === 'today') {
            return [$today->format('Y-m-d'), $today->format('Y-m-d')];
        }
        if ($normalizedPeriod === 'year') {
            return [$today->copy()->startOfYear()->format('Y-m-d'), $today->copy()->endOfYear()->format('Y-m-d')];
        }
        return [$today->copy()->startOfMonth()->format('Y-m-d'), $today->format('Y-m-d')];
    }

    private function parseRangeText(string $rangeText): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/~/', $rangeText) ?: [])));
        if (count($parts) !== 2) {
            throw new BusinessException('日期范围格式错误');
        }
        $start = $this->normalizeDate($parts[0]);
        $end = $this->normalizeDate($parts[1]);
        if ($start > $end) {
            throw new BusinessException('日期范围开始不能大于结束');
        }
        return [$start, $end];
    }

    private function normalizeDate(string $date): string
    {
        $value = trim($date);
        if ($value === '') {
            throw new BusinessException('日期格式错误');
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            throw new BusinessException('日期格式错误');
        }
    }

    private function normalizeScope(string $scope): string
    {
        return $scope === 'self_sub' ? 'self_sub' : 'self';
    }

    private function normalizePeriod(string $period): string
    {
        $value = strtolower(trim($period));
        if (in_array($value, ['today', 'month', 'year', 'custom'], true)) {
            return $value;
        }
        return 'month';
    }
}
