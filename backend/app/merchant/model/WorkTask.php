<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class WorkTask extends BaseModel
{
    protected $table = 'work_tasks';

    /** 员工任务进入待处理列表的状态。 */
    public const string STATUS_TODO = 'TODO';
    /** 员工已经开始处理任务的状态。 */
    public const string STATUS_DOING = 'DOING';
    /** 员工完成任务的状态。 */
    public const string STATUS_DONE = 'DONE';
    /** 无需继续处理的关闭任务状态。 */
    public const string STATUS_CLOSED = 'CLOSED';

    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function assignUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assign_user_id');
    }

    public function getStatusTextAttribute(): string
    {
        return self::legacyStatusText((string)($this->status ?? ''));
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('work_tasks as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryTaskList(?array $allowedUserIds = null): Builder
    {
        $query = static::queryNotDeleted();
        $query->whereIn('status', [self::STATUS_TODO, self::STATUS_DOING, self::STATUS_DONE]);
        static::applyDataScope($query, $allowedUserIds);
        return $query;
    }

    public static function queryScheduleList(?array $allowedUserIds = null, ?string $startDate = null, ?string $endDate = null): Builder
    {
        $query = static::queryNotDeleted()->where('status', self::STATUS_CLOSED)->whereNotNull('due_at');
        static::applyDataScope($query, $allowedUserIds);
        if ($startDate !== null && $startDate !== '') {
            $query->whereDate('due_at', '>=', $startDate);
        }
        if ($endDate !== null && $endDate !== '') {
            $query->whereDate('due_at', '<=', $endDate);
        }
        return $query;
    }

    public static function mapLegacyFollowStatus(string $value): string
    {
        $normalized = trim($value);
        if ($normalized === '是' || strtolower($normalized) === 'done') {
            return self::STATUS_DONE;
        }
        if ($normalized === '否' || strtolower($normalized) === 'todo') {
            return self::STATUS_TODO;
        }
        return self::STATUS_DOING;
    }

    public static function legacyStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            self::STATUS_DONE => '是',
            self::STATUS_TODO => '否',
            default => '进行中',
        };
    }

    public static function legacyStatusIcon(string $status): string
    {
        return match (strtoupper(trim($status))) {
            self::STATUS_DONE => '',
            self::STATUS_TODO => '',
            default => '',
        };
    }

    private static function applyDataScope(Builder $query, ?array $allowedUserIds): void
    {
        if ($allowedUserIds === null) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $allowedUserIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            $query->whereRaw('1 = 0');
            return;
        }
        $query->where(function (Builder $builder) use ($ids): void {
            $builder->whereIn('owner_user_id', $ids)->orWhereIn('assign_user_id', $ids);
        });
    }
}
