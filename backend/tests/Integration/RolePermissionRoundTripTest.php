<?php

declare(strict_types=1);

namespace Tests\Integration;

use app\model\Permission;
use ArrayObject;
use Illuminate\Database\ConnectionInterface;
use app\merchant\model\Role;
use app\merchant\model\RolePermission;
use app\merchant\model\User;
use app\merchant\model\UserRole;
use app\merchant\service\menu\MerchantMenuService;
use app\merchant\service\menu\VueMenuService;
use app\merchant\service\auth\TenantPackagePermissionService;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\service\system\RoleService;
use app\merchant\support\ContextKeys;
use app\database\MenuPermissionSchemaService;
use app\platform\model\Package;
use app\platform\model\PackagePermission;
use app\platform\model\PlatformSetting;
use app\platform\service\PackageService;
use app\platform\service\TenantDefaultRoleService;
use support\Context;
use support\Db;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

final class RolePermissionRoundTripTest extends TestCase
{
    private ConnectionInterface $connection;
    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_DB_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_DB_TESTS=1 with an isolated test database.');
        }

        TestEnvironment::assertSafe(TestEnvironment::current());
        TestEnvironment::bootWebman();
        $this->connection = Db::connection('mysql');
        $this->connection->beginTransaction();

        $admin = User::query()->where('username', 'admin')->whereNull('deleted_at')->first();
        self::assertInstanceOf(User::class, $admin, 'The isolated fixture must contain merchant admin.');
        $this->tenantId = $admin->merchantId();
        self::assertGreaterThan(0, $this->tenantId);

        Context::reset(new ArrayObject([], ArrayObject::ARRAY_AS_PROPS));
        Context::set(ContextKeys::CURRENT_TENANT_ID, $this->tenantId);
        Context::set(ContextKeys::CURRENT_MERCHANT_ID, $this->tenantId);
    }

    protected function tearDown(): void
    {
        Context::reset(new ArrayObject([], ArrayObject::ARRAY_AS_PROPS));
        if (isset($this->connection) && $this->connection->transactionLevel() > 0) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function testRolePermissionSaveFiltersUnknownAndPreservesUnmanagedPermission(): void
    {
        $catalog = (new VueMenuService())->permissionPayload();
        $catalogMarks = (array)($catalog['permissions'] ?? []);
        self::assertContains('waimao.page.custom_list.update', $catalogMarks);
        self::assertContains('waimao.page.product_list.export', $catalogMarks);

        $suffix = bin2hex(random_bytes(5));
        $roleId = (int)Role::query()->insertGetId([
            'name' => 'Automation Role ' . $suffix,
            'code' => 'automation_role_' . $suffix,
            'data_scope' => 'SELF',
            'sort' => 9999,
            'status' => 1,
            'tenant_id' => $this->tenantId,
            'ext' => '{}',
            'created_at' => Role::nowString(),
            'updated_at' => Role::nowString(),
        ]);
        $legacyMark = 'legacy.automation.' . $suffix;
        $legacyPermissionId = (int)Permission::query()->insertGetId([
            'module' => 'automation',
            'action_code' => $legacyMark,
            'action_name' => '自动化保留权限',
            'menu_id' => null,
            'http_method' => 'GET',
            'route_path' => '/automation/' . $suffix,
            'created_at' => Permission::nowString(),
            'updated_at' => Permission::nowString(),
        ]);
        RolePermission::query()->insert([
            'role_id' => $roleId,
            'permission_id' => $legacyPermissionId,
            'tenant_id' => $this->tenantId,
            'created_at' => RolePermission::nowString(),
        ]);

        (new RoleService())->saveRolePermissionMarks($roleId, [
            'waimao.page.custom_list',
            'waimao.page.custom_list.update',
            'waimao.page.product_list',
            'waimao.page.product_list.export',
            'waimao.page.not_in_catalog.delete',
        ], $catalog);

        $saved = (new RoleService())->rolePermissionMarks($roleId);
        self::assertContains('waimao.page.custom_list', $saved);
        self::assertContains('waimao.page.custom_list.update', $saved);
        self::assertContains('waimao.page.product_list', $saved);
        self::assertContains('waimao.page.product_list.export', $saved);
        self::assertContains($legacyMark, $saved);
        self::assertNotContains('waimao.page.not_in_catalog.delete', $saved);
    }

    /** 验证从已同步表读取的商户菜单和登录落点遵守角色动作。 */
    public function testDmsMenuUsesTheOrderingWorkspaceAndHonorsActionGrants(): void
    {
        $service = new MerchantMenuService();
        $menus = $service->menuListForPermissions(['*']);
        self::assertSame(['经营总览', '渠道与客户', '商品与价格', '交易中心', '采购与库存',
            '财务中心', '绩效与薪酬', '系统管理', '营销与智能', '销售工具'], array_column(array_column($menus, 'meta'), 'title'));
        self::assertSame('/waimao/dms-overview/workbench', $service->defaultRoute(['*']));

        $restricted = $service->menuListForPermissions([
            'waimao.menu.DmsOrders', 'waimao.menu.DmsShipments',
            'waimao.page.dealer_orders.view', 'waimao.page.dealer_orders.ship',
        ]);
        self::assertSame(['交易中心', '采购与库存'], array_column(array_column($restricted, 'meta'), 'title'));
        self::assertSame('/waimao/dms-trade/orders', $restricted[0]['redirect']);
        self::assertSame(['shipments'], array_column($restricted[1]['children'], 'path'));
        $finance = ['waimao.menu.DmsPayables', 'waimao.page.sales_stores.view', 'waimao.page.sales_stores.replenish_settle'];
        self::assertNotContains('财务中心', array_column(array_column($service->menuListForPermissions($finance), 'meta'), 'title'));
        $finance[] = 'waimao.page.sales_stores.replenish';
        self::assertContains('财务中心', array_column(array_column($service->menuListForPermissions($finance), 'meta'), 'title'));
        self::assertSame('/403', $service->defaultRoute([]));
    }

    public function testMenuFilteringKeepsOnlyGrantedPageAction(): void
    {
        $menus = (new MerchantMenuService())->menuListForPermissions([
            'waimao.menu.DmsDealers',
            'waimao.page.custom_list',
            'waimao.page.custom_list.update',
        ]);
        $customer = $this->findPage($menus, 'waimao.page.custom_list');

        self::assertNotNull($customer);
        self::assertNull($this->findPage($menus, 'waimao.page.product_list'));
        self::assertSame(
            ['update'],
            array_column((array)($customer['meta']['authList'] ?? []), 'authMark')
        );
    }

    public function testDefaultRoleSyncUsesTargetTenantAndRestoresCurrentContext(): void
    {
        $targetTenantId = $this->tenantId + 1000000;
        $userId = (int)User::query()->where('username', 'admin')->value('id');
        $now = Role::nowString();
        $corruptedRoleId = (int)Role::query()->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => '租户超级管理员',
            'code' => 'TENANT_ADMIN_' . $targetTenantId,
            'data_scope' => 'ALL',
            'sort' => 0,
            'status' => 1,
            'ext' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        UserRole::query()->insert([
            'tenant_id' => $this->tenantId,
            'user_id' => $userId,
            'role_id' => $corruptedRoleId,
            'created_at' => $now,
        ]);

        $result = (new TenantDefaultRoleService())->syncAdminRole(
            $targetTenantId,
            0,
            $userId,
            'automation'
        );

        self::assertSame($corruptedRoleId, $result['roleId']);
        self::assertSame(
            $targetTenantId,
            (int)Role::query()->where('id', $result['roleId'])->value('tenant_id')
        );
        self::assertSame(
            $targetTenantId,
            (int)UserRole::query()->where('role_id', $result['roleId'])->value('tenant_id')
        );
        self::assertSame(1, UserRole::query()->where('role_id', $result['roleId'])->count());
        self::assertSame($this->tenantId, (int)Context::get(ContextKeys::CURRENT_TENANT_ID));
        self::assertSame($this->tenantId, (int)Context::get(ContextKeys::CURRENT_MERCHANT_ID));
    }

    public function testInitializationPublishesMenusAndPreservesApplicationData(): void
    {
        $package = Package::query()->where('code', 'standard')->whereNull('deleted_at')->first();
        self::assertInstanceOf(Package::class, $package);

        $originalSetting = PlatformSetting::query()->where('key', 'sales_contact')->value('value');
        $originalPermissions = PackagePermission::query()
            ->where('package_id', $package->id)
            ->get(['package_id', 'permission_key', 'permission_type', 'created_at'])
            ->map(static fn (PackagePermission $permission): array => $permission->getAttributes())
            ->all();

        $marker = 'automation-preserve-' . bin2hex(random_bytes(4));
        $warehouseId = $this->connection->table('warehouses')->insertGetId([
            'tenant_id' => $this->tenantId,
            'warehouse_no' => $marker,
            'name' => '无联系人测试仓库',
            'contact_name' => null,
            'phone' => null,
        ]);
        try {
            PlatformSetting::query()->where('key', 'sales_contact')->update(['value' => $marker]);
            PackagePermission::query()->where('package_id', $package->id)->delete();
            PackagePermission::query()->insert([
                'package_id' => (int)$package->id,
                'permission_key' => 'waimao.page.Index_panle',
                'permission_type' => 'page',
                'created_at' => PackagePermission::nowString(),
            ]);

            MenuPermissionSchemaService::initMenuPermissionSystem();
            self::assertTrue($this->connection->table('vue_menus')->where('name', 'DmsOrders')->exists());
            self::assertSame($marker, PlatformSetting::query()->where('key', 'sales_contact')->value('value'));
            $warehouse = $this->connection->table('warehouses')->find($warehouseId);
            self::assertSame('无联系人测试仓库', $warehouse->name);
            self::assertNull($warehouse->contact_name);
            self::assertNull($warehouse->phone);
            self::assertSame(
                ['waimao.page.Index_panle'],
                PackagePermission::query()
                    ->where('package_id', $package->id)
                    ->pluck('permission_key')
                    ->all()
            );
        } finally {
            $this->connection->table('warehouses')->delete($warehouseId);
            PlatformSetting::query()->where('key', 'sales_contact')->update(['value' => $originalSetting]);
            PackagePermission::query()->where('package_id', $package->id)->delete();
            if ($originalPermissions !== []) {
                PackagePermission::query()->insert($originalPermissions);
            }
        }
    }

    public function testDocumentNumberReadsCurrentTenantWhenTheSameServiceIsReused(): void
    {
        $group = 'number_scope_' . bin2hex(random_bytes(5));
        $otherTenant = $this->tenantId + 1_000_000;
        $this->connection->table('system_settings')->insert([
            ['tenant_id' => $this->tenantId, 'setting_key' => $group . '_wenben', 'setting_value' => 'FIRST-'],
            ['tenant_id' => $otherTenant, 'setting_key' => $group . '_wenben', 'setting_value' => 'SECOND-'],
            ['tenant_id' => $otherTenant, 'setting_key' => $group . '_wenben1', 'setting_value' => '年月+ID'],
        ]);
        $numbers = new DocumentNumberService();
        self::assertStringStartsWith('FIRST-', $numbers->temporary($group, 'DEFAULT-'));

        Context::set(ContextKeys::CURRENT_TENANT_ID, $otherTenant);
        $document = new class {
            public int $id = 42;
            public string $number;
            public function save(): void {}
        };
        self::assertSame('SECOND-' . date('Ym') . '42', $numbers->assign($document, 'number', $group, 'DEFAULT-'));
        self::assertStringStartsWith('SECOND-', $numbers->temporary($group, 'DEFAULT-'));
    }

    public function testPackageSelectionControlsMenusAndBusinessPermissions(): void
    {
        $packageId = (int)$this->connection->table('waimao_tenants')->where('id', $this->tenantId)->value('package_id');
        self::assertGreaterThan(0, $packageId);
        $packages = new PackageService();
        $menus = new MerchantMenuService();
        $auth = new TenantPackagePermissionService();

        $this->connection->table('vue_menus')->where('name', 'DmsShipments')->update(['title' => '测试发货菜单']);
        $catalog = $packages->permissionCatalog();
        $pages = array_column($catalog['pages'], 'title', 'authMark');
        self::assertSame('测试发货菜单', $pages['waimao.menu.DmsShipments']);
        self::assertArrayNotHasKey('waimao.page.Index_panle', $pages);

        self::assertSame(['waimao.menu.DmsShipments'], $packages->savePermissions(
            $packageId,
            ['waimao.menu.DmsShipments'],
            []
        ));
        $grants = $auth->permissionsForTenant($this->tenantId);
        self::assertContains('waimao.page.dealer_orders.ship', $grants);
        self::assertNotContains('waimao.page.dealer_orders.export', $grants);
        self::assertNotContains('waimao.page.dealer_orders.settle', $grants);
        self::assertSame(['DmsShipments'], array_column($menus->menuListForPermissions($grants)[0]['children'], 'name'));
        self::assertSame([], $menus->menuListForPermissions($auth->applyPackageLimit(['waimao.page.dealer_orders.view'], $this->tenantId)));

        $this->connection->table('vue_menus')->where('name', 'DmsShipments')->delete();
        self::assertSame([], $auth->permissionsForTenant($this->tenantId));
    }

    private function findPage(array $items, string $authMark): ?array
    {
        foreach ($items as $item) {
            if (($item['meta']['authMark'] ?? null) === $authMark) {
                return $item;
            }
            $found = $this->findPage((array)($item['children'] ?? []), $authMark);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
