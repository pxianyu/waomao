<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 维护平台管理员与平台角色的绑定。 */
class PlatformAdminRole extends BaseModel
{
    protected $table = 'waimao_platform_admin_roles';

    public $timestamps = false;

    /** 返回管理员绑定且仍启用的平台角色 ID。 */
    public static function activeRoleIdsForAdmin(int $adminId): array
    {
        if ($adminId <= 0) {
            return [];
        }

        return static::query()
            ->from('waimao_platform_admin_roles as ar')
            ->join('waimao_platform_roles as r', 'r.id', '=', 'ar.role_id')
            ->where('ar.admin_id', $adminId)
            ->where('r.status', 1)
            ->whereNull('r.deleted_at')
            ->pluck('ar.role_id')
            ->map(static fn ($id): int => (int)$id)
            ->unique()
            ->values()
            ->toArray();
    }
}
