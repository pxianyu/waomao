<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\HttpTestCase;

final class AuthLifecycleTest extends HttpTestCase
{
    public function testInvalidCredentialsDoNotIssueToken(): void
    {
        [$status, $payload] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => 'definitely-wrong',
        ]);

        self::assertSame(200, $status);
        self::assertSame(1, $payload['code'] ?? null);
        self::assertArrayNotHasKey('accessToken', (array)($payload['data'] ?? []));
    }

    #[DataProvider('identities')]
    public function testLoginRefreshAndLogoutRotateAndRevokeTokens(
        string $username,
        string $password,
        string $identityType,
        string $userInfoPath
    ): void {
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => $username,
            'password' => $password,
        ]);
        $accessToken = (string)($login['data']['accessToken'] ?? '');
        $refreshToken = (string)($login['data']['refreshToken'] ?? '');
        self::assertSame(0, $login['code'] ?? null);
        self::assertSame($identityType, $login['data']['identityType'] ?? null);
        self::assertNotSame('', $accessToken);
        self::assertNotSame('', $refreshToken);

        [$status, $userInfo] = $this->json('GET', $userInfoPath, null, $accessToken);
        self::assertSame(200, $status);
        self::assertSame(0, $userInfo['code'] ?? null);

        [, $refresh] = $this->json('POST', '/api/auth/refresh', ['refreshToken' => $refreshToken]);
        $newAccessToken = (string)($refresh['data']['accessToken'] ?? '');
        $newRefreshToken = (string)($refresh['data']['refreshToken'] ?? '');
        self::assertSame(0, $refresh['code'] ?? null);
        self::assertNotSame($accessToken, $newAccessToken);
        self::assertNotSame($refreshToken, $newRefreshToken);

        [$status, $oldAccess] = $this->json('GET', $userInfoPath, null, $accessToken);
        self::assertSame(401, $status);
        self::assertSame(401, $oldAccess['code'] ?? null);
        [, $reusedRefresh] = $this->json('POST', '/api/auth/refresh', ['refreshToken' => $refreshToken]);
        self::assertSame(401, $reusedRefresh['code'] ?? null);

        [$status, $newAccess] = $this->json('GET', $userInfoPath, null, $newAccessToken);
        self::assertSame(200, $status);
        self::assertSame(0, $newAccess['code'] ?? null);

        [, $logout] = $this->json('POST', '/api/auth/logout', [], $newAccessToken);
        self::assertSame(0, $logout['code'] ?? null);
        [$status, $revokedAccess] = $this->json('GET', $userInfoPath, null, $newAccessToken);
        self::assertSame(401, $status);
        self::assertSame(401, $revokedAccess['code'] ?? null);
        [, $revokedRefresh] = $this->json('POST', '/api/auth/refresh', ['refreshToken' => $newRefreshToken]);
        self::assertSame(401, $revokedRefresh['code'] ?? null);
    }

    public static function identities(): iterable
    {
        yield 'merchant' => ['admin', '111111', 'tenant_user', '/api/user/info'];
        yield 'platform' => ['platform_admin', 'Platform@123456', 'platform_admin', '/api/platform/user/info'];
    }

}
