<?php

declare(strict_types=1);

namespace app\merchant\service\order;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\PurchaseOrderFollowLog;
use app\merchant\model\SalesOrderFollowLog;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\system\DataScopeService;
use app\merchant\support\TenantScope;

final class OrderFollowRecordService
{
    /** 通用跟进记录入口里的销售订单类型。 */
    public const string SALES = 'sales';
    /** 通用跟进记录入口里的采购订单类型。 */
    public const string PURCHASE = 'purchase';

    public function meta(string $domain): array
    {
        $config = $this->config($domain);

        return ['title' => $config['title'], 'orderLabel' => $config['order_label']];
    }

    public function page(string $domain, PaginationDTO $pageQuery, string $orderNo, int $currentUserId): array
    {
        $query = $this->visibleQuery($domain, $currentUserId, ['order_no' => $orderNo]);
        $total = (int)(clone $query)->count('log.id');
        $items = $query
            ->orderByDesc('log.follow_at')
            ->orderByDesc('log.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get($this->selectColumns($this->config($domain)))
            ->map(fn ($log): array => $this->formatRow($log->toArray()))
            ->all();

        return ['items' => $items, 'total' => $total];
    }

    public function detail(string $domain, int $id, int $currentUserId): array
    {
        return $this->visibleRow($domain, $id, $currentUserId);
    }

    public function update(string $domain, array $payload, int $currentUserId): array
    {
        $id = (int)($payload['id'] ?? 0);
        $this->visibleRow($domain, $id, $currentUserId);
        $followAt = $this->normalizeDate((string)($payload['follow_at'] ?? ''));
        $content = trim((string)($payload['content'] ?? ''));
        if ($content === '') {
            throw new BusinessException('跟踪详情不能为空');
        }

        $config = $this->config($domain);
        $model = $config['log_model'];
        $query = $model::query();
        TenantScope::apply($query);
        $query->where('id', $id)->update([
            'follow_at' => $followAt,
            'content' => $content,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_at' => $model::nowString(),
        ]);

        return $this->visibleRow($domain, $id, $currentUserId);
    }

    public function delete(string $domain, array $ids, int $currentUserId): int
    {
        $ids = $this->normalizeIds($ids);
        if ($ids === []) {
            throw new BusinessException('请选择要删除的跟踪记录');
        }

        $visibleIds = $this->visibleQuery($domain, $currentUserId, ['ids' => $ids])
            ->pluck('log.id')
            ->map('intval')
            ->all();
        sort($ids);
        sort($visibleIds);
        if ($ids !== $visibleIds) {
            throw new BusinessException('跟踪记录不存在或无权操作', 403);
        }

        $config = $this->config($domain);
        $model = $config['log_model'];
        $query = $model::query();
        TenantScope::apply($query);

        return $query->whereIn('id', $ids)->delete();
    }

    private function visibleRow(string $domain, int $id, int $currentUserId): array
    {
        if ($id <= 0) {
            throw new BusinessException('跟踪记录不存在');
        }
        $row = $this->visibleQuery($domain, $currentUserId, ['ids' => [$id]])
            ->first($this->selectColumns($this->config($domain)));
        if ($row === null) {
            throw new BusinessException('跟踪记录不存在或无权操作', 403);
        }

        return $this->formatRow($row->toArray());
    }

    private function visibleQuery(string $domain, int $currentUserId, array $filters)
    {
        $config = $this->config($domain);
        $model = $config['log_model'];
        $tenantId = TenantScope::currentTenantId();
        $query = $model::query()->from($config['log_table'] . ' as log')
            ->join($config['order_table'] . ' as orders', 'orders.id', '=', 'log.' . $config['order_id_column'])
            ->leftJoin('users as created_user', function ($join) use ($tenantId): void {
                $join->on('created_user.id', '=', 'log.created_by')
                    ->where('created_user.tenant_id', '=', $tenantId);
            })
            ->leftJoin('users as updated_user', function ($join) use ($tenantId): void {
                $join->on('updated_user.id', '=', 'log.updated_by')
                    ->where('updated_user.tenant_id', '=', $tenantId);
            })
            ->whereNull('orders.deleted_at');
        TenantScope::apply($query, 'log.tenant_id');
        TenantScope::apply($query, 'orders.tenant_id');
        DataScopeFilter::apply(
            $query,
            (new DataScopeService())->resolveAllowedUserIds($currentUserId, $config['page_mark']),
            'orders.owner_user_id'
        );

        $orderNo = trim((string)($filters['order_no'] ?? ''));
        if ($orderNo !== '') {
            $query->where('orders.' . $config['order_no_column'], 'like', '%' . $orderNo . '%');
        }
        $ids = $this->normalizeIds((array)($filters['ids'] ?? []));
        if ($ids !== []) {
            $query->whereIn('log.id', $ids);
        }

        return $query;
    }

    private function selectColumns(array $config): array
    {
        return [
            'log.id',
            'log.follow_at',
            'log.content',
            'log.created_at',
            'log.updated_at',
            'orders.id as order_id',
            'orders.' . $config['order_no_column'] . ' as order_no',
            'created_user.nickname as created_user_nickname',
            'created_user.username as created_user_username',
            'updated_user.nickname as updated_user_nickname',
            'updated_user.username as updated_user_username',
        ];
    }

    private function formatRow(array $row): array
    {
        $createdBy = $this->displayName($row, 'created_user', '管理员');
        $updatedBy = $this->displayName($row, 'updated_user', $createdBy);

        return [
            'id' => (int)($row['id'] ?? 0),
            'order_id' => (int)($row['order_id'] ?? 0),
            'order_no' => (string)($row['order_no'] ?? ''),
            'follow_at' => (string)($row['follow_at'] ?? ''),
            'content' => $this->plainContent((string)($row['content'] ?? '')),
            'created_by_name' => $createdBy,
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_by_name' => $updatedBy,
            'updated_at' => (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
        ];
    }

    private function displayName(array $row, string $prefix, string $fallback): string
    {
        $nickname = trim((string)($row[$prefix . '_nickname'] ?? ''));
        $username = trim((string)($row[$prefix . '_username'] ?? ''));

        return $nickname !== '' ? $nickname : ($username !== '' ? $username : $fallback);
    }

    private function plainContent(string $content): string
    {
        $text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $content) ?? $content;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\R{3,}/u', "\n\n", $text) ?? $text);
    }

    private function normalizeDate(string $value): string
    {
        $timestamp = strtotime(trim($value));
        if ($timestamp === false) {
            throw new BusinessException('实际跟踪日期格式不正确');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }

    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
    }

    private function config(string $domain): array
    {
        return match ($domain) {
            self::SALES => [
                'title' => '销售订单跟踪记录',
                'order_label' => '销售订单编号',
                'page_mark' => 'waimao.source.yw_xiaoshoudingdan_genzongjilu',
                'log_model' => SalesOrderFollowLog::class,
                'log_table' => 'sales_order_follow_logs',
                'order_table' => 'sales_orders',
                'order_id_column' => 'sales_order_id',
                'order_no_column' => 'sales_no',
            ],
            self::PURCHASE => [
                'title' => '采购订单跟踪记录',
                'order_label' => '采购订单编号',
                'page_mark' => 'waimao.source.yw_caigoudingdan_genzongjilu',
                'log_model' => PurchaseOrderFollowLog::class,
                'log_table' => 'purchase_order_follow_logs',
                'order_table' => 'purchase_orders',
                'order_id_column' => 'purchase_order_id',
                'order_no_column' => 'purchase_no',
            ],
            default => throw new BusinessException('跟踪记录类型不存在'),
        };
    }
}
