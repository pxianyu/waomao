<?php

declare(strict_types=1);

use support\Db;
use Tests\Harness\DealerCheckoutLawTest;

$command = $argv;
$argv = [$command[0], 'http', getenv('HARNESS_RUN_ID')];
require '/harness/probe.php';

switch ($command[1]) {
    case 'split':
        $tenant = (int)Db::table('waimao_tenants')->where('code', 'admin')->value('id');
        $scope = ['tenant_id' => $tenant];
        $fixture = DealerCheckoutLawTest::fixture($tenant);
        $marker = 'split-' . $fixture['product'];
        $fixture['second'] = Db::table('products')->insertGetId($scope + [
            'product_no' => $marker, 'name_zh' => $marker, 'unit_code' => '件', 'dealer_standard_price' => '30.00',
        ]);
        foreach (['product', 'second'] as $key) {
            $name = $marker . '-' . $key;
            $warehouse = Db::table('warehouses')->insertGetId($scope + ['warehouse_no' => $name, 'name' => $name]);
            Db::table('stock_ledgers')->insert($scope + [
                'product_id' => $fixture[$key], 'warehouse_id' => $warehouse, 'change_type' => 'IN',
                'source_type' => 'TEST', 'source_id' => $fixture[$key], 'change_qty' => 2, 'occurred_at' => date('Y-m-d H:i:s'),
            ]);
            $fixture['warehouses'][$key] = $name;
        }
        echo json_encode($fixture, JSON_THROW_ON_ERROR), PHP_EOL;
        break;
    case 'trade':
    case 'seed':
        $tenant = $command[1] === 'trade' ? (int)Db::table('waimao_tenants')->where('code', 'admin')->value('id') : null;
        $fixture = DealerCheckoutLawTest::fixture($tenant);
        if ($tenant !== null) {
            $scope = ['tenant_id' => $tenant];
            $warehouse = Db::table('warehouses')->where($scope + ['warehouse_no' => 'WH'])->value('id');
            Db::table('stock_ledgers')->insert($scope + [
                'product_id' => $fixture['product'], 'warehouse_id' => $warehouse, 'change_type' => 'IN',
                'source_type' => 'TEST', 'source_id' => $fixture['product'], 'change_qty' => 3, 'occurred_at' => date('Y-m-d H:i:s'),
            ]);
            $fixture['warehouse'] = $warehouse;
        }
        Db::table('products')->where(['tenant_id' => $fixture['tenant'], 'id' => $fixture['product']])
            ->update(['name_zh' => '验收订货样品']);
        $fixture['address'] = Db::table('dealer_addresses')->insertGetId([
            'tenant_id' => $fixture['tenant'], 'customer_id' => $fixture['customer'],
            'recipient' => '测试收货人', 'phone' => '13800000000', 'address' => '浙江省杭州市西湖区测试路 1 号',
        ]);
        Db::table('dealer_carts')->insert([
            'tenant_id' => $fixture['tenant'], 'store_id' => 0,
            'dealer_user_id' => Db::table('dealer_users')->where('username', $fixture['owner'])->value('id'),
            'items' => json_encode([$fixture['product'] => 3], JSON_THROW_ON_ERROR),
        ]);
        echo json_encode($fixture, JSON_THROW_ON_ERROR), PHP_EOL;
        break;
    case 'reprice':
        Db::table('products')->where(['tenant_id' => (int)$command[2], 'id' => (int)$command[3]])
            ->update(['dealer_standard_price' => '8.50']);
        break;
    case 'orders':
        $orders = Db::table('sales_orders')->where(['tenant_id' => (int)$command[2], 'customer_id' => (int)$command[3]])
            ->get(['id', 'final_amount', 'remark', 'dealer_order_snapshot']);
        echo json_encode($orders, JSON_THROW_ON_ERROR), PHP_EOL;
        break;
    default:
        throw new RuntimeException('Unknown checkout fixture action.');
}
