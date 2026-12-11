<?php

declare(strict_types=1);

namespace app\platform\support;

use app\platform\model\PlatformAdmin;
use app\platform\model\PlatformToken;
use support\Context;

/** 从 Webman 请求上下文读取本次请求的平台身份。 */
final class PlatformCurrentContext
{
    /** 鉴权成功后在当前请求中登记已验证的平台身份、会话和权限。 */
    public static function set(PlatformAdmin $admin, PlatformToken $token, array $roles, array $permissions): void
    {
        Context::set(PlatformContextKeys::CURRENT_PLATFORM_ADMIN, $admin);
        Context::set(PlatformContextKeys::CURRENT_PLATFORM_ADMIN_ID, (int)$admin->id);
        Context::set(PlatformContextKeys::CURRENT_PLATFORM_TOKEN, $token);
        Context::set(PlatformContextKeys::CURRENT_PLATFORM_ROLES, $roles);
        Context::set(PlatformContextKeys::CURRENT_PLATFORM_PERMISSIONS, $permissions);
    }

    /** 为平台账号接口提供本次请求绑定的管理员记录。 */
    public static function admin(): ?PlatformAdmin
    {
        $admin = Context::get(PlatformContextKeys::CURRENT_PLATFORM_ADMIN);
        return $admin instanceof PlatformAdmin ? $admin : null;
    }

    /** 为平台运营写操作读取本次请求的管理员编号。 */
    public static function adminId(): int
    {
        return (int)(Context::get(PlatformContextKeys::CURRENT_PLATFORM_ADMIN_ID) ?? 0);
    }

    /** 取得当前会话，供登出和审计操作使用。 */
    public static function token(): ?PlatformToken
    {
        $token = Context::get(PlatformContextKeys::CURRENT_PLATFORM_TOKEN);
        return $token instanceof PlatformToken ? $token : null;
    }

    /** 读取认证环节解析的平台角色编码。 */
    public static function roles(): array
    {
        $roles = Context::get(PlatformContextKeys::CURRENT_PLATFORM_ROLES);
        return is_array($roles) ? $roles : [];
    }

    /** 读取认证环节解析的平台有效权限。 */
    public static function permissions(): array
    {
        $permissions = Context::get(PlatformContextKeys::CURRENT_PLATFORM_PERMISSIONS);
        return is_array($permissions) ? $permissions : [];
    }

    /** 匹配任一所需权限，全局授权可访问全部已声明的权限。 */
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

    /** 生成平台用户接口使用的当前账号与授权资料。 */
    public static function userPayload(): array
    {
        $admin = self::admin();
        if (!$admin instanceof PlatformAdmin) {
            return [];
        }

        return [
            'userId' => (int)$admin->id,
            'userName' => (string)$admin->username,
            'username' => (string)$admin->username,
            'nickname' => (string)($admin->nickname ?? ''),
            'email' => (string)($admin->email ?? ''),
            'avatar' => (string)($admin->avatar ?? ''),
            'merchantId' => 0,
            'identityType' => 'platform_admin',
            'roles' => self::roles(),
            'permissions' => self::permissions(),
            'defaultRoute' => '/platform/selector',
        ];
    }
}
