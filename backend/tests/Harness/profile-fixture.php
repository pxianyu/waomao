<?php

declare(strict_types=1);

use app\platform\model\PlatformAdmin;
use app\platform\service\PackageService;
use app\platform\service\TenantService;
use support\Db;
use support\Redis;
use Webman\RedisQueue\Redis as Queue;

$action = $argv[1];
$argv = [$argv[0], 'http', getenv('HARNESS_RUN_ID')];
require '/harness/probe.php';

switch ($action) {
    case 'tenant':
        // The legacy CRM API tests require these two menu grants in their disposable catalog.
        Db::table('vue_menus')->insertOrIgnore([
            ['id' => 900000, 'parent_id' => 0, 'application' => 'merchant', 'name' => 'HarnessCrm',
                'path' => 'harness-crm', 'component' => '/index/index', 'title' => 'Harness CRM', 'permission' => ''],
            ['id' => 900001, 'parent_id' => 900000, 'application' => 'merchant', 'name' => 'HarnessCrmSales',
                'path' => 'sales', 'component' => '/waimao/order/sales', 'title' => 'Harness sales',
                'permission' => 'waimao.page.yw_xiaoshoudingdan_list'],
            ['id' => 900002, 'parent_id' => 900000, 'application' => 'merchant', 'name' => 'HarnessCrmQuotes',
                'path' => 'quotes', 'component' => '/waimao/quotation/orders', 'title' => 'Harness quotes',
                'permission' => 'waimao.page.yw_baojiadan_list'],
        ]);
        if (Db::table('waimao_tenants')->where('code', 'admin')->exists()) {
            break;
        }
        PlatformAdmin::query()->create([
            'username' => 'platform_admin', 'password' => password_hash('Platform@123456', PASSWORD_BCRYPT),
            'nickname' => 'Harness platform', 'status' => 1, 'is_super' => 1,
        ]);
        $packageId = Db::table('waimao_packages')->insertGetId(['name' => 'Harness tenant', 'code' => 'harness-tenant']);
        Db::table('waimao_packages')->insert(['name' => 'Harness renewal', 'code' => 'harness-renewal', 'sort' => 200]);
        $packages = new PackageService();
        $catalog = $packages->permissionCatalog();
        $packages->savePermissions($packageId, $catalog['permissions'], array_column($catalog['actions'], 'authMark'));
        foreach (['admin', 'harness_foreign'] as $username) {
            (new TenantService())->save([
                'name' => $username, 'code' => $username, 'packageId' => $packageId,
                'adminUsername' => $username, 'adminPassword' => 'HarnessTenant123',
            ]);
        }
        Db::table('users')->where('username', 'admin')->update(['password' => password_hash('111111', PASSWORD_BCRYPT)]);
        $admin = Db::table('users')->where('username', 'admin')->first(['id', 'tenant_id']);
        $tenantId = $admin->tenant_id;
        Db::table('warehouses')->insert(['tenant_id' => $tenantId, 'warehouse_no' => 'WH', 'name' => '验收仓']);
        $categoryId = Db::table('product_categories')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Harness category']);
        Db::table('units')->insert(['tenant_id' => $tenantId, 'unit_code' => 'PCS', 'unit_name' => '件']);
        Db::table('customers')->insert([
            'tenant_id' => $tenantId, 'customer_no' => 'HARNESS-001', 'name_zh' => 'Harness customer', 'owner_user_id' => $admin->id,
        ]);
        Db::table('products')->insert([
            'tenant_id' => $tenantId, 'product_no' => 'HARNESS-001', 'name_zh' => 'Harness product', 'unit_code' => 'PCS',
            'category_id' => $categoryId, 'package_unit' => '件', 'created_by' => $admin->id,
            'sales_price' => '12.34', 'dealer_standard_price' => '12.34',
        ]);
        echo "Two isolated merchants provisioned.\n";
        break;
    case 'tenant-cleanup':
        Db::table('vue_menus')->whereIn('id', [900000, 900001, 900002])->delete();
        break;
    case 'queue':
        $id = bin2hex(random_bytes(12));
        if (!Queue::send('harness-probe', ['id' => $id])) {
            throw new RuntimeException('Queue send failed.');
        }
        $redis = Redis::connection();
        $key = 'harness:queue:' . $id;
        $deadline = hrtime(true) + 20_000_000_000;
        do {
            if ($redis->get($key . ':result') === $id) {
                if ((int)$redis->get($key . ':attempts') !== 2) {
                    throw new RuntimeException('Expected exactly one retry.');
                }
                echo json_encode(['attempts' => 2, 'completed' => true], JSON_THROW_ON_ERROR), PHP_EOL;
                return;
            }
            usleep(100_000);
        } while (hrtime(true) < $deadline);
        throw new RuntimeException('No completion from the real queue consumer.');
    case 'migration':
        // Exercise the normal migration entry point on a populated schema.
        $tenant = Db::table('waimao_tenants')->where('code', 'admin')->first();
        if ($tenant === null) {
            throw new RuntimeException('Migration requires the existing merchant fixture.');
        }
        $menuCount = Db::table('vue_menus')->count();
        \app\database\MenuPermissionSchemaService::initMenuPermissionSystem();
        if ($tenant != Db::table('waimao_tenants')->where('id', $tenant->id)->first()
            || $menuCount !== Db::table('vue_menus')->count()) {
            throw new RuntimeException('Re-running migration changed existing merchant data or menu count.');
        }
        echo json_encode(['existingTenantPreserved' => true, 'menus' => $menuCount], JSON_THROW_ON_ERROR), PHP_EOL;
        break;
    default:
        throw new RuntimeException('Unknown profile fixture action.');
}
