<?php

declare(strict_types=1);

namespace app\merchant\service\system;

use app\model\Permission;
use app\merchant\model\Role;
use app\merchant\model\RolePermission;
use app\merchant\repository\support\TenantScopeFilter;
use app\service\BaseService;

class LegacyRolePermissionMatrixService extends BaseService
{
    public function pageData(int $roleId): array
    {
        $permissionMap = $this->catalogPermissionMap();
        $role = Role::queryNotDeleted()
            ->where('id', $roleId)
            ->first(['id', 'name', 'code']);

        $managedIds = array_values($permissionMap);
        $selectedIds = [];
        if ($managedIds !== []) {
            $selectedQuery = RolePermission::query()
                ->where('role_id', $roleId)
                ->whereIn('permission_id', $managedIds);
            TenantScopeFilter::apply($selectedQuery);
            $selectedIds = $selectedQuery->pluck('permission_id')
                ->map(static fn ($id): int => (int)$id)
                ->toArray();
        }
        $selectedSet = array_fill_keys($selectedIds, true);

        $rows = [];
        $currentSectionKey = 'group-root';
        foreach ($this->catalog()['rows'] as $index => $row) {
            $rowKey = 'row-' . $index;
            if ($row['type'] === 'section') {
                $currentSectionKey = 'group-' . $index;
            }

            $options = [];
            foreach ($row['options'] as $option) {
                $permissionId = (int)($permissionMap[$option['code']] ?? 0);
                if ($permissionId <= 0) {
                    continue;
                }

                $options[] = [
                    'id' => $permissionId,
                    'code' => $option['code'],
                    'label' => $option['label'],
                    'checked' => isset($selectedSet[$permissionId]),
                ];
            }

            $rows[] = [
                'type' => $row['type'],
                'label' => $row['label'],
                'row_key' => $rowKey,
                'group_key' => $currentSectionKey,
                'options' => $options,
            ];
        }

        return [
            'role_name' => (string)($role?->name ?? '未命名角色'),
            'rows' => $rows,
        ];
    }

    public function syncCatalogDefaults(): array
    {
        $beforeMap = $this->catalogPermissionMap();
        $beforeRolePermissionCount = $this->managedRolePermissionCount($beforeMap);

        $permissionMap = $this->ensureCatalogPermissions();
        $this->ensureDefaultRolePermissions($permissionMap);

        return [
            'table' => 'permissions',
            'status' => 'synced',
            'inserted' => max(0, count($permissionMap) - count($beforeMap)),
            'permission_count' => count($permissionMap),
            'role_permission_inserted' => max(
                0,
                $this->managedRolePermissionCount($permissionMap) - $beforeRolePermissionCount
            ),
        ];
    }

