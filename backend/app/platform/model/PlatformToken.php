<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 保存平台登录令牌摘要、有效期及撤销状态。 */
class PlatformToken extends BaseModel
{
    protected $table = 'waimao_platform_tokens';

    protected $hidden = [
        'access_token_hash',
        'refresh_token_hash',
    ];

    /** 关联此平台会话的管理员。 */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'admin_id');
    }

    /** 按访问令牌摘要匹配未撤销且尚未过期的会话。 */
    public static function findActiveAccessToken(string $tokenHash, string $now): ?self
    {
        return static::query()
            ->where('access_token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->where('access_expires_at', '>', $now)
            ->first();
    }

    /** 按刷新令牌摘要匹配仍允许续期的会话。 */
    public static function findActiveRefreshToken(string $tokenHash, string $now): ?self
    {
        return static::query()
            ->where('refresh_token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', $now)
            ->first();
    }
}
