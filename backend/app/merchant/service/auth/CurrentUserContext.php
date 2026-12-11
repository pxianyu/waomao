<?php

declare(strict_types=1);

namespace app\merchant\service\auth;

use app\dealer\service\sales\DealerReturnService;
use app\merchant\service\menu\MerchantMenuService;

use app\merchant\model\User;
use app\merchant\model\UserToken;
use app\merchant\support\AuthIdentityType;
use app\merchant\support\ContextKeys;
use support\Context;

/** 为商户路由提供当前请求已解析的账号、租户和授权。 */
final class CurrentUserContext
{
    /** 把商户令牌所代表的人员及授权写入请求上下文。 */
    public static function set(User $user, UserToken $token, array $roles, array $permissions): void
    {
        $merchantId = (int)($token->merchant_id ?? 0);
        if ($merchantId <= 0) {
            $merchantId = $user->merchantId();
        }
        $tenantId = (int)($token->tenant_id ?? 0);
        if ($tenantId <= 0) {
            $tenantId = $merchantId;
        }
        $identityType = AuthIdentityType::normalize((string)($token->token_type ?? ''));

        Context::set(ContextKeys::CURRENT_USER, $user);
        Context::set(ContextKeys::CURRENT_USER_ID, (int)$user->id);
        Context::set(ContextKeys::CURRENT_USERNAME, (string)$user->username);
        Context::set(ContextKeys::CURRENT_MERCHANT_ID, $merchantId);
        Context::set(ContextKeys::CURRENT_TENANT_ID, $tenantId);
        Context::set(ContextKeys::CURRENT_IDENTITY_TYPE, $identityType);
        Context::set(ContextKeys::CURRENT_PLATFORM_ADMIN_ID, (int)($token->platform_admin_id ?? 0));
        Context::set(ContextKeys::CURRENT_ROLES, $roles);
        Context::set(ContextKeys::CURRENT_PERMISSIONS, $permissions);
        Context::set(ContextKeys::CURRENT_TOKEN, $token);
    }

    /** 返回当前请求通过认证的商户账户。 */
    public static function user(): ?User
    {
        $user = Context::get(ContextKeys::CURRENT_USER);
        return $user instanceof User ? $user : null;
    }

    /** 返回鉴权中间件加载的商户会话记录。 */
    public static function token(): ?UserToken
    {
        $token = Context::get(ContextKeys::CURRENT_TOKEN);
        return $token instanceof UserToken ? $token : null;
    }

    /** 为业务归属和审计读取当前操作者编号。 */
    public static function userId(): int
    {
        return (int)(Context::get(ContextKeys::CURRENT_USER_ID) ?? 0);
    }

    /** 为业务单据显示操作者昵称，空昵称时用登录名。 */
    public static function userLabel(): string
    {
        $user = self::user();
        $label = trim((string)($user?->nickname ?? ''));
        return $label !== '' ? $label : trim((string)($user?->username ?? ''));
    }

    /** 返回商户会话关联的商户编号。 */
    public static function merchantId(): int
    {
        return (int)(Context::get(ContextKeys::CURRENT_MERCHANT_ID) ?? 0);
    }

    /** 返回业务表数据隔离使用的租户编号。 */
    public static function tenantId(): int
    {
        return (int)(Context::get(ContextKeys::CURRENT_TENANT_ID) ?? 0);
    }

    /** 区分商户正常会话与平台代登录身份。 */
    public static function identityType(): string
    {
        $identityType = Context::get(ContextKeys::CURRENT_IDENTITY_TYPE);
        return AuthIdentityType::normalize(is_string($identityType) ? $identityType : '');
    }

    /** 为代登录的操作审计读取原平台管理员编号。 */
    public static function platformAdminId(): int
    {
        return (int)(Context::get(ContextKeys::CURRENT_PLATFORM_ADMIN_ID) ?? 0);
    }

    /** 读取认证环节解析的商户角色编码。 */
    public static function roles(): array
    {
        $roles = Context::get(ContextKeys::CURRENT_ROLES);
        return is_array($roles) ? $roles : [];
    }

    /** 读取套餐和角色约束之后的权限键。 */
    public static function permissions(): array
    {
        $permissions = Context::get(ContextKeys::CURRENT_PERMISSIONS);
        return is_array($permissions) ? $permissions : [];
    }

    /** 匹配至少一个所需权限，支持系统全量授权。 */
    public static function canAny(array $permissions): bool
    {
        $currentPermissions = self::permissions();
        if (in_array('*', $currentPermissions, true)) {
            return true;
        }

        foreach ($permissions as $permission) {
            if (in_array($permission, $currentPermissions, true)) {
                return true;
            }
        }

        return false;
    }

    /** 生成商户账号资料及与授权菜单相符的后台落点。 */
    public static function userPayload(): array
    {
        $user = self::user();
        if ($user === null) {
            return [];
        }

        $afterSales = (new DealerReturnService())->merchantAccess();
        return [
            'userId' => (int)$user->id,
            'userName' => (string)$user->username,
            'username' => (string)$user->username,
            'nickname' => (string)($user->nickname ?? ''),
            'email' => (string)($user->email ?? ''),
            'avatar' => (string)($user->head ?? ''),
            'merchantId' => self::merchantId(),
            'tenantId' => self::tenantId(),
            'identityType' => self::identityType(),
            'platformAdminId' => self::platformAdminId(),
            'defaultRoute' => (new MerchantMenuService())->defaultRoute(self::permissions(), $afterSales['afterSalesVisible']),
            'roles' => self::roles(),
            'permissions' => self::permissions(),
        ] + $afterSales;
    }
}
