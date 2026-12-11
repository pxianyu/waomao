<?php

declare(strict_types=1);

namespace app\merchant\repository\system;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\repository\BaseRepository;
use app\merchant\model\Role;
use app\merchant\model\User;
use app\merchant\model\UserRole;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class RoleRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return Role::class;
    }

    public function list(): array
    {
        return $this->query()
            ->whereNull('deleted_at')
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'data_scope', 'status'])
            ->toArray();
    }

    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $query = $this->query()->whereNull('deleted_at');

        $roleName = trim((string)($filters['roleName'] ?? ''));
        if ($roleName !== '') {
            $query->where('name', 'like', "%{$roleName}%");
        }

        $roleCode = trim((string)($filters['roleCode'] ?? ''));
        if ($roleCode !== '') {
            $query->where('code', 'like', "%{$roleCode}%");
        }

        if (array_key_exists('enabled', $filters) && $filters['enabled'] !== '' && $filters['enabled'] !== null) {
            $enabled = filter_var($filters['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($enabled !== null) {
                $query->where('status', $enabled ? 1 : 0);
            }
        }

        $description = trim((string)($filters['description'] ?? ''));
        if ($description !== '') {
            $query->where('ext', 'like', "%{$description}%");
        }

        $startTime = trim((string)($filters['startTime'] ?? ''));
        if ($startTime !== '') {
            $query->where('created_at', '>=', $startTime . ' 00:00:00');
        }

        $endTime = trim((string)($filters['endTime'] ?? ''));
        if ($endTime !== '') {
            $query->where('created_at', '<=', $endTime . ' 23:59:59');
        }

        $total = (int)(clone $query)->count();
        $rows = $query->orderBy($this->sortColumn($pageQuery->sortBy), $pageQuery->sortOrder)
            ->orderBy('id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'name', 'code', 'data_scope', 'status', 'created_at', 'updated_at', 'ext'])
            ->toArray();

        return [
            'items' => array_map(fn (array $row): array => $this->formatApiRow($row), $rows),
            'total' => $total,
        ];
    }

    public function saveFromApi(array $payload, string $operator): int
    {
        $id = (int)($payload['roleId'] ?? 0);
        $model = $id > 0 ? $this->query()->where('id', $id)->whereNull('deleted_at')->first() : null;
        $ext = $this->decodeExt($model?->ext ?? null);
        $ext['beizhu'] = trim((string)($payload['description'] ?? ''));
        $ext['update_user'] = $operator;
        if ($model === null) {
            $ext['create_user'] = $operator;
        }

        $now = Role::nowString();
        $data = [
            'name' => trim((string)$payload['roleName']),
            'code' => trim((string)$payload['roleCode']),
            'data_scope' => (string)($payload['dataScope'] ?? $model?->data_scope ?? 'SELF'),
            'sort' => (int)($model?->sort ?? $this->nextSort()),
            'status' => !empty($payload['enabled']) ? 1 : 0,
            'ext' => json_encode($ext, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];

        if ($model === null) {
            $data['created_at'] = $now;
            return (int)$this->query()->insertGetId(TenantScopeFilter::fill($data));
        }

        $model->fill($data)->save();
        return (int)$model->id;
    }

    public function existsCode(string $code, int $excludeId = 0): bool
    {
        $query = $this->query()
            ->whereNull('deleted_at')
            ->where('code', $code);
        if ($excludeId > 0) {
            $query->where('id', '<>', $excludeId);
        }

        return $query->exists();
    }

    public function updateDataScope(int $id, string $scope, string $operator): void
    {
        $this->query()->whereKey($id)->whereNull('deleted_at')->update([
            'data_scope' => $scope,
            'ext->update_user' => $operator,
            'updated_at' => Role::nowString(),
        ]);
    }

    public function deleteByIds(array $ids): bool
    {
        $cleanIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $ids
        ), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return true;
        }

        return (bool)Db::connection()->transaction(function () use ($cleanIds): bool {
            $this->query()
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->pluck('id');

            $remaining = (int)$this->query()
                ->whereNull('deleted_at')
                ->whereNotIn('id', $cleanIds)
                ->count();
            if ($remaining < 1) {
                return false;
            }

            $activeUserIds = User::queryNotDeleted()->pluck('id')->all();
            if ($activeUserIds !== []) {
                $userRoleQuery = UserRole::query()
                    ->whereIn('role_id', $cleanIds)
                    ->whereIn('user_id', $activeUserIds);
                TenantScopeFilter::apply($userRoleQuery);
            }
            if ($activeUserIds !== [] && $userRoleQuery->exists()) {
                throw new BusinessException('角色仍被用户使用，不能删除');
            }

            $now = Role::nowString();
            $this->query()
                ->whereIn('id', $cleanIds)
                ->whereNull('deleted_at')
                ->update(['deleted_at' => $now, 'updated_at' => $now]);

            return true;
        });
    }

    public function existsActive(int $roleId): bool
    {
        return $this->query()
            ->where('id', $roleId)
            ->whereNull('deleted_at')
            ->where('status', 1)
            ->exists();
    }

    public function codeById(int $roleId): string
    {
        return (string)($this->query()
            ->where('id', $roleId)
            ->whereNull('deleted_at')
            ->value('code') ?? '');
    }

    public function formatApiRow(array $row): array
    {
        $ext = $this->decodeExt($row['ext'] ?? null);

        return [
            'roleId' => (int)$row['id'],
            'roleName' => (string)($row['name'] ?? ''),
            'roleCode' => (string)($row['code'] ?? ''),
            'description' => (string)($ext['beizhu'] ?? ''),
            'dataScope' => strtoupper(trim((string)($row['data_scope'] ?? 'SELF'))),
            'enabled' => (int)($row['status'] ?? 0) === 1,
            'createTime' => (string)($row['created_at'] ?? ''),
        ];
    }

    public function decodeExt(mixed $ext): array
    {
        if (!is_string($ext) || $ext === '') {
            return [];
        }

        $data = json_decode($ext, true);
        return is_array($data) ? $data : [];
    }

    public function nextSort(): int
    {
        return (int)$this->query()->whereNull('deleted_at')->max('sort') + 10;
    }

    private function sortColumn(?string $sortBy): string
    {
        return match ($sortBy) {
            'roleId' => 'id',
            'roleName' => 'name',
            'roleCode' => 'code',
            'enabled' => 'status',
            'createTime' => 'created_at',
            default => 'sort',
        };
    }
}
