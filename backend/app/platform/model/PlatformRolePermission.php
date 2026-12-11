<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 维护平台角色授予的 API 权限。 */
class PlatformRolePermission extends BaseModel
{
    protected $table = 'waimao_platform_role_permissions';

    public $timestamps = false;

    /** 合并多个有效平台角色的权限键。 */
    public static function permissionKeysForRoles(array $roleIds): array
    {
        $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds), static fn (int $id): bool => $id > 0)));
        if ($roleIds === []) {
            return [];
        }

        return static::query()
            ->whereIn('role_id', $roleIds)
            ->pluck('permission_key')
            ->map(static fn ($permission): string => trim((string)$permission))
            ->filter(static fn (string $permission): bool => $permission !== '')
            ->unique()
            ->values()
            ->toArray();
    }
}
