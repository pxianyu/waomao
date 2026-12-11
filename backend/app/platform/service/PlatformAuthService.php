<?php

declare(strict_types=1);

namespace app\platform\service;

use app\exception\BusinessException;
use Carbon\Carbon;
use app\platform\model\PlatformAdmin;
use app\platform\model\PlatformAdminRole;
use app\platform\model\PlatformRole;
use app\platform\model\PlatformRolePermission;
use app\platform\model\PlatformToken;

/** 管理平台登录、会话续期、撤销及角色权限解析。 */
final class PlatformAuthService
{
    /** 平台访问令牌的存活秒数。 */
    private const int ACCESS_TTL_SECONDS = 7200;
    /** 平台会话允许刷新令牌的有效秒数。 */
    private const int REFRESH_TTL_SECONDS = 2592000;

    /** 校验管理员凭据、更新最后登录时间并签发平台会话。 */
    public function login(string $username, string $password, string $loginIp, string $userAgent): ?array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return null;
        }

        $admin = PlatformAdmin::findActiveByUsername($username);
        if (!$admin instanceof PlatformAdmin) {
            return null;
        }
        if (!password_verify($password, (string)$admin->password)) {
            throw new BusinessException('账号或密码错误');
        }
        if ((int)$admin->status !== 1) {
            throw new BusinessException('平台账号已禁用', 403);
        }

        $admin->last_login_at = PlatformAdmin::nowString();
        $admin->save();

        $session = $this->issueForAdmin($admin, $loginIp, $userAgent);
        (new OperationLogService())->recordForAdmin(
            (int)$admin->id,
            'platform.login',
            'platform_admin',
            (int)$admin->id,
            ['username' => (string)$admin->username],
            $loginIp,
            $userAgent
        );
        return $session;
    }

    /** 验证刷新资格，撤销原会话并签发新的访问和刷新凭据。 */
    public function refresh(string $refreshToken, string $loginIp, string $userAgent): ?array
    {
        $token = PlatformToken::findActiveRefreshToken($this->hashToken($refreshToken), PlatformToken::nowString());
        if (!$token instanceof PlatformToken) {
            return null;
        }

        $admin = PlatformAdmin::query()
            ->where('id', (int)$token->admin_id)
            ->whereNull('deleted_at')
            ->first();
        if (!$admin instanceof PlatformAdmin || (int)$admin->status !== 1) {
            $this->revoke($token);
            throw new BusinessException('平台账号已禁用或不存在', 401);
        }

        $this->revoke($token);
        return $this->issueForAdmin($admin, $loginIp, $userAgent);
    }

    /** 为平台中间件解析有效会话、管理员和当前授权。 */
    public function resolveAccessToken(string $accessToken): ?array
    {
        $token = PlatformToken::findActiveAccessToken($this->hashToken($accessToken), PlatformToken::nowString());
        if (!$token instanceof PlatformToken) {
            return null;
        }

        $admin = PlatformAdmin::query()
            ->where('id', (int)$token->admin_id)
            ->whereNull('deleted_at')
            ->first();
        if (!$admin instanceof PlatformAdmin || (int)$admin->status !== 1) {
            $this->revoke($token);
            return null;
        }

        return [
            'token' => $token,
            'admin' => $admin,
            'roles' => $this->rolesForAdmin($admin),
            'permissions' => $this->permissionsForAdmin($admin),
        ];
    }

    /** 记录既有平台会话的撤销时间。 */
    public function revoke(PlatformToken $token): void
    {
        if ($token->revoked_at !== null) {
            return;
        }

        $token->revoked_at = PlatformToken::nowString();
        $token->save();
    }

    /** 使用访问令牌定位并撤销当前有效会话。 */
    public function revokeAccessToken(string $accessToken): bool
    {
        $token = PlatformToken::findActiveAccessToken($this->hashToken($accessToken), PlatformToken::nowString());
        if (!$token instanceof PlatformToken) {
            return false;
        }

        $this->revoke($token);
        return true;
    }

    /** 签发平台访问和刷新凭据，数据库只保存摘要。 */
    private function issueForAdmin(PlatformAdmin $admin, string $loginIp, string $userAgent): array
    {
        $accessToken = bin2hex(random_bytes(32));
        $refreshToken = bin2hex(random_bytes(32));
        $now = Carbon::now();
        $accessExpiresAt = $now->copy()->addSeconds(self::ACCESS_TTL_SECONDS);
        $refreshExpiresAt = $now->copy()->addSeconds(self::REFRESH_TTL_SECONDS);

        PlatformToken::query()->create([
            'admin_id' => (int)$admin->id,
            'access_token_hash' => $this->hashToken($accessToken),
            'refresh_token_hash' => $this->hashToken($refreshToken),
            'access_expires_at' => $accessExpiresAt->format('Y-m-d H:i:s'),
            'refresh_expires_at' => $refreshExpiresAt->format('Y-m-d H:i:s'),
            'revoked_at' => null,
            'login_ip' => $loginIp,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'created_at' => $now->format('Y-m-d H:i:s'),
            'updated_at' => $now->format('Y-m-d H:i:s'),
        ]);

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'expiresAt' => $accessExpiresAt->getTimestamp(),
            'identityType' => 'platform_admin',
            'defaultRoute' => '/platform/selector',
            'user' => $this->userPayload($admin),
        ];
    }

    /** 生成登录成功后用于进入平台首页的管理员资料。 */
    public function userPayload(PlatformAdmin $admin): array
    {
        return [
            'userId' => (int)$admin->id,
            'userName' => (string)$admin->username,
            'username' => (string)$admin->username,
            'nickname' => (string)($admin->nickname ?? ''),
            'email' => (string)($admin->email ?? ''),
            'avatar' => (string)($admin->avatar ?? ''),
            'merchantId' => 0,
            'identityType' => 'platform_admin',
            'roles' => $this->rolesForAdmin($admin),
            'permissions' => $this->permissionsForAdmin($admin),
            'defaultRoute' => '/platform/selector',
        ];
    }

    /** 为超管签发平台超管角色，其余管理员读取启用角色。 */
    private function rolesForAdmin(PlatformAdmin $admin): array
    {
        if ((int)$admin->is_super === 1) {
            return ['PLATFORM_SUPER_ADMIN'];
        }

        $roles = PlatformRole::codesByIds(PlatformAdminRole::activeRoleIdsForAdmin((int)$admin->id));
        return $roles !== [] ? $roles : ['PLATFORM_ADMIN'];
    }

    /** 超管拥有全局权限，其余管理员按启用角色合并授权。 */
    private function permissionsForAdmin(PlatformAdmin $admin): array
    {
        if ((int)$admin->is_super === 1) {
            return ['*'];
        }

        return PlatformRolePermission::permissionKeysForRoles(
            PlatformAdminRole::activeRoleIdsForAdmin((int)$admin->id)
        );
    }

    /** 用统一的摘要格式比较和保存平台凭据。 */
    private function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }

}
