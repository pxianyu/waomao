<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\TenantScope;
use support\Db;

class User extends BaseModel
{
    protected $table = 'users';

    protected $hidden = ['password'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id');
    }

    public function commissionRules(): HasMany
    {
        return $this->hasMany(ProductCommissionRule::class, 'user_id');
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('users as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }
        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryListWithRelations(): Builder
    {
        return static::queryNotDeleted('u')
            ->leftJoin('departments as d', 'd.id', '=', 'u.department_id')
            ->leftJoin('user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->leftJoin('roles as r', 'r.id', '=', 'ur.role_id')
            ->groupBy('u.id', 'u.username', 'u.nickname', 'u.mobile', 'u.email', 'u.status', 'u.created_at', 'u.updated_at', 'd.name', 'u.ext')
            ->select([
                'u.id', 'u.username', 'u.nickname', 'u.mobile', 'u.email', 'u.status', 'u.created_at', 'u.updated_at', 'u.ext',
                'd.name as department_name',
                Db::raw("GROUP_CONCAT(DISTINCT r.name ORDER BY r.id SEPARATOR ',') as role_names"),
            ]);
    }

    public static function findNotDeleted(int $id): ?self
    {
        if ($id <= 0) {
            return null;
        }
        return static::queryNotDeleted()->where('id', $id)->first();
    }

    public static function labelMap(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $labels = [];
        $rows = static::queryNotDeleted('u')
            ->whereIn('u.id', $ids)
            ->get(['u.id', 'u.nickname', 'u.username']);
        foreach ($rows as $row) {
            $nickname = trim((string)($row->nickname ?? ''));
            $labels[(int)$row->id] = $nickname !== '' ? $nickname : (string)($row->username ?? '');
        }

        return $labels;
    }

    public static function softDeleteByIds(array $ids, string $now): int
    {
        if ($ids === []) {
            return 0;
        }
        $query = static::query()->whereIn('id', $ids);
        TenantScopeFilter::apply($query);
        return $query->update([
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function merchantId(): int
    {
        $attributes = $this->getAttributes();
        foreach (['merchant_id', 'merchantId', 'uniacid', 'tenant_id', 'tenantId'] as $field) {
            $value = $attributes[$field] ?? null;
            if (is_int($value) && $value > 0) {
                return $value;
            }
            if (is_string($value) && preg_match('/^[1-9]\d*$/', trim($value)) === 1) {
                return (int)$value;
            }
        }

        $ext = $attributes['ext'] ?? null;
        if (!is_string($ext) || trim($ext) === '') {
            return 0;
        }

        $data = json_decode($ext, true);
        if (!is_array($data)) {
            return 0;
        }

        foreach (['merchant_id', 'merchantId', 'uniacid', 'tenant_id', 'tenantId'] as $field) {
            $value = $data[$field] ?? null;
            if (is_int($value) && $value > 0) {
                return $value;
            }
            if (is_string($value) && preg_match('/^[1-9]\d*$/', trim($value)) === 1) {
                return (int)$value;
            }
        }

        return 0;
    }

    public function getStatusTextAttribute(): string
    {
        return (int)$this->status === 1 ? '是' : '否';
    }
}
