<?php

declare(strict_types=1);

namespace app\merchant\service\auth;

use app\exception\BusinessException;
use app\model\Permission;
use Carbon\Carbon;
use app\merchant\model\Role;
use app\merchant\model\RolePermission;
use app\merchant\model\User;
use app\merchant\model\UserRole;
use app\merchant\model\UserToken;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\menu\MerchantMenuService;
use app\merchant\support\AuthIdentityType;

final class TokenService
{
    /** 访问令牌有效期，单位为秒。 */
    private const int ACCESS_TTL_SECONDS = 7200;
    /** 刷新令牌有效期，单位为秒。 */
    private const int REFRESH_TTL_SECONDS = 2592000;

    public function login(string $username, string $password, string $loginIp, string $userAgent): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            throw new BusinessException('请输入账号和密码');
        }

        $user = User::query()
            ->where('username', $username)
            ->whereNull('deleted_at')
            ->first();

        if (!$user instanceof User || !password_verify($password, (string)$user->password)) {
            throw new BusinessException('账号或密码错误');
        }
        if ((int)$user->status !== 1) {
            throw new BusinessException('账号已禁用', 403);
        }

        $merchantId = $user->merchantId();
        if ($merchantId <= 0) {
            throw new BusinessException('账号租户归属缺失', 403);
        }

        (new TenantPackagePermissionService())->assertTenantAccessible($merchantId);

        return $this->issueForUser($user, $loginIp, $userAgent, $merchantId);
    }

    public function refresh(string $refreshToken, string $loginIp, string $userAgent): array
    {
        $token = UserToken::findActiveRefreshToken($this->hashToken($refreshToken), UserToken::nowString());
        if (!$token instanceof UserToken) {
            throw new BusinessException('刷新凭证无效或已过期', 401);
        }

        $tenantId = (int)($token->tenant_id ?? $token->merchant_id ?? 0);
        $userQuery = User::query()
            ->where('id', (int)$token->user_id)
            ->whereNull('deleted_at');
        if ($tenantId > 0) {
            $userQuery->where('tenant_id', $tenantId);
        }
        $user = $userQuery->first();
        if (!$user instanceof User || (int)$user->status !== 1) {
            $this->revoke($token);
            throw new BusinessException('账号已禁用或不存在', 401);
        }
        if ($tenantId <= 0) {
            $tenantId = $user->merchantId();
        }
        if ($tenantId <= 0) {
            $this->revoke($token);
            throw new BusinessException('账号租户归属缺失', 401);
        }

        try {
            (new TenantPackagePermissionService())->assertTenantAccessible($tenantId);
        } catch (BusinessException $exception) {
            $this->revoke($token);
            throw $exception;
        }

        $this->revoke($token);
        $merchantId = (int)($token->merchant_id ?? 0);
        $tokenType = AuthIdentityType::normalize((string)($token->token_type ?? ''));
        return $this->issueForUser(
            $user,
            $loginIp,
            $userAgent,
            $merchantId > 0 ? $merchantId : $tenantId,
            $tokenType,
            (int)($token->platform_admin_id ?? 0)
        );
    }

    public function resolveAccessToken(string $accessToken): ?array
    {
        $token = UserToken::findActiveAccessToken($this->hashToken($accessToken), UserToken::nowString());
        if (!$token instanceof UserToken) {
            return null;
        }

        $tenantId = (int)($token->tenant_id ?? $token->merchant_id ?? 0);
        $userQuery = User::query()
            ->where('id', (int)$token->user_id)
            ->whereNull('deleted_at');
        if ($tenantId > 0) {
            $userQuery->where('tenant_id', $tenantId);
        }
        $user = $userQuery->first();
        if (!$user instanceof User || (int)$user->status !== 1) {
            $this->revoke($token);
            return null;
        }
        if ($tenantId <= 0) {
            $tenantId = $user->merchantId();
        }
        if ($tenantId <= 0) {
            $this->revoke($token);
            return null;
        }

        try {
            (new TenantPackagePermissionService())->assertTenantAccessible($tenantId);
        } catch (BusinessException) {
            $this->revoke($token);
            return null;
        }

        return [
            'token' => $token,
            'user' => $user,
            'roles' => $this->rolesForUser($user, $tenantId),
            'permissions' => $this->permissionsForUser($user, $tenantId),
        ];
    }

    public function revoke(UserToken $token): void
    {
        if ($token->revoked_at !== null) {
            return;
        }

        $token->revoked_at = UserToken::nowString();
        $token->save();
    }

    public function revokeAccessToken(string $accessToken): bool
    {
        $token = UserToken::findActiveAccessToken($this->hashToken($accessToken), UserToken::nowString());
        if (!$token instanceof UserToken) {
            return false;
        }

        $this->revoke($token);
        return true;
    }

    public function issuePlatformImpersonationToken(
        User $user,
        int $merchantId,
        int $platformAdminId,
        string $loginIp,
        string $userAgent
    ): array {
        if ($merchantId <= 0 || $platformAdminId <= 0) {
            throw new BusinessException('代理登录上下文不完整', 403);
        }

        return $this->issueForUser(
            $user,
            $loginIp,
            $userAgent,
            $merchantId,
            AuthIdentityType::MERCHANT_IMPERSONATION,
            $platformAdminId
        );
    }

    public function userPayload(User $user, int $merchantId = 0): array
    {
        $roles = $this->rolesForUser($user, $merchantId);
        $permissions = $this->permissionsForUser($user, $merchantId);

        return [
            'userId' => (int)$user->id,
            'userName' => (string)$user->username,
            'username' => (string)$user->username,
            'nickname' => (string)($user->nickname ?? ''),
            'email' => (string)($user->email ?? ''),
            'avatar' => (string)($user->head ?? ''),
            'merchantId' => $merchantId,
            'roles' => $roles,
            'permissions' => $permissions,
            'tenantId' => $merchantId,
        ];
    }

    private function issueForUser(
        User $user,
        string $loginIp,
        string $userAgent,
        ?int $merchantId = null,
        string $tokenType = AuthIdentityType::TENANT_USER,
        int $platformAdminId = 0
    ): array
    {
        $accessToken = bin2hex(random_bytes(32));
        $refreshToken = bin2hex(random_bytes(32));
        $now = Carbon::now();
        $accessExpiresAt = $now->copy()->addSeconds(self::ACCESS_TTL_SECONDS);
        $refreshExpiresAt = $now->copy()->addSeconds(self::REFRESH_TTL_SECONDS);
        $resolvedMerchantId = $merchantId ?? $user->merchantId();
        if ($resolvedMerchantId <= 0) {
            throw new BusinessException('账号租户归属缺失', 403);
        }
        $tokenType = AuthIdentityType::normalize($tokenType);

        $tokenPayload = [
            'user_id' => (int)$user->id,
            'merchant_id' => $resolvedMerchantId,
            'tenant_id' => $resolvedMerchantId,
            'token_type' => $tokenType,
            'platform_admin_id' => $platformAdminId,
            'access_token_hash' => $this->hashToken($accessToken),
            'refresh_token_hash' => $this->hashToken($refreshToken),
            'access_expires_at' => $accessExpiresAt->format('Y-m-d H:i:s'),
            'refresh_expires_at' => $refreshExpiresAt->format('Y-m-d H:i:s'),
            'revoked_at' => null,
            'login_ip' => $loginIp,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'created_at' => $now->format('Y-m-d H:i:s'),
            'updated_at' => $now->format('Y-m-d H:i:s'),
        ];

        UserToken::query()->create($tokenPayload);

        $userPayload = $this->userPayload($user, $resolvedMerchantId);
        $defaultRoute = (new MerchantMenuService())->defaultRoute($userPayload['permissions']);
        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'expiresAt' => $accessExpiresAt->getTimestamp(),
            'identityType' => $tokenType,
            'defaultRoute' => $defaultRoute,
            'user' => $userPayload + [
                'identityType' => $tokenType,
                'platformAdminId' => $platformAdminId,
                'defaultRoute' => $defaultRoute,
            ],
        ];
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }

    private function rolesForUser(User $user, int $tenantId = 0): array
    {
        $tenantId = $tenantId > 0 ? $tenantId : $user->merchantId();
        $userRoleQuery = UserRole::query()
            ->where('user_id', (int)$user->id);
        if ($tenantId > 0) {
            $userRoleQuery->where('tenant_id', $tenantId);
        } else {
            TenantScopeFilter::apply($userRoleQuery);
        }
        $roleIds = $userRoleQuery->pluck('role_id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();

        if ($roleIds === []) {
            return (int)$user->is_super === 1 ? ['SUPER_ADMIN'] : [];
        }

        $roleQuery = Role::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $roleIds)
            ->where('status', 1);
        if ($tenantId > 0) {
            $roleQuery->where('tenant_id', $tenantId);
        }
        $roles = $roleQuery->get(['code', 'name'])
            ->map(static function (Role $role): string {
                $code = trim((string)$role->code);
                return $code !== '' ? $code : trim((string)$role->name);
            })
            ->filter(static fn (string $role): bool => $role !== '')
            ->values()
            ->toArray();

        if ((int)$user->is_super === 1 && !in_array('SUPER_ADMIN', $roles, true)) {
            array_unshift($roles, 'SUPER_ADMIN');
        }

        return $roles;
    }

    private function permissionsForUser(User $user, int $tenantId = 0): array
    {
        $tenantId = $tenantId > 0 ? $tenantId : $user->merchantId();
        if ((int)$user->is_super === 1) {
            return (new TenantPackagePermissionService())->applyPackageLimit(['*'], $tenantId, true);
        }

        $userRoleQuery = UserRole::query()
            ->where('user_id', (int)$user->id);
        if ($tenantId > 0) {
            $userRoleQuery->where('tenant_id', $tenantId);
        } else {
            TenantScopeFilter::apply($userRoleQuery);
        }
        $roleIds = $userRoleQuery->pluck('role_id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();

        if ($roleIds === []) {
            return [];
        }

        $roleQuery = Role::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $roleIds)
            ->where('status', 1);
        if ($tenantId > 0) {
            $roleQuery->where('tenant_id', $tenantId);
        }
        $activeRoleIds = $roleQuery->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();

        if ($activeRoleIds === []) {
            return [];
        }

        $rolePermissionQuery = RolePermission::query()
            ->whereIn('role_id', $activeRoleIds);
        if ($tenantId > 0) {
            $rolePermissionQuery->where('tenant_id', $tenantId);
        } else {
            TenantScopeFilter::apply($rolePermissionQuery);
        }
        $permissionIds = $rolePermissionQuery->pluck('permission_id')
            ->map(static fn ($id): int => (int)$id)
            ->toArray();

        if ($permissionIds === []) {
            return [];
        }

        $rolePermissions = Permission::query()
            ->whereIn('id', array_values(array_unique($permissionIds)))
            ->pluck('action_code')
            ->map(static fn ($code): string => trim((string)$code))
            ->filter(static fn (string $code): bool => $code !== '')
            ->values()
            ->toArray();

        return (new TenantPackagePermissionService())->applyPackageLimit($rolePermissions, $tenantId);
    }
}
