<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\model\User;
use Tests\Support\TestCase;

final class UserTenantResolutionTest extends TestCase
{
    #[DataProvider('tenantAttributes')]
    public function testTenantIdentityIsResolvedWithoutUnsafeFallback(array $attributes, int $expected): void
    {
        $user = new User();
        $user->setRawAttributes($attributes + [
            'id' => 1,
            'username' => 'tenant-resolution-user',
            'status' => 1,
        ], true);

        self::assertSame($expected, $user->merchantId());
    }

    public static function tenantAttributes(): iterable
    {
        yield 'merchant column' => [['merchant_id' => 12], 12];
        yield 'tenant column' => [['tenant_id' => '13'], 13];
        yield 'legacy ext uniacid' => [['ext' => json_encode(['uniacid' => 14], JSON_THROW_ON_ERROR)], 14];
        yield 'missing tenant' => [[], 0];
        yield 'invalid ext' => [['ext' => '{bad-json'], 0];
        yield 'decimal column' => [['merchant_id' => '1.9'], 0];
        yield 'decimal ext' => [['ext' => json_encode(['merchant_id' => '2.7'], JSON_THROW_ON_ERROR)], 0];
    }
}
