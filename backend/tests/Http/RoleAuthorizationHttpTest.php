<?php

declare(strict_types=1);

namespace Tests\Http;

use app\merchant\model\Product;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class RoleAuthorizationHttpTest extends HttpTestCase
{
    public function testRestrictedRoleCanReadGrantedPageButCannotUseOtherPageOrAction(): void
    {
        TestEnvironment::bootWebman();
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => getenv('TEST_DEALER_ADMIN_PASSWORD') ?: '111111',
        ]);
        $adminToken = (string)($login['data']['accessToken'] ?? '');
        self::assertNotSame('', $adminToken);

        $suffix = bin2hex(random_bytes(5));
        $username = 'automation_restricted_' . $suffix;
        $password = 'Automation@' . $suffix;
        $roleId = 0;
        $userId = 0;
        $productIds = [];
        $supplierIds = [];
        $warehouseId = 0;
        $stockLedgerIds = [];
        $productSupplierIds = [];

        try {
            [, $role] = $this->json('POST', '/api/system/roles/save', [
                'roleName' => 'Automation Restricted ' . $suffix,
                'roleCode' => 'automation_restricted_' . $suffix,
                'dataScope' => 'SELF',
                'enabled' => true,
            ], $adminToken);
            $roleId = (int)($role['data']['roleId'] ?? 0);
            self::assertGreaterThan(0, $roleId);

            [, $permissions] = $this->json('POST', '/api/system/roles/permissions/save', [
                'roleId' => $roleId,
                'permissions' => [
                    'waimao.page.custom_list.view',
                    'waimao.source.product_type.view',
                    'waimao.source.product_type.create',
                    'waimao.source.product_type.delete',
                ],
            ], $adminToken);
            self::assertSame(0, $permissions['code'] ?? null);
            self::assertSame(
                ['waimao.page.custom_list.view', 'waimao.source.product_type.view',
                    'waimao.source.product_type.create', 'waimao.source.product_type.delete'],
                $permissions['data']['permissions'] ?? null
            );

            [, $user] = $this->json('POST', '/api/system/users/save', [
                'username' => $username,
                'password' => $password,
                'name' => 'Automation Restricted User',
                'juese_id' => $roleId,
                'enabled' => true,
            ], $adminToken);
            $userId = (int)($user['data']['id'] ?? 0);
            self::assertGreaterThan(0, $userId);

            [, $restrictedLogin] = $this->json('POST', '/api/auth/login', [
                'username' => $username,
                'password' => $password,
            ]);
            $restrictedToken = (string)($restrictedLogin['data']['accessToken'] ?? '');
            self::assertNotSame('', $restrictedToken);

            self::assertSame(401, $this->json('GET', '/api/user/access')[0]);
            [$status, $access] = $this->json('GET', '/api/user/access?user_id=1', null, $restrictedToken);
            self::assertSame(200, $status);
            self::assertSame([['id' => $roleId, 'name' => 'Automation Restricted ' . $suffix, 'data_scope' => 'SELF']], $access['data']['roles']);
            self::assertNull($access['data']['customer_count']);
            self::assertNull($access['data']['order_count']);
            foreach ($access['data']['menus'] as $menu) {
                self::assertNotContains('DmsOrders', array_column($menu['children'], 'name'));
            }

            [$status, $customers] = $this->json('GET', '/api/customers?limit=1', null, $restrictedToken);
            self::assertSame(200, $status);
            self::assertSame(0, $customers['code'] ?? null);

            [$status, $products] = $this->json('GET', '/api/products?limit=1', null, $restrictedToken);
            self::assertSame(403, $status);
            self::assertSame('无权操作', $products['msg'] ?? null);

            [$status] = $this->request('GET', '/api/dealer-orders/returns/export', [
                'Authorization' => 'Bearer ' . $restrictedToken,
            ]);
            self::assertSame(403, $status);

            self::assertSame(403, $this->json('POST', '/api/dealer-orders/returns', [], $restrictedToken)[0]);

            [, $permissions] = $this->json('POST', '/api/system/roles/permissions/save', [
                'roleId' => $roleId,
                'permissions' => [
                    'waimao.page.product_list.view',
                    'waimao.page.product_list.detail',
                    'waimao.page.product_list.create',
                    'waimao.page.product_list.update',
                    'waimao.page.product_list.delete',
                    'waimao.page.product_list.export',
                    'waimao.source.product_type.view',
                    'waimao.source.product_type.create',
                    'waimao.source.product_type.delete',
                ],
            ], $adminToken);
            self::assertSame(0, $permissions['code'] ?? null);

            $tenantId = (int)Db::table('users')->where('id', $userId)->value('tenant_id');
            $adminUserId = (int)Db::table('users')->where(['tenant_id' => $tenantId, 'username' => 'admin'])->value('id');
            $baseProduct = (array)Db::table('products')->where('tenant_id', $tenantId)->first();
            self::assertNotEmpty($baseProduct);
            // 本用例的商品归属和规格组由测试独立建立。
            unset($baseProduct['id'], $baseProduct['variant_parent_id']);
            $ownedProductId = Db::table('products')->insertGetId(array_replace($baseProduct, [
                'product_no' => 'DS' . $suffix . 'OWN',
                'sku_no' => 'DS' . $suffix . 'OWN',
                'name_zh' => 'Data Scope Owned ' . $suffix,
                'spec_zh' => '原味',
                'dealer_standard_price' => '10.0000',
                'status' => 1,
                'variant_parent_id' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]));
            $productIds[] = $ownedProductId;
            $ownedChildId = Db::table('products')->insertGetId(array_replace($baseProduct, [
                'product_no' => 'DS' . $suffix . 'CHILD',
                'sku_no' => 'DS' . $suffix . 'CHILD',
                'name_zh' => 'Data Scope Owned ' . $suffix,
                'spec_zh' => '海盐',
                'dealer_standard_price' => '14.0000',
                'status' => 0,
                'variant_parent_id' => $ownedProductId,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]));
            $productIds[] = $ownedChildId;
            $hiddenChildId = Db::table('products')->insertGetId(array_replace($baseProduct, [
                'product_no' => 'DS' . $suffix . 'HIDDEN',
                'sku_no' => 'DS' . $suffix . 'HIDDEN',
                'name_zh' => 'Hidden Data Scope Product ' . $suffix,
                'status' => 1,
                'remark' => Product::SYSTEM_HIDDEN_PRODUCT_REMARK,
                'variant_parent_id' => $ownedProductId,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]));
            $productIds[] = $hiddenChildId;
            $warehouseId = Db::table('warehouses')->insertGetId([
                'warehouse_no' => 'DS' . $suffix,
                'name' => 'Data Scope Warehouse ' . $suffix,
                'status' => 1,
                'tenant_id' => $tenantId,
            ]);
            foreach (['One', 'Two'] as $supplierName) {
                $supplierIds[] = Db::table('suppliers')->insertGetId([
                    'supplier_no' => 'DS' . $suffix . $supplierName,
                    'name' => 'Data Scope Supplier ' . $supplierName . ' ' . $suffix,
                    'tenant_id' => $tenantId,
                ]);
            }
            foreach ($supplierIds as $supplierId) {
                $productSupplierIds[] = Db::table('product_supplier_rel')->insertGetId([
                    'product_id' => $ownedProductId,
                    'supplier_id' => $supplierId,
                    'tenant_id' => $tenantId,
                ]);
            }
            foreach ([[$ownedProductId, '10.0000'], [$ownedChildId, '20.0000']] as [$productId, $quantity]) {
                $stockLedgerIds[] = Db::table('stock_ledgers')->insertGetId([
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'change_type' => 'IN',
                    'change_qty' => $quantity,
                    'source_type' => 'test',
                    'source_id' => $productId,
                    'occurred_at' => date('Y-m-d H:i:s'),
                    'tenant_id' => $tenantId,
                ]);
            }
            $foreignProductId = Db::table('products')->insertGetId(array_replace($baseProduct, [
                'product_no' => 'DS' . $suffix . 'FOREIGN',
                'sku_no' => 'DS' . $suffix . 'FOREIGN',
                'name_zh' => 'Data Scope Foreign ' . $suffix,
                'created_by' => $adminUserId,
                'updated_by' => $adminUserId,
            ]));
            $productIds[] = $foreignProductId;
            $foreignStandardPrice = (string)Db::table('products')->where('id', $foreignProductId)->value('dealer_standard_price');

            [, $restrictedLogin] = $this->json('POST', '/api/auth/login', [
                'username' => $username,
                'password' => $password,
            ]);
            $restrictedToken = (string)($restrictedLogin['data']['accessToken'] ?? '');
            self::assertNotSame('', $restrictedToken);
            [, $products] = $this->json('GET', '/api/products?limit=100', null, $restrictedToken);
            self::assertSame([$ownedProductId], array_column($products['data']['records'], 'id'));
            self::assertNotContains($foreignProductId, array_column($products['data']['records'], 'id'));
            self::assertSame(2, $products['data']['records'][0]['variant_count']);
            self::assertSame('10.0000', $products['data']['records'][0]['min_dealer_standard_price']);
            self::assertSame('14.0000', $products['data']['records'][0]['max_dealer_standard_price']);
            self::assertSame(2, $products['data']['records'][0]['variant_status']);
            self::assertSame('30.0000', $products['data']['records'][0]['factory_stock']);
            self::assertStringContainsString('原味', $products['data']['records'][0]['variant_specs']);
            self::assertStringContainsString('海盐', $products['data']['records'][0]['variant_specs']);
            [, $summary] = $this->json('GET', '/api/products/meta', null, $restrictedToken);
            self::assertSame(1, $summary['data']['productSummary']['spu_count']);
            self::assertSame(2, $summary['data']['productSummary']['sku_count']);
            self::assertSame(1, $summary['data']['productSummary']['on_sale_count']);
            [, $skuPage] = $this->json('GET', '/api/products?view=sku&limit=100', null, $restrictedToken);
            self::assertEqualsCanonicalizing(
                [$ownedProductId, $ownedChildId],
                array_column($skuPage['data']['records'], 'id')
            );
            [$status, $detail] = $this->json('GET', '/api/products/detail?id=' . $foreignProductId, null, $restrictedToken);
            self::assertSame(200, $status);
            self::assertNotSame(0, $detail['code'] ?? null);
            [, $save] = $this->json('POST', '/api/products/save', [
                'id' => $foreignProductId,
                'dealer_standard_price' => '10.00',
            ], $restrictedToken);
            self::assertNotSame(0, $save['code'] ?? null);
            [$status, $copy] = $this->json('POST', '/api/products/copy', ['id' => $foreignProductId], $restrictedToken);
            self::assertSame(200, $status);
            self::assertNotSame(0, $copy['code'] ?? null);
            [, $statusChange] = $this->json('POST', '/api/products/bulk-status', [
                'ids' => [$foreignProductId],
                'status' => 0,
            ], $restrictedToken);
            self::assertSame(0, $statusChange['code'] ?? null);
            self::assertSame(1, (int)Db::table('products')->where('id', $foreignProductId)->value('status'));
            $categoryId = (int)$baseProduct['category_id'];
            [, $categoryChange] = $this->json('POST', '/api/products/bulk-category', [
                'ids' => (string)$foreignProductId,
                'category_id' => $categoryId,
            ], $restrictedToken);
            self::assertSame(0, $categoryChange['code'] ?? null);
            [, $contentChange] = $this->json('POST', '/api/products/bulk-content', [
                'ids' => (string)$foreignProductId,
                'field_key' => 'name_zh',
                'mode' => 'replace',
                'content' => 'changed by restricted user',
            ], $restrictedToken);
            self::assertSame(0, $contentChange['code'] ?? null);
            self::assertSame('Data Scope Foreign ' . $suffix, Db::table('products')->where('id', $foreignProductId)->value('name_zh'));
            [$status, $quote] = $this->request('POST', '/api/products/quick-quote/download', [
                'Authorization' => 'Bearer ' . $restrictedToken,
            ], ['ids' => $ownedProductId . ',' . $foreignProductId, 'template_id' => 1]);
            self::assertSame(200, $status, $quote);
            self::assertStringContainsString('Data Scope Owned ' . $suffix, $quote);
            self::assertStringNotContainsString('Data Scope Foreign ' . $suffix, $quote);
            self::assertSame($foreignStandardPrice, Db::table('products')->where('id', $foreignProductId)->value('dealer_standard_price'));
            [, $deleted] = $this->json('POST', '/api/products/delete', ['ids' => (string)$foreignProductId], $restrictedToken);
            self::assertNotSame(0, $deleted['code'] ?? null);
            self::assertNull(Db::table('products')->where('id', $foreignProductId)->value('deleted_at'));
            [$status, $csv] = $this->request('GET', '/api/products/export', ['Authorization' => 'Bearer ' . $restrictedToken]);
            self::assertSame(200, $status);
            self::assertStringContainsString('Data Scope Owned ' . $suffix, $csv);
            self::assertStringNotContainsString('Data Scope Foreign ' . $suffix, $csv);
            [$status, $csv] = $this->request('GET', '/api/products/export-current?limit=100', [
                'Authorization' => 'Bearer ' . $restrictedToken,
            ]);
            self::assertSame(200, $status);
            self::assertStringContainsString('Data Scope Owned ' . $suffix, $csv);
            self::assertStringNotContainsString('Data Scope Foreign ' . $suffix, $csv);
            [$status, $csv] = $this->request('POST', '/api/products/export-selected', [
                'Authorization' => 'Bearer ' . $restrictedToken,
            ], ['ids' => $ownedProductId . ',' . $foreignProductId]);
            self::assertSame(200, $status);
            self::assertStringContainsString('Data Scope Owned ' . $suffix, $csv);
            self::assertStringNotContainsString('Data Scope Foreign ' . $suffix, $csv);

            [$status, $scope] = $this->json('POST', '/api/system/roles/data-scope', [
                'roleId' => $roleId, 'dataScope' => 'ALL',
            ], $restrictedToken);
            self::assertSame(403, $status);
            self::assertSame('无权操作', $scope['msg'] ?? null);
            [, $scope] = $this->json('POST', '/api/system/roles/data-scope', [
                'roleId' => $roleId, 'dataScope' => 'DEPT',
            ], $adminToken);
            self::assertSame(0, $scope['code'] ?? null);
            [, $readback] = $this->json('GET', '/api/system/roles?roleCode=' . $username, null, $adminToken);
            self::assertSame('DEPT', $readback['data']['records'][0]['dataScope']);
            self::assertSame($username, $readback['data']['records'][0]['roleCode']);

            [, $createdType] = $this->json('POST', '/api/products/types/save', [
                'name' => $username,
            ], $restrictedToken);
            self::assertSame(0, $createdType['code'] ?? null);
            [, $types] = $this->json('GET', '/api/products/types?name=' . $username, null, $restrictedToken);
            self::assertSame($username, $types['data']['records'][0]['name']);
            [, $deletedType] = $this->json('POST', '/api/products/types/delete', [
                'ids' => (string)$types['data']['records'][0]['id'],
            ], $restrictedToken);
            self::assertSame(0, $deletedType['code'] ?? null);

            [$status, $create] = $this->json(
                'POST',
                '/api/customers/save',
                ['name_zh' => 'Must Not Be Created'],
                $restrictedToken
            );
            self::assertSame(403, $status);
            self::assertSame('无权操作', $create['msg'] ?? null);
        } finally {
            Db::table('stock_ledgers')->whereIn('id', $stockLedgerIds)->delete();
            Db::table('product_supplier_rel')->whereIn('id', $productSupplierIds)->delete();
            Db::table('products')->whereIn('id', $productIds)->delete();
            Db::table('suppliers')->whereIn('id', $supplierIds)->delete();
            if ($warehouseId > 0) {
                Db::table('warehouses')->where('id', $warehouseId)->delete();
            }
            if ($userId > 0) {
                $this->json('POST', '/api/system/users/delete', ['ids' => [$userId]], $adminToken);
            }
            if ($roleId > 0) {
                $this->json('POST', '/api/system/roles/delete', ['ids' => [$roleId]], $adminToken);
            }
        }
    }
}
