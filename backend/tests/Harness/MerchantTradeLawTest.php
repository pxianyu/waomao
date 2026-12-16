<?php

declare(strict_types=1);

namespace Tests\Harness;

use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class MerchantTradeLawTest extends HttpTestCase
{
    private string $merchant;
    private string $dealer;
    private int $customer;
    private int $product;
    private int $warehouse;
    private int $tenant;
    private int $owner;
    private string $reference;

    protected function setUp(): void
    {
        parent::setUp();
        TestEnvironment::bootWebman();
        $this->reference = 'trade-' . bin2hex(random_bytes(10));
        $this->merchant = $this->post('auth/login', ['username' => 'admin', 'password' => '111111'], '')['accessToken'];
        $this->tenant = (int)Db::table('waimao_tenants')->where('code', 'admin')->value('id');
        $scope = ['tenant_id' => $this->tenant];
        $this->owner = (int)Db::table('users')->where($scope)->where('username', 'admin')->value('id');
        $this->warehouse = (int)Db::table('warehouses')->where($scope)->where('warehouse_no', 'WH')->value('id');
        $this->customer = Db::table('customers')->insertGetId($scope + [
            'customer_no' => $this->reference, 'name_zh' => $this->reference, 'dealer_status' => 'ACTIVE',
            'owner_user_id' => $this->owner,
        ]);
        $password = bin2hex(random_bytes(12));
        Db::table('dealer_users')->insert($scope + [
            'customer_id' => $this->customer, 'username' => $this->reference, 'name' => $this->reference,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'is_main' => 1, 'grants' => '{}',
        ]);
        $this->dealer = $this->post('dealer/auth/login', ['username' => $this->reference, 'password' => $password], '')['token'];
        $this->product = Db::table('products')->insertGetId($scope + [
            'product_no' => $this->reference, 'name_zh' => $this->reference, 'unit_code' => 'PCS',
            'category_id' => Db::table('product_categories')->where($scope)->value('id'),
            'package_unit' => '件', 'dealer_standard_price' => '100', 'created_by' => $this->owner,
        ]);
        Db::table('stock_ledgers')->insert($scope + [
            'product_id' => $this->product, 'warehouse_id' => $this->warehouse, 'change_type' => 'IN',
            'source_type' => 'TEST', 'source_id' => $this->product, 'change_qty' => 100, 'occurred_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function post(string $path, array $data, string $token): array
    {
        [$status, $result] = $this->json('POST', '/api/' . $path, $data, $token);
        self::assertSame(200, $status, $path);
        self::assertSame(0, $result['code'], $path . ' ' . $result['msg']);
        return $result['data'] ?? [];
    }

    private function basket(int $quantity): array
    {
        return ['store_id' => 0, 'items' => [['product_id' => $this->product, 'quantity' => $quantity]]];
    }

    private function submit(int $quantity, int $store = 0): int
    {
        $data = $this->basket($quantity);
        $data['store_id'] = $store;
        $preview = $this->post('dealer/orders/preview', $data, $this->dealer);
        return $this->post('dealer/orders/submit', $data + [
            'preview_key' => $preview['preview_key'], 'request_id' => bin2hex(random_bytes(16)),
            'delivery' => 'PICKUP', 'recipient' => '验收', 'phone' => '13800000000',
        ], $this->dealer)['id'];
    }

    private function confirm(int $order): void
    {
        $this->post('dealer-orders/confirm', ['id' => $order, 'warehouse_id' => $this->warehouse], $this->merchant);
    }

    private function ship(int $order, int $quantity): int
    {
        return $this->post('dealer-orders/ship', [
            'id' => $order, 'request_id' => bin2hex(random_bytes(16)), 'items' => $this->basket($quantity)['items'],
        ], $this->merchant)['id'];
    }

    public function testCustomerPriceDoesNotLeakToOtherCustomers(): void
    {
        $this->post('dealer-pricing/prices/save', [
            'store_id' => 0, 'customer_id' => $this->customer, 'items' => [['product_id' => $this->product, 'price' => '85']],
        ], $this->merchant);
        $basket = $this->basket(10);
        self::assertSame('850.0000', $this->post('dealer/orders/preview', $basket, $this->dealer)['subtotal']);
        $other = Db::table('customers')->insertGetId([
            'tenant_id' => $this->tenant, 'customer_no' => $this->reference . 'B',
            'name_zh' => $this->reference . 'B', 'dealer_status' => 'ACTIVE', 'owner_user_id' => $this->owner,
        ]);
        $preview = $this->post('sales-orders/assisted', $basket + ['customer_id' => $other], $this->merchant);
        self::assertSame('1000.0000', $preview['subtotal']);
    }

    public function testOrderQuantityBoundsAndMultiples(): void
    {
        Db::table('products')->where(['id' => $this->product, 'tenant_id' => $this->tenant])->update([
            'dealer_min_quantity' => 2, 'dealer_order_multiple' => 2, 'dealer_max_quantity' => 10,
        ]);
        foreach ([1 => '至少订购', 3 => '倍数', 12 => '最多订购'] as $quantity => $reason) {
            [, $result] = $this->json('POST', '/api/dealer/orders/preview', $this->basket($quantity), $this->dealer);
            self::assertNotSame(0, $result['code']);
            self::assertStringContainsString($reason, $result['msg']);
        }
        foreach ([2, 10] as $quantity) {
            $preview = $this->post('dealer/orders/preview', $this->basket($quantity), $this->dealer);
            self::assertSame($quantity * 100 . '.0000', $preview['total']);
        }
    }

    public function testDiscountQuoteRequiresAnotherApprover(): void
    {
        $id = $this->post('dealer-quotes/save', $this->basket(3) + [
            'customer_id' => $this->customer, 'valid_until' => date('Y-m-d', strtotime('+1 day')), 'discount' => '1',
        ], $this->merchant)['id'];
        [, $result] = $this->json('POST', '/api/dealer-quotes/change', ['id' => $id, 'action' => 'publish'], $this->merchant);
        self::assertSame(403, $result['code']);
        [, $detail] = $this->json('GET', '/api/dealer-quotes?id=' . $id, null, $this->merchant);
        self::assertSame('PENDING', $detail['data']['quote']['status']);
    }

    public function testPartialShipmentCannotOverdrawAndRetryIsIdempotent(): void
    {
        $order = $this->submit(5);
        $this->confirm($order);
        $batch = ['id' => $order, 'request_id' => $this->reference, 'items' => $this->basket(2)['items']];
        $first = $this->post('dealer-orders/ship', $batch, $this->merchant);
        self::assertSame($first['id'], $this->post('dealer-orders/ship', $batch, $this->merchant)['id']);
        $batch['request_id'] .= 'excess';
        $batch['items'] = $this->basket(4)['items'];
        [, $rejected] = $this->json('POST', '/api/dealer-orders/ship', $batch, $this->merchant);
        self::assertNotSame(0, $rejected['code']);
        $last = $this->ship($order, 3);
        foreach ([$first['id'], $last] as $shipment) {
            $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
        }
        $scope = ['tenant_id' => $this->tenant];
        self::assertSame('500.0000', Db::table('receivables')->where($scope + ['customer_id' => $this->customer])->sum('total_amount'));
        self::assertEquals(5, Db::table('stock_ledgers')->where($scope + ['product_id' => $this->product, 'change_type' => 'OUT'])->sum('change_qty'));
    }

    public function testAssistedOrderCannotBeSelfApproved(): void
    {
        $input = $this->basket(3) + ['customer_id' => $this->customer];
        $preview = $this->post('sales-orders/assisted', $input, $this->merchant);
        $order = $this->post('sales-orders/assisted', $input + [
            'submit' => true, 'preview_key' => $preview['preview_key'], 'request_id' => $this->reference,
            'delivery' => 'PICKUP', 'recipient' => '测试', 'phone' => '13800000000',
        ], $this->merchant);
        [, $result] = $this->json('POST', '/api/dealer-orders/confirm', [
            'id' => $order['id'], 'warehouse_id' => $this->warehouse,
        ], $this->merchant);
        self::assertSame(403, $result['code']);
    }

    public function testCreditExcessBlocksSubmission(): void
    {
        $this->post('dealer-credit/save', [
            'store_id' => 0, 'customer_id' => $this->customer, 'enabled' => 1,
            'credit_limit' => '100', 'payment_terms_days' => 30, 'block_overdue' => 1,
        ], $this->merchant);
        $basket = $this->basket(2) + ['settlement' => 'CREDIT'];
        $preview = $this->post('dealer/orders/preview', $basket, $this->dealer);
        [, $response] = $this->json('POST', '/api/dealer/orders/submit', $basket + [
            'request_id' => $this->reference, 'preview_key' => $preview['preview_key'],
            'delivery' => 'PICKUP', 'recipient' => '验收', 'phone' => '13800000000',
        ], $this->dealer);
        self::assertSame(409, $response['code']);
        self::assertSame(0, Db::table('sales_orders')->where(['tenant_id' => $this->tenant, 'customer_id' => $this->customer])->count());
    }


    public function testIndependentReplenishmentKeepsSeparateBooks(): void
    {
        $path = 'stores/replenishments';
        $store = $this->post('stores/save', [
            'name' => $this->reference, 'mode' => 'INDEPENDENT', 'enabled' => 1,
            'manager_id' => $this->owner, 'product_ids' => [$this->product], 'customer_pricing_enabled' => 1,
            'receipt_account' => ['name' => '验收户', 'bank' => '测试银行', 'number' => '0000008941'],
        ], $this->merchant)['id'];
        $supplier = $this->post($path, [
            'action' => 'create_supplier', 'store_id' => $store, 'name' => $this->reference,
        ], $this->merchant)['id'];
        $input = ['store_id' => $store, 'items' => $this->basket(4)['items']];
        $request = $input + ['action' => 'request', 'request_id' => bin2hex(random_bytes(18))];
        $id = $this->post($path, $request, $this->merchant)['id'];
        self::assertSame($id, $this->post($path, $request, $this->merchant)['id']);
        $this->post($path, [
            'id' => $id, 'action' => 'confirm', 'warehouse_id' => $this->warehouse,
            'customer_id' => $this->customer, 'supplier_id' => $supplier, 'prices' => [$this->product => '60'],
        ], $this->merchant);
        $shipment = $this->post($path, $input + [
            'id' => $id, 'action' => 'ship', 'request_id' => bin2hex(random_bytes(18)),
        ], $this->merchant)['id'];
        $receipt = $this->post($path, $input + [
            'id' => $id, 'action' => 'receive', 'shipment_id' => $shipment, 'request_id' => bin2hex(random_bytes(18)),
        ], $this->merchant)['id'];
        $scope = ['tenant_id' => $this->tenant, 'source_type' => 'STORE_REPLENISHMENT'];
        self::assertSame('240.0000', Db::table('receivables')->where($scope + [
            'accounting_store_id' => 0, 'source_id' => $shipment,
        ])->value('total_amount'));
        self::assertSame('240.0000', Db::table('payables')->where($scope + [
            'accounting_store_id' => $store, 'source_id' => $receipt,
        ])->value('total_amount'));
    }

    public function testVoucherAllocationIsIdempotent(): void
    {
        $order = $this->submit(2);
        $this->confirm($order);
        $shipment = $this->ship($order, 2);
        $bill = Db::table('receivables')->where([
            'tenant_id' => $this->tenant, 'customer_id' => $this->customer, 'source_id' => $shipment,
        ]);
        [, $options] = $this->json('GET', '/api/dealer/finance/vouchers?store_id=0', null, $this->dealer);
        $id = $this->post('dealer/finance/vouchers/register', [
            'store_id' => 0, 'amount' => '60', 'payment_date' => date('Y-m-d'), 'reference' => $this->reference,
            'receipt_account_key' => $options['data']['receipt_account']['key'] ?? null,
        ], $this->dealer)['id'];
        $allocation = ['id' => $id, 'receivable_id' => $bill->value('id'), 'amount' => '60', 'request_id' => $this->reference];
        $path = 'dealer-finance/vouchers/allocate';
        [, $blocked] = $this->json('POST', '/api/' . $path, $allocation, $this->merchant);
        self::assertNotSame(0, $blocked['code']);
        self::assertSame('0.0000', $bill->value('received_amount'));
        $this->post('dealer-finance/vouchers/review', ['id' => $id, 'action' => 'confirm', 'reason' => '验收到账'], $this->merchant);
        $first = $this->post($path, $allocation, $this->merchant);
        self::assertSame($first['id'], $this->post($path, $allocation, $this->merchant)['id']);
        self::assertSame('60.0000', $bill->value('received_amount'));
    }

    private function employee(): int
    {
        $employee = Db::table('users')->insertGetId([
            'tenant_id' => $this->tenant, 'username' => $this->reference . 'staff', 'nickname' => '验收员工',
            'password' => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT), 'status' => 1,
        ]);
        Db::table('customers')->where(['tenant_id' => $this->tenant, 'id' => $this->customer])->update(['owner_user_id' => $employee]);
        $this->post('dealer-compensation/salary', [
            'user_id' => $employee, 'accounting_store_id' => 0, 'basic_salary' => '5000',
            'payroll_day' => 25, 'dealer_commission_enabled' => 1,
        ], $this->merchant);
        $this->post('dealer-compensation/rule', [
            'recipient_type' => 'EMPLOYEE', 'recipient_id' => $employee, 'calculation' => 'RATE',
            'value' => '5', 'starts_on' => date('Y-m-d'), 'ends_on' => '9999-12-31',
        ], $this->merchant);
        return $employee;
    }

    public function testProductRuleOverridesRateAndExclusionSkipsCommission(): void
    {
        $employee = $this->employee();
        $rule = [
            'recipient_type' => 'EMPLOYEE', 'recipient_id' => $employee, 'calculation' => 'FIXED_PER_UNIT',
            'product_id' => $this->product, 'value' => '4', 'starts_on' => date('Y-m-d'), 'ends_on' => '9999-12-31',
        ];
        $this->post('dealer-compensation/rule', $rule, $this->merchant);
        [, $duplicate] = $this->json('POST', '/api/dealer-compensation/rule', $rule, $this->merchant);
        self::assertSame(409, $duplicate['code']);
        foreach ([1, 0] as $enabled) {
            Db::table('products')->where(['tenant_id' => $this->tenant, 'id' => $this->product])
                ->update(['dealer_commission_enabled' => $enabled]);
            $preview = $this->post('sales-orders/assisted', $this->basket(3) + [
                'customer_id' => $this->customer, 'sales_shares' => [$employee => '100'],
            ], $this->merchant);
            self::assertSame($enabled ? '12.0000' : '0.0000', $preview['commission_estimate']['EMPLOYEE']);
            $order = $this->submit(3);
            $this->confirm($order);
            $this->ship($order, 3);
            $events = Db::table('dealer_commission_events')->where([
                'tenant_id' => $this->tenant, 'order_id' => $order, 'recipient_id' => $employee,
            ])->pluck('amount')->all();
            self::assertSame($enabled ? ['12.0000'] : [], $events);
        }
    }

    public function testRefundReversesOneLineAndInvalidatesPayrollReview(): void
    {
        $employee = $this->employee();
        $order = $this->submit(3);
        $this->confirm($order);
        $shipment = $this->ship($order, 3);
        $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
        $payroll = ['user_id' => $employee, 'month' => date('Y-m')];
        $path = 'dealer-compensation/payroll';
        $slip = $this->post($path, $payroll + ['action' => 'draft'], $this->merchant)['id'];
        $salary = Db::table('payroll_slips')->where(['tenant_id' => $this->tenant, 'id' => $slip]);
        self::assertSame('5015.0000', $salary->value('net_salary'));
        $this->post($path, $payroll + ['action' => 'review'], $this->merchant);
        $key = 'dealer_after_sales_enabled';
        $settings = 'system/settings/after-sales';
        $previous = Db::table('system_settings')->where(['tenant_id' => $this->tenant, 'setting_key' => $key])->value('setting_value');
        $this->post($settings, [$key => '1'], $this->merchant);
        try {
            $id = $this->post('dealer/orders/returns', [
                'order_id' => $order, 'shipment_id' => $shipment, 'kind' => 'REFUND_ONLY',
                'reason' => '验收冲回', 'items' => $this->basket(1)['items'], 'request_id' => $this->reference,
            ], $this->dealer)['id'];
            $this->post('dealer-orders/returns/change', ['id' => $id, 'action' => 'approve', 'reason' => '同意退款'], $this->merchant);
        } finally {
            $this->post($settings, [$key => (string)$previous], $this->merchant);
        }
        $events = Db::table('dealer_commission_events')->where(['tenant_id' => $this->tenant, 'order_id' => $order])->orderBy('id')->get();
        self::assertSame(['15.0000', '-5.0000'], $events->pluck('amount')->all());
        self::assertSame($events[0]->id, $events[1]->reverses_id);
        self::assertSame('200.0000', Db::table('receivables')->where(['tenant_id' => $this->tenant, 'customer_id' => $this->customer])->value('total_amount'));
        [, $stale] = $this->json('POST', '/api/' . $path, $payroll + ['action' => 'lock'], $this->merchant);
        self::assertSame('该期间提成流水有变动，请重新生成工资草案', $stale['msg']);
        self::assertSame($slip, $this->post($path, $payroll + ['action' => 'draft'], $this->merchant)['id']);
        self::assertSame('5010.0000', $salary->value('net_salary'));
    }

    public function testPartialCancellationOnlyBillsShippedQuantity(): void
    {
        $order = $this->submit(5);
        $this->confirm($order);
        $shipment = $this->ship($order, 2);
        $result = $this->post('dealer-orders/cancel', ['id' => $order, 'reason' => '取消余量'], $this->merchant);
        self::assertSame('DEALER_PARTIAL_CANCELLED', $result['status']);
        $received = $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
        self::assertSame('DEALER_COMPLETED', $received['status']);
        $scope = ['tenant_id' => $this->tenant];
        [, $report] = $this->json('GET', '/api/dealer/reports?products=1&store_id=0', null, $this->dealer);
        self::assertSame(0, $report['code']);
        $line = $report['data']['affected_quantities'][0];
        self::assertSame($this->product, $line['product_id']);
        self::assertSame(3, $line['cancelled_quantity']);
        self::assertSame('200.0000', Db::table('receivables')->where($scope + ['customer_id' => $this->customer])->sum('total_amount'));
    }

    public function testPerformanceSeparatesSalesAndCollections(): void
    {
        $employee = $this->employee();
        $path = 'dealer-compensation/performance';
        $target = ['user_id' => $employee, 'accounting_store_id' => 0, 'month' => date('Y-m')];
        $this->post($path, $target + ['sales_target' => '1200', 'collection_target' => '700'], $this->merchant);
        $order = $this->submit(4);
        $this->confirm($order);
        $this->ship($order, 4);
        [, $report] = $this->json('GET', '/api/' . $path . '?' . http_build_query($target), null, $this->merchant);
        self::assertSame(0, $report['code']);
        self::assertSame('1200.0000', $report['data']['sales_target']);
        self::assertSame('700.0000', $report['data']['collection_target']);
        self::assertSame('400.0000', $report['data']['sales']);
        self::assertSame('0.0000', $report['data']['collections']);
    }

    public function testCustomerTiersApplyToWholeLineAtThreshold(): void
    {
        $product = (array)Db::table('products')->where(['tenant_id' => $this->tenant, 'id' => $this->product])->first();
        unset($product['custom_attributes'], $product['brand_id'], $product['dealer_sell_scope'], $product['variant_parent_id']);
        $product['dealer_tiers_enabled'] = true;
        $product['dealer_price_schemes'] = [[
            'unit_code' => 'PCS', 'scope' => 'CUSTOMER', 'target_id' => $this->customer,
            'store_id' => 0, 'starts_on' => date('Y-m-d'), 'ends_on' => '9999-12-31',
            'tiers' => [
                ['min_quantity' => 1, 'max_quantity' => 9, 'price' => '100'],
                ['min_quantity' => 10, 'max_quantity' => null, 'price' => '85'],
            ],
        ]];
        $this->post('products/save', $product, $this->merchant);
        foreach ([9 => '900.0000', 10 => '850.0000', 11 => '935.0000'] as $quantity => $amount) {
            $preview = $this->post('sales-orders/assisted', $this->basket($quantity) + ['customer_id' => $this->customer], $this->merchant);
            self::assertSame($amount, $preview['subtotal']);
            self::assertStringContainsString('经销商专属阶梯价', $preview['price_reasons'][$this->product]);
            $order = $this->submit($quantity);
            self::assertSame($amount, Db::table('sales_order_items')->where([
                'tenant_id' => $this->tenant, 'sales_order_id' => $order,
            ])->value('amount'));
        }
    }

    public function testSharedStoreCommissionFollowsChannelSwitch(): void
    {
        $store = $this->post('stores/save', [
            'name' => $this->reference, 'mode' => 'SHARED', 'enabled' => 1, 'commission_enabled' => 1,
            'manager_id' => $this->owner, 'product_ids' => [$this->product], 'customer_pricing_enabled' => 0,
        ], $this->merchant)['id'];
        $channel = ['store_id' => $store, 'customer_id' => $this->customer, 'reason' => '验收佣金'];
        $this->post('channel-customers/save', $channel + ['attach_only' => true], $this->merchant);
        $this->post('dealer-compensation/rule', [
            'recipient_type' => 'STORE', 'recipient_id' => $store, 'calculation' => 'RATE',
            'value' => '6', 'starts_on' => date('Y-m-d'), 'ends_on' => '9999-12-31',
        ], $this->merchant);
        foreach ([1, 0] as $enabled) {
            $this->post('channel-customers/save', $channel + ['commission_enabled' => $enabled], $this->merchant);
            $preview = $this->post('sales-orders/assisted', array_replace($this->basket(3), [
                'customer_id' => $this->customer, 'store_id' => $store,
            ]), $this->merchant);
            self::assertSame($enabled ? '18.0000' : '0.0000', $preview['commission_estimate']['STORE']);
            $order = $this->submit(3, $store);
            $this->confirm($order);
            $this->ship($order, 3);
            $events = Db::table('dealer_commission_events')->where([
                'tenant_id' => $this->tenant, 'order_id' => $order, 'recipient_type' => 'STORE', 'recipient_id' => $store,
            ])->pluck('amount')->all();
            self::assertSame($enabled ? ['18.0000'] : [], $events);
        }
    }
}
