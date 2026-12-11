<?php

declare(strict_types=1);

namespace app\merchant\support;

/** 商户认证、平台代登录与业务审计共用的请求上下文键。 */
final class ContextKeys
{
    /** 已认证的商户账户记录。 */
    public const string CURRENT_USER = 'waimao.current_user';
    /** 当前业务操作者的用户编号。 */
    public const string CURRENT_USER_ID = 'waimao.current_user_id';
    /** 写入操作审计的当前登录名。 */
    public const string CURRENT_USERNAME = 'waimao.current_username';
    /** 当前会话所关联的商户编号。 */
    public const string CURRENT_MERCHANT_ID = 'waimao.current_merchant_id';
    /** 业务表隔离所用的当前租户编号。 */
    public const string CURRENT_TENANT_ID = 'waimao.current_tenant_id';
    /** 区分商户正常登录和平台代登录。 */
    public const string CURRENT_IDENTITY_TYPE = 'waimao.current_identity_type';
    /** 平台代登录的原始操作者编号。 */
    public const string CURRENT_PLATFORM_ADMIN_ID = 'waimao.current_platform_admin_id';
    /** 当前商户账号的有效角色。 */
    public const string CURRENT_ROLES = 'waimao.current_roles';
    /** 本次会话实际可用的权限键。 */
    public const string CURRENT_PERMISSIONS = 'waimao.current_permissions';
    /** 当前请求解析的商户令牌记录。 */
    public const string CURRENT_TOKEN = 'waimao.current_token';
}
