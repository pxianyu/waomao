<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\merchant\support\AuthIdentityType;
use Tests\Support\TestCase;

final class AuthIdentityTypeTest extends TestCase
{
    public function testLegacyAndMissingMerchantIdentityNormalizeToTenantUser(): void
    {
        self::assertSame(AuthIdentityType::TENANT_USER, AuthIdentityType::normalize(null));
        self::assertSame(AuthIdentityType::TENANT_USER, AuthIdentityType::normalize(''));
        self::assertSame(AuthIdentityType::TENANT_USER, AuthIdentityType::normalize('merchant_user'));
    }

    public function testCurrentIdentityTypesArePreserved(): void
    {
        self::assertSame(AuthIdentityType::PLATFORM_ADMIN, AuthIdentityType::normalize('platform_admin'));
        self::assertSame(AuthIdentityType::MERCHANT_IMPERSONATION, AuthIdentityType::normalize('merchant_impersonation'));
    }
}
