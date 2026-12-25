<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserToken extends BaseModel
{
    protected $table = 'waimao_user_tokens';

    protected $hidden = [
        'access_token_hash',
        'refresh_token_hash',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function revokeUsers(int $tenantId, array $ids, string $now): void
    {
        self::query()->where('tenant_id', $tenantId)->whereIn('user_id', $ids)
            ->whereNull('revoked_at')->update(['revoked_at' => $now]);
    }

    public static function findActiveAccessToken(string $tokenHash, string $now): ?self
    {
        return self::query()
            ->where('access_token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->where('access_expires_at', '>', $now)
            ->first();
    }

    public static function findActiveRefreshToken(string $tokenHash, string $now): ?self
    {
        return self::query()
            ->where('refresh_token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', $now)
            ->first();
    }
}
