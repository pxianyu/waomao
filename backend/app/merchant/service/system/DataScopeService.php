<?php

declare(strict_types=1);

namespace app\merchant\service\system;

use app\merchant\model\Department;
use app\merchant\model\Permission;
use app\merchant\model\Role;
use app\merchant\model\RolePermission;
use app\merchant\model\User;
use app\merchant\model\UserRole;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;

class DataScopeService
{
    /** 仅允许查看本人负责的记录。 */
    private const string SCOPE_SELF = 'SELF';
    /** 允许查看所属部门负责的记录。 */
    private const string SCOPE_DEPT = 'DEPT';
    /** 允许查看所属部门及下级部门的记录。 */
    private const string SCOPE_DEPT_AND_CHILD = 'DEPT_AND_CHILD';
    /** 允许查看当前租户内全部授权记录。 */
    private const string SCOPE_ALL = 'ALL';

    /** @var array<string,int> */
    private const array SCOPE_LEVEL = [
        self::SCOPE_SELF => 1,
        self::SCOPE_DEPT => 2,
        self::SCOPE_DEPT_AND_CHILD => 3,
        self::SCOPE_ALL => 4,
    ];

    public function resolve(int $currentUserId, ?string $pageMark = null): array
    {
        $user = $this->userRow($currentUserId);
        if ($user === null) {
            return ['scope' => self::SCOPE_SELF, 'allowed_user_ids' => $this->normalizeUserIds([], $currentUserId)];
        }
        if ((int)$user['is_super'] === 1) {
            return ['scope' => self::SCOPE_ALL, 'allowed_user_ids' => null];
        }

        $scope = $this->resolveScopeCode($currentUserId, $pageMark);
        if ($scope === self::SCOPE_ALL) {
            return ['scope' => self::SCOPE_ALL, 'allowed_user_ids' => null];
        }
        if ($scope === self::SCOPE_SELF) {
            return ['scope' => self::SCOPE_SELF, 'allowed_user_ids' => $this->normalizeUserIds([], $currentUserId)];
        }

        $departmentId = (int)($user['department_id'] ?? 0);
        if ($departmentId <= 0) {
            return ['scope' => self::SCOPE_SELF, 'allowed_user_ids' => $this->normalizeUserIds([], $currentUserId)];
        }
        $withChildren = $scope === self::SCOPE_DEPT_AND_CHILD;
        $allowedUserIds = $this->departmentUserIds($departmentId, $withChildren, $currentUserId);
        return ['scope' => $scope, 'allowed_user_ids' => $allowedUserIds];
    }

    public function resolveAllowedUserIds(int $currentUserId, ?string $pageMark = null): ?array
    {
        $result = $this->resolve($currentUserId, $pageMark);
        return $result['allowed_user_ids'];
    }

    private function userRow(int $currentUserId): ?array
    {
        if ($currentUserId <= 0) {
            return null;
        }
        $model = User::queryNotDeleted()
            ->where('id', $currentUserId)
            ->first(['id', 'department_id', 'is_super']);

        return $model === null ? null : $model->toArray();
    }

    private function resolveScopeCode(int $currentUserId, ?string $pageMark = null): string
    {
        if ($currentUserId <= 0) {
            return self::SCOPE_SELF;
        }

        $pageMark = trim((string)$pageMark);
        if ($pageMark !== '') {
            $permissionScope = $this->resolveScopeCodeFromPermissions(
                $this->permissionMarksForUser($currentUserId),
                $pageMark
            );
            if ($permissionScope !== null) {
                return $permissionScope;
            }
        }

        $userRoleQuery = UserRole::query()->where('user_id', $currentUserId);
        TenantScopeFilter::apply($userRoleQuery);
        $roleIds = $userRoleQuery->pluck('role_id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();
        if ($roleIds === []) {
            return self::SCOPE_SELF;
        }

        $scopes = Role::queryNotDeleted()
            ->whereIn('id', $roleIds)
            ->where('status', 1)
            ->pluck('data_scope')
            ->map(static fn ($scope): string => strtoupper(trim((string)$scope)))
            ->toArray();

        return $this->maxScope($scopes);
    }

    private function resolveScopeCodeFromPermissions(array $permissions, string $pageMark): ?string
    {
        if (in_array('*', $permissions, true)) {
            return self::SCOPE_ALL;
        }

        if (in_array($pageMark . '.data_scope_child', $permissions, true)) {
            return self::SCOPE_DEPT_AND_CHILD;
        }

        if (in_array($pageMark . '.data_scope_self', $permissions, true)) {
            return self::SCOPE_SELF;
        }

        return null;
    }

    private function permissionMarksForUser(int $currentUserId): array
    {
        $contextPermissions = CurrentUserContext::permissions();
        if ($contextPermissions !== [] && CurrentUserContext::userId() === $currentUserId) {
            return $this->normalizePermissionMarks($contextPermissions);
        }

        $userRoleQuery = UserRole::query()->where('user_id', $currentUserId);
        TenantScopeFilter::apply($userRoleQuery);
        $roleIds = $userRoleQuery->pluck('role_id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();
        if ($roleIds === []) {
            return [];
        }

        $rolePermissionQuery = RolePermission::query()->whereIn('role_id', $roleIds);
        TenantScopeFilter::apply($rolePermissionQuery);
        $permissionIds = $rolePermissionQuery->pluck('permission_id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();
        if ($permissionIds === []) {
            return [];
        }

        $marks = Permission::query()
            ->whereIn('id', array_values(array_unique($permissionIds)))
            ->pluck('action_code')
            ->toArray();

        return $this->normalizePermissionMarks($marks);
    }

    private function normalizePermissionMarks(array $permissions): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn ($permission): string => trim((string)$permission), $permissions),
            static fn (string $permission): bool => $permission !== ''
        )));
    }

    private function maxScope(array $scopes): string
    {
        $maxLevel = 0;
        $scopeCode = self::SCOPE_SELF;
        foreach ($scopes as $scope) {
            $level = self::SCOPE_LEVEL[$scope] ?? 0;
            if ($level <= $maxLevel) {
                continue;
            }
            $maxLevel = $level;
            $scopeCode = $scope;
        }
        return $scopeCode;
    }

    private function departmentUserIds(int $departmentId, bool $withChildren, int $currentUserId): array
    {
        $departmentIds = $withChildren ? $this->collectDepartmentIds($departmentId) : [$departmentId];
        $userIds = User::queryNotDeleted()
            ->whereIn('department_id', $departmentIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();
        return $this->normalizeUserIds($userIds, $currentUserId);
    }

    private function collectDepartmentIds(int $rootDepartmentId): array
    {
        $rows = Department::queryNotDeleted()
            ->get(['id', 'parent_id'])
            ->toArray();
        if ($rows === []) {
            return [$rootDepartmentId];
        }

        $childrenMap = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            $parentId = (int)($row['parent_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $childrenMap[$parentId][] = $id;
        }

        $result = [];
        $queue = [$rootDepartmentId];
        $cursor = 0;
        while ($cursor < count($queue)) {
            $current = (int)$queue[$cursor++];
            if ($current <= 0 || isset($result[$current])) {
                continue;
            }
            $result[$current] = true;
            foreach ($childrenMap[$current] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return array_map('intval', array_keys($result));
    }

    private function normalizeUserIds(array $userIds, int $currentUserId): array
    {
        if ($currentUserId > 0) {
            $userIds[] = $currentUserId;
        }
        $normalized = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        sort($normalized);
        return $normalized;
    }
}
