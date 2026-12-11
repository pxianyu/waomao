<?php

declare(strict_types=1);

namespace app\merchant\model;

use Illuminate\Database\Eloquent\Builder;
use app\model\BaseModel;
use app\merchant\support\TenantScope;

class Warehouse extends BaseModel
{
    protected $table = 'warehouses';

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('warehouses as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryEnabled(?string $alias = null): Builder
    {
        if ($alias !== null && $alias !== '') {
            return static::queryNotDeleted($alias)->where($alias . '.status', 1);
        }

        return static::queryNotDeleted()->where('status', 1);
    }

    public static function enabledOptions(bool $withWarehouseNo = false, string $preferredName = ''): array
    {
        $options = static::queryEnabled()
            ->orderBy('id')
            ->get(['id', 'warehouse_no', 'name'])
            ->map(static function (self $warehouse) use ($withWarehouseNo): array {
                $name = (string)$warehouse->name;
                $label = $withWarehouseNo
                    ? trim((string)$warehouse->warehouse_no . ' ' . $name)
                    : $name;

                return ['value' => (int)$warehouse->id, 'label' => $label];
            })
            ->values()
            ->toArray();

        if ($preferredName !== '') {
            usort($options, static function (array $left, array $right) use ($preferredName): int {
                $leftRank = $left['label'] === $preferredName ? 0 : 1;
                $rightRank = $right['label'] === $preferredName ? 0 : 1;
                return $leftRank !== $rightRank
                    ? $leftRank <=> $rightRank
                    : (int)($left['value'] ?? 0) <=> (int)($right['value'] ?? 0);
            });
        }

        return $options;
    }

    public static function queryList(): Builder
    {
        $query = static::query()
            ->from('warehouses as w')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'w.created_by')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'w.updated_by')
            ->whereNull('w.deleted_at')
            ->select([
                'w.id',
                'w.warehouse_no',
                'w.name',
                'w.contact_name',
                'w.phone',
                'w.zip_code',
                'w.address',
                'w.remark',
                'w.created_at',
                'w.updated_at',
                'created_user.nickname as created_by_name',
                'created_user.username as created_by_username',
                'updated_user.nickname as updated_by_name',
                'updated_user.username as updated_by_username',
            ]);
        TenantScope::apply($query, 'w.tenant_id');

        return $query;
    }

    public static function applyListFilters(Builder $query, array $filters): void
    {
        static::applyLikeFilter($query, 'w.warehouse_no', (string)($filters['bianhao'] ?? ''));
        static::applyLikeFilter($query, 'w.name', (string)($filters['name'] ?? ''));
        static::applyLikeFilter($query, 'w.contact_name', (string)($filters['lxr'] ?? ''));
        static::applyLikeFilter($query, 'w.phone', (string)($filters['tel'] ?? ''));
        static::applyLikeFilter($query, 'w.zip_code', (string)($filters['youbian'] ?? ''));
        static::applyLikeFilter($query, 'w.address', (string)($filters['address'] ?? ''));
        static::applyLikeFilter($query, 'w.remark', (string)($filters['beizhu'] ?? ''));
    }

    public static function normalizeListRow(array $row): array
    {
        $row['created_by_name'] = static::displayName(
            (string)($row['created_by_name'] ?? ''),
            (string)($row['created_by_username'] ?? ''),
            '管理员'
        );
        $row['updated_by_name'] = static::displayName(
            (string)($row['updated_by_name'] ?? ''),
            (string)($row['updated_by_username'] ?? ''),
            $row['created_by_name']
        );

        return $row;
    }

    public static function resolveListSortBy(?string $sortBy): string
    {
        $allowed = [
            'id' => 'w.id',
            'warehouse_no' => 'w.warehouse_no',
            'name' => 'w.name',
            'contact_name' => 'w.contact_name',
            'phone' => 'w.phone',
            'zip_code' => 'w.zip_code',
            'address' => 'w.address',
            'remark' => 'w.remark',
            'created_by_name' => 'created_user.nickname',
            'created_at' => 'w.created_at',
            'updated_by_name' => 'updated_user.nickname',
            'updated_at' => 'w.updated_at',
        ];

        $key = trim((string)$sortBy);
        return $allowed[$key] ?? 'w.id';
    }

    public static function displayName(string $nickname, string $username, string $fallback = ''): string
    {
        $nickname = trim($nickname);
        if ($nickname !== '') {
            return $nickname;
        }

        $username = trim($username);
        if ($username !== '') {
            return $username;
        }

        return trim($fallback);
    }

    private static function applyLikeFilter(Builder $query, string $column, string $value): void
    {
        $value = trim($value);
        if ($value === '') {
            return;
        }

        $query->where($column, 'like', '%' . $value . '%');
    }
}
