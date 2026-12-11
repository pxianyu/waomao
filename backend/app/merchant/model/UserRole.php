<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use app\merchant\repository\support\TenantScopeFilter;

class UserRole extends BaseModel
{
    protected $table = 'user_roles';

    public $timestamps = false;

    public static function replaceForUser(int $userId, int $roleId, string $now): void
    {
        $deleteQuery = static::query()->where('user_id', $userId);
        TenantScopeFilter::apply($deleteQuery);
        $deleteQuery->delete();
        if ($roleId <= 0) {
            return;
        }
        static::query()->create(TenantScopeFilter::fill([
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => $now,
        ]));
    }
}
