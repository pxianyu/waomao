<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\RuntimeRouteContract;
use Tests\Support\TestEnvironment;

final class RouteAuthenticationTest extends HttpTestCase
{
    private const BINARY_GET_ROUTES = [
        '/api/dealer-orders/export',
        '/api/dealer-orders/returns/export',
        '/api/dealer-quotes/export',
        '/api/customers/follow-records/export-all',
        '/api/customers/import-template',
        '/api/export-tasks/download',
        '/api/finance/order-profits/commissions/export',
        '/api/inventory/stocks/export',
        '/api/inventory/stocks/audit-template',
        '/api/masterdata/templates/download',
        '/api/materials/download',
        '/api/product/competitors/export-all',
        '/api/product/competitors/export-current',
        '/api/product/suppliers/export-all',
        '/api/product/suppliers/export-current',
        '/api/product/suppliers/import-template',
        '/api/product/suppliers/summary/export',
        '/api/product/suppliers/summary/import-template',
        '/api/products/export',
        '/api/products/export-current',
        '/api/products/import-template',
        '/api/product/catalogs/download-pdf',
        '/api/product/catalogs/download-excel',
        '/api/quotations/import-template',
        '/api/procurement/orders/templates/download',
        '/api/quotations/export-tasks/download',
        '/api/quotations/templates/download',
        '/api/reports/employee-performance/export-tasks/download',
        '/api/reports/procurement-details/export-tasks/download',
        '/api/reports/quotation-details/export-tasks/download',
        '/api/reports/sales-details/export-tasks/download',
        '/api/reports/shipping-details/export-tasks/download',
        '/api/sales-orders/export-tasks/download',
        '/api/sales-orders/templates/download',
        '/api/sample-orders/templates/download',
        '/api/shipping/orders/export-tasks/download',
        '/api/shipping/orders/templates/download',
        '/api/shipping/orders/templates/merge/download',
    ];

    /** These endpoints require business records created by the dealer and channel HTTP scenarios. */
    private const GET_ROUTES_REQUIRING_FIXTURE = [
        '/api/channel-customers',
        '/api/channel-customers/levels',
        '/api/dealer-accounts/application',
        '/api/dealer-finance/receivables',
        '/api/dealer-orders/returns',
        '/api/dealer-orders/shipments',
        '/api/dealer-trade-documents/detail',
        '/api/dealer-pricing/approvals',
        '/api/dealer-pricing/prices',
        '/api/dealer-rebates/calculate',
        '/api/dealer-rebates/export',
        '/api/stores/detail',
        '/api/stores/replenishments',
    ];

    private static ?string $merchantToken = null;
    private static ?string $platformToken = null;
    private static array $temporaryFixtures = [];
    private static array $temporaryFiles = [];

