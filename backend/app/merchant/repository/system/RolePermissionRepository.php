<?php

declare(strict_types=1);

namespace app\merchant\repository\system;

use app\model\Permission;
use app\merchant\model\RolePermission;
use app\repository\BaseRepository;
use app\merchant\repository\support\TenantScopeFilter;

class RolePermissionRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return RolePermission::class;
    }

    public function permissionIdsByRole(int $roleId): array
    {
        return $this->query()->where('role_id', $roleId)->pluck('permission_id')->toArray();
    }

    public function permissionMarksByRole(int $roleId): array
    {
        if ($roleId <= 0) {
            return [];
        }

        $permissionIds = $this->permissionIdsByRole($roleId);
        if ($permissionIds === []) {
            return [];
        }

        return Permission::query()
            ->whereIn('id', array_values(array_unique(array_map('intval', $permissionIds))))
            ->pluck('action_code')
            ->map(static fn ($code): string => trim((string)$code))
            ->filter(static fn (string $code): bool => $code !== '')
            ->values()
            ->toArray();
    }

    public function replaceRolePermissions(int $roleId, array $permissionIds): void
    {
        $this->query()->where('role_id', $roleId)->delete();

        $now = RolePermission::nowString();
        $rows = array_map(static fn (int $permissionId): array => [
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
        ], $permissionIds);

        if ($rows !== []) {
            $this->query()->insert(TenantScopeFilter::fillRows($rows));
        }
    }

    public function replaceRolePermissionMarks(int $roleId, array $permissionMarks, array $permissionCatalog): void
    {
        $catalogMarks = $this->cleanMarks((array)($permissionCatalog['permissions'] ?? []));
        $allowedMarks = array_values(array_intersect(
            $this->cleanMarks($permissionMarks),
            $catalogMarks
        ));
        $permissionIds = $this->ensurePermissions($allowedMarks, $permissionCatalog);
        $managedPermissionIds = $this->ensurePermissions($catalogMarks, $permissionCatalog);
        $this->replaceScopedRolePermissions($roleId, $permissionIds, $managedPermissionIds);
    }

    private function replaceScopedRolePermissions(int $roleId, array $permissionIds, array $managedPermissionIds): void
    {
        if ($managedPermissionIds === []) {
            return;
        }

        $this->query()
            ->where('role_id', $roleId)
            ->whereIn('permission_id', $managedPermissionIds)
            ->delete();

        if ($permissionIds === []) {
            return;
        }

        $now = RolePermission::nowString();
        $rows = array_map(static fn (int $permissionId): array => [
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
        ], $permissionIds);

        $this->query()->insert(TenantScopeFilter::fillRows($rows));
    }

    private function cleanMarks(array $permissionMarks): array
    {
        $marks = [];
        foreach ($permissionMarks as $mark) {
            $mark = trim((string)$mark);
            if ($mark !== '') {
                $marks[] = $mark;
            }
        }

        return array_values(array_unique($marks));
    }

    private function ensurePermissions(array $marks, array $permissionCatalog): array
    {
        if ($marks === []) {
            return [];
        }

        $definitions = $this->permissionDefinitions($permissionCatalog);
        $existing = Permission::query()
            ->whereIn('action_code', $marks)
            ->pluck('id', 'action_code')
            ->mapWithKeys(static fn ($id, $code): array => [(string)$code => (int)$id])
            ->toArray();

        $missingMarks = array_values(array_diff($marks, array_keys($existing)));
        if ($missingMarks !== []) {
            $now = Permission::nowString();
            $rows = array_map(function (string $mark) use ($definitions, $now): array {
                $definition = $definitions[$mark] ?? ['module' => 'Vue 后台', 'action_name' => $mark];
                return [
                    'module' => $definition['module'],
                    'action_code' => $mark,
                    'action_name' => $definition['action_name'],
                    'menu_id' => null,
                    'http_method' => null,
                    'route_path' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }, $missingMarks);
            Permission::query()->insertOrIgnore($rows);

            $existing += Permission::query()
                ->whereIn('action_code', $missingMarks)
                ->pluck('id', 'action_code')
                ->mapWithKeys(static fn ($id, $code): array => [(string)$code => (int)$id])
                ->toArray();
        }

        if (array_diff($marks, array_keys($existing)) !== []) {
            throw new \RuntimeException('Permission catalog synchronization failed.');
        }

        return array_values(array_filter(array_map(
            static fn (string $mark): int => (int)($existing[$mark] ?? 0),
            $marks
        ), static fn (int $id): bool => $id > 0));
    }

    private function permissionDefinitions(array $permissionCatalog): array
    {
        $definitions = [];

        foreach ((array)($permissionCatalog['pages'] ?? []) as $page) {
            if (!is_array($page)) {
                continue;
            }

            $mark = trim((string)($page['authMark'] ?? ''));
            if ($mark === '') {
                continue;
            }

            $definitions[$mark] = [
                'module' => '页面',
                'action_name' => trim((string)($page['title'] ?? $mark)),
            ];
        }

        foreach ((array)($permissionCatalog['actions'] ?? []) as $action) {
            if (!is_array($action)) {
                continue;
            }

            $mark = trim((string)($action['authMark'] ?? ''));
            if ($mark === '') {
                continue;
            }

            $definitions[$mark] = [
                'module' => trim((string)($action['pageAuthMark'] ?? 'Vue 后台')),
                'action_name' => trim((string)($action['title'] ?? $mark)),
            ];
        }

        return $definitions;
    }
}
