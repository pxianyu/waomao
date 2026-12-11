<?php

declare(strict_types=1);

namespace Tests\HttpMaintenance;

use PHPUnit\Framework\Attributes\DataProvider;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class PlatformMaintenanceHttpTest extends HttpTestCase
{
    private static ?string $platformToken = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_COMPLETE_TESTS') !== '1') {
            self::markTestSkipped('Maintenance HTTP checks require the isolated complete test runner.');
        }
    }

    #[DataProvider('maintenanceRoutes')]
    public function testMaintenanceRouteRunsAtEndOfCompleteSuite(
        string $path,
        string $countKey,
        int $minimum
    ): void {
        [$status, $body] = $this->request(
            'POST',
            $path,
            ['Authorization' => 'Bearer ' . $this->platformToken()],
            [],
            120
        );
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $status, $body);
        self::assertSame(0, $payload['code'] ?? null, $body);
        self::assertGreaterThanOrEqual($minimum, (int)($payload['data'][$countKey] ?? 0), $body);
    }

    public static function maintenanceRoutes(): iterable
    {
        yield 'database' => ['/api/platform/maintenance/database', 'providerCount', 2];
        yield 'menu' => ['/api/platform/maintenance/menu', 'merchantPageCount', 36];
    }

    /** The maintenance screen reads the live schema catalog. */
    public function testDatabaseStatusReturnsRealTables(): void
    {
        [, $payload] = $this->json('GET', '/api/platform/maintenance/database-status', null, $this->platformToken());
        self::assertSame(0, $payload['code']);
        self::assertContains('vue_menus', array_column($payload['data']['tables'], 'name'));
        self::assertCount($payload['data']['tableCount'], $payload['data']['tables']);
    }

    /** A malformed permission submission must not replace the configured permissions. */
    public function testMalformedPackagePermissionFormPreservesGrants(): void
    {
        $token = $this->platformToken();
        [, $query] = $this->json('GET', '/api/platform/packages?limit=20', null, $token);
        $packages = array_column($query['data']['records'], null, 'code');
        $id = $packages['standard']['id'];
        $path = '/api/platform/packages/permissions?packageId=' . $id;
        [, $before] = $this->json('GET', $path, null, $token);

        [, $rejected] = $this->json('POST', '/api/platform/packages/permissions/save', [
            'packageId' => $id,
            'permissions' => 'waimao.page.dealer_orders.view',
            'actions' => [],
        ], $token);
        self::assertSame(422, $rejected['code']);
        [, $after] = $this->json('GET', $path, null, $token);
        self::assertSame($before['data']['checked'], $after['data']['checked']);
    }

    /** A package selection changes menus and API access for an existing merchant token. */
    public function testPackageMenuSelectionControlsMerchantMenusAndRoutes(): void
    {
        TestEnvironment::bootWebman();
        $platform = $this->platformToken();
        [, $merchant] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => getenv('TEST_DEALER_ADMIN_PASSWORD') ?: '111111',
        ]);
        self::assertSame(0, $merchant['code']);
        $token = $merchant['data']['accessToken'];
        $tenantId = (int)$merchant['data']['user']['tenantId'];
        $tenant = Db::table('waimao_tenants')->where('id', $tenantId);
        $original = $tenant->value('package_id');
        self::assertGreaterThan(0, $original);

        [, $created] = $this->json('POST', '/api/platform/packages/save', [
            'name' => '套餐菜单回归',
            'code' => 'menu_test_' . bin2hex(random_bytes(6)),
        ], $platform);
        self::assertSame(0, $created['code'], json_encode($created));
        $packageId = $created['data']['id'];
        try {
            $tenant->update(['package_id' => $packageId]);
            $path = '/api/platform/packages/permissions';
            [, $catalog] = $this->json('GET', $path . '?packageId=' . $packageId, null, $platform);
            $labels = array_column($catalog['data']['catalog']['pages'], 'title', 'authMark');
            self::assertSame('发货 / 出库', $labels['waimao.menu.DmsShipments']);
            self::assertSame('销售订单', $labels['waimao.menu.DmsOrders']);
            self::assertArrayNotHasKey('waimao.page.Index_panle', $labels);

            [, $saved] = $this->json('POST', $path . '/save', [
                'packageId' => $packageId, 'permissions' => ['waimao.menu.DmsShipments'], 'actions' => [],
            ], $platform);
            self::assertSame(['waimao.menu.DmsShipments'], $saved['data']['checked']);
            [, $merchantMenus] = $this->json('GET', '/api/system/menus', null, $token);
            self::assertSame(['DmsShipments'], array_column($merchantMenus['data'][0]['children'], 'name'));
            self::assertSame(0, $this->json('GET', '/api/dealer-orders', null, $token)[1]['code']);
            self::assertSame(403, $this->json('POST', '/api/dealer-orders/confirm', ['id' => 1], $token)[0]);
            self::assertSame(403, $this->json('GET', '/api/dealer-finance/vouchers', null, $token)[0]);
            self::assertSame(403, $this->request('GET', '/api/dealer-orders/export', ['Authorization' => 'Bearer ' . $token])[0]);
            self::assertSame(403, $this->request('GET', '/api/dealer-orders/export?document=shipments', ['Authorization' => 'Bearer ' . $token])[0]);

            [, $rejected] = $this->json('POST', $path . '/save', [
                'packageId' => $packageId, 'permissions' => ['waimao.menu.DmsShipments'], 'actions' => ['waimao.page.dealer_orders.settle'],
            ], $platform);
            self::assertSame(422, $rejected['code']);
            self::assertSame(['waimao.menu.DmsShipments'], $this->json('GET', $path . '?packageId=' . $packageId, null, $platform)[1]['data']['checked']);
            $this->json('POST', $path . '/save', ['packageId' => $packageId, 'permissions' => [], 'actions' => []], $platform);
            self::assertSame([], $this->json('GET', '/api/system/menus', null, $token)[1]['data']);
            self::assertSame(403, $this->json('GET', '/api/dealer-orders', null, $token)[0]);
        } finally {
            $tenant->update(['package_id' => $original]);
            Db::table('waimao_package_permissions')->where('package_id', $packageId)->delete();
            Db::table('waimao_packages')->where('id', $packageId)->delete();
        }
    }

    private function platformToken(): string
    {
        if (self::$platformToken !== null) {
            return self::$platformToken;
        }

        [$status, $body] = $this->request('POST', '/api/auth/login', [], [
            'username' => 'platform_admin',
            'password' => 'Platform@123456',
        ]);
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(200, $status, $body);
        self::$platformToken = (string)($payload['data']['accessToken'] ?? '');
        self::assertNotSame('', self::$platformToken, $body);

        return self::$platformToken;
    }
}