    public static function tearDownAfterClass(): void
    {
        foreach (self::$temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach (self::$temporaryFixtures as $table => $ids) {
            Db::table($table)->whereIn('id', $ids)->delete();
        }
        self::$temporaryFiles = [];
        self::$temporaryFixtures = [];
        parent::tearDownAfterClass();
    }

    #[DataProvider('publicRoutes')]
    public function testEveryPublicRouteDispatches(string $method, string $uri): void
    {
        [$status, $body] = $this->request(
            $method,
            RuntimeRouteContract::concretePath($uri),
            [],
            RuntimeRouteContract::requestBody($method, $uri)
        );
        $message = "{$method} {$uri}; response=" . substr($body, 0, 500);

        self::assertGreaterThanOrEqual(200, $status, $message);
        self::assertLessThan(500, $status, $message);
        self::assertNotContains($status, [404, 405], $message);

        $payload = json_decode($body, true);
        if (is_array($payload)) {
            self::assertArrayHasKey('code', $payload, $message);
            self::assertArrayHasKey('msg', $payload, $message);
            self::assertArrayHasKey('data', $payload, $message);
            self::assertArrayNotHasKey('traces', $payload, $message);
        }
    }

    #[DataProvider('protectedRoutes')]
    public function testEveryProtectedRouteRejectsMissingBearer(string $surface, string $method, string $uri): void
    {
        [$status, $body] = $this->request($method, RuntimeRouteContract::concretePath($uri));
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(401, $status, "{$surface}: {$method} {$uri}");
        self::assertSame(401, $payload['code'] ?? null, "{$surface}: {$method} {$uri}");
    }

    #[DataProvider('merchantRoutes')]
    public function testPlatformTokenCannotAccessMerchantRoute(string $method, string $uri): void
    {
        [$status, $body] = $this->request(
            $method,
            RuntimeRouteContract::concretePath($uri),
            ['Authorization' => 'Bearer ' . $this->platformToken()]
        );
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(403, $status, "{$method} {$uri}");
        self::assertSame('平台身份不能访问商户端', $payload['msg'] ?? null, "{$method} {$uri}");
    }

    #[DataProvider('platformRoutes')]
    public function testMerchantTokenCannotAccessPlatformRoute(string $method, string $uri): void
    {
        [$status, $body] = $this->request(
            $method,
            RuntimeRouteContract::concretePath($uri),
            ['Authorization' => 'Bearer ' . $this->merchantToken()]
        );
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(403, $status, "{$method} {$uri}");
        self::assertSame('商户身份不能访问平台端', $payload['msg'] ?? null, "{$method} {$uri}");
    }

    /** Route/auth dispatch contract; domain HTTP tests own valid business payloads and side effects. */
    #[DataProvider('correctIdentityRoutes')]
    public function testEveryProtectedRouteDispatchesPastAuthentication(
        string $surface,
        string $method,
        string $uri
    ): void
    {
        if ($method !== 'GET' && getenv('RUN_COMPLETE_TESTS') !== '1') {
            self::markTestSkipped('Mutating route probes require the isolated complete test runner.');
        }

        $token = $surface === 'merchant' ? $this->merchantToken() : $this->platformToken();
        $usesDealerFixture = $method === 'POST' && in_array($uri, [
            '/api/channel-customers/save', '/api/dealer-accounts/save', '/api/dealer-orders/confirm',
            '/api/dealer-quotes/change', '/api/sales-orders/assisted',
        ], true);
        $fixturesBefore = self::$temporaryFixtures;
        try {
            [$status, $body] = $this->request(
                $method,
                $method === 'GET' ? self::getProbePath($uri) : RuntimeRouteContract::concretePath($uri),
                ['Authorization' => 'Bearer ' . $token],
                $usesDealerFixture ? $this->dealerWriteProbe($uri) : RuntimeRouteContract::requestBody($method, $uri)
            );
        } finally {
            if ($usesDealerFixture) {
                // Keep probe-only snapshots out of the follow-up GET acceptance tests.
                foreach (array_reverse(self::$temporaryFixtures, true) as $table => $ids) {
                    $probeIds = array_diff($ids, $fixturesBefore[$table] ?? []);
                    if ($probeIds !== []) {
                        Db::table($table)->whereIn('id', $probeIds)->delete();
                    }
                }
                self::$temporaryFixtures = $fixturesBefore;
            }
        }
        $message = "{$surface}: {$method} {$uri}; response=" . substr($body, 0, 500);

        self::assertGreaterThanOrEqual(200, $status, $message);
        self::assertLessThan(500, $status, $message);
        self::assertNotContains($status, [401, 403, 405], $message);

        $payload = json_decode($body, true);
        if (is_array($payload)) {
            self::assertArrayHasKey('code', $payload, $message);
            self::assertArrayHasKey('msg', $payload, $message);
            self::assertArrayHasKey('data', $payload, $message);
            self::assertArrayNotHasKey('traces', $payload, $message);
            self::assertNotContains((int)($payload['code'] ?? 0), [401, 403], $message);
        }
    }

    #[DataProvider('getRoutesWithoutRequiredFixture')]
    public function testEveryGetRouteWithoutRequiredFixtureReturnsSuccessfulResponse(
        string $surface,
        string $uri
    ): void {
        $headers = match ($surface) {
            'merchant' => ['Authorization' => 'Bearer ' . $this->merchantToken()],
            'platform' => ['Authorization' => 'Bearer ' . $this->platformToken()],
            default => [],
        };
        [$status, $body] = $this->request('GET', $this->successfulGetPath($uri), $headers);
        $message = "{$surface}: GET {$uri}; response=" . substr($body, 0, 500);

        self::assertSame(200, $status, $message);
        if (in_array($uri, self::BINARY_GET_ROUTES, true)) {
            self::assertNotSame('', $body, $message);
            return;
        }

        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, $payload['code'] ?? null, $message);
        self::assertArrayHasKey('data', $payload, $message);
        self::assertArrayNotHasKey('traces', $payload, $message);
    }

    public function testClassifiedGetRouteListsMatchRuntimeInventory(): void
    {
        $runtimeGetRoutes = array_column(array_filter(
            RuntimeRouteContract::all(),
            static fn (array $route): bool => $route['method'] === 'GET'
        ), 'uri');

        self::assertSame(
            [],
            array_values(array_diff(self::GET_ROUTES_REQUIRING_FIXTURE, $runtimeGetRoutes)),
            '夹具路由清单包含已删除或改名的运行时路由'
        );
        self::assertCount(
            count(array_unique(self::GET_ROUTES_REQUIRING_FIXTURE)),
            self::GET_ROUTES_REQUIRING_FIXTURE,
            '夹具路由清单不能重复'
        );
        self::assertSame(
            [],
            array_values(array_diff(self::BINARY_GET_ROUTES, $runtimeGetRoutes)),
            '文件响应清单包含已删除或改名的运行时路由'
        );
        self::assertSame(
            [],
            array_values(array_intersect(self::BINARY_GET_ROUTES, self::GET_ROUTES_REQUIRING_FIXTURE)),
            '文件响应路由不能同时标记为待补夹具'
        );
    }

