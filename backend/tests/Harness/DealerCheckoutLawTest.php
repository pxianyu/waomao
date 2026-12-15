<?php

declare(strict_types=1);

namespace Tests\Harness;

use Illuminate\Database\Query\Builder;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

/** 经销商结算通过真实 HTTP Worker 写入独立 MySQL 实例。 */
final class DealerCheckoutLawTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertMatchesRegularExpression('/^[a-z0-9][a-z0-9-]{5,31}$/D', (string)getenv('HARNESS_RUN_ID'));
        self::assertSame('mysql', getenv('DB_HOST'));
        self::assertSame('waimao_harness_testing', getenv('DB_DATABASE'));
        TestEnvironment::bootWebman();
        self::assertSame('waimao_harness_testing', Db::connection()->selectOne('SELECT DATABASE() AS name')->name);
    }

    /** 仅目录权限的成员不能使用同一业务账户创建订单。 */
    public function testCatalogOnlyMemberCannotCreateOrder(): void
    {
        $fixture = self::fixture();
        $owner = $this->login($fixture['owner'], $fixture['password']);
        $member = $this->login($fixture['member'], $fixture['password']);
        $input = $this->orderInput($fixture['product'], $owner);

        [$status, $rejected] = $this->json('POST', '/api/dealer/orders/submit', $input, $member);
        self::assertSame(200, $status);
        self::assertSame(403, $rejected['code']);
        self::assertSame(0, $this->orders($fixture)->count());

        $accepted = $this->submit($input, $owner);
        self::assertSame(1, $this->orders($fixture)->where('id', $accepted['id'])->count());
    }

    /** 同一请求编号重试读取原订单，修改内容必须拒绝。 */
    public function testRepeatedRequestCommitsOnce(): void
    {
        $fixture = self::fixture();
        $token = $this->login($fixture['owner'], $fixture['password']);
        $input = $this->orderInput($fixture['product'], $token);

        $first = $this->submit($input, $token);
        self::assertSame($first['id'], $this->submit($input, $token)['id']);

        [$status, $changed] = $this->json('POST', '/api/dealer/orders/submit', array_replace($input, [
            'remark' => '不同的交货备注',
        ]), $token);
        self::assertSame(200, $status);
        self::assertSame(409, $changed['code']);
        self::assertSame([(int)$first['id']], $this->orders($fixture)->pluck('id')->map(static fn ($id) => (int)$id)->all());
        self::assertSame(1, Db::table('sales_order_items')->where([
            'tenant_id' => $fixture['tenant'], 'sales_order_id' => $first['id'],
        ])->count());
    }

    /** 价格变更后旧试算不能创建新单，已成交金额继续使用旧快照。 */
    public function testNewPriceRequiresPreviewAndKeepsExistingSnapshot(): void
    {
        $fixture = self::fixture();
        $token = $this->login($fixture['owner'], $fixture['password']);
        $input = $this->orderInput($fixture['product'], $token);
        $first = $this->submit($input, $token);
        $originalAmount = CheckoutOracle::amount(725, 3);
        self::assertSame($originalAmount, $this->orders($fixture)->where('id', $first['id'])->value('final_amount'));

        Db::table('products')->where(['tenant_id' => $fixture['tenant'], 'id' => $fixture['product']])
            ->update(['dealer_standard_price' => '8.50']);
        $staleInput = array_replace($input, ['request_id' => bin2hex(random_bytes(16))]);
        [$status, $stale] = $this->json('POST', '/api/dealer/orders/submit', $staleInput, $token);
        self::assertSame(200, $status);
        self::assertSame(409, $stale['code']);
        self::assertSame(1, $this->orders($fixture)->count());

        $fresh = $this->submit($this->orderInput($fixture['product'], $token), $token);
        self::assertSame(CheckoutOracle::amount(850, 3), $this->orders($fixture)->where('id', $fresh['id'])->value('final_amount'));
        $old = $this->orders($fixture)->where('id', $first['id'])->first(['final_amount', 'dealer_order_snapshot']);
        self::assertSame($originalAmount, $old->final_amount);
        self::assertSame($originalAmount, json_decode($old->dealer_order_snapshot, true, flags: JSON_THROW_ON_ERROR)['total']);
    }

    /** 运行级容器负责回收数据，每个用例建独立商户和业务账户。 */
    public static function fixture(?int $tenant = null): array
    {
        $marker = 'checkout-' . bin2hex(random_bytes(6));
        if ($tenant === null) {
            $package = Db::table('waimao_packages')->insertGetId(['name' => $marker, 'code' => $marker]);
            $tenant = Db::table('waimao_tenants')->insertGetId(['name' => $marker, 'code' => $marker, 'package_id' => $package]);
        }
        $customer = Db::table('customers')->insertGetId([
            'tenant_id' => $tenant, 'customer_no' => $marker, 'name_zh' => $marker, 'dealer_status' => 'ACTIVE',
        ]);
        $product = Db::table('products')->insertGetId([
            'tenant_id' => $tenant, 'product_no' => $marker, 'name_zh' => $marker, 'unit_code' => '件',
            'dealer_standard_price' => '7.25', 'suggested_retail_price' => '19.90',
        ]);
        $password = bin2hex(random_bytes(12));
        $owner = $marker . '-owner';
        $member = $marker . '-member';
        $account = [
            'tenant_id' => $tenant, 'customer_id' => $customer, 'name' => $marker,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ];
        Db::table('dealer_users')->insert([
            $account + ['username' => $owner, 'is_main' => 1, 'grants' => '{}'],
            $account + ['username' => $member, 'is_main' => 0, 'grants' => '{"0":["catalog"]}'],
        ]);

        return compact('tenant', 'customer', 'product', 'owner', 'member', 'password');
    }

    /** 建立用户自己的经销商会话。 */
    public function login(string $username, string $password): string
    {
        [$status, $response] = $this->json('POST', '/api/dealer/auth/login', ['username' => $username, 'password' => $password]);
        self::assertSame(200, $status);
        self::assertSame(0, $response['code'], $response['msg']);

        return $response['data']['token'];
    }

    /** 用真实试算响应构造提交请求，金额由后端决定。 */
    public function orderInput(int $product, string $token): array
    {
        $input = ['store_id' => 0, 'items' => [['product_id' => $product, 'quantity' => 3]]];
        [$status, $response] = $this->json('POST', '/api/dealer/orders/preview', $input, $token);
        self::assertSame(200, $status);
        self::assertSame(0, $response['code'], $response['msg']);

        return $input + [
            'preview_key' => $response['data']['preview_key'], 'request_id' => bin2hex(random_bytes(16)),
            'delivery' => 'DELIVERY', 'recipient' => '测试收货人', 'phone' => '13800000000', 'address' => '测试地址',
        ];
    }

    /** 返回订单提交成功后的业务响应。 */
    public function submit(array $input, string $token): array
    {
        [$status, $response] = $this->json('POST', '/api/dealer/orders/submit', $input, $token);
        self::assertSame(200, $status);
        self::assertSame(0, $response['code'], $response['msg']);

        return $response['data'];
    }

    /** 只读取当前用例的经销商订单。 */
    public function orders(array $fixture): Builder
    {
        return Db::table('sales_orders')->where(['tenant_id' => $fixture['tenant'], 'customer_id' => $fixture['customer']]);
    }
}
