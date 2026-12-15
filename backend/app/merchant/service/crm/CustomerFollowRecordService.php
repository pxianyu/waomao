<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\Customer;
use app\merchant\model\CustomerFollowLog;
use app\merchant\model\CustomerReminder;
use support\Db;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\system\DataScopeService;
use app\merchant\support\TenantScope;

final class CustomerFollowRecordService
{
    /** 查询和操作当前页面数据所需的页面权限。 */
    public const string PAGE_MARK = 'waimao.source.custom_genzongjilu';

    public function page(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        $query = $this->visibleQuery($currentUserId, $filters);
        $total = (int)(clone $query)->count('log.id');
        $methodMap = $this->followMethodMap();
        $items = $query
            ->orderByDesc('log.follow_at')
            ->orderByDesc('log.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get($this->selectColumns())
            ->map(fn (CustomerFollowLog $log): array => $this->formatRow($log->toArray(), $methodMap))
            ->all();

        return ['items' => $items, 'total' => $total];
    }

    public function detail(int $id, int $currentUserId): array
    {
        return $this->visibleRow($id, $currentUserId);
    }

    public function update(array $payload, int $currentUserId): array
    {
        $id = (int)($payload['id'] ?? 0);
        $visible = $this->visibleRow($id, $currentUserId);
        $methodCode = trim((string)($payload['follow_method_code'] ?? ''));
        $followAt = $this->normalizeDate((string)($payload['follow_at'] ?? ''));
        $content = trim((string)($payload['content'] ?? ''));
        if ($methodCode === '' || $content === '') {
            throw new BusinessException('请完整填写跟踪方式和跟踪详情');
        }
        $methodCodes = array_column((new CustomerEngagementService())->followMethodOptions(), 'value');
        if (!in_array($methodCode, $methodCodes, true)) {
            throw new BusinessException('跟踪方式不存在');
        }

        $query = CustomerFollowLog::query();
        TenantScope::apply($query);
        $query->where('id', $id)->update([
            'follow_method_code' => $methodCode,
            'follow_at' => $followAt,
            'content' => $content,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_at' => CustomerFollowLog::nowString(),
        ]);
        $this->syncCustomerLastFollowAt((int)$visible['customer_id']);

        return $this->visibleRow($id, $currentUserId);
    }

    public function delete(array $ids, int $currentUserId): int
    {
        $ids = $this->normalizeIds($ids);
        if ($ids === []) {
            throw new BusinessException('请选择要删除的跟踪记录');
        }

        $visibleRows = $this->visibleQuery($currentUserId, ['ids' => $ids])
            ->get(['log.id', 'log.customer_id', 'log.care_plan'])
            ->map(static fn (CustomerFollowLog $log): array => $log->toArray())
            ->all();
        if (count($visibleRows) !== count($ids)) {
            throw new BusinessException('跟踪记录不存在或无权操作', 403);
        }

        return Db::transaction(function () use ($ids, $visibleRows, $currentUserId): int {
            $customers = array_unique(array_map('intval', array_column($visibleRows, 'customer_id')));
            Customer::queryNotDeleted()->whereIn('id', $customers)->orderBy('id')->lockForUpdate()->get(['id']);
            $affected = [];
            foreach ($visibleRows as $row) {
                if (empty($row['care_plan'])) {
                    continue;
                }
                $plan = json_decode($row['care_plan'], true, flags: JSON_THROW_ON_ERROR);
                $customerId = (int)$row['customer_id'];
                CustomerReminder::queryPendingByCustomer($customerId)->where('id', $plan['reminder'])
                    ->update(['status' => 1, 'updated_by' => $currentUserId, 'updated_at' => CustomerFollowLog::nowString()]);
                $affected[$customerId] = true;
            }
            $query = CustomerFollowLog::query();
            TenantScope::apply($query);
            $deleted = $query->whereIn('id', $ids)->delete();
            foreach ($customers as $customerId) {
                $this->syncCustomerLastFollowAt($customerId);
                if (isset($affected[$customerId])) {
                    $previous = CustomerFollowLog::queryByCustomer($customerId)->whereNotNull('care_plan')->reorder('id', 'desc')->first();
                    if ($previous) {
                        $plan = json_decode($previous->care_plan, true, flags: JSON_THROW_ON_ERROR);
                        $reminders = CustomerReminder::query();
                        TenantScope::apply($reminders);
                        $reminders->where('customer_id', $customerId)->where('id', $plan['reminder'])
                            ->update(['status' => 0, 'updated_by' => $currentUserId, 'updated_at' => CustomerFollowLog::nowString()]);
                    }
                    Customer::queryNotDeleted()->where('id', $customerId)->update(['next_follow_at' => $previous?->remind_at]);
                }
            }
            return $deleted;
        });
    }

    public function exportRows(array $filters, int $currentUserId, ?array $ids = null): array
    {
        $selectedIds = null;
        if ($ids !== null) {
            $selectedIds = $this->normalizeIds($ids);
            if ($selectedIds === []) {
                throw new BusinessException('请选择要导出的跟踪记录');
            }
            $filters['ids'] = $selectedIds;
        }

        $methodMap = $this->followMethodMap();
        $rows = $this->visibleQuery($currentUserId, $filters)
            ->orderByDesc('log.follow_at')
            ->orderByDesc('log.id')
            ->get($this->selectColumns())
            ->map(fn (CustomerFollowLog $log): array => $this->formatRow($log->toArray(), $methodMap))
            ->all();
        if ($selectedIds !== null && count($rows) !== count($selectedIds)) {
            throw new BusinessException('跟踪记录不存在或无权导出', 403);
        }

        return $rows;
    }

    public function followMethodOptions(): array
    {
        return (new CustomerEngagementService())->followMethodOptions();
    }

    private function visibleRow(int $id, int $currentUserId): array
    {
        if ($id <= 0) {
            throw new BusinessException('跟踪记录不存在');
        }
        $log = $this->visibleQuery($currentUserId, ['ids' => [$id]])
            ->first($this->selectColumns());
        if (!$log instanceof CustomerFollowLog) {
            throw new BusinessException('跟踪记录不存在或无权操作', 403);
        }

        return $this->formatRow($log->toArray(), $this->followMethodMap());
    }

    private function visibleQuery(int $currentUserId, array $filters)
    {
        $query = CustomerFollowLog::query()->from('customer_follow_logs as log')
            ->join('customers as c', 'c.id', '=', 'log.customer_id')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'log.created_by')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'log.updated_by')
            ->whereNull('c.deleted_at');
        TenantScope::apply($query, 'log.tenant_id');
        TenantScope::apply($query, 'c.tenant_id');
        DataScopeFilter::apply(
            $query,
            (new DataScopeService())->resolveAllowedUserIds($currentUserId, self::PAGE_MARK),
            'c.owner_user_id'
        );

