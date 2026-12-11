<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\service\auth\ApiPermissionPolicy;
use app\merchant\service\menu\VueMenuService;
use app\platform\service\PlatformApiPermissionPolicy;
use Tests\Support\RuntimeRouteContract;
use Tests\Support\TestCase;

final class ApiPermissionPolicyCoverageTest extends TestCase
{
    public function testOnlyDeclaredPublicRoutesArePublic(): void
    {
        $expected = [
            'GET /health',
            'POST /api/auth/login',
            'POST /api/auth/logout',
            'POST /api/auth/refresh',
            'POST /api/auth/register',
            'POST /api/dealer/auth/activate',
            'POST /api/dealer/auth/application',
            'POST /api/dealer/auth/login',
            'POST /api/dealer/auth/logout',
            'POST /api/dealer/digital-catalogs/shared',
            'POST /api/dealer/quotes/shared',
            'POST /api/merchant/auth/login',
            'POST /api/merchant/auth/logout',
            'POST /api/merchant/auth/refresh',
            'POST /api/merchant/auth/register',
        ];
        $actual = array_map(
            static fn (array $route): string => $route['method'] . ' ' . $route['uri'],
            RuntimeRouteContract::publicRoutes()
        );

        sort($expected);
        sort($actual);
        self::assertSame($expected, $actual);
    }

    #[DataProvider('merchantRoutes')]
    public function testMerchantProtectedRouteHasCurrentPermissionPolicy(string $method, string $uri): void
    {
        $permissions = (new ApiPermissionPolicy())->requiredPermissions(
            RuntimeRouteContract::policyRequest($method, $uri)
        );

        self::assertNotSame(['waimao.api.unmapped'], $permissions, "{$method} {$uri}");
        if (in_array($uri, [
            '/api/user/info', '/api/user/access', '/api/system/menus', '/api/v3/system/menus',
            '/api/materials', '/api/materials/download', '/api/materials/upload',
        ], true)) {
            self::assertSame([], $permissions, "{$method} {$uri}");
            return;
        }

        self::assertNotSame([], $permissions, "{$method} {$uri}");
        foreach ($permissions as $permission) {
            self::assertMatchesRegularExpression('/^waimao\.(?:page|source)\./', $permission, "{$method} {$uri}");
        }
    }

    #[DataProvider('platformRoutes')]
    public function testPlatformProtectedRouteHasCurrentPermissionPolicy(string $method, string $uri): void
    {
        $permissions = (new PlatformApiPermissionPolicy())->requiredPermissions(
            RuntimeRouteContract::policyRequest($method, $uri)
        );

        self::assertNotNull($permissions, "{$method} {$uri}");
        if (in_array($uri, ['/api/platform/user/info', '/api/platform/system/menus'], true)) {
            self::assertSame([], $permissions, "{$method} {$uri}");
            return;
        }

        self::assertNotSame([], $permissions, "{$method} {$uri}");
        foreach ($permissions as $permission) {
            self::assertStringStartsWith('platform.', $permission, "{$method} {$uri}");
        }
    }

    public function testEveryResolvedMerchantPermissionExistsInPublicCatalog(): void
    {
        $catalog = array_fill_keys((array)(new VueMenuService())->permissionPayload()['permissions'], true);

        foreach (RuntimeRouteContract::merchantProtected() as $route) {
            $permissions = (new ApiPermissionPolicy())->requiredPermissions(
                RuntimeRouteContract::policyRequest($route['method'], $route['uri'])
            );
            foreach ($permissions as $permission) {
                self::assertArrayHasKey($permission, $catalog, $route['method'] . ' ' . $route['uri']);
            }
        }
    }

    public function testPermissionPayloadUsesReadableActionTitles(): void
    {
        $actions = (array)(new VueMenuService())->permissionPayload()['actions'];

        foreach ($actions as $action) {
            $title = trim((string)($action['title'] ?? ''));
            $actionMark = trim((string)($action['actionAuthMark'] ?? ''));
            self::assertNotSame('', $title, (string)($action['authMark'] ?? ''));
            self::assertFalse(str_ends_with($title, ' / ' . $actionMark), (string)($action['authMark'] ?? ''));
        }
    }

    public static function merchantRoutes(): iterable
    {
        foreach (RuntimeRouteContract::merchantProtected() as $route) {
            yield $route['method'] . ' ' . $route['uri'] => [$route['method'], $route['uri']];
        }
    }

    public static function platformRoutes(): iterable
    {
        foreach (RuntimeRouteContract::platformProtected() as $route) {
            yield $route['method'] . ' ' . $route['uri'] => [$route['method'], $route['uri']];
        }
    }
}
