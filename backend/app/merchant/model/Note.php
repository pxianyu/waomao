<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class Note extends BaseModel
{
    protected $table = 'notes';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getVisibilityTextAttribute(): string
    {
        return ((int)($this->pinned ?? 0) === 1) ? '公开' : '仅自己可见';
    }

    public static function queryNotDeleted(): Builder
    {
        $query = static::query();
        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryVisibleForUser(int $userId): Builder
    {
        $query = static::queryNotDeleted();
        if ($userId <= 0) {
            return $query->where('pinned', 1);
        }
        if (static::isSuperUser($userId)) {
            return $query;
        }
        return $query->where(function (Builder $builder) use ($userId): void {
            $builder->where('pinned', 1)->orWhere('user_id', $userId);
        });
    }

    private static function isSuperUser(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return (int) User::queryNotDeleted('u')->where('u.id', $userId)->value('u.is_super') === 1;
    }

    public static function queryVisibleWithFilters(int $userId, string $titleKeyword = '', string $contentKeyword = ''): Builder
    {
        $query = static::queryVisibleForUser($userId);
        $title = trim($titleKeyword);
        if ($title !== '') {
            $query->where('title', 'like', '%' . $title . '%');
        }
        $content = trim($contentKeyword);
        if ($content !== '') {
            $query->where('content', 'like', '%' . $content . '%');
        }
        return $query;
    }

    public static function queryManageableByUser(int $userId): Builder
    {
        $query = static::queryNotDeleted();
        if ($userId <= 0) {
            return $query->whereRaw('1 = 0');
        }
        if (static::isSuperUser($userId)) {
            return $query;
        }
        return $query->where('user_id', $userId);
    }

    public static function mapPublicInput(string $value): int
    {
        return in_array(trim($value), ['1', 'true', '公开'], true) ? 1 : 0;
    }
}