        $customerNo = trim((string)($filters['customer_no'] ?? ''));
        if ($customerNo !== '') {
            $query->where('c.customer_no', 'like', '%' . $customerNo . '%');
        }
        $customerName = trim((string)($filters['customer_name'] ?? ''));
        if ($customerName !== '') {
            $query->where('c.name_zh', 'like', '%' . $customerName . '%');
        }
        $methodCode = trim((string)($filters['follow_method_code'] ?? ''));
        if ($methodCode !== '') {
            $query->where('log.follow_method_code', $methodCode);
        }
        $ids = $this->normalizeIds((array)($filters['ids'] ?? []));
        if ($ids !== []) {
            $query->whereIn('log.id', $ids);
        }

        return $query;
    }

    private function selectColumns(): array
    {
        return [
            'log.id',
            'log.customer_id',
            'log.follow_method_code',
            'log.follow_at',
            'log.content',
            'log.created_at',
            'log.updated_at',
            'c.customer_no',
            'c.name_zh as customer_name',
            'created_user.nickname as created_user_nickname',
            'created_user.username as created_user_username',
            'updated_user.nickname as updated_user_nickname',
            'updated_user.username as updated_user_username',
        ];
    }

    private function formatRow(array $row, array $methodMap): array
    {
        $nickname = trim((string)($row['created_user_nickname'] ?? ''));
        $username = trim((string)($row['created_user_username'] ?? ''));
        $createdByName = $nickname !== '' ? $nickname : ($username !== '' ? $username : '无');
        $updatedNickname = trim((string)($row['updated_user_nickname'] ?? ''));
        $updatedUsername = trim((string)($row['updated_user_username'] ?? ''));
        $updatedByName = $updatedNickname !== ''
            ? $updatedNickname
            : ($updatedUsername !== '' ? $updatedUsername : $createdByName);
        $methodCode = trim((string)($row['follow_method_code'] ?? ''));

        return [
            'id' => (int)($row['id'] ?? 0),
            'customer_id' => (int)($row['customer_id'] ?? 0),
            'customer_no' => (string)($row['customer_no'] ?? ''),
            'customer_name' => (string)($row['customer_name'] ?? ''),
            'follow_method_code' => $methodCode,
            'follow_method_name' => $methodMap[$methodCode] ?? $methodCode,
            'follow_at' => (string)($row['follow_at'] ?? ''),
            'content' => (string)($row['content'] ?? ''),
            'created_by_name' => $createdByName,
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_by_name' => $updatedByName,
            'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
        ];
    }

    private function followMethodMap(): array
    {
        $map = [];
        foreach ($this->followMethodOptions() as $option) {
            $map[(string)($option['value'] ?? '')] = (string)($option['label'] ?? '');
        }

        return $map;
    }

    private function syncCustomerLastFollowAt(int $customerId): void
    {
        $query = CustomerFollowLog::query();
        TenantScope::apply($query);
        $lastFollowAt = $query->where('customer_id', $customerId)->max('follow_at');
        Customer::queryNotDeleted()->where('id', $customerId)->update([
            'last_follow_at' => $lastFollowAt ?: null,
        ]);
    }

    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
    }

    private function normalizeDate(string $value): string
    {
        $date = trim($value);
        $timestamp = $date === '' ? false : strtotime($date);
        if ($timestamp === false) {
            throw new BusinessException('实际跟踪日期格式不正确');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }
}
