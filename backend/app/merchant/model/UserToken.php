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