    public function saveScopedPermissions(int $roleId, array $permissionIds): void
    {
        $permissionMap = $this->ensureCatalogPermissions();
        $managedIds = array_values($permissionMap);
        $allowed = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => (int)$id,
            $permissionIds
        ), static fn (int $id): bool => in_array($id, $managedIds, true))));

        $this->replaceScopedPermissions($roleId, $allowed, $managedIds);
    }

    public function saveScopedCodes(int $roleId, string $checkdata): void
    {
        $permissionMap = $this->ensureCatalogPermissions();
        $codes = array_values(array_unique(array_filter(
            explode('#', $checkdata),
            static fn (string $code): bool => $code !== ''
        )));

        $permissionIds = [];
        foreach ($codes as $code) {
            if (isset($permissionMap[$code])) {
                $permissionIds[] = $permissionMap[$code];
            }
        }

        $this->replaceScopedPermissions($roleId, $permissionIds, array_values($permissionMap));
    }

    private function replaceScopedPermissions(int $roleId, array $allowed, array $managedIds): void
    {
        $this->transaction(function () use ($roleId, $allowed, $managedIds): void {
            $deleteQuery = RolePermission::query()
                ->where('role_id', $roleId)
                ->whereIn('permission_id', $managedIds);
            TenantScopeFilter::apply($deleteQuery);
            $deleteQuery->delete();

            if ($allowed === []) {
                return;
            }

            $now = RolePermission::nowString();
            $rows = array_map(static fn (int $permissionId): array => TenantScopeFilter::fill([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
            ]), $allowed);

            RolePermission::query()->insert($rows);
        });
    }

    private function ensureCatalogPermissions(): array
    {
        $definitions = $this->catalogDefinitions();
        $codes = array_keys($definitions);
        $existingRows = Permission::query()
            ->whereIn('action_code', $codes)
            ->get(['id', 'module', 'action_code', 'action_name']);

        $existingByCode = [];
        foreach ($existingRows as $row) {
            $existingByCode[(string)$row->action_code] = $row;
        }

        $now = Permission::nowString();
        $existing = [];
        foreach ($definitions as $code => $definition) {
            $row = $existingByCode[$code] ?? null;
            if ($row !== null) {
                $existing[$code] = (int)$row->id;
                $hasChanged = (string)$row->module !== (string)$definition['module']
                    || (string)$row->action_name !== (string)$definition['action_name'];

                if ($hasChanged) {
                    Permission::query()
                        ->where('id', $existing[$code])
                        ->update([
                            'module' => $definition['module'],
                            'action_name' => $definition['action_name'],
                            'updated_at' => $now,
                        ]);
                }
                continue;
            }

            $existing[$code] = (int)Permission::query()->insertGetId([
                'module' => $definition['module'],
                'action_code' => $code,
                'action_name' => $definition['action_name'],
                'menu_id' => null,
                'http_method' => null,
                'route_path' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $existing;
    }

    private function catalogPermissionMap(): array
    {
        $codes = array_keys($this->catalogDefinitions());
        if ($codes === []) {
            return [];
        }

        return Permission::query()
            ->whereIn('action_code', $codes)
            ->pluck('id', 'action_code')
            ->mapWithKeys(static fn ($id, $code): array => [(string)$code => (int)$id])
            ->toArray();
    }

    private function catalogDefinitions(): array
    {
        $definitions = [];
        foreach ($this->catalog()['rows'] as $row) {
            foreach ($row['options'] as $option) {
                if (isset($definitions[$option['code']])) {
                    continue;
                }

                $definitions[$option['code']] = [
                    'module' => $row['module'],
                    'action_name' => $option['label'],
                ];
            }
        }

        return $definitions;
    }

    private function managedRolePermissionCount(array $permissionMap): int
    {
        $managedIds = array_values($permissionMap);
        if ($managedIds === []) {
            return 0;
        }

        $query = RolePermission::query()->whereIn('permission_id', $managedIds);
        TenantScopeFilter::apply($query);

        return (int)$query->count();
    }

    private function ensureDefaultRolePermissions(array $permissionMap): void
    {
        $managedIds = array_values($permissionMap);
        if ($managedIds === []) {
            return;
        }

        $roles = Role::queryNotDeleted()
            ->whereIn('code', array_keys($this->catalog()['templates']))
            ->get(['id', 'code']);

        foreach ($roles as $role) {
            $roleId = (int)$role->id;
            if ($roleId <= 0) {
                continue;
            }

            $codes = $this->templateCodes((string)$role->code);
            $ids = [];
            foreach ($codes as $code) {
                $permissionId = (int)($permissionMap[$code] ?? 0);
                if ($permissionId > 0) {
                    $ids[] = $permissionId;
                }
            }
            $ids = array_values(array_unique($ids));
            if ($ids === []) {
                continue;
            }

            $existsQuery = RolePermission::query()
                ->where('role_id', $roleId)
                ->whereIn('permission_id', $managedIds);
            TenantScopeFilter::apply($existsQuery);
            $existingIds = $existsQuery->pluck('permission_id')
                ->map(static fn ($id): int => (int)$id)
                ->toArray();
            if ($existingIds !== [] && (string)$role->code !== 'SUPER_ADMIN') {
                continue;
            }

            $ids = array_values(array_diff($ids, $existingIds));
            if ($ids === []) {
                continue;
            }

            $now = RolePermission::nowString();
            $rows = array_map(static fn (int $permissionId): array => TenantScopeFilter::fill([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
            ]), array_values(array_unique($ids)));

            RolePermission::query()->insert($rows);
        }
    }

    private function templateCodes(string $roleCode): array
    {
        $template = (string)($this->catalog()['templates'][$roleCode] ?? '');
        if ($template === '') {
            return [];
        }

        $codes = array_values(array_filter(array_map(
            static fn (string $code): string => trim($code),
            explode('#', $template)
        )));

        if ($roleCode === 'SUPER_ADMIN') {
            foreach ([
                'yw_daicaigou_add',
                'kc_dairuku_add',
                'user_log',
                'cw_lirun_add',
                'cw_lirun_edit',
                'cw_lirun_del',
                'cw_lirun_daochu',
            ] as $requiredCode) {
                if (!in_array($requiredCode, $codes, true)) {
                    $codes[] = $requiredCode;
                }
            }
        }

        return $codes;
    }

    private function catalog(): array
    {
        $raw = require base_path('app/merchant/service/system/legacy_role_permission_catalog.php');
        $rows = [];
        $currentModule = '控制台';
        foreach (preg_split('/\r?\n/', (string)($raw['rows'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            [$type, $label, $pairs] = array_pad(explode('|', $line, 3), 3, '');
            $type = trim($type);
            $label = trim($label);
            if ($type === '' || $label === '') {
                continue;
            }

            if ($type === 'section') {
                $currentModule = $label;
            }

            $rows[] = [
                'type' => $type,
                'label' => $label,
                'module' => $type === 'section' ? $label : $currentModule,
                'options' => $this->parseOptions($pairs),
            ];
        }

        foreach ($rows as &$row) {
            foreach ($row['options'] as $option) {
                if (($option['code'] ?? '') === 'yw_daicaigou_list') {
                    $row['options'][] = ['label' => '新增', 'code' => 'yw_daicaigou_add'];
                    break;
                }
            }
        }
        foreach ($rows as &$row) {
            foreach ($row['options'] as $option) {
                if (($option['code'] ?? '') === 'kc_dairuku_list') {
                    $row['options'][] = ['label' => '新增', 'code' => 'kc_dairuku_add'];
                    break;
                }
            }
        }
        unset($row);

        return [
            'rows' => $rows,
            'templates' => is_array($raw['templates'] ?? null) ? $raw['templates'] : [],
        ];
    }

    private function parseOptions(string $pairs): array
    {
        $result = [];
        $segments = str_contains($pairs, ';') ? explode(';', $pairs) : explode('#', $pairs);
        foreach ($segments as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }

            if (str_contains($pair, '=')) {
                [$code, $label] = array_pad(explode('=', $pair, 2), 2, '');
                $code = trim($code);
                $label = ltrim(trim($label), '|');
            } else {
                [$label, $code] = array_pad(explode('@', $pair, 2), 2, '');
                $label = trim($label);
                $code = trim($code);
            }

            if ($label === '' || $code === '') {
                continue;
            }

            $result[] = [
                'label' => $label,
                'code' => $code,
            ];
        }

        return $result;
    }
}
