<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 保存平台管理角色及启用状态。 */
class PlatformRole extends BaseModel
{
    protected $table = 'waimao_platform_roles';

    /** 将已解析的平台角色 ID 转为前端识别的角色编码。 */
    public static function codesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return static::query()
            ->whereIn('id', $ids)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->get(['code', 'name'])
            ->map(static function (self $role): string {
                $code = trim((string)$role->code);
                return $code !== '' ? $code : trim((string)$role->name);
            })
            ->filter(static fn (string $role): bool => $role !== '')
            ->values()
            ->toArray();
    }
}
