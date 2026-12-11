<?php

declare(strict_types=1);

namespace app\merchant\support;

final class AuthIdentityType
{
    /** 超管侧登录和接口访问身份。 */
    public const string PLATFORM_ADMIN = 'platform_admin';
    /** 按商户数据权限工作的正式员工身份。 */
    public const string TENANT_USER = 'tenant_user';
    /** 商户会话存储使用的员工身份值。 */
    public const string LEGACY_MERCHANT_USER = 'merchant_user';
    /** 超管代管商户时使用的审计会话身份。 */
    public const string MERCHANT_IMPERSONATION = 'merchant_impersonation';

    public static function normalize(?string $identityType): string
    {
        $identityType = trim((string)$identityType);
        if ($identityType === '' || $identityType === self::LEGACY_MERCHANT_USER) {
            return self::TENANT_USER;
        }

        return $identityType;
    }
}
