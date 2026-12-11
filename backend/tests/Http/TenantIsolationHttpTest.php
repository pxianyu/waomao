<?php

declare(strict_types=1);

namespace Tests\Http;

use app\merchant\model\Quotation;
use app\merchant\model\SalesOrder;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class TenantIsolationHttpTest extends HttpTestCase
{
    public function testCustomerReadUpdateDeleteAndActionAreIsolatedAcrossTenants(): void
    {
        [, $merchantLogin] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $merchantToken = (string)($merchantLogin['data']['accessToken'] ?? '');
        $merchantTenantId = (int)($merchantLogin['data']['user']['tenantId'] ?? 0);
        self::assertNotSame('', $merchantToken);
        self::assertGreaterThan(0, $merchantTenantId);

        [, $platformLogin] = $this->json('POST', '/api/auth/login', [
            'username' => 'platform_admin',
            'password' => 'Platform@123456',
        ]);
        $platformToken = (string)($platformLogin['data']['accessToken'] ?? '');
        self::assertNotSame('', $platformToken);

        [$foreignTenantId, $foreignToken] = $this->impersonateAnotherTenant($platformToken, $merchantTenantId);
        self::assertNotSame($merchantTenantId, $foreignTenantId);
        self::assertNotSame('', $foreignToken);
        [, $foreignInfo] = $this->json('GET', '/api/user/info', null, $foreignToken);
        self::assertSame(
            $foreignTenantId,
            $foreignInfo['data']['tenantId'] ?? null,
            json_encode($foreignInfo, JSON_UNESCAPED_UNICODE)
        );

        $name = 'Automation Foreign Customer ' . bin2hex(random_bytes(5));
        [, $created] = $this->json('POST', '/api/customers/save', [
            'name_zh' => $name,
            'tenant_id' => $merchantTenantId,
        ], $foreignToken);
        self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));

        $foreignCustomerId = 0;
        try {
            [, $list] = $this->json(
                'GET',
                '/api/customers?keyword=' . rawurlencode($name) . '&limit=20',
                null,
                $foreignToken
            );
            self::assertSame(0, $list['code'] ?? null, json_encode($list, JSON_UNESCAPED_UNICODE));
            foreach ((array)($list['data']['records'] ?? []) as $record) {
                if (($record['name_zh'] ?? null) === $name) {
                    $foreignCustomerId = (int)($record['id'] ?? 0);
                    break;
                }
            }
            self::assertGreaterThan(
                0,
                $foreignCustomerId,
                json_encode($list['data']['records'] ?? [], JSON_UNESCAPED_UNICODE)
            );

            [, $foreignDetail] = $this->json(
                'GET',
                '/api/customers/detail?id=' . $foreignCustomerId,
                null,
                $foreignToken
            );
            self::assertSame($name, $foreignDetail['data']['detail']['name_zh'] ?? null);

            [, $read] = $this->json(
                'GET',
                '/api/customers/detail?id=' . $foreignCustomerId,
                null,
                $merchantToken
            );
            $this->assertCustomerHidden($read, 'read');

            [, $update] = $this->json('POST', '/api/customers/save', [
                'id' => $foreignCustomerId,
                'name_zh' => 'Cross Tenant Update Must Fail',
            ], $merchantToken);
            $this->assertCustomerHidden($update, 'update');

            [, $delete] = $this->json(
                'POST',
                '/api/customers/delete',
                ['ids' => (string)$foreignCustomerId],
                $merchantToken
            );
            $this->assertCustomerHidden($delete, 'delete');

            [, $action] = $this->json(
                'POST',
                '/api/customers/batch/public-pool',
                ['ids' => (string)$foreignCustomerId],
                $merchantToken
            );
            $this->assertCustomerHidden($action, 'action');

            [, $unchanged] = $this->json(
                'GET',
                '/api/customers/detail?id=' . $foreignCustomerId,
                null,
                $foreignToken
            );
            self::assertSame($name, $unchanged['data']['detail']['name_zh'] ?? null);
        } finally {
            if ($foreignCustomerId > 0) {
                $this->json(
                    'POST',
                    '/api/customers/delete',
                    ['ids' => (string)$foreignCustomerId],
                    $foreignToken
                );
            }
        }
    }

    public function testProductReadUpdateDeleteAndActionAreIsolatedAcrossTenants(): void
    {
        [, $merchantLogin] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $merchantToken = (string)($merchantLogin['data']['accessToken'] ?? '');
        $merchantTenantId = (int)($merchantLogin['data']['user']['tenantId'] ?? 0);
        self::assertNotSame('', $merchantToken);
        self::assertGreaterThan(0, $merchantTenantId);

        [, $platformLogin] = $this->json('POST', '/api/auth/login', [
            'username' => 'platform_admin',
            'password' => 'Platform@123456',
        ]);
        $platformToken = (string)($platformLogin['data']['accessToken'] ?? '');
        self::assertNotSame('', $platformToken);

        [$foreignTenantId, $foreignToken] = $this->impersonateAnotherTenant($platformToken, $merchantTenantId);
        self::assertNotSame($merchantTenantId, $foreignTenantId);

        $suffix = bin2hex(random_bytes(5));
        $marker = 'Automation Foreign Product ' . $suffix;
        $categoryName = 'Automation Category ' . $suffix;
        $unitName = 'Automation Unit ' . $suffix;
        $unitCode = 'AU' . strtoupper($suffix);
        $foreignCategoryId = 0;
        $foreignUnitId = 0;
        $foreignProductId = 0;

        try {
            [, $categoryCreated] = $this->json('POST', '/api/products/types/save', [
                'name' => $categoryName,
                'sort' => 9999,
            ], $foreignToken);
            self::assertSame(0, $categoryCreated['code'] ?? null, json_encode($categoryCreated, JSON_UNESCAPED_UNICODE));
            [, $categories] = $this->json(
                'GET',
                '/api/products/types?keyword=' . rawurlencode($categoryName) . '&limit=20',
                null,
                $foreignToken
            );
            $foreignCategoryId = $this->findRecordId($categories, 'name', $categoryName);
            self::assertGreaterThan(0, $foreignCategoryId);

            [, $unitCreated] = $this->json('POST', '/api/product/units/save', [
                'unit_name' => $unitName,
                'unit_code' => $unitCode,
            ], $foreignToken);
            self::assertSame(0, $unitCreated['code'] ?? null, json_encode($unitCreated, JSON_UNESCAPED_UNICODE));
            [, $units] = $this->json(
                'GET',
                '/api/product/units?keyword=' . rawurlencode($unitCode) . '&limit=20',
                null,
                $foreignToken
            );
            $foreignUnitId = $this->findRecordId($units, 'unit_code', $unitCode);
            self::assertGreaterThan(0, $foreignUnitId);

            [, $foreignMeta] = $this->json('GET', '/api/products/meta', null, $foreignToken);
            [, $merchantMeta] = $this->json('GET', '/api/products/meta', null, $merchantToken);
            $foreignPayload = $this->productPayload($foreignMeta, $marker);
            $merchantPayload = $this->productPayload($merchantMeta, 'Cross Tenant Product Update Must Fail');

            [, $created] = $this->json('POST', '/api/products/save', $foreignPayload, $foreignToken);
            $foreignProductId = (int)($created['data']['product_id'] ?? 0);
            self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));
            self::assertGreaterThan(0, $foreignProductId);

            [, $foreignDetail] = $this->json(
                'GET',
                '/api/products/detail?id=' . $foreignProductId,
                null,
                $foreignToken
            );
            self::assertSame($marker, $foreignDetail['data']['detail']['name_zh'] ?? null);

            [, $read] = $this->json(
                'GET',
                '/api/products/detail?id=' . $foreignProductId,
                null,
                $merchantToken
            );
            $this->assertProductHidden($read, 'read');

            [, $update] = $this->json(
                'POST',
                '/api/products/save',
                ['id' => $foreignProductId] + $merchantPayload,
                $merchantToken
            );
            $this->assertProductHidden($update, 'update');

            [, $delete] = $this->json(
                'POST',
                '/api/products/delete',
                ['ids' => (string)$foreignProductId],
                $merchantToken
            );
            $this->assertProductHidden($delete, 'delete');

            [, $action] = $this->json('POST', '/api/products/bulk-category', [
                'ids' => (string)$foreignProductId,
                'category_id' => $merchantPayload['category_id'],
            ], $merchantToken);
            $this->assertProductHidden($action, 'action');

            [, $unchanged] = $this->json(
                'GET',
                '/api/products/detail?id=' . $foreignProductId,
                null,
                $foreignToken
            );
            self::assertSame($marker, $unchanged['data']['detail']['name_zh'] ?? null);
            self::assertSame(
                $foreignPayload['category_id'],
                $unchanged['data']['detail']['category_id'] ?? null
            );
        } finally {
            if ($foreignProductId > 0) {
                $this->json(
                    'POST',
                    '/api/products/delete',
                    ['ids' => (string)$foreignProductId],
                    $foreignToken
                );
            }
            if ($foreignCategoryId > 0) {
                $this->json(
                    'POST',
                    '/api/products/types/delete',
                    ['ids' => (string)$foreignCategoryId],
                    $foreignToken
                );
            }
            if ($foreignUnitId > 0) {
                $this->json(
                    'POST',
                    '/api/product/units/delete',
                    ['ids' => (string)$foreignUnitId],
                    $foreignToken
                );
            }
        }
    }

    public function testSalesOrderReadUpdateDeleteAndActionAreIsolatedAcrossTenants(): void
    {
        [, $merchantLogin] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $merchantToken = (string)($merchantLogin['data']['accessToken'] ?? '');
        $merchantTenantId = (int)($merchantLogin['data']['user']['tenantId'] ?? 0);
        self::assertNotSame('', $merchantToken);
        self::assertGreaterThan(0, $merchantTenantId);

        [, $platformLogin] = $this->json('POST', '/api/auth/login', [
            'username' => 'platform_admin',
            'password' => 'Platform@123456',
        ]);
        $platformToken = (string)($platformLogin['data']['accessToken'] ?? '');
        self::assertNotSame('', $platformToken);
        [, $foreignToken] = $this->impersonateAnotherTenant($platformToken, $merchantTenantId);

        [, $customers] = $this->json('GET', '/api/sales-orders/customers?keyword=', null, $merchantToken);
        [, $products] = $this->json('GET', '/api/sales-orders/products?page=1&limit=1', null, $merchantToken);
        $customerId = $this->firstPositiveValue($customers, 'value');
        $productId = $this->firstPositiveValue($products, 'product_id');
        self::assertGreaterThan(0, $customerId, 'sales order customer fixture');
        self::assertGreaterThan(0, $productId, 'sales order product fixture');

        $marker = 'Automation Tenant Sales Order ' . bin2hex(random_bytes(5));
        $payload = [
            'customer_id' => $customerId,
            'order_date' => date('Y-m-d'),
            'currency_code' => 'CNY',
            'exchange_rate' => '1',
            'remark' => $marker,
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1',
                'unit_price' => '12.34',
                'remark' => $marker,
            ]],
        ];
        [, $created] = $this->json('POST', '/api/sales-orders/save', $payload, $merchantToken);
        $salesOrderId = (int)($created['data']['id'] ?? 0);
        self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));
        self::assertGreaterThan(0, $salesOrderId);

        try {
            [, $read] = $this->json(
                'GET',
                '/api/sales-orders/detail?id=' . $salesOrderId,
                null,
                $foreignToken
            );
            $this->assertSalesOrderHidden($read, 'read');

            [, $update] = $this->json(
                'POST',
                '/api/sales-orders/save',
                ['id' => $salesOrderId] + $payload,
                $foreignToken
            );
            $this->assertSalesOrderHidden($update, 'update');

            [, $delete] = $this->json(
                'POST',
                '/api/sales-orders/delete',
                ['ids' => (string)$salesOrderId],
                $foreignToken
            );
            $this->assertSalesOrderHidden($delete, 'delete');

            [, $action] = $this->json('POST', '/api/sales-orders/remark/save', [
                'id' => $salesOrderId,
                'remark' => 'Cross Tenant Remark Must Fail',
            ], $foreignToken);
            $this->assertSalesOrderHidden($action, 'action');

            [, $unchanged] = $this->json(
                'GET',
                '/api/sales-orders/detail?id=' . $salesOrderId,
                null,
                $merchantToken
            );
            self::assertSame($marker, $unchanged['data']['payload']['defaults']['remark'] ?? null);
        } finally {
            $this->json(
                'POST',
                '/api/sales-orders/delete',
                ['ids' => (string)$salesOrderId],
                $merchantToken
            );
        }
    }

    public function testTradeDocumentsRejectMissingAndInvalidRequiredDates(): void
    {
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $token = (string)($login['data']['accessToken'] ?? '');
        self::assertNotSame('', $token);

        [, $customers] = $this->json('GET', '/api/sales-orders/customers?keyword=', null, $token);
        [, $products] = $this->json('GET', '/api/sales-orders/products?page=1&limit=1', null, $token);
        $customerId = $this->firstPositiveValue($customers, 'value');
        $productId = $this->firstPositiveValue($products, 'product_id');
        self::assertGreaterThan(0, $customerId);
        self::assertGreaterThan(0, $productId);

        $base = [
            'customer_id' => $customerId,
            'currency_code' => 'CNY',
            'exchange_rate' => '1',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1',
                'unit_price' => '12.34',
            ]],
        ];

        foreach ([
            ['/api/quotations/save', 'quote_date', '', '报价日期不能为空'],
            ['/api/quotations/save', 'quote_date', '2026-02-31', '报价日期格式错误'],
            ['/api/sales-orders/save', 'order_date', '', '订单日期不能为空'],
            ['/api/sales-orders/save', 'order_date', '2026-02-31', '订单日期格式错误'],
        ] as [$path, $field, $value, $message]) {
            [, $response] = $this->json('POST', $path, $base + [$field => $value], $token);
            self::assertSame(1, $response['code'] ?? null, $path . ':' . $value);
            self::assertSame($message, $response['msg'] ?? null, $path . ':' . $value);
            self::assertArrayNotHasKey('traces', $response, $path . ':' . $value);
        }
    }

    public function testTradeDocumentsPersistBlankOptionalDatesAsNull(): void
    {
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $token = (string)($login['data']['accessToken'] ?? '');
        self::assertNotSame('', $token);

        [, $customers] = $this->json('GET', '/api/sales-orders/customers?keyword=', null, $token);
        [, $products] = $this->json('GET', '/api/sales-orders/products?page=1&limit=1', null, $token);
        $customerId = $this->firstPositiveValue($customers, 'value');
        $productId = $this->firstPositiveValue($products, 'product_id');
        self::assertGreaterThan(0, $customerId);
        self::assertGreaterThan(0, $productId);

        $base = [
            'customer_id' => $customerId,
            'currency_code' => 'CNY',
            'exchange_rate' => '1',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1',
                'unit_price' => '12.34',
            ]],
        ];
        $quotationId = 0;
        $salesOrderId = 0;

        try {
            [, $quotation] = $this->json('POST', '/api/quotations/save', $base + [
                'quote_date' => date('Y-m-d'),
                'valid_until' => '',
            ], $token);
            $quotationId = (int)($quotation['data']['id'] ?? 0);
            self::assertSame(0, $quotation['code'] ?? null, json_encode($quotation, JSON_UNESCAPED_UNICODE));
            self::assertGreaterThan(0, $quotationId);

            [, $salesOrder] = $this->json('POST', '/api/sales-orders/save', $base + [
                'order_date' => date('Y-m-d'),
                'delivery_date' => '',
            ], $token);
            $salesOrderId = (int)($salesOrder['data']['id'] ?? 0);
            self::assertSame(0, $salesOrder['code'] ?? null, json_encode($salesOrder, JSON_UNESCAPED_UNICODE));
            self::assertGreaterThan(0, $salesOrderId);

            TestEnvironment::bootWebman();
            self::assertNull(Quotation::query()->where('id', $quotationId)->value('valid_until'));
            self::assertNull(SalesOrder::query()->where('id', $salesOrderId)->value('delivery_date'));

            [, $quotationUpdated] = $this->json('POST', '/api/quotations/save', ['id' => $quotationId] + $base + [
                'quote_date' => date('Y-m-d'),
                'valid_until' => '2030-12-31',
            ], $token);
            [, $salesOrderUpdated] = $this->json('POST', '/api/sales-orders/save', ['id' => $salesOrderId] + $base + [
                'order_date' => date('Y-m-d'),
                'delivery_date' => '2030-12-31',
            ], $token);
            self::assertSame(0, $quotationUpdated['code'] ?? null);
            self::assertSame(0, $salesOrderUpdated['code'] ?? null);
            self::assertSame('2030-12-31', Quotation::query()->where('id', $quotationId)->value('valid_until'));
            self::assertSame('2030-12-31', SalesOrder::query()->where('id', $salesOrderId)->value('delivery_date'));

            $this->json('POST', '/api/quotations/save', ['id' => $quotationId] + $base + [
                'quote_date' => date('Y-m-d'),
                'valid_until' => '',
            ], $token);
            $this->json('POST', '/api/sales-orders/save', ['id' => $salesOrderId] + $base + [
                'order_date' => date('Y-m-d'),
                'delivery_date' => '',
            ], $token);
            self::assertNull(Quotation::query()->where('id', $quotationId)->value('valid_until'));
            self::assertNull(SalesOrder::query()->where('id', $salesOrderId)->value('delivery_date'));

            [, $quotationDetail] = $this->json(
                'GET',
                '/api/quotations/detail?id=' . $quotationId,
                null,
                $token
            );
            [, $salesOrderDetail] = $this->json(
                'GET',
                '/api/sales-orders/detail?id=' . $salesOrderId,
                null,
                $token
            );
            self::assertSame('', $quotationDetail['data']['payload']['defaults']['valid_until'] ?? null);
            self::assertSame('', $salesOrderDetail['data']['payload']['defaults']['delivery_date'] ?? null);
        } finally {
            if ($quotationId > 0) {
                $this->json('POST', '/api/quotations/delete', ['ids' => (string)$quotationId], $token);
            }
            if ($salesOrderId > 0) {
                $this->json('POST', '/api/sales-orders/delete', ['ids' => (string)$salesOrderId], $token);
            }
        }
    }

    private function assertCustomerHidden(array $payload, string $operation): void
    {
        self::assertNotSame(0, $payload['code'] ?? null, $operation);
        self::assertSame('客户不存在', $payload['msg'] ?? null, $operation);
    }

    private function assertProductHidden(array $payload, string $operation): void
    {
        self::assertNotSame(0, $payload['code'] ?? null, $operation);
        self::assertSame('产品不存在', $payload['msg'] ?? null, $operation);
    }

    private function assertSalesOrderHidden(array $payload, string $operation): void
    {
        self::assertNotSame(0, $payload['code'] ?? null, $operation);
        self::assertSame('销售订单不存在', $payload['msg'] ?? null, $operation);
    }

    private function productPayload(array $meta, string $name): array
    {
        $fields = [];
        foreach ((array)($meta['data']['formFields'] ?? []) as $field) {
            if (is_array($field) && isset($field['key'])) {
                $fields[(string)$field['key']] = $field;
            }
        }

        $value = static function (array $field): mixed {
            return $field['options'][0]['value'] ?? null;
        };
        $categoryId = (int)$value((array)($fields['category_id'] ?? []));
        $unitCode = (string)$value((array)($fields['unit_code'] ?? []));
        $packageUnit = (string)$value((array)($fields['package_unit'] ?? []));
        self::assertGreaterThan(0, $categoryId, 'product category fixture');
        self::assertNotSame('', $unitCode, 'product unit fixture');
        self::assertNotSame('', $packageUnit, 'product package unit fixture');

        return [
            'name_zh' => $name,
            'category_id' => $categoryId,
            'unit_code' => $unitCode,
            'package_unit' => $packageUnit,
            'purchase_price' => '10.00',
            'sales_price' => '12.34',
            'dealer_standard_price' => '12.34',
            'currency_code' => 'CNY',
            'status' => 1,
        ];
    }

    private function findRecordId(array $payload, string $field, string $value): int
    {
        foreach ($payload as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (($item[$field] ?? null) === $value) {
                return (int)($item['id'] ?? 0);
            }
            $found = $this->findRecordId($item, $field, $value);
            if ($found > 0) {
                return $found;
            }
        }

        return 0;
    }

    private function firstPositiveValue(array $payload, string $field): int
    {
        foreach ($payload as $key => $item) {
            if ($key === $field && (int)$item > 0) {
                return (int)$item;
            }
            if (is_array($item)) {
                $found = $this->firstPositiveValue($item, $field);
                if ($found > 0) {
                    return $found;
                }
            }
        }

        return 0;
    }

    private function impersonateAnotherTenant(string $platformToken, int $merchantTenantId): array
    {
        [, $tenants] = $this->json('GET', '/api/platform/tenants?limit=200', null, $platformToken);
        foreach ((array)($tenants['data']['records'] ?? []) as $tenant) {
            $tenantId = (int)($tenant['id'] ?? 0);
            if ($tenantId <= 0 || $tenantId === $merchantTenantId) {
                continue;
            }

            [, $impersonation] = $this->json(
                'POST',
                '/api/platform/tenants/' . $tenantId . '/impersonate',
                [],
                $platformToken
            );
            $token = (string)($impersonation['data']['accessToken'] ?? '');
            if (($impersonation['data']['identityType'] ?? null) === 'merchant_impersonation' && $token !== '') {
                return [$tenantId, $token];
            }
        }

        self::fail('The isolated fixture must contain a second accessible tenant.');
    }
}
