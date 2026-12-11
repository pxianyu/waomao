<?php

declare(strict_types=1);

namespace app\platform\service;

use app\model\Permission;
use ArrayObject;
use app\merchant\model\Role;
use app\merchant\model\RolePermission;
use app\merchant\model\UserRole;
use app\merchant\service\menu\VueMenuService;
use app\merchant\support\ContextKeys;
use app\platform\model\PackagePermission;
use support\Context;

/** 让租户内置管理员角色的授权随套餐变更同步。 */
final class TenantDefaultRoleService
{
    /** 同步管理员角色绑定，并把实际授权限制在套餐目录内。 */
    public function syncAdminRole(int $tenantId, int $packageId, int $userId, string $operator): array
    {
        if ($tenantId <= 0 || $userId <= 0) {
            return ['roleId' => 0, 'permissionCount' => 0];
        }

        $currentContext = Context::get();
        $previousContext = $currentContext instanceof ArrayObject
            ? new ArrayObject($currentContext->getArrayCopy(), ArrayObject::ARRAY_AS_PROPS)
            : null;
        try {
            Context::set(ContextKeys::CURRENT_TENANT_ID, $tenantId);
            Context::set(ContextKeys::CURRENT_MERCHANT_ID, $tenantId);

            $now = Role::nowString();
            $role = $this->ensureRole($tenantId, $operator, $now);
            $this->bindUserRole($tenantId, $userId, (int)$role->id, $now);

            $permissionMarks = $packageId > 0
                ? PackagePermission::query()
                    ->where('package_id', $packageId)
                    ->pluck('permission_key')
                    ->map(static fn ($mark): string => trim((string)$mark))
                    ->filter(static fn (string $mark): bool => $mark !== '')
                    ->unique()
                    ->values()
                    ->toArray()
                : [];
            $permissionIds = $this->ensurePermissions($permissionMarks);
            $this->replaceRolePermissions($tenantId, (int)$role->id, $permissionIds, $now);

            return [
                'roleId' => (int)$role->id,
                'permissionCount' => count($permissionIds),
            ];
        } finally {
            Context::reset($previousContext);
        }
    }

    /** 定位目标租户的内置管理员角色，缺失时创建。 */
    private function ensureRole(int $tenantId, string $operator, string $now): Role
    {
        $code = 'TENANT_ADMIN_' . $tenantId;
        $role = Role::query()
            ->where('code', $code)
            ->first();
        if ($role instanceof Role) {
            $role->tenant_id = $tenantId;
            $role->name = '租户超级管理员';
            $role->data_scope = 'ALL';
            $role->status = 1;
            $role->deleted_at = null;
            $role->updated_at = $now;
            $role->save();
            return $role;
        }

        return Role::query()->create([
            'tenant_id' => $tenantId,
            'name' => '租户超级管理员',
            'code' => $code,
            'data_scope' => 'ALL',
            'sort' => 0,
            'status' => 1,
            'ext' => json_encode([
                'beizhu' => '租户初始化默认角色',
                'create_user' => $operator,
                'update_user' => $operator,
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** 确保管理员账号绑定同一租户的内置角色。 */
    private function bindUserRole(int $tenantId, int $userId, int $roleId, string $now): void
    {
        UserRole::query()
            ->where('user_id', $userId)
            ->where(static fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->orWhere('role_id', $roleId))
            ->delete();

        UserRole::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => $now,
        ]);
    }

    /** 从套餐解析结果重建管理员角色权限。 */
    private function replaceRolePermissions(int $tenantId, int $roleId, array $permissionIds, string $now): void
    {
        RolePermission::query()
            ->where('tenant_id', $tenantId)
            ->where('role_id', $roleId)
            ->delete();

        if ($permissionIds === []) {
            return;
        }

        $rows = array_map(static fn (int $permissionId): array => [
            'tenant_id' => $tenantId,
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
        ], $permissionIds);

        RolePermission::query()->insert($rows);
    }

    /** 确保套餐中的页面和动作键拥有可绑定的权限记录。 */
    private function ensurePermissions(array $marks): array
    {
        $marks = array_values(array_unique(array_filter(array_map(
            static fn ($mark): string => trim((string)$mark),
            $marks
        ), static fn (string $mark): bool => $mark !== '')));
        if ($marks === []) {
            return [];
        }

        $payload = (new VueMenuService())->permissionPayload();
        $definitions = [];
        foreach ((array)($payload['pages'] ?? []) as $page) {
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
        foreach ((array)($payload['actions'] ?? []) as $action) {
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

}
