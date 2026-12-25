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

    public function testDealerReordersTemporaryTransferAtCurrentDirectPrice(): void
    {
        $store = $this->post('stores/save', [
            'name' => $this->reference, 'mode' => 'SHARED', 'enabled' => 1, 'manager_id' => $this->owner,
            'product_ids' => [$this->product], 'customer_pricing_enabled' => 0,
        ], $this->merchant)['id'];
        $assisted = ['store_id' => $store, 'customer_id' => $this->customer] + $this->basket(3);
        $preview = $this->post('sales-orders/assisted', $assisted, $this->merchant);
        self::assertTrue($preview['is_temporary_transfer']);
        $delivery = ['delivery' => 'PICKUP', 'recipient' => '复购验收', 'phone' => '13800000000'];
        $original = $this->post('sales-orders/assisted', $assisted + $delivery + [
            'submit' => true, 'preview_key' => $preview['preview_key'], 'request_id' => $this->reference,
        ], $this->merchant)['id'];
        Db::table('products')->where(['tenant_id' => $this->tenant, 'id' => $this->product])->update(['dealer_standard_price' => '85']);
        $input = $this->basket(3) + ['reorder_id' => $original];
        $quote = $this->post('dealer/orders/preview', $input, $this->dealer);
        self::assertSame('255.0000', $quote['total']);
        $retry = $input + $delivery + ['preview_key' => $quote['preview_key'], 'request_id' => bin2hex(random_bytes(16))];
        $order = $this->post('dealer/orders/submit', $retry, $this->dealer)['id'];
        self::assertSame($order, $this->post('dealer/orders/submit', $retry, $this->dealer)['id']);
        $rows = Db::table('sales_orders')->where(['tenant_id' => $this->tenant, 'customer_id' => $this->customer])->get()->keyBy('id');
        self::assertCount(2, $rows);
        self::assertSame($store, (int)$rows[$original]->dealer_store_id);
        self::assertSame(0, (int)$rows[$order]->dealer_store_id);
        $snapshot = json_decode($rows[$order]->dealer_order_snapshot, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([$original, 'SELF', false, '255.0000'], [
            $snapshot['reorder_id'], $snapshot['source'], $snapshot['is_temporary_transfer'], $snapshot['total'],
        ]);
        $retry['request_id'] = bin2hex(random_bytes(16));
        $retry['reorder_id'] = $order + 100000;
        self::assertSame(403, $this->json('POST', '/api/dealer/orders/submit', $retry, $this->dealer)[1]['code']);
    }

    public function testPurchaseListKeepsUnitsAndRechecksCart(): void
    {
        $product = Db::table('products')->where(['tenant_id' => $this->tenant, 'id' => $this->product]);
        $box = ['unit_code' => 'BOX', 'factor' => 6, 'price' => '500.0000', 'suggested_retail_price' => null];
        $product->update(['dealer_order_units' => json_encode([$box], JSON_THROW_ON_ERROR)]);
        $catalog = '/api/dealer/catalog?store_id=0&include_order_units=1&keyword=' . $this->reference;
        self::assertSame('BOX', $this->json('GET', $catalog, null, $this->dealer)[1]['data']['records'][0]['order_units'][0]['unit_code']);
        $plan = $this->basket(2) + ['kind' => 'REGULAR', 'name' => $this->reference];
        $plan['items'][] = ['product_id' => $this->product, 'quantity' => 1, 'unit_code' => 'BOX'];
        $mixed = ['items' => $plan['items'], 'store_id' => 0];
        $assisted = $this->post('sales-orders/assisted', $mixed + ['customer_id' => $this->customer], $this->merchant);
        self::assertStringContainsString('PCS：标准价', $assisted['price_reasons'][$this->product]);
        self::assertStringContainsString('BOX：标准价', $assisted['price_reasons'][$this->product]);
        $preview = $this->post('dealer/orders/preview', $mixed, $this->dealer);
        foreach ($preview['items'][0]['order_lines'] as $line) {
            self::assertArrayNotHasKey('price_source', $line);
            self::assertArrayNotHasKey('price_rule_version', $line);
        }
        $id = $this->post('dealer/purchase-lists', $plan, $this->dealer)['id'];
        $path = '/api/dealer/purchase-lists?store_id=0&id=' . $id;
        $lines = $this->json('GET', $path, null, $this->dealer)[1]['data']['items'];
        self::assertSame(['BOX'], array_column($lines, 'unit_code'));
        $product->update(['dealer_max_quantity' => 7]);
        $over = $this->json('GET', $path . '&preview=1', null, $this->dealer)[1]['data'];
        self::assertNull($over['preview_key']);
        self::assertStringContainsString('最多订购 7', $over['errors'][0]['message']);
        $this->post('dealer/cart', $this->basket(2), $this->dealer);
        $boxPlan = $plan;
        $boxPlan['name'] .= '-box';
        $boxPlan['items'] = [$plan['items'][1]];
        $boxId = $this->post('dealer/purchase-lists', $boxPlan, $this->dealer)['id'];
        $boxPath = '/api/dealer/purchase-lists?store_id=0&preview=1&id=' . $boxId;
        $over = $this->json('GET', $boxPath, null, $this->dealer)[1]['data'];
        self::assertNull($over['preview_key']);
        self::assertSame('BOX', $over['errors'][0]['unit_code']);
        self::assertSame(409, $this->json('POST', '/api/dealer/cart', $plan, $this->dealer)[1]['code']);
        $product->update(['dealer_max_quantity' => 8]);
        $allowed = $this->json('GET', $boxPath, null, $this->dealer)[1]['data'];
        self::assertNotEmpty($allowed['preview_key']);
        self::assertSame([], $allowed['shortages']);
        $product->update(['dealer_max_quantity' => null]);
        $this->post('dealer/cart', $this->basket(95), $this->dealer);
        $short = $this->json('GET', $boxPath, null, $this->dealer)[1]['data'];
        self::assertSame([$this->product], $short['shortages']);
        $this->post('dealer/cart', ['store_id' => 0, 'items' => []], $this->dealer);
        $review = $this->json('GET', $path . '&preview=1', null, $this->dealer)[1]['data'];
        self::assertSame(['PCS' => '200.0000', 'BOX' => '500.0000'], array_column($review['items'], 'amount', 'unit'));
        $payload = $plan + ['action' => 'import', 'preview_key' => $review['preview_key']];
        $this->post('dealer/cart', $payload, $this->dealer);
        self::assertSame(409, $this->json('POST', '/api/dealer/cart', $payload, $this->dealer)[1]['code']);
        $edit = $this->basket(3) + ['expected_items' => $this->basket(2)['items']];
        self::assertSame(409, $this->json('POST', '/api/dealer/cart', $edit, $this->dealer)[1]['code']);
        $edit['expected_items'] = array_reverse($plan['items']);
        $this->post('dealer/cart', $edit, $this->dealer);
        $address = ['store_id' => 0, 'recipient' => '收货人', 'phone' => '13800000000', 'address' => '旧地址'];
        $addressId = $this->post('dealer/addresses/save', $address, $this->dealer)['id'];
        $this->post('dealer/addresses/save', ['id' => $addressId, 'address' => '新地址'] + $address, $this->dealer);
        $checkout = $this->basket(3) + $address + ['from_cart' => true, 'delivery' => 'DELIVERY', 'address_id' => $addressId,
            'request_id' => $this->reference, 'preview_key' => $this->post('dealer/orders/preview', $this->basket(3), $this->dealer)['preview_key']];
        $submit = '/api/dealer/orders/submit';
        self::assertSame(409, $this->json('POST', $submit, $checkout, $this->dealer)[1]['code']);
        $checkout['address'] = '新地址';
        $this->post('dealer/cart', $this->basket(4), $this->dealer);
        self::assertSame(409, $this->json('POST', $submit, $checkout, $this->dealer)[1]['code']);
        $this->post('dealer/cart', $this->basket(3), $this->dealer);
        $created = $this->post('dealer/orders/submit', $checkout, $this->dealer);
        self::assertSame($created['id'], $this->post('dealer/orders/submit', $checkout, $this->dealer)['id']);
        $checkout['request_id'] .= '-other';
        self::assertSame(409, $this->json('POST', $submit, $checkout, $this->dealer)[1]['code']);
        self::assertSame(409, $this->json('POST', '/api/dealer/cart', $edit, $this->dealer)[1]['code']);
        $product->update(['dealer_order_units' => null]);
        $invalid = $this->json('GET', $path . '&preview=1', null, $this->dealer)[1]['data'];
        self::assertNull($invalid['preview_key']);
        self::assertSame('BOX', $invalid['errors'][0]['unit_code']);
    }

    public function testRebateRequiresConfirmedAmountBeforeRecordingPayoutOrCredit(): void
    {
        $order = $this->submit(3);
        $this->confirm($order);
        $shipment = $this->ship($order, 3);
        $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
        $bill = Db::table('receivables')->where([
            'tenant_id' => $this->tenant, 'source_type' => 'DEALER_SHIPMENT', 'source_id' => $shipment,
        ]);
        $options = $this->json('GET', '/api/dealer/finance/vouchers?store_id=0', null, $this->dealer)[1]['data'];
        $voucher = $this->post('dealer/finance/vouchers/register', [
            'store_id' => 0, 'amount' => '240', 'payment_date' => date('Y-m-d'), 'reference' => $this->reference,
            'receipt_account_key' => $options['receipt_account']['key'] ?? null,
        ], $this->dealer)['id'];
        $this->post('dealer-finance/vouchers/review', ['id' => $voucher, 'action' => 'confirm', 'reason' => '到账'], $this->merchant);
        $this->post('dealer-finance/vouchers/allocate', [
            'id' => $voucher, 'receivable_id' => $bill->value('id'), 'amount' => '240', 'request_id' => $this->reference,
        ], $this->merchant);
        $path = 'dealer-rebates/settle';
        foreach (['CASH_PAYOUT', 'CREDIT_OFFSET'] as $mode) {
            $policy = ['name' => $this->reference . $mode, 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d'),
                'minimum_amount' => '1', 'rate' => '10'];
            $id = $this->post('dealer-rebates/save', $policy, $this->merchant)['id'];
            $payload = ['mode' => $mode, 'policy_id' => $id, 'customer_id' => $this->customer,
                'accounting_store_id' => 0, 'payout_reference' => $this->reference];
            self::assertSame(422, $this->json('POST', '/api/' . $path, $payload, $this->merchant)[1]['code']);
            $policy['rate'] = '20';
            $this->post('dealer-rebates/save', ['id' => $id] + $policy, $this->merchant);
            $measurement = $this->json('GET', '/api/dealer-rebates/calculate?id=' . $id, null, $this->merchant)[1]['data'];
            self::assertSame('20.0000', $measurement['policy']['rate']);
            $current = array_column($measurement['records'], 'rebate_amount', 'customer_id');
            self::assertSame('48.00', $current[$this->customer]);
            $payload['expected_rebate_amount'] = '24.00';
            self::assertSame(409, $this->json('POST', '/api/' . $path, $payload, $this->merchant)[1]['code']);
            self::assertSame('240.0000', $bill->value('received_amount'));
            self::assertSame(0, Db::table('dealer_rebate_settlements')->where(['tenant_id' => $this->tenant, 'policy_id' => $id])->count());
            $payload['expected_rebate_amount'] = '48.00';
            $result = $this->post($path, $payload, $this->merchant);
            self::assertSame('48.00', $result['settled_amount']);
            self::assertSame($mode === 'CREDIT_OFFSET' ? '288.0000' : '240.0000', $bill->value('received_amount'));
            self::assertSame(409, $this->json('POST', '/api/' . $path, $payload, $this->merchant)[1]['code']);
        }
    }

    protected function independentStoreWithSupplier(): array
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
        return [$store, $supplier];
    }

    public function testShortReceiptCreditsOnlyFactoryOverpayment(): void
    {
        $path = 'stores/replenishments';
        [$store, $supplier] = $this->independentStoreWithSupplier();
        foreach ([240 => 60, 200 => 20, 120 => 0] as $paid => $excess) {
            $input = ['store_id' => $store, 'items' => $this->basket(4)['items']];
            $id = $this->post($path, $input + ['action' => 'request', 'request_id' => bin2hex(random_bytes(18))], $this->merchant)['id'];
            $this->post($path, [
                'id' => $id, 'action' => 'confirm', 'warehouse_id' => $this->warehouse,
                'customer_id' => $this->customer, 'supplier_id' => $supplier, 'prices' => [$this->product => '60'],
            ], $this->merchant);
            $batch = $this->post($path, $input + ['id' => $id, 'action' => 'ship', 'request_id' => bin2hex(random_bytes(18))], $this->merchant)['id'];
            $scope = ['tenant_id' => $this->tenant, 'source_type' => 'STORE_REPLENISHMENT'];
            $bill = Db::table('receivables')->where($scope + ['source_id' => $batch]);
            $this->post($path, [
                'id' => $id, 'action' => 'receive_payment', 'receivable_id' => $bill->value('id'), 'amount' => (string)$paid,
                'reference' => $this->reference . $paid, 'payment_date' => date('Y-m-d'),
            ], $this->merchant);
            $movement = ['id' => $id, 'store_id' => $store, 'shipment_id' => $batch];
            $receipt = $this->post($path, $movement + [
                'action' => 'receive', 'request_id' => bin2hex(random_bytes(18)), 'items' => $this->basket(3)['items'],
            ], $this->merchant)['id'];
            $short = $movement + ['action' => 'short', 'request_id' => bin2hex(random_bytes(18)),
                'items' => $this->basket(1)['items'], 'reason' => '双方确认短收一件'];
            $refund = ['amount' => '1', 'date' => date('Y-m-d'), 'reference' => 'refund-' . $this->reference . $paid];
            self::assertSame(409, $this->json('POST', '/api/' . $path, $short + ['refund' => $refund], $this->merchant)[1]['code']);
            self::assertSame('240.0000', $bill->value('total_amount'));
            if ($excess > 0) {
                self::assertSame(409, $this->json('POST', '/api/' . $path, $short, $this->merchant)[1]['code']);
                $refund['amount'] = (string)$excess;
                $short['refund'] = $refund;
            }
            $event = $this->post($path, $short, $this->merchant)['id'];
            self::assertSame($event, $this->post($path, $short, $this->merchant)['id']);
            if ($excess > 0) {
                $short['refund']['reference'] = 'other';
                self::assertSame(409, $this->json('POST', '/api/' . $path, $short, $this->merchant)[1]['code']);
            }
            self::assertSame('180.0000', $bill->value('total_amount'));
            self::assertSame(min($paid, 180) . '.0000', $bill->value('received_amount'));
            self::assertSame($excess ? 'RECEIVED' : 'PARTIAL', $bill->value('status'));
            self::assertSame($paid - $excess, (int)Db::table('receivable_payments')->where(['tenant_id' => $this->tenant,
                'receivable_id' => $bill->value('id')])->sum('amount'));
            $payable = Db::table('payables')->where($scope + ['source_id' => $receipt]);
            self::assertSame('180.0000', $payable->value('total_amount'));
            self::assertSame('COMPLETED', Db::table('dealer_store_replenishments')->where(['tenant_id' => $this->tenant, 'id' => $id])->value('status'));
            if ($paid === 240) {
                $this->post($path, [
                    'id' => $id, 'action' => 'settle', 'payable_id' => $payable->value('id'), 'amount' => '180',
                    'reference' => 'store-' . $this->reference, 'payment_date' => date('Y-m-d'),
                ], $this->merchant);
                $return = [
                    'id' => $id, 'action' => 'return', 'shipment_id' => $receipt, 'request_id' => bin2hex(random_bytes(18)),
                    'items' => $this->basket(1)['items'], 'reason' => '门店另退一件', 'refund' => $refund,
                ];
                self::assertSame(409, $this->json('POST', '/api/' . $path, $return, $this->merchant)[1]['code']);
                $return['refund']['reference'] = 'return-' . $this->reference;
                $returned = $this->post($path, $return, $this->merchant)['id'];
                self::assertSame($returned, $this->post($path, $return, $this->merchant)['id']);
                self::assertSame('120.0000', $bill->value('received_amount'));
                self::assertSame('120.0000', $payable->value('paid_amount'));
                self::assertSame('120.0000', $bill->value('total_amount'));
                self::assertSame('120.0000', $payable->value('total_amount'));
            }
        }
        $statement = '/api/' . $path . '?kind=statement&store_id=' . $store;
        $books = $this->json('GET', $statement, null, $this->merchant)[1]['data']['books'];
        self::assertSame('140.0000', $books['FACTORY']['refunded']);
        self::assertSame('60.0000', $books['FACTORY']['closing']);
        self::assertSame('60.0000', $books['STORE']['refunded']);
        self::assertSame('360.0000', $books['STORE']['closing']);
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
        $this->assertSplitWarehouses();
    }

    protected function assertSplitWarehouses(): void
    {
        $scope = ['tenant_id' => $this->tenant];
        $other = Db::table('warehouses')->insertGetId($scope + ['warehouse_no' => $this->reference, 'name' => '分仓']);
        $product = Db::table('products')->insertGetId($scope + [
            'product_no' => $this->reference . 'B', 'name_zh' => '分仓商品', 'unit_code' => 'PCS',
            'category_id' => Db::table('product_categories')->where($scope)->value('id'),
            'package_unit' => '件', 'dealer_standard_price' => '30', 'created_by' => $this->owner,
        ]);
        Db::table('stock_ledgers')->insert($scope + [
            'product_id' => $product, 'warehouse_id' => $other, 'change_type' => 'IN', 'change_qty' => 2,
            'source_type' => 'TEST', 'source_id' => $product, 'occurred_at' => date('Y-m-d H:i:s'),
        ]);
        $data = $this->basket(1);
        $data['items'][] = ['product_id' => $product, 'quantity' => 2];
        $preview = $this->post('dealer/orders/preview', $data, $this->dealer);
        $order = $this->post('dealer/orders/submit', $data + [
            'preview_key' => $preview['preview_key'], 'request_id' => bin2hex(random_bytes(16)),
            'delivery' => 'PICKUP', 'recipient' => '分仓验收', 'phone' => '13800000000',
        ], $this->dealer)['id'];
        $confirm = ['id' => $order, 'warehouse_id' => $this->warehouse];
        $reserved = Db::table('dealer_stock_reservations')->where($scope + ['order_id' => $order]);
        [, $rejected] = $this->json('POST', '/api/dealer-orders/confirm', $confirm, $this->merchant);
        self::assertNotSame(0, $rejected['code']);
        self::assertFalse($reserved->exists());
        $this->post('dealer-orders/confirm', $confirm + ['warehouses' => [$product => $other]], $this->merchant);
        self::assertEquals($other, (clone $reserved)->where('product_id', $product)->value('warehouse_id'));
        $batch = ['id' => $order, 'request_id' => bin2hex(random_bytes(16))];
        [, $rejected] = $this->json('POST', '/api/dealer-orders/ship', $batch + $data, $this->merchant);
        self::assertNotSame(0, $rejected['code']);
        self::assertSame(2, $reserved->count());
        $first = $this->ship($order, 1);
        $batch['items'] = [$data['items'][1]];
        $last = $this->post('dealer-orders/ship', $batch, $this->merchant);
        self::assertSame($last['id'], $this->post('dealer-orders/ship', $batch, $this->merchant)['id']);
        self::assertFalse($reserved->exists());
        self::assertEquals(2, Db::table('stock_ledgers')->where($scope + [
            'warehouse_id' => $other, 'product_id' => $product, 'change_type' => 'OUT', 'source_id' => $last['id'],
        ])->sum('change_qty'));
        self::assertSame('160.0000', Db::table('receivables')->where($scope + ['source_type' => 'DEALER_SHIPMENT'])
            ->whereIn('source_id', [$first, $last['id']])->sum('total_amount'));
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
        [$store, $supplier] = $this->independentStoreWithSupplier();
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
        foreach (['before', 'after', 'all'] as $mode) {
            $request['request_id'] = bin2hex(random_bytes(18));
            $id = $this->post($path, $request, $this->merchant)['id'];
            $this->post($path, [
                'id' => $id, 'action' => 'confirm', 'warehouse_id' => $this->warehouse,
                'customer_id' => $this->customer, 'supplier_id' => $supplier, 'prices' => [$this->product => '60'],
            ], $this->merchant);
            $supply = Db::table('dealer_store_replenishments')->where(['tenant_id' => $this->tenant, 'id' => $id]);
            $sale = $supply->value('sales_order_id');
            $batch = ['id' => $id, 'store_id' => $store, 'items' => $this->basket($mode === 'all' ? 4 : 2)['items']];
            if ($mode !== 'all') {
                $ship = $this->post($path, $batch + ['action' => 'ship', 'request_id' => bin2hex(random_bytes(18))], $this->merchant)['id'];
                $receive = $batch + ['action' => 'receive', 'shipment_id' => $ship, 'request_id' => bin2hex(random_bytes(18))];
                if ($mode === 'after') {
                    $received = $this->post($path, $receive, $this->merchant)['id'];
                }
            }
            $cancel = $batch + ['action' => 'cancel', 'reason' => '双方确认减量', 'request_id' => bin2hex(random_bytes(18))];
            $event = $this->post($path, $cancel, $this->merchant)['id'];
            self::assertSame($event, $this->post($path, $cancel, $this->merchant)['id']);
            self::assertFalse(Db::table('dealer_stock_reservations')->where(['tenant_id' => $this->tenant, 'order_id' => $sale])->exists());
            self::assertFalse(Db::table('stock_ledgers')->where($scope + ['source_id' => $event])->exists());
            self::assertSame($mode === 'all' ? '0.0000' : '120.0000', Db::table('sales_orders')->where(['tenant_id' => $this->tenant, 'id' => $sale])->value('final_amount'));
            if ($mode === 'all') {
                self::assertSame('CANCELLED', $supply->value('status'));
                continue;
            }
            if ($mode === 'before') {
                self::assertSame('CONFIRMED', $supply->value('status'));
                $received = $this->post($path, $receive, $this->merchant)['id'];
            }
            self::assertSame('COMPLETED', $supply->value('status'));
            self::assertSame('120.0000', Db::table('receivables')->where($scope + ['source_id' => $ship])->value('total_amount'));
            self::assertSame('120.0000', Db::table('payables')->where($scope + ['source_id' => $received])->value('total_amount'));
        }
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
        $registration = [
            'store_id' => 0, 'amount' => '60', 'payment_date' => date('Y-m-d'), 'reference' => $this->reference,
            'receipt_account_key' => $options['data']['receipt_account']['key'] ?? null,
        ];
        $register = 'dealer/finance/vouchers/register';
        $review = 'dealer-finance/vouchers/review';
        $old = $this->post($register, $registration, $this->dealer)['id'];
        $this->post($review, ['id' => $old, 'action' => 'reject', 'reason' => '日期错误'], $this->merchant);
        self::assertSame(409, $this->json('POST', '/api/' . $register, $registration, $this->dealer)[1]['code']);
        $wrong = ['replaces_id' => $old, 'reference' => $this->reference . '-other'] + $registration;
        self::assertSame(409, $this->json('POST', '/api/' . $register, $wrong, $this->dealer)[1]['code']);
        $registration['payment_date'] = date('Y-m-d', strtotime('-1 day'));
        $registration['replaces_id'] = $old;
        $id = $this->post($register, $registration, $this->dealer)['id'];
        self::assertNotSame($old, $id);
        self::assertSame($id, $this->post($register, $registration, $this->dealer)['id']);
        $stale = ['id' => $old, 'action' => 'confirm', 'reason' => '旧页面'];
        self::assertSame(409, $this->json('POST', '/api/' . $review, $stale, $this->merchant)[1]['code']);
        $list = $this->json('GET', '/api/dealer/finance/vouchers?store_id=0', null, $this->dealer)[1]['data'];
        self::assertSame('60.0000', $list['pending_amount']);
        self::assertSame(['PENDING', 'REJECTED'], array_column($list['records'], 'status'));
        self::assertSame('日期错误', $list['records'][1]['reason']);
        self::assertSame([0, 0], array_column($list['records'], 'can_correct'));
        $allocation = ['id' => $id, 'receivable_id' => $bill->value('id'), 'amount' => '60', 'request_id' => $this->reference];
        $path = 'dealer-finance/vouchers/allocate';
        [, $blocked] = $this->json('POST', '/api/' . $path, $allocation, $this->merchant);
        self::assertNotSame(0, $blocked['code']);
        self::assertSame('0.0000', $bill->value('received_amount'));
        $this->post('dealer-finance/vouchers/review', ['id' => $id, 'action' => 'confirm', 'reason' => '验收到账'], $this->merchant);
        self::assertSame('CONFIRMED', $this->post($register, $registration, $this->dealer)['status']);
        $first = $this->post($path, $allocation, $this->merchant);
        self::assertSame($first['id'], $this->post($path, $allocation, $this->merchant)['id']);
        self::assertSame('60.0000', $bill->value('received_amount'));
        $details = '/api/dealer-finance/receivables?voucher_id=' . $id;
        $ledger = $this->json('GET', $details, null, $this->merchant)[1]['data'];
        self::assertSame('0.0000', $ledger['unallocated']);
        self::assertSame($first['id'], $ledger['allocations'][0]['id']);
        $reverse = ['id' => $id, 'reverses_id' => $first['id'], 'request_id' => $this->reference . '-reverse'];
        $reversal = $this->post($path, $reverse, $this->merchant);
        self::assertSame($reversal['id'], $this->post($path, $reverse, $this->merchant)['id']);
        self::assertSame('0.0000', $bill->value('received_amount'));
        $ledger = $this->json('GET', $details, null, $this->merchant)[1]['data'];
        self::assertSame('60.0000', $ledger['items'][0]['suggested_amount']);
        self::assertSame($reversal['id'], $ledger['allocations'][1]['reversed_by']);
        self::assertSame($first['id'], $ledger['allocations'][0]['reverses_id']);
        $this->post($path, ['amount' => '59.994', 'request_id' => $this->reference . '-partial'] + $allocation, $this->merchant);
        $ledger = $this->json('GET', $details, null, $this->merchant)[1]['data'];
        self::assertSame('0.0060', $ledger['items'][0]['suggested_amount']);
        $filtered = $this->json('GET', $details . '&keyword=unmatched', null, $this->merchant)[1]['data'];
        self::assertSame([], $filtered['items']);
        self::assertSame($ledger['allocations'], $filtered['allocations']);
        $number = rawurlencode($ledger['items'][0]['receivable_no']);
        $found = $this->json('GET', $details . '&keyword=' . $number, null, $this->merchant)[1]['data'];
        self::assertSame($ledger['items'][0], $found['items'][0]);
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
        $closed = date('Y-m', strtotime('first day of last month'));
        $period = ['user_id' => $employee, 'month' => $closed];
        Db::table('dealer_commission_events')->where(['tenant_id' => $this->tenant, 'order_id' => $order])
            ->update(['created_at' => $closed . '-15 10:00:00']);
        foreach (['draft', 'review', 'lock'] as $action) {
            $locked = $this->post($path, $period + ['action' => $action], $this->merchant)['id'];
        }
        $this->refundAfterClose($order, $shipment);
        $reversed = Db::table('dealer_commission_events')->where([
            'tenant_id' => $this->tenant, 'order_id' => $order, 'recipient_type' => 'EMPLOYEE', 'recipient_id' => $employee,
            'reverses_id' => $events[0]->id,
        ])->where('created_at', '>=', date('Y-m-01'))->pluck('amount');
        self::assertSame(['-5.0000'], $reversed->all());
        $old = Db::table('payroll_slips')->where(['tenant_id' => $this->tenant, 'id' => $locked])->first();
        self::assertSame('CONFIRMED', $old->status);
        self::assertSame('5010.0000', $old->net_salary);
        [, $blocked] = $this->json('POST', '/api/' . $path, $period + ['action' => 'draft'], $this->merchant);
        self::assertSame(409, $blocked['code']);
        $adjust = ['action' => 'adjust', 'id' => $locked, 'month' => date('Y-m'), 'amount' => '2', 'reason' => '补差', 'request_id' => bin2hex(random_bytes(18))];
        $adjustment = $this->post($path, $adjust, $this->merchant)['id'];
        self::assertSame($adjustment, $this->post($path, $adjust, $this->merchant)['id']);
        $this->post($path, $payroll + ['action' => 'draft'], $this->merchant);
        self::assertSame('4997.0000', $salary->value('net_salary'));
    }

    protected function refundAfterClose(int $order, int $shipment): void
    {
        $key = 'dealer_after_sales_enabled';
        $settings = 'system/settings/after-sales';
        $previous = Db::table('system_settings')->where(['tenant_id' => $this->tenant, 'setting_key' => $key])->value('setting_value');
        $this->post($settings, [$key => '1'], $this->merchant);
        try {
            $claim = [
                'order_id' => $order, 'shipment_id' => $shipment, 'kind' => 'REFUND_ONLY',
                'reason' => '跨月退款', 'items' => $this->basket(1)['items'], 'request_id' => bin2hex(random_bytes(16)),
            ];
            $id = $this->post('dealer/orders/returns', $claim, $this->dealer)['id'];
            $approval = ['id' => $id, 'action' => 'approve', 'reason' => '同意退款'];
            $this->post('dealer-orders/returns/change', $approval, $this->merchant);
            self::assertSame($id, $this->post('dealer/orders/returns', $claim, $this->dealer)['id']);
            [, $duplicate] = $this->json('POST', '/api/dealer-orders/returns/change', $approval, $this->merchant);
            self::assertSame(409, $duplicate['code']);
        } finally {
            $this->post($settings, [$key => (string)$previous], $this->merchant);
        }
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
        $this->assertCancellationAfterReceipt();
        $this->assertFixedCommissionAfterCancellation();
        $this->assertGiftCancellationPreservesCredit();
    }

    protected function assertGiftCancellationPreservesCredit(): void
    {
        $this->post('dealer-credit/save', [
            'store_id' => 0, 'customer_id' => $this->customer, 'enabled' => 1,
            'credit_limit' => '5000', 'payment_terms_days' => 30, 'block_overdue' => 1,
        ], $this->merchant);
        $promotion = $this->post('dealer-promotions/save', [
            'name' => $this->reference, 'store_id' => 0, 'minimum_amount' => '300',
            'gift_product_id' => $this->product, 'gift_quantity' => 2, 'enabled' => true,
            'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d'),
        ], $this->merchant);
        try {
            $order = $this->submit(3);
        } finally {
            Db::table('dealer_promotions')->where(['tenant_id' => $this->tenant, 'id' => $promotion['id']])->update(['enabled' => 0]);
        }
        $this->confirm($order);
        $shipment = $this->ship($order, 3);
        $path = '/api/dealer-credit?store_id=0&keyword=' . $this->reference;
        $before = $this->json('GET', $path, null, $this->merchant)[1]['data']['items'][0];
        $this->post('dealer-orders/cancel', ['id' => $order, 'reason' => '取消赠品'], $this->merchant);
        foreach ([false, true] as $received) {
            if ($received) {
                $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
            }
            $after = $this->json('GET', $path, null, $this->merchant)[1]['data']['items'][0];
            self::assertSame('0.0000', $after['pending_amount']);
            self::assertSame($before['available_amount'], $after['available_amount']);
        }
    }

    protected function assertFixedCommissionAfterCancellation(): void
    {
        $employee = $this->employee();
        $this->post('dealer-compensation/rule', [
            'recipient_type' => 'EMPLOYEE', 'recipient_id' => $employee, 'calculation' => 'FIXED_PER_ORDER',
            'product_id' => $this->product, 'value' => '12', 'starts_on' => date('Y-m-d'), 'ends_on' => '9999-12-31',
        ], $this->merchant);
        $key = 'dealer_after_sales_enabled';
        $previous = Db::table('system_settings')->where(['tenant_id' => $this->tenant, 'setting_key' => $key])->value('setting_value');
        $this->post('system/settings/after-sales', [$key => '1'], $this->merchant);
        try {
            foreach ([[false, 2], [true, 2], [false, 1]] as [$cancelFirst, $quantity]) {
                $order = $this->submit(3);
                $this->confirm($order);
                $shipment = $this->ship($order, 2);
                $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
                $cancel = ['id' => $order, 'reason' => '取消余量'];
                if ($cancelFirst) {
                    $this->post('dealer-orders/cancel', $cancel, $this->merchant);
                }
                $id = $this->post('dealer/orders/returns', [
                    'order_id' => $order, 'shipment_id' => $shipment, 'kind' => 'REFUND_ONLY', 'reason' => '按单冲减',
                    'items' => $this->basket($quantity)['items'], 'request_id' => $this->reference . '-' . $order,
                ], $this->dealer)['id'];
                $this->post('dealer-orders/returns/change', ['id' => $id, 'action' => 'approve', 'reason' => '同意退款'], $this->merchant);
                if (!$cancelFirst) {
                    $this->post('dealer-orders/cancel', $cancel, $this->merchant);
                }
                self::assertSame(409, $this->json('POST', '/api/dealer-orders/cancel', $cancel, $this->merchant)[1]['code']);
                $events = Db::table('dealer_commission_events')->where(['tenant_id' => $this->tenant, 'order_id' => $order])->orderBy('id')->get();
                self::assertSame($quantity === 2 ? ['12.0000', '-12.0000'] : ['12.0000'], $events->pluck('amount')->all());
                if ($quantity === 2) {
                    self::assertSame($events[0]->id, $events[1]->reverses_id);
                }
            }
        } finally {
            $this->post('system/settings/after-sales', [$key => (string)$previous], $this->merchant);
        }
    }

    protected function assertCancellationAfterReceipt(): void
    {
        $order = $this->submit(3);
        $this->confirm($order);
        $shipment = $this->ship($order, 2);
        $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
        $scope = ['tenant_id' => $this->tenant];
        $bill = Db::table('receivables')->where($scope + ['source_type' => 'DEALER_SHIPMENT', 'source_id' => $shipment]);
        $options = $this->json('GET', '/api/dealer/finance/vouchers?store_id=0', null, $this->dealer)[1]['data'];
        $voucher = $this->post('dealer/finance/vouchers/register', [
            'store_id' => 0, 'amount' => '200', 'payment_date' => date('Y-m-d'), 'reference' => $this->reference,
            'receipt_account_key' => $options['receipt_account']['key'] ?? null,
        ], $this->dealer)['id'];
        $this->post('dealer-finance/vouchers/review', ['id' => $voucher, 'action' => 'confirm', 'reason' => '到账'], $this->merchant);
        $entry = $this->post('dealer-finance/vouchers/allocate', ['id' => $voucher, 'receivable_id' => $bill->value('id'),
            'amount' => '200', 'request_id' => $this->reference], $this->merchant)['id'];
        $sales = Db::table('sales_orders')->where($scope + ['id' => $order]);
        self::assertSame('PARTIAL', $sales->value('payment_status'));
        $key = 'dealer_after_sales_enabled';
        $previous = Db::table('system_settings')->where($scope + ['setting_key' => $key])->value('setting_value');
        $this->post('system/settings/after-sales', [$key => '1'], $this->merchant);
        try {
            $change = 'dealer-orders/returns/change';
            $claim = ['order_id' => $order, 'shipment_id' => $shipment, 'kind' => 'DAMAGED',
                'reason' => '破损', 'items' => $this->basket(1)['items'], 'request_id' => $this->reference];
            $id = $this->post('dealer/orders/returns', $claim, $this->dealer)['id'];
            $this->post($change, ['id' => $id, 'action' => 'approve', 'reason' => '批准补发'], $this->merchant);
            $this->post($change, ['id' => $id, 'action' => 'replace', 'reason' => '补发', 'carrier' => '验收', 'tracking_no' => $this->reference], $this->merchant);
            $result = $this->post('dealer-orders/cancel', ['id' => $order, 'reason' => '取消余量'], $this->merchant);
            self::assertSame('DEALER_COMPLETED', $result['status']);
            self::assertSame('RECEIVED', $sales->value('receipt_status'));
            self::assertSame('PAID', $sales->value('payment_status'));
            $replacement = Db::table('dealer_shipments')->where($scope + ['replacement_return_id' => $id])->value('id');
            $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $replacement], $this->dealer);
            $refund = $this->post('dealer/orders/returns', ['kind' => 'REFUND_ONLY', 'shipment_id' => $replacement,
                'request_id' => $this->reference . '-refund'] + $claim, $this->dealer)['id'];
            $reverse = ['id' => $voucher, 'reverses_id' => $entry, 'request_id' => $this->reference . '-reverse'];
            foreach (['approve', 'refund'] as $action) {
                $this->post($change, ['id' => $refund, 'action' => $action, 'reason' => '按原批次退款'], $this->merchant);
                $blocked = $this->json('POST', '/api/dealer-finance/vouchers/allocate', $reverse, $this->merchant)[1];
                self::assertSame(409, $blocked['code']);
                self::assertStringContainsString('涉及退款', $blocked['msg']);
            }
            self::assertSame('100.0000', $bill->value('received_amount'));
        } finally {
            $this->post('system/settings/after-sales', [$key => (string)$previous], $this->merchant);
        }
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
        $pending = $this->submit(1);
        Db::table('sales_orders')->where(['tenant_id' => $this->tenant, 'id' => $pending])->update(['owner_user_id' => $this->owner]);
        $url = '/api/dealer-orders?id=' . $pending . '&handover_owner_id=';
        foreach ([$this->owner => [$pending], $employee => []] as $owner => $expected) {
            [, $list] = $this->json('GET', $url . $owner, null, $this->merchant);
            self::assertSame(0, $list['code'], $list['msg']);
            self::assertSame($expected, array_column($list['data']['records'], 'id'));
        }
        $this->post('system/users/delete', ['ids' => [$employee]], $this->merchant);
        [, $history] = $this->json('GET', '/api/' . $path . '?' . http_build_query($target), null, $this->merchant);
        self::assertSame(0, $history['code'], $history['msg']);
        self::assertFalse($history['data']['employee_active']);
        self::assertSame('400.0000', $history['data']['sales']);
        [, $options] = $this->json('GET', '/api/dealer-compensation/options?kind=performance_employee&keyword=' . $this->reference, null, $this->merchant);
        self::assertSame([$employee], array_column($options['data']['items'], 'id'));
        [, $blocked] = $this->json('POST', '/api/' . $path, $target + ['sales_target' => '100'], $this->merchant);
        self::assertNotSame(0, $blocked['code']);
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
            $shipment = $this->ship($order, 3);
            $events = Db::table('dealer_commission_events')->where([
                'tenant_id' => $this->tenant, 'order_id' => $order, 'recipient_type' => 'STORE', 'recipient_id' => $store,
            ])->pluck('amount')->all();
            self::assertSame($enabled ? ['18.0000'] : [], $events);
            if (!$enabled) {
                continue;
            }
            $this->post('dealer/orders/receive', ['id' => $order, 'shipment_id' => $shipment], $this->dealer);
            $month = date('Y-m', strtotime('first day of last month'));
            $rows = Db::table('dealer_commission_events')->where(['tenant_id' => $this->tenant, 'order_id' => $order, 'recipient_type' => 'STORE']);
            $rows->update(['created_at' => $month . '-15 10:00:00']);
            $settle = ['action' => 'settle_store', 'store_id' => $store, 'accounting_store_id' => 0, 'month' => $month, 'reference' => $this->reference];
            $settled = $this->post('dealer-compensation/payroll', $settle, $this->merchant)['id'];
            $this->refundAfterClose($order, $shipment);
            self::assertSame($settled, $this->post('dealer-compensation/payroll', $settle, $this->merchant)['id']);
            $original = (clone $rows)->where('store_settlement_id', $settled)->sole();
            self::assertSame('18.0000', $original->amount);
            $reversal = (clone $rows)->whereNull('store_settlement_id')->where('created_at', '>=', date('Y-m-01'))->sole();
            self::assertSame($original->id, $reversal->reverses_id);
            self::assertSame('-6.0000', $reversal->amount);
        }
    }
}