    public static function protectedRoutes(): iterable
    {
        foreach (RuntimeRouteContract::merchantProtected() as $route) {
            yield 'merchant ' . $route['method'] . ' ' . $route['uri']
                => ['merchant', $route['method'], $route['uri']];
        }
        foreach (RuntimeRouteContract::platformProtected() as $route) {
            yield 'platform ' . $route['method'] . ' ' . $route['uri']
                => ['platform', $route['method'], $route['uri']];
        }
        foreach (RuntimeRouteContract::dealerProtected() as $route) {
            yield 'dealer ' . $route['method'] . ' ' . $route['uri']
                => ['dealer', $route['method'], $route['uri']];
        }
    }

    public static function correctIdentityRoutes(): iterable
    {
        foreach (self::protectedRoutes() as $name => $route) {
            if ($route[0] === 'dealer') {
                continue;
            }
            if ($route[1] === 'GET' && in_array($route[2], self::GET_ROUTES_REQUIRING_FIXTURE, true)) {
                continue;
            }
            if (in_array($route[2], [
                '/api/platform/maintenance/database',
                '/api/platform/maintenance/menu',
            ], true)) {
                continue;
            }
            yield $name => $route;
        }
    }

    public static function getRoutesWithoutRequiredFixture(): iterable
    {
        // The dealer HTTP suite logs in a real dealer and supplies channel and order fixtures.
        $dealer = array_fill_keys(array_column(RuntimeRouteContract::dealerProtected(), 'uri'), true);
        $merchant = [];
        foreach (RuntimeRouteContract::merchantProtected() as $route) {
            $merchant[$route['method'] . ' ' . $route['uri']] = true;
        }
        $platform = [];
        foreach (RuntimeRouteContract::platformProtected() as $route) {
            $platform[$route['method'] . ' ' . $route['uri']] = true;
        }

        foreach (RuntimeRouteContract::all() as $route) {
            if ($route['method'] !== 'GET' || isset($dealer[$route['uri']]) || in_array($route['uri'], self::GET_ROUTES_REQUIRING_FIXTURE, true)) {
                continue;
            }
            $key = $route['method'] . ' ' . $route['uri'];
            $surface = isset($merchant[$key]) ? 'merchant' : (isset($platform[$key]) ? 'platform' : 'public');
            yield $surface . ' GET ' . $route['uri'] => [$surface, $route['uri']];
        }
    }

