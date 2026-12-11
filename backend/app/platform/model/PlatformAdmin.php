<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 保存独立于商户账号的超管登录凭据和状态。 */
class PlatformAdmin extends BaseModel
{
    protected $table = 'waimao_platform_admins';

    protected $hidden = ['password'];

    /** 按用户名查找未删除账号，禁用状态由登录入口判定。 */
    public static function findActiveByUsername(string $username): ?self
    {
        return static::query()
            ->where('username', $username)
            ->whereNull('deleted_at')
            ->first();
    }
}
