<?php

declare(strict_types=1);

namespace app\platform\support;

/** 超管认证中间件与平台服务共用的请求上下文键。 */
final class PlatformContextKeys
{
    /** 当前通过认证的平台管理员记录。 */
    public const string CURRENT_PLATFORM_ADMIN = 'waimao_platform.current_admin';
    /** 用于审计和运营写入的管理员 ID。 */
    public const string CURRENT_PLATFORM_ADMIN_ID = 'waimao_platform.current_admin_id';
    /** 当前请求解析出的平台会话记录。 */
    public const string CURRENT_PLATFORM_TOKEN = 'waimao_platform.current_token';
    /** 平台管理员当前有效角色编码。 */
    public const string CURRENT_PLATFORM_ROLES = 'waimao_platform.current_roles';
    /** 平台管理员当前有效权限键。 */
    public const string CURRENT_PLATFORM_PERMISSIONS = 'waimao_platform.current_permissions';
}