    public static function publicRoutes(): iterable
    {
        foreach (RuntimeRouteContract::publicRoutes() as $route) {
            yield $route['method'] . ' ' . $route['uri'] => [$route['method'], $route['uri']];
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

    /** Supply the option selector required by these fixture-free GET endpoints. */
    public static function getProbePath(string $uri): string
    {
        return match ($uri) {
            '/api/dealer-credit', '/api/product/catalogs/customers' => $uri . '?store_id=0',
            '/api/dealer-compensation/options', '/api/stores/options' => $uri . '?kind=employee',
            default => RuntimeRouteContract::concretePath($uri),
        };
    }

    private function successfulGetPath(string $uri): string
    {
        if (!in_array($uri, [
            '/api/dealer-quotes/document',
            '/api/materials/download',
            '/api/customers/contacts',
            '/api/customers/contacts/detail',
            '/api/customers/duplicate-check',
            '/api/customers/follow-logs',
            '/api/customers/overview',
            '/api/customers/follow-records/detail',
            '/api/export-tasks/download',
            '/api/finance/order-profits/commissions',
            '/api/finance/order-profits/commissions/export',
            '/api/finance/order-profits/detail',
            '/api/inventory/in-orders/detail',
            '/api/inventory/audits/detail',
            '/api/inventory/out-orders/detail',
            '/api/inventory/pending-inbound/form',
            '/api/inventory/pending-outbound/form',
            '/api/inventory/stocks/audit-template',
            '/api/inventory/stocks/detail',
            '/api/masterdata/templates/download',
            '/api/masterdata/templates/preview',
            '/api/platform/tenants/detail',
            '/api/procurement/orders/follow-records/detail',
            '/api/procurement/orders/follow-info',
            '/api/procurement/orders/inbound-info',
            '/api/procurement/orders/inbound/options',
            '/api/procurement/orders/payment-form',
            '/api/procurement/orders/payment-info',
            '/api/procurement/orders/sales-items',
            '/api/procurement/orders/templates',
            '/api/procurement/orders/templates/download',
            '/api/product/catalogs/download-pdf',
            '/api/product/catalogs/download-excel',
            '/api/product/catalogs/preview',
            '/api/products/detail',
            '/api/quotations/batch-print',
            '/api/quotations/export-tasks/download',
            '/api/quotations/templates',
            '/api/quotations/templates/download',
            '/api/reports/employee-performance/export-tasks/download',
            '/api/reports/procurement-details/export-tasks/download',
            '/api/reports/quotation-details/export-tasks/download',
            '/api/reports/sales-details/export-tasks/download',
            '/api/reports/shipping-details/export-tasks/download',
            '/api/sales-orders/export-tasks/download',
            '/api/sales-orders/follow-records/detail',
            '/api/sales-orders/follow-logs',
            '/api/sales-orders/from-quotation',
            '/api/sales-orders/from-sample',
            '/api/sales-orders/outbound-info',
            '/api/sales-orders/payment-form',
            '/api/sales-orders/payment-info',
            '/api/sales-orders/purchase-info',
            '/api/sales-orders/receipt-form',
            '/api/sales-orders/receipt-info',
            '/api/sales-orders/shipping-info',
            '/api/sales-orders/templates',
            '/api/sales-orders/templates/download',
            '/api/sample-orders/templates',
            '/api/sample-orders/templates/download',
            '/api/shipping/orders/detail',
            '/api/shipping/orders/export-tasks/download',
            '/api/shipping/orders/templates',
            '/api/shipping/orders/templates/download',
            '/api/shipping/orders/templates/merge/download',
            '/api/system/departments/detail',
            '/api/system/roles/permissions',
            '/api/system/users/detail',
        ], true)) {
            return self::getProbePath($uri);
        }

        TestEnvironment::bootWebman();
        $user = Db::table('users')
            ->where('username', 'admin')
            ->whereNull('deleted_at')
            ->first(['id', 'tenant_id']);
        $userId = (int)($user->id ?? 0);
        $tenantId = (int)($user->tenant_id ?? 0);
        if ($userId <= 0 || $tenantId <= 0) {
            throw new RuntimeException('Missing merchant tenant fixture.');
        }

        return match ($uri) {
            '/api/dealer-quotes/document' => $uri . '?id=' . $this->temporaryPublishedQuoteId($tenantId, $userId),
            '/api/materials/download' => $uri . '?id=' . $this->temporaryMaterialId($tenantId),
            '/api/customers/contacts' => $uri . '?customer_id=' . $this->contactFixture($tenantId)->customer_id,
            '/api/customers/contacts/detail' => $uri
                . '?customer_id=' . $this->contactFixture($tenantId)->customer_id
                . '&id=' . $this->contactFixture($tenantId)->id,
            '/api/customers/duplicate-check' => $uri . '?name=' . rawurlencode((string)Db::table('customers')
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->value('name_zh')),
            '/api/customers/follow-logs', '/api/customers/overview' => $uri
                . '?id=' . $this->tenantFixtureId('customers', $tenantId),
            '/api/customers/follow-records/detail' => $uri
                . '?id=' . $this->customerFollowFixtureId($tenantId, $userId),
            '/api/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('employee_stats', $tenantId, $userId),
            '/api/finance/order-profits/detail' => $uri
                . '?id=' . $this->profitFixtureId($tenantId, $userId),
            '/api/finance/order-profits/commissions', '/api/finance/order-profits/commissions/export' => $uri
                . '?snapshot_id=' . $this->profitFixtureId($tenantId, $userId),
            '/api/inventory/audits/detail' => $uri
                . '?id=' . $this->temporaryInventoryAuditId($tenantId, $userId),
            '/api/inventory/in-orders/detail' => $uri
                . '?id=' . $this->tenantFixtureId('inventory_in_orders', $tenantId, false),
            '/api/inventory/out-orders/detail' => $uri
                . '?id=' . $this->temporaryInventoryOutOrderId($tenantId, $userId),
            '/api/inventory/pending-inbound/form' => $uri
                . '?purchase_order_id=' . $this->purchaseOrderFixture($tenantId, $userId)->id,
            '/api/inventory/pending-outbound/form' => $uri
                . '?sales_order_id=' . $this->ownedTenantFixtureId('sales_orders', $tenantId, $userId),
            '/api/inventory/stocks/audit-template' => $uri
                . '?warehouse_id=' . $this->tenantFixtureId('warehouses', $tenantId),
            '/api/inventory/stocks/detail' => $uri . '?id=' . $this->stockFixtureKey($tenantId),
            '/api/masterdata/templates/download', '/api/masterdata/templates/preview' => $uri
                . '?id=' . $this->fixtureId('doc_templates'),
            '/api/platform/tenants/detail' => $uri . '?id=' . $this->fixtureId('waimao_tenants'),
            '/api/procurement/orders/follow-records/detail' => $uri
                . '?id=' . $this->temporaryOrderFollowId('purchase', $tenantId, $userId),
            '/api/procurement/orders/follow-info',
            '/api/procurement/orders/inbound-info',
            '/api/procurement/orders/payment-form',
            '/api/procurement/orders/payment-info',
            '/api/procurement/orders/templates' => $uri
                . '?id=' . $this->ownedTenantFixtureId('purchase_orders', $tenantId, $userId),
            '/api/procurement/orders/templates/download' => $uri
                . '?id=' . $this->ownedTenantFixtureId('purchase_orders', $tenantId, $userId)
                . '&template_id=1',
            '/api/procurement/orders/inbound/options' => $uri
                . '?purchase_order_id=' . $this->ownedTenantFixtureId('purchase_orders', $tenantId, $userId),
            '/api/procurement/orders/sales-items' => $uri
                . '?sales_order_id=' . $this->purchaseOrderFixture($tenantId, $userId)->sales_order_id
                . '&supplier_id=' . $this->purchaseOrderFixture($tenantId, $userId)->supplier_id,
            '/api/product/catalogs/download-pdf', '/api/product/catalogs/download-excel', '/api/product/catalogs/preview' => $uri
                . '?id=' . $this->temporaryFixtureId('product_catalogs', [
                    'tenant_id' => $tenantId, 'name' => 'GET route fixture', 'catalog_no' => 'PC-GET-' . getmypid(),
                ]),
            '/api/products/detail' => $uri . '?id=' . $this->tenantFixtureId('products', $tenantId),
            '/api/quotations/batch-print' => $uri
                . '?ids=' . $this->ownedTenantFixtureId('quotations', $tenantId, $userId),
            '/api/quotations/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('quotation', $tenantId, $userId),
            '/api/quotations/templates' => $uri
                . '?id=' . $this->ownedTenantFixtureId('quotations', $tenantId, $userId),
            '/api/quotations/templates/download' => $uri
                . '?id=' . $this->ownedTenantFixtureId('quotations', $tenantId, $userId)
                . '&template_id=1',
            '/api/reports/employee-performance/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('employee_stats', $tenantId, $userId),
            '/api/reports/procurement-details/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('purchase_stats', $tenantId, $userId),
            '/api/reports/quotation-details/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('quotation_stats', $tenantId, $userId),
            '/api/reports/sales-details/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('sales_stats', $tenantId, $userId),
            '/api/reports/shipping-details/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('shipping_stats', $tenantId, $userId),
            '/api/sales-orders/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('sales', $tenantId, $userId),
            '/api/sales-orders/from-quotation' => $uri
                . '?id=' . $this->ownedTenantFixtureId('quotations', $tenantId, $userId),
            '/api/sales-orders/from-sample' => $uri
                . '?id=' . $this->ownedTenantFixtureId('sample_orders', $tenantId, $userId),
            '/api/sales-orders/follow-records/detail' => $uri
                . '?id=' . $this->temporaryOrderFollowId('sales', $tenantId, $userId),
            '/api/sales-orders/follow-logs',
            '/api/sales-orders/outbound-info',
            '/api/sales-orders/payment-form',
            '/api/sales-orders/payment-info',
            '/api/sales-orders/purchase-info',
            '/api/sales-orders/receipt-form',
            '/api/sales-orders/receipt-info',
            '/api/sales-orders/shipping-info',
            '/api/sales-orders/templates' => $uri
                . '?id=' . $this->ownedTenantFixtureId('sales_orders', $tenantId, $userId),
            '/api/sales-orders/templates/download' => $uri
                . '?id=' . $this->ownedTenantFixtureId('sales_orders', $tenantId, $userId)
                . '&template_id=1',
            '/api/sample-orders/templates' => $uri
                . '?id=' . $this->ownedTenantFixtureId('sample_orders', $tenantId, $userId),
            '/api/sample-orders/templates/download' => $uri
                . '?id=' . $this->ownedTenantFixtureId('sample_orders', $tenantId, $userId)
                . '&template_id=1',
            '/api/shipping/orders/detail' => $uri
                . '?id=' . $this->ownedTenantFixtureId('shipping_orders', $tenantId, $userId),
            '/api/shipping/orders/export-tasks/download' => $uri
                . '?task_id=' . $this->temporaryExportTaskId('shipping', $tenantId, $userId),
            '/api/shipping/orders/templates' => $uri
                . '?id=' . $this->ownedTenantFixtureId('shipping_orders', $tenantId, $userId),
            '/api/shipping/orders/templates/download' => $uri
                . '?id=' . $this->ownedTenantFixtureId('shipping_orders', $tenantId, $userId)
                . '&template_id=1',
            '/api/shipping/orders/templates/merge/download' => $uri
                . '?ids=' . $this->ownedTenantFixtureId('shipping_orders', $tenantId, $userId)
                . '&template_id=1',
            '/api/system/departments/detail' => $uri . '?id=' . $this->tenantFixtureId('departments', $tenantId),
            '/api/system/roles/permissions' => $uri . '?roleId=' . $this->tenantFixtureId('roles', $tenantId),
            '/api/system/users/detail' => $uri . '?id=' . $this->tenantFixtureId('users', $tenantId),
        };
    }

    private function contactFixture(int $tenantId): object
    {
        $contact = Db::table('customer_contacts')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->first(['id', 'customer_id']);
        if ($contact === null) {
            throw new RuntimeException('Missing customer contact fixture.');
        }
        return $contact;
    }

    private function tenantFixtureId(string $table, int $tenantId, bool $softDeletes = true): int
    {
        $query = Db::table($table)->where('tenant_id', $tenantId);
        if ($softDeletes) {
            $query->whereNull('deleted_at');
        }
        $id = (int)$query->orderBy('id')->value('id');
        if ($id <= 0) {
            throw new RuntimeException("Missing {$table} fixture for tenant {$tenantId}.");
        }
        return $id;
    }

    private function ownedTenantFixtureId(string $table, int $tenantId, int $userId): int
    {
        $id = (int)Db::table($table)
            ->where('tenant_id', $tenantId)
            ->where('owner_user_id', $userId)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->value('id');
        if ($id <= 0) {
            throw new RuntimeException("Missing visible {$table} fixture for tenant {$tenantId}.");
        }
        return $id;
    }

    private function purchaseOrderFixture(int $tenantId, int $userId): object
    {
        $purchaseOrder = Db::table('purchase_orders as purchase')
            ->join('purchase_order_items as item', function ($join): void {
                $join->on('item.purchase_order_id', '=', 'purchase.id')
                    ->on('item.tenant_id', '=', 'purchase.tenant_id');
            })
            ->where('purchase.tenant_id', $tenantId)
            ->where('purchase.owner_user_id', $userId)
            ->whereNull('purchase.deleted_at')
            ->whereColumn('item.quantity', '>', 'item.received_qty')
            ->orderBy('purchase.id')
            ->first(['purchase.id', 'purchase.sales_order_id', 'purchase.supplier_id']);
        if ($purchaseOrder === null) {
            throw new RuntimeException("Missing visible purchase order fixture for tenant {$tenantId}.");
        }
        return $purchaseOrder;
    }

    private function temporaryInventoryAuditId(int $tenantId, int $userId): int
    {
        return $this->temporaryFixtureId('inventory_audits', [
            'audit_no' => 'TEST-GET-AUDIT-' . getmypid(),
            'warehouse_id' => $this->tenantFixtureId('warehouses', $tenantId),
            'audit_date' => date('Y-m-d'),
            'status' => 'CREATED',
            'owner_user_id' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'tenant_id' => $tenantId,
        ]);
    }

    private function temporaryInventoryOutOrderId(int $tenantId, int $userId): int
    {
        return $this->temporaryFixtureId('inventory_out_orders', [
            'out_no' => 'TEST-GET-OUT-' . getmypid(),
            'source_type' => 'SALES',
            'source_id' => $this->ownedTenantFixtureId('sales_orders', $tenantId, $userId),
            'warehouse_id' => $this->tenantFixtureId('warehouses', $tenantId),
            'out_date' => date('Y-m-d'),
            'status' => 'CREATED',
            'owner_user_id' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'tenant_id' => $tenantId,
        ]);
    }

    private function temporaryOrderFollowId(string $domain, int $tenantId, int $userId): int
    {
        [$table, $orderTable, $orderKey] = match ($domain) {
            'sales' => ['sales_order_follow_logs', 'sales_orders', 'sales_order_id'],
            'purchase' => ['purchase_order_follow_logs', 'purchase_orders', 'purchase_order_id'],
        };
        $now = date('Y-m-d H:i:s');
        $values = [
            $orderKey => $this->ownedTenantFixtureId($orderTable, $tenantId, $userId),
            'follow_at' => $now,
            'content' => 'GET route fixture',
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
            'tenant_id' => $tenantId,
        ];
        if ($domain === 'sales') {
            $values['follow_method'] = '系统记录';
        }

        return $this->temporaryFixtureId($table, $values);
    }

    private function temporaryFixtureId(string $table, array $values): int
    {
        $id = (int)Db::table($table)->insertGetId($values);
        if ($id <= 0) {
            throw new RuntimeException("Unable to create {$table} fixture.");
        }
        self::$temporaryFixtures[$table][] = $id;
        return $id;
    }

    /** Supply authorized objects and stop at business validation without committing writes. */
    private function dealerWriteProbe(string $uri): array
    {
        TestEnvironment::bootWebman();
        $admin = Db::table('users')->where('username', 'admin')->whereNull('deleted_at')->first(['id', 'tenant_id']);
        self::assertNotNull($admin);
        $marker = 'TEST-DMS-' . bin2hex(random_bytes(5));
        if ($uri === '/api/channel-customers/save') {
            $storeId = $this->temporaryFixtureId('sales_stores', [
                'tenant_id' => $admin->tenant_id,
                'name' => $marker,
                'mode' => 'SHARED',
                'enabled' => 1,
                'address' => '',
                'contact' => '',
                'manager_id' => $admin->id,
                'commission_enabled' => 0,
                'customer_pricing_enabled' => 0,
            ]);
            return ['store_id' => $storeId];
        }

        $owner = ['tenant_id' => $admin->tenant_id, 'owner_user_id' => $admin->id];
        $customerId = $this->temporaryFixtureId('customers', $owner + [
            'customer_no' => $marker,
            'name_zh' => $marker,
            'dealer_status' => 'ACTIVE',
            'is_public_pool' => 0,
        ]);
        $document = $owner + ['customer_id' => $customerId, 'dealer_store_id' => 0, 'currency_code' => 'CNY'];

        return match ($uri) {
            '/api/dealer-accounts/save' => ['customer_id' => $customerId],
            '/api/sales-orders/assisted' => ['customer_id' => $customerId, 'store_id' => 0, 'items' => []],
            '/api/dealer-orders/confirm' => ['id' => $this->temporaryFixtureId('sales_orders', $document + [
                'sales_no' => $marker,
                'order_date' => date('Y-m-d'),
                'sales_status_code' => 'DEALER_CANCELLED',
                'dealer_order_snapshot' => '{"accounting_store_id":0}',
            ])],
            '/api/dealer-quotes/change' => ['action' => 'revoke', 'id' => $this->temporaryFixtureId('quotations', $document + [
                'quotation_no' => $marker,
                'quote_date' => date('Y-m-d'),
                'status' => 'REVOKED',
                'dealer_quote_snapshot' => '{}',
            ])],
        };
    }

    private function temporaryPublishedQuoteId(int $tenantId, int $userId): int
    {
        $marker = 'QA-' . bin2hex(random_bytes(6));
        $owner = ['tenant_id' => $tenantId, 'owner_user_id' => $userId];
        $customerId = $this->temporaryFixtureId('customers', $owner + [
            'customer_no' => $marker, 'name_zh' => $marker, 'dealer_status' => 'ACTIVE', 'is_public_pool' => 0,
        ]);
        return $this->temporaryFixtureId('quotations', $owner + [
            'customer_id' => $customerId, 'quotation_no' => $marker, 'dealer_store_id' => 0,
            'currency_code' => 'CNY', 'status' => 'PUBLISHED', 'quote_date' => date('Y-m-d'),
            'valid_until' => date('Y-m-d', strtotime('+1 day')),
            'dealer_quote_snapshot' => json_encode(['manufacturer' => $marker, 'customer' => $marker], JSON_THROW_ON_ERROR),
        ]);
    }

    private function temporaryMaterialId(int $tenantId): int
    {
        $dir = runtime_path('materials');
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create material directory.');
        }
        $name = 'route-' . bin2hex(random_bytes(6)) . '.txt';
        $path = $dir . '/' . $name;
        $size = file_put_contents($path, $name);
        self::assertSame(strlen($name), $size);
        self::$temporaryFiles[] = $path;
        return $this->temporaryFixtureId('materials', [
            'tenant_id' => $tenantId, 'name' => $name, 'storage_key' => $name,
            'extension' => 'txt', 'mime' => 'text/plain', 'size' => $size,
        ]);
    }

    private function temporaryExportTaskId(string $dataset, int $tenantId, int $userId): int
    {
        $path = runtime_path('exports/route-auth-' . $dataset . '-' . getmypid() . '-' . count(self::$temporaryFiles) . '.csv');
        $content = "\xEF\xBB\xBFdataset\n{$dataset}\n";
        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException("Unable to create {$dataset} export fixture.");
        }
        self::$temporaryFiles[] = $path;
        $now = date('Y-m-d H:i:s');

        return $this->temporaryFixtureId('report_export_tasks', [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'dataset' => $dataset,
            'selected_ids' => null,
            'filter_params' => null,
            'status' => 'SUCCESS',
            'file_path' => $path,
            'file_name' => basename($path),
            'row_count' => 1,
            'error_message' => null,
            'finished_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function stockFixtureKey(int $tenantId): string
    {
        $stock = Db::table('stock_ledgers')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->first(['warehouse_id', 'product_id']);
        if ($stock === null) {
            throw new RuntimeException("Missing stock fixture for tenant {$tenantId}.");
        }
        return (int)$stock->warehouse_id . '-' . (int)$stock->product_id;
    }

    private function customerFollowFixtureId(int $tenantId, int $userId): int
    {
        $id = (int)Db::table('customer_follow_logs as log')
            ->join('customers as customer', function ($join): void {
                $join->on('customer.id', '=', 'log.customer_id')
                    ->on('customer.tenant_id', '=', 'log.tenant_id');
            })
            ->where('log.tenant_id', $tenantId)
            ->where('customer.owner_user_id', $userId)
            ->whereNull('customer.deleted_at')
            ->orderBy('log.id')
            ->value('log.id');
        if ($id <= 0) {
            throw new RuntimeException("Missing visible customer follow fixture for tenant {$tenantId}.");
        }
        return $id;
    }

    private function profitFixtureId(int $tenantId, int $userId): int
    {
        $id = (int)Db::table('order_profit_snapshots as snapshot')
            ->join('sales_orders as sales', function ($join): void {
                $join->on('sales.id', '=', 'snapshot.sales_order_id')
                    ->on('sales.tenant_id', '=', 'snapshot.tenant_id');
            })
            ->where('snapshot.tenant_id', $tenantId)
            ->where('sales.owner_user_id', $userId)
            ->whereNull('sales.deleted_at')
            ->orderBy('snapshot.id')
            ->value('snapshot.id');
        if ($id <= 0) {
            throw new RuntimeException("Missing visible order profit fixture for tenant {$tenantId}.");
        }
        return $id;
    }

    private function fixtureId(string $table): int
    {
        $id = (int)Db::table($table)->whereNull('deleted_at')->orderBy('id')->value('id');
        if ($id <= 0) {
            throw new RuntimeException("Missing {$table} fixture.");
        }
        return $id;
    }

    private function merchantToken(): string
    {
        if (self::$merchantToken !== null) {
            return self::$merchantToken;
        }

        TestEnvironment::bootWebman();
        $packageId = (int)Db::table('waimao_tenants')->where('id', 1)->value('package_id');
        foreach ([
            'waimao.menu.DmsCredit' => 'menu',
            'waimao.page.dealer_credit' => 'page',
            'waimao.page.dealer_credit.view' => 'action',
            'waimao.page.dealer_credit.update' => 'action',
            'waimao.menu.DmsTradeDocuments' => 'menu',
            'waimao.page.dealer_trade_documents' => 'page',
            'waimao.page.dealer_trade_documents.view' => 'action',
            'waimao.page.dealer_trade_documents.create' => 'action',
            'waimao.menu.DmsOperationLogs' => 'menu',
            'waimao.page.operation_logs' => 'page',
            'waimao.page.operation_logs.view' => 'action',
            'waimao.menu.DmsRebates' => 'menu',
            'waimao.page.dealer_rebates' => 'page',
            'waimao.page.dealer_rebates.view' => 'action',
            'waimao.page.dealer_rebates.export' => 'action',
            'waimao.menu.DmsPromotions' => 'menu',
            'waimao.page.dealer_promotions' => 'page',
            'waimao.page.dealer_promotions.view' => 'action',
            'waimao.menu.DmsCatalogTemplates' => 'menu',
            'waimao.page.product_catalog_templates' => 'page',
            'waimao.page.product_catalog_templates.view' => 'action',
        ] as $permissionKey => $permissionType) {
            $permission = Db::table('waimao_package_permissions')->where([
                'package_id' => $packageId, 'permission_key' => $permissionKey,
            ]);
            if (!$permission->exists()) {
                self::$temporaryFixtures['waimao_package_permissions'][] = (int)$permission->insertGetId([
                    'package_id' => $packageId, 'permission_key' => $permissionKey, 'permission_type' => $permissionType,
                ]);
            }
        }

        return self::$merchantToken = $this->login('admin', getenv('TEST_DEALER_ADMIN_PASSWORD') ?: '111111', 'tenant_user');
    }

    private function platformToken(): string
    {
        return self::$platformToken ??= $this->login('platform_admin', 'Platform@123456', 'platform_admin');
    }

    private function login(string $username, string $password, string $identityType): string
    {
        [$status, $body] = $this->request('POST', '/api/auth/login', [], [
            'username' => $username,
            'password' => $password,
        ]);
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $token = (string)($payload['data']['accessToken'] ?? '');
        if ($status !== 200 || ($payload['data']['identityType'] ?? null) !== $identityType || $token === '') {
            throw new RuntimeException("Unable to create {$identityType} test token.");
        }

        return $token;
    }
}
