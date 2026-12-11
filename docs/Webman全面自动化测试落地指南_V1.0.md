# Webman 项目全面自动化测试落地指南

**版本：V1.0**  
**适用：Webman + Illuminate Database / Laravel ORM + MySQL + Redis + Redis Queue + 第三方 API 的中大型业务项目**  
**目标：从“能跑 PHPUnit”升级为“提交代码后自动验证核心业务、失败阻止合并/部署”的完整自动测试体系**

---

## 0. 这份文档解决什么问题

很多 PHP 项目所谓“自动测试”，实际只有：

```bash
composer require --dev phpunit/phpunit
./vendor/bin/phpunit
```

然后写几个 `assertEquals()`。

这并不能真正保护一个 Webman 商业项目。

真正有价值的自动测试体系至少要解决：

1. 纯业务逻辑是否正确；
2. ORM / SQL / 事务是否正确；
3. Redis 是否读写正确；
4. 队列生产者、消费者是否正确；
5. Controller / Middleware / Route / Auth 整条 HTTP 链路是否正确；
6. 多租户 `uniacid` 是否发生越权；
7. 支付、微信、腾讯云、短信等第三方服务不能在测试时真实调用；
8. 定时任务能否验证；
9. Webman 常驻内存下是否发生跨请求状态污染；
10. 测试数据不能污染开发库，更不能碰生产库；
11. `git push` 后能够自动执行；
12. 核心测试失败时禁止发布。

最终目标：

```text
开发代码
   ↓
composer test
   ↓
Unit
   ↓
Integration
   ↓
Feature / HTTP
   ↓
Regression / Security
   ↓
全部通过
   ↓
允许 Merge / Deploy
```

---

# 1. 测试体系总体设计

推荐把测试划分为 5 层。

```text
tests/
├── Unit/                 # 纯单元测试
├── Integration/          # DB / Redis / ORM / Repository
├── Feature/              # Service + 多组件业务测试
├── Http/                 # 真正启动 Webman 后进行 HTTP 请求
├── Regression/           # 历史 Bug 回归测试
├── Security/             # 多租户、权限、越权、幂等测试
├── Fixtures/             # 固定测试数据
├── Factories/            # 测试数据工厂
├── Fakes/                # 第三方服务 Fake
├── Support/              # TestCase / Trait / Helper
├── bootstrap.php
└── schema/
    └── test-schema.sql
```

各层含义：

| 层级 | 是否启动 Webman | MySQL | Redis | 第三方服务 | 速度 |
|---|---:|---:|---:|---:|---|
| Unit | 否 | 否 | 否 | Fake/Mock | 极快 |
| Integration | 否 | 是 | 可选 | Fake | 快 |
| Feature | 否 | 是 | 可选 | Fake | 中等 |
| Http | 是 | 是 | 是 | Fake / Sandbox | 较慢 |
| Regression/Security | 视情况 | 视情况 | 视情况 | Fake | 视情况 |

原则：

> 大量快速测试放底层，少量完整链路测试放上层。

不要把所有测试都写成真实 HTTP 请求，否则测试会慢、难定位、难维护。

---

# 2. 第一原则：测试环境必须物理隔离

这是整个方案最重要的一条。

严禁：

```text
PHPUnit
  ↓
生产 MySQL
```

也严禁：

```text
PHPUnit
  ↓
日常开发数据库
```

推荐：

```text
MySQL

live_production
live_development
live_testing
```

Redis：

```text
生产：DB 0
开发：DB 1
测试：DB 15
```

更好的 CI 环境：

```text
CI Job
├── 临时 MySQL Container
└── 临时 Redis Container
```

CI 任务结束后直接销毁。

---

# 3. 测试环境硬保护

仅仅配置一个 `_testing` 数据库还不够。

必须加“保险丝”。

创建：

```text
tests/Support/TestEnvironment.php
```

```php
<?php

namespace Tests\Support;

use RuntimeException;

final class TestEnvironment
{
    public static function assertSafe(): void
    {
        $env = getenv('APP_ENV') ?: '';

        if ($env !== 'testing') {
            throw new RuntimeException(
                'Refusing to run tests: APP_ENV must be testing.'
            );
        }

        $database = getenv('DB_DATABASE') ?: '';

        if (
            !str_ends_with($database, '_test') &&
            !str_ends_with($database, '_testing')
        ) {
            throw new RuntimeException(
                "Unsafe test database: {$database}"
            );
        }

        $redisDb = (int)(getenv('REDIS_DATABASE') ?: -1);

        if ($redisDb < 10) {
            throw new RuntimeException(
                "Unsafe Redis database index: {$redisDb}"
            );
        }
    }
}
```

这样即使有人错误执行：

```bash
APP_ENV=production ./vendor/bin/phpunit
```

也直接终止。

---

# 4. 安装测试依赖

先查看：

```bash
php -v
composer -V
```

安装 PHPUnit：

```bash
composer require --dev phpunit/phpunit
```

推荐附加：

```bash
composer require --dev fakerphp/faker
composer require --dev guzzlehttp/guzzle
```

用途：

```text
phpunit/phpunit   测试框架
fakerphp/faker    创建测试数据
guzzlehttp/guzzle HTTP API 测试
```

不要为了测试一次性引入几十个测试库。

第一版 PHPUnit + Faker + Guzzle 足够。

---

# 5. composer.json 增加 tests 自动加载

建议加入：

```json
{
    "autoload-dev": {
        "psr-4": {
            "Tests\\": "tests/"
        }
    }
}
```

然后：

```bash
composer dump-autoload
```

---

# 6. PHPUnit 配置

项目根目录创建：

```text
phpunit.xml
```

示例：

```xml
<?xml version="1.0" encoding="UTF-8"?>

<phpunit
    xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
    xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
    bootstrap="tests/bootstrap.php"
    cacheDirectory=".phpunit.cache"
    colors="true"
    failOnRisky="true"
    failOnWarning="true"
    beStrictAboutOutputDuringTests="true"
>
    <testsuites>

        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>

        <testsuite name="Integration">
            <directory>tests/Integration</directory>
        </testsuite>

        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>

        <testsuite name="Security">
            <directory>tests/Security</directory>
        </testsuite>

        <testsuite name="Regression">
            <directory>tests/Regression</directory>
        </testsuite>

        <testsuite name="Http">
            <directory>tests/Http</directory>
        </testsuite>

    </testsuites>

    <source>
        <include>
            <directory suffix=".php">app</directory>
        </include>
    </source>
</phpunit>
```

注意：

Webman 官方文档可以直接：

```xml
bootstrap="support/bootstrap.php"
```

本文使用：

```xml
bootstrap="tests/bootstrap.php"
```

是为了 **先注入 testing 环境变量并执行安全检查，再加载 Webman**。

---

# 7. tests/bootstrap.php

创建：

```text
tests/bootstrap.php
```

```php
<?php

declare(strict_types=1);

$root = dirname(__DIR__);

require_once $root . '/vendor/autoload.php';

// --------------------------------------------------
// 1. 测试环境变量
// --------------------------------------------------

$vars = [
    'APP_ENV' => 'testing',

    'DB_HOST' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
    'DB_PORT' => getenv('TEST_DB_PORT') ?: '3306',
    'DB_DATABASE' => getenv('TEST_DB_DATABASE') ?: 'live_testing',
    'DB_USERNAME' => getenv('TEST_DB_USERNAME') ?: 'root',
    'DB_PASSWORD' => getenv('TEST_DB_PASSWORD') ?: '',

    'REDIS_HOST' => getenv('TEST_REDIS_HOST') ?: '127.0.0.1',
    'REDIS_PORT' => getenv('TEST_REDIS_PORT') ?: '6379',
    'REDIS_DATABASE' => getenv('TEST_REDIS_DATABASE') ?: '15',

    'TEST_HTTP_PORT' => getenv('TEST_HTTP_PORT') ?: '18787',
];

foreach ($vars as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

// --------------------------------------------------
// 2. 安全保险丝
// --------------------------------------------------

Tests\Support\TestEnvironment::assertSafe();

// --------------------------------------------------
// 3. 正式加载 Webman
// --------------------------------------------------

require_once $root . '/support/bootstrap.php';
```

关键点：

```text
设置测试环境
↓
安全检查
↓
加载 Webman
```

不要反过来。

因为 Webman bootstrap 加载配置之后再修改环境变量，可能已经太晚。

---

# 8. 让数据库配置支持测试环境

如果项目目前数据库账号、库名写死在：

```text
config/database.php
```

需要改为从环境变量读取。

示例：

```php
<?php

$getenv = static function (string $name, mixed $default = null): mixed {
    $value = getenv($name);

    return $value === false ? $default : $value;
};

return [
    'default' => 'mysql',

    'connections' => [
        'mysql' => [
            'driver' => 'mysql',
            'host' => $getenv('DB_HOST', '127.0.0.1'),
            'port' => (int)$getenv('DB_PORT', 3306),
            'database' => $getenv('DB_DATABASE', 'live_development'),
            'username' => $getenv('DB_USERNAME', 'root'),
            'password' => $getenv('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],
    ],
];
```

如果项目已经使用自己的 `.env` 方案，只需要保证：

```text
tests/bootstrap.php 设置的值
```

能够覆盖测试配置即可，不必照抄上面的读取函数。

---

# 9. Redis 测试配置

`config/redis.php` 同样不能写死生产 DB。

示例：

```php
<?php

return [
    'default' => [
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'password' => getenv('REDIS_PASSWORD') ?: null,
        'port' => (int)(getenv('REDIS_PORT') ?: 6379),
        'database' => (int)(getenv('REDIS_DATABASE') ?: 0),
    ],
];
```

测试启动时：

```text
REDIS_DATABASE=15
```

特别注意：

不要在业务代码里这样切 Redis：

```php
Redis::select(15);
```

Webman 是常驻内存框架，连接可能被后续请求复用。

应该通过不同连接配置选择不同 DB。

---

# 10. Redis Queue 也要隔离

如果使用：

```text
webman/redis-queue
```

测试队列也不能指向生产 Redis DB。

例如：

```text
config/plugin/webman/redis-queue/redis.php
```

改造成可读取测试环境：

```php
<?php

return [
    'default' => [
        'host' => sprintf(
            'redis://%s:%d',
            getenv('REDIS_HOST') ?: '127.0.0.1',
            (int)(getenv('REDIS_PORT') ?: 6379)
        ),
        'options' => [
            'auth' => getenv('REDIS_PASSWORD') ?: null,
            'db' => (int)(getenv('REDIS_DATABASE') ?: 0),
            'max_attempts' => 3,
            'retry_seconds' => 1,
        ],
    ],
];
```

---

# 11. Base TestCase

创建：

```text
tests/Support/TestCase.php
```

```php
<?php

namespace Tests\Support;

use PHPUnit\Framework\TestCase as PhpUnitTestCase;

abstract class TestCase extends PhpUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TestEnvironment::assertSafe();
    }
}
```

以后所有测试优先继承：

```php
Tests\Support\TestCase
```

而不是直接继承：

```php
PHPUnit\Framework\TestCase
```

这样安全检查一直存在。

---

# 12. 第一层：真正的 Unit Test

Unit Test 原则：

```text
不访问 MySQL
不访问 Redis
不启动 Webman
不访问网络
不调用微信
不调用腾讯云
```

例如订单金额：

```php
<?php

namespace app\domain\order;

final class OrderCalculator
{
    public function calculate(array $items): int
    {
        $total = 0;

        foreach ($items as $item) {
            $total += $item['price'] * $item['quantity'];
        }

        return $total;
    }
}
```

测试：

```php
<?php

namespace Tests\Unit\Order;

use Tests\Support\TestCase;
use app\domain\order\OrderCalculator;

final class OrderCalculatorTest extends TestCase
{
    public function testCalculateOrderAmount(): void
    {
        $calculator = new OrderCalculator();

        $result = $calculator->calculate([
            ['price' => 100, 'quantity' => 2],
            ['price' => 50, 'quantity' => 3],
        ]);

        $this->assertSame(350, $result);
    }
}
```

执行：

```bash
./vendor/bin/phpunit --testsuite Unit
```

---

# 13. Unit Test 应重点覆盖什么

优先：

```text
金额计算
优惠计算
佣金计算
退款金额计算
状态机
权限判定
时间计算
统计计算
签名生成
数据转换
规则引擎
打分逻辑
```

不优先：

```text
普通 getter/setter
毫无逻辑的 Model
框架自身功能
第三方库内部实现
```

---

# 14. 不要为了测试而 Mock 一切

错误方向：

```text
Service
├── Mock Repository
├── Mock Logger
├── Mock Config
├── Mock Redis
├── Mock Clock
├── Mock Helper
└── Mock Everything
```

最后测试的是 Mock 配置，不是业务。

原则：

> 能测试最终结果，就优先测试最终结果。

Mock 最适合：

```text
微信
支付
短信
邮件
COS
腾讯云 API
AI API
第三方 HTTP
不可控时间
随机数
```

---

# 15. 推荐把外部服务抽成接口

例如不要：

```php
class OrderService
{
    public function pay()
    {
        // 直接 new 微信 SDK
    }
}
```

推荐：

```php
interface PaymentGateway
{
    public function createPayment(array $order): PaymentResult;
}
```

生产：

```php
final class WechatPaymentGateway implements PaymentGateway
{
}
```

测试：

```php
final class FakePaymentGateway implements PaymentGateway
{
    public function createPayment(array $order): PaymentResult
    {
        return new PaymentResult(
            success: true,
            transactionId: 'TEST_TRANSACTION_001'
        );
    }
}
```

这样测试环境永远不会真的扣钱。

---

# 16. PHPUnit Stub / Mock 示例

例如：

```php
$gateway = $this->createMock(PaymentGateway::class);

$gateway
    ->expects($this->once())
    ->method('createPayment')
    ->willReturn(
        new PaymentResult(
            success: true,
            transactionId: 'TEST_001'
        )
    );
```

如果只关心返回值，不关心是否调用一次：

```php
$gateway = $this->createStub(PaymentGateway::class);

$gateway
    ->method('createPayment')
    ->willReturn(...);
```

简单规则：

```text
Stub = 我只想控制它返回什么
Mock = 我还想验证它被怎么调用
Fake = 我自己写一个可工作的简化实现
```

商业项目通常推荐大量 Fake，少量 Mock。

---

# 17. 第二层：Database Integration Test

Integration Test 验证：

```text
Model
Repository
SQL
数据库约束
ORM Scope
关联查询
事务
```

创建：

```text
tests/Support/DatabaseTestCase.php
```

第一版：

```php
<?php

namespace Tests\Support;

use support\Db;

abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Db::beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            Db::rollBack();
        } finally {
            parent::tearDown();
        }
    }

    protected function assertDatabaseHas(
        string $table,
        array $conditions
    ): void {
        $query = Db::table($table);

        foreach ($conditions as $column => $value) {
            $query->where($column, $value);
        }

        $this->assertTrue(
            $query->exists(),
            "Failed asserting that table {$table} contains expected row."
        );
    }

    protected function assertDatabaseMissing(
        string $table,
        array $conditions
    ): void {
        $query = Db::table($table);

        foreach ($conditions as $column => $value) {
            $query->where($column, $value);
        }

        $this->assertFalse(
            $query->exists(),
            "Failed asserting that table {$table} does not contain row."
        );
    }
}
```

流程：

```text
BEGIN
↓
执行测试
↓
ASSERT
↓
ROLLBACK
```

测试完成后数据库恢复。

---

# 18. 数据库事务测试的限制

事务回滚非常好用，但不是万能的。

以下情况不要依赖外层事务：

1. 被测代码内部显式 `commit()`；
2. 被测代码跨多个数据库连接；
3. 测试涉及真实 HTTP Webman 子进程；
4. DDL；
5. 某些非事务表；
6. 测试启动多个独立进程。

这些测试应使用：

```text
专用测试数据库
+
测试前重置
+
测试后清理
```

而不是 PHPUnit 外层事务。

---

# 19. 数据库测试示例

例如：

```php
<?php

namespace Tests\Integration\Order;

use Tests\Support\DatabaseTestCase;
use support\Db;

final class OrderRepositoryTest extends DatabaseTestCase
{
    public function testCanFindOrderByTenantAndId(): void
    {
        $id = Db::table('orders')->insertGetId([
            'uniacid' => 100,
            'uid' => 10001,
            'pay_price' => 19900,
            'status' => 1,
        ]);

        $order = Db::table('orders')
            ->where('uniacid', 100)
            ->where('id', $id)
            ->first();

        $this->assertNotNull($order);
        $this->assertSame(100, (int)$order->uniacid);
    }
}
```

---

# 20. Factory：不要每个测试手写一大坨 INSERT

创建：

```text
tests/Factories/UserFactory.php
```

```php
<?php

namespace Tests\Factories;

use Faker\Factory;
use support\Db;

final class UserFactory
{
    public static function create(array $override = []): int
    {
        $faker = Factory::create();

        return Db::table('users')->insertGetId(
            array_merge([
                'uniacid' => 100,
                'nickname' => $faker->name(),
                'openid' => 'test_' . bin2hex(random_bytes(8)),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], $override)
        );
    }
}
```

使用：

```php
$uid = UserFactory::create([
    'uniacid' => 730,
]);
```

以后创建用户只需要一行。

---

# 21. Factory 应覆盖核心实体

建议建立：

```text
UserFactory
LiveFactory
LiveLogFactory
ViewerFactory
OrderFactory
MerchantFactory
CommentFactory
CouponFactory
```

这些 Factory 会显著降低测试成本。

---

# 22. Fixtures 和 Factory 的区别

Factory：

```text
每次生成稍微不同的数据
```

Fixtures：

```text
需要完全固定、稳定、可复现的数据
```

例如：

```text
tests/Fixtures/wechat/payment_success.json
tests/Fixtures/wechat/refund_success.json
tests/Fixtures/tencent/live_callback.json
```

用于模拟真实第三方回调。

---

# 23. 第三层：Feature Test

Feature Test 不启动 HTTP Server。

它测试：

```text
Service
+
DB
+
Repository
+
Fake 外部服务
```

例如：

```text
OrderService
↓
创建订单
↓
写数据库
↓
调用 Fake PaymentGateway
↓
检查订单状态
```

这层通常是商业系统 ROI 最高的一层。

---

# 24. Feature Test 示例

```php
<?php

namespace Tests\Feature\Order;

use Tests\Support\DatabaseTestCase;
use Tests\Factories\UserFactory;
use Tests\Fakes\FakePaymentGateway;
use app\service\OrderService;

final class CreateOrderTest extends DatabaseTestCase
{
    public function testCreateOrderSuccessfully(): void
    {
        $uid = UserFactory::create([
            'uniacid' => 730,
        ]);

        $service = new OrderService(
            paymentGateway: new FakePaymentGateway()
        );

        $order = $service->create([
            'uniacid' => 730,
            'uid' => $uid,
            'product_id' => 1001,
            'quantity' => 1,
        ]);

        $this->assertNotNull($order->id);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'uniacid' => 730,
            'uid' => $uid,
        ]);
    }
}
```

---

# 25. 第四层：真正的 HTTP Test

这一层必须真的启动 Webman。

验证完整链路：

```text
HTTP Client
    ↓
Webman Worker
    ↓
Route
    ↓
Middleware
    ↓
Auth
    ↓
Controller
    ↓
Service
    ↓
Model / DB / Redis
    ↓
Response
```

这是真正意义上的 API 自动测试。

---

# 26. HTTP Test 为什么不能用 PHPUnit 外层事务

PHPUnit：

```text
Process A
```

Webman：

```text
Process B
```

两个进程有自己的数据库连接。

所以：

```php
Db::beginTransaction();
```

只影响 PHPUnit 当前连接。

Webman Worker 写入的数据不会自动被 PHPUnit 的事务 rollback。

因此 HTTP 测试使用：

```text
独立 test DB
+
测试前 reset database
```

---

# 27. 测试 Webman 使用独立端口

建议：

```text
生产 8787
测试 18787
```

Webman 新版本 HTTP 监听地址主要配置于：

```text
config/process.php
```

可以改成：

```php
'listen' => sprintf(
    'http://127.0.0.1:%d',
    (int)(getenv('TEST_HTTP_PORT') ?: 8787)
),
```

更推荐只有测试环境才覆盖：

```php
$port = getenv('APP_ENV') === 'testing'
    ? (int)(getenv('TEST_HTTP_PORT') ?: 18787)
    : 8787;
```

然后：

```php
'listen' => "http://0.0.0.0:{$port}",
```

---

# 28. HTTP TestCase

创建：

```text
tests/Support/HttpTestCase.php
```

```php
<?php

namespace Tests\Support;

use GuzzleHttp\Client;

abstract class HttpTestCase extends TestCase
{
    protected Client $http;

    protected function setUp(): void
    {
        parent::setUp();

        $port = (int)(getenv('TEST_HTTP_PORT') ?: 18787);

        $this->http = new Client([
            'base_uri' => "http://127.0.0.1:{$port}",
            'http_errors' => false,
            'timeout' => 5,
        ]);
    }

    protected function json(
        string $method,
        string $uri,
        array $data = [],
        array $headers = []
    ): array {
        $response = $this->http->request($method, $uri, [
            'json' => $data,
            'headers' => array_merge([
                'Accept' => 'application/json',
            ], $headers),
        ]);

        $body = json_decode(
            (string)$response->getBody(),
            true
        );

        return [
            'status' => $response->getStatusCode(),
            'body' => $body,
        ];
    }
}
```

---

# 29. HTTP 测试示例

```php
<?php

namespace Tests\Http\Order;

use Tests\Support\HttpTestCase;

final class CreateOrderApiTest extends HttpTestCase
{
    public function testCreateOrderApi(): void
    {
        $response = $this->json(
            'POST',
            '/api/order/create',
            [
                'product_id' => 1001,
                'quantity' => 1,
            ],
            [
                'Authorization' => 'Bearer TEST_TOKEN',
                'X-Uniacid' => '730',
            ]
        );

        $this->assertSame(200, $response['status']);

        $this->assertSame(
            0,
            $response['body']['code']
        );

        $this->assertArrayHasKey(
            'order_id',
            $response['body']['data']
        );
    }
}
```

---

# 30. HTTP Test 不建议真实登录微信

不要：

```text
测试
↓
微信 OAuth
↓
微信服务器
```

测试环境应该支持生成测试身份。

推荐实现内部测试认证机制：

```text
APP_ENV=testing
```

时允许：

```text
Authorization: Bearer TEST_TOKEN_730_10001
```

转换为：

```text
uniacid = 730
uid = 10001
```

但必须满足：

```php
if (getenv('APP_ENV') !== 'testing') {
    // TEST_TOKEN 机制绝对不可用
}
```

测试认证代码在生产环境必须完全失效。

---

# 31. 数据库 Reset

HTTP Test 前必须有稳定的数据库基线。

推荐维护：

```text
tests/schema/test-schema.sql
```

里面只有：

```text
表结构
必要字典数据
必要系统配置
```

不要放业务历史数据。

Linux/macOS：

```bash
mysql -h127.0.0.1 -uroot -p -e \
"DROP DATABASE IF EXISTS live_testing;
 CREATE DATABASE live_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

mysql -h127.0.0.1 -uroot -p live_testing \
< tests/schema/test-schema.sql
```

Windows PowerShell 可执行等价 mysql.exe 命令。

---

# 32. 最佳实践：测试 MySQL 用户只能操作测试库

例如创建：

```text
webman_test
```

权限只给：

```text
live_testing.*
```

即便代码 Bug：

```sql
DROP TABLE ...
```

也无法伤害生产库。

这比仅仅判断数据库名字更安全。

---

# 33. Redis 清理策略

推荐顺序：

### 最佳

CI 启动临时 Redis：

```text
Job 开始
↓
新 Redis
↓
测试
↓
销毁
```

### 次佳

独立测试 DB：

```text
database 15
```

### 再次

测试 key 前缀：

```text
test:<run_id>:...
```

不要随便：

```php
Redis::flushall();
```

甚至：

```php
Redis::flushdb();
```

也必须先经过 TestEnvironment 安全检查。

---

# 34. Redis Integration Test

例如：

```php
public function testOnlineUserCache(): void
{
    $key = 'test:online:730:100';

    Redis::set($key, '12');

    $this->assertSame(
        '12',
        (string)Redis::get($key)
    );

    Redis::del($key);
}
```

不要测试 Redis 自己能不能 `SET/GET`。

应该测试你的：

```text
OnlineCounterService
LiveOnlineRepository
ViewerCache
```

是不是正确使用 Redis。

---

# 35. Redis 常驻连接特别测试

Webman 官方特别提醒，常驻连接下调用：

```php
Redis::select(...)
```

可能影响后续请求。

因此建议写一个回归测试：

```text
Request A
↓
使用 Redis

Request B
↓
读取相同功能

ASSERT：
B 不受 A 切换连接状态影响
```

更根本的做法：

```text
禁止业务代码 Redis::select()
```

统一使用命名连接。

---

# 36. 队列测试：不要一开始真的跑消费者进程

一个队列业务拆成：

```text
生产者测试
消费者测试
真实队列集成测试
```

比例建议：

```text
70% 直接测试生产者 / Consumer
20% Feature
10% 真 Redis Queue
```

---

# 37. 队列生产者抽象

不要在业务深处直接：

```php
Webman\RedisQueue\Redis::send(...)
```

推荐抽象：

```php
interface QueueBus
{
    public function push(
        string $queue,
        array $payload,
        int $delay = 0
    ): void;
}
```

生产：

```php
RedisQueueBus
```

测试：

```php
FakeQueueBus
```

---

# 38. FakeQueueBus

```php
<?php

namespace Tests\Fakes;

use app\contracts\QueueBus;

final class FakeQueueBus implements QueueBus
{
    public array $messages = [];

    public function push(
        string $queue,
        array $payload,
        int $delay = 0
    ): void {
        $this->messages[] = [
            'queue' => $queue,
            'payload' => $payload,
            'delay' => $delay,
        ];
    }
}
```

测试：

```php
$queue = new FakeQueueBus();

$service = new OrderService(
    queue: $queue
);

$service->pay($orderId);

$this->assertCount(1, $queue->messages);

$this->assertSame(
    'order-paid',
    $queue->messages[0]['queue']
);
```

---

# 39. Consumer 测试

如果 Consumer：

```php
class OrderPaidConsumer implements Consumer
{
    public function consume($data)
    {
        // ...
    }
}
```

测试可以直接：

```php
$consumer = new OrderPaidConsumer();

$consumer->consume([
    'order_id' => 10001,
]);
```

然后检查数据库最终状态。

这通常比真的开一个 Redis Queue Consumer 快很多。

---

# 40. 队列失败 / 重试测试

重点测试：

```text
重复消费
异常重试
消息缺字段
订单不存在
订单已经处理
幂等
```

例如：

```text
同一个 order-paid 消息执行两次

ASSERT：

余额只增加一次
佣金只生成一次
通知最多发送一次
```

这种测试非常重要。

---

# 41. 支付回调必须做幂等测试

推荐至少：

```text
第一次回调
↓
订单变已支付

第二次完全相同回调
↓
订单仍然已支付
↓
余额不重复增加
↓
佣金不重复增加
↓
队列不重复产生危险副作用
```

测试命名：

```php
testPaymentCallbackIsIdempotent()
```

---

# 42. 多租户系统必须专门建立 Security Test

如果项目核心隔离字段是：

```text
uniacid
```

那么自动测试中必须把租户隔离作为一级测试目标。

创建：

```text
tests/Security/Tenant/
```

---

# 43. 最重要的一类测试：跨租户读取

例如：

```text
tenant 100
创建 order A

tenant 200
创建 order B

使用 tenant 100 身份
请求 B

必须：
404 / 403
```

示例：

```php
public function testTenantCannotReadOtherTenantOrder(): void
{
    $orderA = OrderFactory::create([
        'uniacid' => 100,
    ]);

    $orderB = OrderFactory::create([
        'uniacid' => 200,
    ]);

    $response = $this->json(
        'GET',
        "/api/order/{$orderB}",
        [],
        [
            'Authorization' => 'Bearer TEST_TENANT_100',
        ]
    );

    $this->assertContains(
        $response['status'],
        [403, 404]
    );
}
```

---

# 44. 多租户隔离应测试四个方向

每个核心资源至少：

```text
READ    不能读取别人
UPDATE  不能修改别人
DELETE  不能删除别人
ACTION  不能执行别人资源上的业务动作
```

例如：

```text
订单
直播间
用户
优惠券
评论
商户
余额
回放
统计数据
```

---

# 45. 防止漏掉 uniacid 的自动测试思维

历史上只要发现一次：

```php
Order::where('id', $id)->first();
```

忘了：

```php
where('uniacid', $uniacid)
```

修复后立即新增 Regression Test。

以后这个 Bug 永远不允许回来。

这就是回归测试的意义。

---

# 46. Regression Test 目录

```text
tests/Regression/
```

每发现一个线上 Bug：

```text
1. 先写能复现 Bug 的测试
2. 确认测试失败
3. 修代码
4. 确认测试通过
5. 永久保留测试
```

测试可以以 issue 编号命名：

```text
Issue_20260822_TenantOrderLeakTest.php
```

或者按业务命名：

```text
DuplicatePaymentCallbackTest.php
ViewerCursorPaginationTest.php
RefundAmountPrecisionTest.php
```

---

# 47. 浮点金额禁止直接用 float

自动测试应该特别覆盖金额精度。

推荐金额统一：

```text
分
```

例如：

```php
19900
```

代表：

```text
199.00 元
```

测试：

```php
$this->assertSame(19900, $amount);
```

不要：

```php
$this->assertSame(199.00, $amount);
```

对于退款、佣金、余额尤其重要。

---

# 48. 时间相关测试

不要在测试里大量：

```php
sleep(5);
```

这种测试：

```text
慢
不稳定
CI 容易随机失败
```

应该抽象 Clock：

```php
interface Clock
{
    public function now(): DateTimeImmutable;
}
```

生产：

```text
SystemClock
```

测试：

```text
FrozenClock
```

于是可以：

```php
$clock = new FrozenClock(
    new DateTimeImmutable('2026-08-22 12:00:00')
);
```

测试过期、直播时长、优惠券有效期时非常稳定。

---

# 49. 定时任务怎么测试

不要测试：

```text
等到凌晨 2 点看看会不会运行
```

应该：

```text
Crontab
↓
只负责触发
↓
真正业务放 Job/Service
```

例如：

```php
new Crontab('0 0 2 * * *', function () {
    app(DailyStatisticsJob::class)->handle();
});
```

测试：

```php
$job = app(DailyStatisticsJob::class);

$job->handle();

$this->assertDatabaseHas(...);
```

只保留少量测试验证 Crontab 是否注册。

---

# 50. 第三方 HTTP API 测试

例如：

```text
微信
腾讯云
短信
AI
物流
支付
```

建议分两类。

## 日常 CI

```text
Fake
```

## Nightly / 手工 Sandbox Test

如果第三方提供沙箱：

```text
Sandbox API
```

不要每次 git push 都调用真实外部接口。

原因：

```text
慢
费用
限频
不可控
第三方故障导致你的 CI 红灯
```

---

# 51. 回调类接口怎么测试

非常适合 Fixtures。

例如：

```text
tests/Fixtures/wechat/pay_success.json
```

HTTP Test：

```php
$payload = json_decode(
    file_get_contents(
        base_path('tests/Fixtures/wechat/pay_success.json')
    ),
    true
);

$response = $this->json(
    'POST',
    '/callback/wechat/pay',
    $payload
);
```

然后检查：

```text
订单状态
付款时间
交易号
余额
队列
幂等性
```

---

# 52. Webman 常驻内存必须增加专门测试

传统 PHP-FPM：

```text
请求结束
↓
进程上下文基本清理
```

Webman：

```text
Worker
├── Request A
├── Request B
├── Request C
└── ...
```

所以尤其要警惕：

```php
static $user;
static $uniacid;
static $requestData;
static array $cache = [];
```

如果存的是请求级数据，可能污染下一个请求。

---

# 53. 常驻内存污染 HTTP 回归测试

在测试环境将 HTTP Worker：

```text
count = 1
```

这样连续请求大概率进入同一个 worker。

连续执行：

```text
User A 请求
User B 请求
User C 请求
```

验证：

```text
A 只能看到 A
B 只能看到 B
C 只能看到 C
```

特别适合测试：

```text
当前用户
uniacid
权限
Request Context
静态缓存
单例 Service
```

---

# 54. 测试环境建议单 Worker

生产：

```php
'count' => cpu_count() * 4
```

测试：

```php
'count' => getenv('APP_ENV') === 'testing'
    ? 1
    : cpu_count() * 4
```

好处：

```text
更容易复现跨请求污染
减少 CI 资源
测试结果更稳定
```

之后再额外做一组：

```text
多 Worker 并发测试
```

---

# 55. 并发测试与普通 PHPUnit 分开

PHPUnit 主要负责功能正确性。

不要把：

```text
1000 并发
10 万请求
压力测试
```

混到普通测试。

单独建立：

```text
tests/Performance/
```

使用：

```text
wrk
ab
hey
k6
```

普通 PR：

```text
只跑轻量 Smoke Performance
```

夜间：

```text
再跑重型压力测试
```

---

# 56. 并发最应该测哪些业务

Webman 项目重点：

```text
支付回调幂等
库存扣减
余额增减
在线人数
观看记录
点赞
评论
优惠券领取
抢购
队列重复消费
分布式锁
```

例如同时执行 20 次相同支付回调：

```text
最终余额只能增加一次
```

比单纯测 QPS 更有业务价值。

---

# 57. 数据库约束本身也是测试的一部分

如果业务规定：

```text
uniacid + uid 唯一
```

应该有数据库唯一索引。

测试：

```text
第一次插入成功
第二次相同组合
必须失败
```

不能只靠：

```php
if (!exists()) {
    insert();
}
```

因为并发情况下会穿透。

自动测试应该验证：

```text
应用层
+
数据库约束层
```

共同成立。

---

# 58. 覆盖率不是最终目标

可以运行：

```bash
./vendor/bin/phpunit --coverage-text
```

或者：

```bash
./vendor/bin/phpunit --coverage-html coverage
```

代码覆盖率通常需要：

```text
Xdebug
或
PCOV
```

但不要追求：

```text
100% coverage
```

更有价值的是：

```text
核心支付 95%
余额 95%
退款 95%
租户隔离 95%
普通 CRUD 40%
```

总体 60% 但关键逻辑覆盖充分，

通常比总体 95% 但大量无意义断言更可靠。

---

# 59. 建议的测试优先级

## P0：必须先做

```text
支付回调
订单状态
退款
余额增减
佣金
多租户隔离
权限
幂等
```

## P1

```text
直播间
开播/关播
观看记录
在线人数
评论
用户黑名单
队列
订阅消息
```

## P2

```text
统计
定时任务
普通管理后台
配置 CRUD
```

---

# 60. 测试命名规范

推荐：

```php
testCreateOrderSuccessfully()
testCannotCreateOrderWhenProductDisabled()
testPaymentCallbackIsIdempotent()
testTenantCannotReadOtherTenantOrder()
testRefundCannotExceedPaidAmount()
```

不要：

```php
test1()
testOrder()
testApi()
testNormal()
```

测试失败时名字本身应该能说明问题。

---

# 61. 一个测试只验证一个主要行为

例如：

```text
testPaymentCallbackIsIdempotent
```

可以有多个 assert，

但它们应该围绕同一个行为：

```text
订单没有重复变更
余额没有重复增加
佣金没有重复生成
```

不要一个测试把：

```text
登录
用户
直播
订单
退款
统计
评论
```

全部串起来。

这种失败后很难定位。

---

# 62. Arrange / Act / Assert

推荐所有测试遵守：

```text
Arrange
准备数据

Act
执行行为

Assert
检查结果
```

示例：

```php
public function testRefundCannotExceedPaidAmount(): void
{
    // Arrange
    $order = OrderFactory::create([
        'pay_price' => 10000,
        'pay_status' => 1,
    ]);

    // Act
    $result = $this->refundService->refund(
        $order,
        20000
    );

    // Assert
    $this->assertFalse($result->success);
}
```

---

# 63. 不要让测试互相依赖

错误：

```text
testCreateUser
↓
testCreateOrder 使用上一个测试的 User
↓
testRefund 使用上一个测试的 Order
```

应该：

```text
每个测试自己建立所需数据
```

因为 PHPUnit 可以：

```text
随机顺序
并行
单独执行
```

---

# 64. 测试必须可重复

目标：

```bash
composer test
composer test
composer test
composer test
```

结果完全一致。

如果测试偶尔红：

```text
Flaky Test
```

必须修。

不要习惯：

```text
“再跑一次应该就绿了”
```

否则最后没人再相信测试。

---

# 65. composer scripts

推荐加入：

```json
{
    "scripts": {
        "test": "@test:fast",
        "test:fast": [
            "@test:unit",
            "@test:integration",
            "@test:feature",
            "@test:security",
            "@test:regression"
        ],
        "test:unit": "phpunit --testsuite Unit",
        "test:integration": "phpunit --testsuite Integration",
        "test:feature": "phpunit --testsuite Feature",
        "test:security": "phpunit --testsuite Security",
        "test:regression": "phpunit --testsuite Regression",
        "test:http": "phpunit --testsuite Http",
        "test:all": [
            "@test:fast",
            "@test:http"
        ],
        "test:coverage": "phpunit --coverage-html coverage"
    }
}
```

平时开发：

```bash
composer test
```

准备提交：

```bash
composer test:all
```

---

# 66. 推荐增加一个真正的一键测试脚本

创建：

```text
tests/bin/run-all.php
```

职责：

```text
1. assert testing 环境
2. reset test DB
3. clear test Redis
4. run PHPUnit fast tests
5. start Webman test server
6. wait health check
7. run HTTP tests
8. stop Webman
9. return correct exit code
```

于是最终：

```bash
php tests/bin/run-all.php
```

即可。

这比依赖复杂 Bash 更适合：

```text
Windows
macOS
Linux
CI
```

共同使用。

---

# 67. run-all.php 建议结构

伪代码：

```php
<?php

function run(string $command): void
{
    passthru($command, $code);

    if ($code !== 0) {
        exit($code);
    }
}

run('php tests/bin/reset-db.php');
run('php tests/bin/reset-redis.php');

run('vendor/bin/phpunit --testsuite Unit');
run('vendor/bin/phpunit --testsuite Integration');
run('vendor/bin/phpunit --testsuite Feature');
run('vendor/bin/phpunit --testsuite Security');
run('vendor/bin/phpunit --testsuite Regression');

// start test server

// wait /health

run('vendor/bin/phpunit --testsuite Http');

// stop server
```

正式实现时建议使用 Symfony Process 或自己实现跨平台 `proc_open()` 管理 Webman 子进程。

---

# 68. Health Check

增加测试环境也可使用的：

```text
GET /health
```

返回：

```json
{
    "status": "ok"
}
```

测试 runner 启动 Webman 后循环请求：

```text
http://127.0.0.1:18787/health
```

收到 200 后再开始 HTTP tests。

不要写死：

```text
sleep(5)
```

因为不同机器启动时间不同。

---

# 69. CI 架构

最终：

```text
git push
    ↓
CI
    ↓
composer install
    ↓
临时 MySQL
临时 Redis
    ↓
reset schema
    ↓
composer test:all
    ↓
PASS
    ↓
Merge / Deploy
```

失败：

```text
禁止部署
```

---

# 70. GitHub Actions 示例

如果使用 GitHub：

```yaml
name: tests

on:
  push:
  pull_request:

jobs:
  phpunit:
    runs-on: ubuntu-latest

    services:
      mysql:
        image: mysql:8.0
        env:
          MYSQL_ROOT_PASSWORD: root
          MYSQL_DATABASE: live_testing
        ports:
          - 3306:3306
        options: >-
          --health-cmd="mysqladmin ping"
          --health-interval=10s
          --health-timeout=5s
          --health-retries=10

      redis:
        image: redis:7
        ports:
          - 6379:6379

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: redis, pdo_mysql
          coverage: pcov

      - name: Composer
        run: composer install --prefer-dist --no-interaction

      - name: Import schema
        run: |
          mysql -h127.0.0.1 -uroot -proot live_testing < tests/schema/test-schema.sql

      - name: Run tests
        env:
          TEST_DB_HOST: 127.0.0.1
          TEST_DB_PORT: 3306
          TEST_DB_DATABASE: live_testing
          TEST_DB_USERNAME: root
          TEST_DB_PASSWORD: root
          TEST_REDIS_HOST: 127.0.0.1
          TEST_REDIS_PORT: 6379
          TEST_REDIS_DATABASE: 15
        run: composer test
```

如果你的正式环境还是：

```text
MySQL 5.7
```

CI 最好也用：

```yaml
image: mysql:5.7
```

因为：

> 测试数据库版本应尽可能与生产一致。

否则可能出现：

```text
CI MySQL 8 通过
生产 MySQL 5.7 SQL 失败
```

---

# 71. Gitee / GitLab / Jenkins

本质完全一样：

```text
拉代码
↓
composer install
↓
准备 MySQL/Redis
↓
导入 schema
↓
composer test:all
↓
根据 exit code 判断成功失败
```

测试体系不要绑定某一家 CI。

核心入口始终保持：

```bash
composer test:all
```

CI 只负责调用它。

---

# 72. 部署门禁

建议设置：

```text
Unit Fail         → 禁止发布
Integration Fail  → 禁止发布
Security Fail     → 禁止发布
Regression Fail   → 禁止发布
HTTP Smoke Fail   → 禁止发布
```

覆盖率下降：

第一阶段可以只警告。

成熟之后可以：

```text
关键目录 coverage < 80%
↓
禁止 Merge
```

---

# 73. Smoke Test

部署到预发布后再跑一组极小测试：

```text
健康检查
登录
获取用户信息
获取直播间
创建测试订单（若支持 sandbox）
Redis
数据库连接
```

不要把 3000 个完整 PHPUnit 测试全部拿到生产跑。

生产只做：

```text
只读 Smoke
或明确安全的 Sandbox 操作
```

---

# 74. 生产环境禁止执行破坏性测试

任何测试脚本必须假设：

```text
有人有一天会手滑
```

所以：

```text
DROP DATABASE
TRUNCATE TABLE
FLUSHDB
FLUSHALL
DELETE FROM
```

执行之前必须：

```text
APP_ENV === testing
数据库名满足 *_testing
测试数据库账号
```

三重保护。

---

# 75. 测试日志

测试失败时应该留下：

```text
测试名称
request id
uniacid
uid
SQL exception
HTTP response
queue payload
第三方 fake 请求参数
```

但不要默认输出：

```text
密码
access_token
支付密钥
用户敏感数据
```

---

# 76. Snapshot 不要滥用

对于巨大 JSON Response，

不要一上来把整个 JSON 保存成 Snapshot。

因为增加一个无关字段：

```text
整个测试红
```

更推荐检查重要契约：

```php
$this->assertSame(0, $body['code']);
$this->assertArrayHasKey('id', $body['data']);
$this->assertSame(730, $body['data']['uniacid']);
```

如果是 API Contract，则可以专门做 Schema Test。

---

# 77. API Contract Test

重要接口可定义 JSON Schema。

例如订单：

```text
tests/contracts/order-show.schema.json
```

检查：

```text
code
message
data.id
data.status
data.pay_price
```

避免后端有人把：

```text
pay_price
```

突然改成：

```text
price
```

导致前端上线后才发现。

---

# 78. 测试数据不应该依赖线上脱敏副本

第一版最好：

```text
Factory 构造
+
少量 Fixture
```

不要直接复制整个线上库。

问题：

```text
隐私
体积
不可复现
历史脏数据
CI 无法携带
```

如果确实要复现特殊 Bug：

```text
提取最小必要数据
↓
脱敏
↓
Fixture 固化
```

---

# 79. 老项目怎么开始，而不是重写

不要要求：

```text
先重构所有 Service
先全部 DI
先所有 Repository
先全面 DDD
```

这会永远做不完。

正确顺序：

```text
发现一个高风险模块
↓
给它建立测试入口
↓
遇到无法测试的第三方依赖
↓
只抽那一个接口
↓
继续测试
```

采用渐进式改造。

---

# 80. 第一个月建议目标

不要：

```text
100% 覆盖率
```

建议：

```text
P0 业务全部有核心测试
重大历史 Bug 都有 Regression
核心租户资源都有越权测试
支付/退款全部有幂等测试
CI 自动执行
```

做到这些，自动测试已经开始真正创造价值。

---

# 81. 第一阶段：当天即可完成

目标：

```text
PHPUnit 能跑
测试环境隔离
Unit Test
Integration Test
```

任务：

```text
[ ] 安装 PHPUnit
[ ] 新建 phpunit.xml
[ ] 新建 tests/bootstrap.php
[ ] 新建 TestEnvironment
[ ] 创建 live_testing
[ ] 创建 Redis DB 15
[ ] 修改数据库配置支持环境变量
[ ] 修改 Redis 配置支持环境变量
[ ] 创建 TestCase
[ ] 创建 DatabaseTestCase
[ ] 写 5 个 Unit Test
[ ] 写 3 个 DB Integration Test
```

验收：

```bash
composer test
```

连续执行 10 次全部成功。

---

# 82. 第二阶段：测试业务 Service

目标：

```text
订单 / 支付 / 退款 / 余额
```

任务：

```text
[ ] UserFactory
[ ] OrderFactory
[ ] FakePaymentGateway
[ ] FakeQueueBus
[ ] CreateOrderTest
[ ] PaymentCallbackTest
[ ] DuplicatePaymentCallbackTest
[ ] RefundTest
[ ] BalanceTest
```

---

# 83. 第三阶段：HTTP 自动测试

任务：

```text
[ ] 测试端口 18787
[ ] 测试环境 Worker=1
[ ] /health
[ ] HttpTestCase
[ ] Test Auth
[ ] reset-test-db
[ ] 登录态
[ ] 订单 API
[ ] 直播间 API
[ ] 用户 API
```

验收：

```text
真正启动 Webman
↓
自动请求 API
↓
自动检查 Response
↓
自动关闭 Webman
```

---

# 84. 第四阶段：多租户 + Regression

优先测试：

```text
uniacid A 不能读 B
uniacid A 不能改 B
uniacid A 不能删 B
uniacid A 不能操作 B
```

然后：

```text
所有以后发现的线上 Bug
↓
先增加测试
↓
再修 Bug
```

---

# 85. 第五阶段：CI

达到：

```text
提交
↓
测试
↓
失败
↓
禁止 Merge
```

这一步之后，测试系统才真正从：

```text
开发者主动运行工具
```

变成：

```text
项目质量基础设施
```

---

# 86. 建议你的项目第一批实际测试清单

如果是直播 / 电商 / 多租户 SaaS，可以先写：

## 用户

```text
testCreateUser
testSameTenantUserOpenidUnique
testDifferentTenantCanUseSameExternalIdentifierIfBusinessAllows
testUserCannotCrossTenant
```

## 直播间

```text
testCreateLive
testCloseLive
testPlaybackLiveStatus
testTenantCannotAccessOtherLive
```

## 观看

```text
testViewerJoin
testViewerLeave
testRepeatedViewerJoinDoesNotCreateWrongDuplicate
testOnlineCount
testVestUserRule
```

## 评论

```text
testCreateComment
testSoftDeleteComment
testTenantIsolation
testBlackUserCannotComment
```

## 订单

```text
testCreateOrder
testPayOrder
testDuplicatePayment
testFullRefund
testPartialRefund
testDuplicateRefundCallback
testRefundCannotExceedPaidAmount
```

## 商户余额

```text
testBalanceIncrease
testBalanceDecrease
testBalanceCannotBecomeInvalid
testDuplicateMessageDoesNotDuplicateBalance
```

## 队列

```text
testQueuePayload
testConsumer
testConsumerRetry
testConsumerIdempotency
```

---

# 87. 一个非常实用的开发流程

以后开发新功能：

```text
需求
↓
先列测试场景
↓
写核心 Happy Path
↓
写边界条件
↓
写权限/租户
↓
写幂等
↓
实现代码
↓
composer test
```

不一定要严格 TDD。

即使：

```text
代码先写
测试随后写
```

也已经非常有价值。

---

# 88. Bug 修复流程

发现线上 Bug：

```text
Bug
↓
先写一个测试复现
↓
测试必须红
↓
修 Bug
↓
测试变绿
↓
提交
```

如果测试一开始就是绿：

```text
说明你没有真正复现 Bug
```

这条规则非常重要。

---

# 89. Code Review 检查项

PR Review 时检查：

```text
新业务有没有测试
修 Bug 有没有 Regression
是否访问真实第三方
是否可能访问生产数据库
是否有 tenant isolation
是否有幂等问题
是否依赖测试执行顺序
是否有 sleep
是否产生随机 flaky
```

---

# 90. Definition of Done

一个核心业务功能完成，至少满足：

```text
[ ] Happy Path 有测试
[ ] 失败路径有测试
[ ] 参数边界有测试
[ ] 权限有测试
[ ] 多租户有测试
[ ] 幂等有测试（如适用）
[ ] DB 副作用有 assert
[ ] Queue 副作用有 assert
[ ] 第三方全部 Fake
[ ] composer test 通过
```

---

# 91. 哪些东西不需要自动测试

不建议测试：

```text
PHP 本身
Webman 路由组件内部代码
Redis SET 是否工作
Illuminate ORM 自身是否工作
Guzzle 是否能请求
```

应该测试：

```text
你的路由有没有配错
你的 ORM 查询有没有漏 uniacid
你的 Redis key 有没有写错
你的 HTTP 参数有没有正确处理
```

---

# 92. 常见错误一：测试数据库和开发数据库共用

后果：

```text
测试 INSERT
↓
开发数据变脏
```

更严重：

```text
测试 truncate
↓
数据没了
```

解决：

```text
专用 DB
专用账号
安全检查
```

---

# 93. 常见错误二：所有测试都访问数据库

后果：

```text
1000 个测试跑几分钟
```

开发者最后不想执行。

解决：

```text
纯逻辑 → Unit
业务组合 → Feature
只有需要 DB 的才 Integration
```

---

# 94. 常见错误三：Mock 太多

症状：

```text
测试绿
实际业务坏
```

因为只验证：

```text
Mock A 调 Mock B
```

没有验证真实状态。

解决：

优先：

```text
assert 返回值
assert 数据库
assert Redis
assert Queue payload
```

---

# 95. 常见错误四：HTTP 测试依赖 PHPUnit Transaction

跨进程事务无法帮你回滚 Webman Worker 的 DB 写入。

解决：

```text
专用 test DB
+
reset
```

---

# 96. 常见错误五：测试真的调用微信

一旦：

```text
网络抖动
微信限频
Token 过期
```

测试就红。

解决：

```text
日常 Fake
少量 Sandbox
```

---

# 97. 常见错误六：测试顺序依赖

如果：

```bash
phpunit tests/Feature/RefundTest.php
```

单独跑不起来，

说明测试设计有问题。

每个测试必须可以独立运行。

---

# 98. 常见错误七：只测试成功，不测试失败

真实 Bug 大量来自：

```text
重复调用
越权
空值
非法状态
并发
超时
边界
```

每个核心功能至少：

```text
1 个成功
2~5 个失败/边界
```

---

# 99. 推荐最终目录

```text
project/
├── app/
│   ├── controller/
│   ├── model/
│   ├── service/
│   ├── domain/
│   ├── contracts/
│   ├── infrastructure/
│   └── queue/
│
├── config/
│   ├── database.php
│   ├── redis.php
│   └── process.php
│
├── tests/
│   ├── Unit/
│   │   ├── Order/
│   │   └── Live/
│   │
│   ├── Integration/
│   │   ├── Database/
│   │   └── Redis/
│   │
│   ├── Feature/
│   │   ├── Order/
│   │   ├── Refund/
│   │   ├── Balance/
│   │   └── Live/
│   │
│   ├── Http/
│   │   ├── User/
│   │   ├── Order/
│   │   └── Live/
│   │
│   ├── Security/
│   │   ├── Tenant/
│   │   └── Permission/
│   │
│   ├── Regression/
│   │
│   ├── Factories/
│   │   ├── UserFactory.php
│   │   ├── OrderFactory.php
│   │   └── LiveFactory.php
│   │
│   ├── Fixtures/
│   │   ├── wechat/
│   │   └── tencent/
│   │
│   ├── Fakes/
│   │   ├── FakePaymentGateway.php
│   │   └── FakeQueueBus.php
│   │
│   ├── Support/
│   │   ├── TestCase.php
│   │   ├── DatabaseTestCase.php
│   │   ├── HttpTestCase.php
│   │   └── TestEnvironment.php
│   │
│   ├── schema/
│   │   └── test-schema.sql
│   │
│   ├── bin/
│   │   ├── reset-db.php
│   │   ├── reset-redis.php
│   │   └── run-all.php
│   │
│   └── bootstrap.php
│
├── phpunit.xml
└── composer.json
```

---

# 100. 最小落地版本

如果现在只想先验证这条路线是否值得做，

第一版只实现：

```text
phpunit.xml
tests/bootstrap.php
TestEnvironment
TestCase
DatabaseTestCase
UserFactory
OrderFactory

Unit 5 个
Integration 5 个
Feature 5 个
```

然后执行：

```bash
composer test
```

如果你发现：

```text
修改订单逻辑
↓
以前需要浏览器点 20 次
↓
现在 1 秒钟告诉你哪里错
```

就会立刻感受到自动测试的价值。

---

# 101. 推荐下一步实际实施顺序

建议按这个顺序在现有项目落地：

```text
Step 1
创建测试数据库 + 测试 Redis

Step 2
phpunit.xml + bootstrap + 安全保险丝

Step 3
写第一个纯 Unit Test

Step 4
DatabaseTestCase + transaction rollback

Step 5
建立 UserFactory / OrderFactory

Step 6
先覆盖订单 Service

Step 7
Fake 支付 / Fake Queue

Step 8
覆盖退款、余额、重复支付

Step 9
建立 tenant isolation tests

Step 10
启动测试 Webman 做 HTTP tests

Step 11
建立 Regression 规则

Step 12
接入 CI
```

不要反过来先做 CI。

如果本地：

```bash
composer test
```

都不稳定，

接 CI 只会把问题放大。

---

# 102. 项目最终验收标准

## 环境安全

```text
[ ] 测试只能访问 test DB
[ ] 测试账号无生产 DB 权限
[ ] Redis 独立
[ ] 外部服务 Fake
[ ] destructive command 有安全保险丝
```

## Unit

```text
[ ] 核心计算逻辑
[ ] 状态转换
[ ] 规则判断
```

## Integration

```text
[ ] ORM
[ ] SQL
[ ] DB Constraint
[ ] Redis
```

## Feature

```text
[ ] 订单
[ ] 支付
[ ] 退款
[ ] 余额
[ ] 直播核心业务
```

## Security

```text
[ ] 多租户读取隔离
[ ] 更新隔离
[ ] 删除隔离
[ ] Action 隔离
[ ] 权限测试
```

## Queue

```text
[ ] producer
[ ] consumer
[ ] retry
[ ] idempotency
```

## HTTP

```text
[ ] Route
[ ] Middleware
[ ] Auth
[ ] Controller
[ ] JSON Contract
```

## Webman 特有

```text
[ ] 常驻内存污染
[ ] 单 Worker 连续请求
[ ] Redis 连接状态
[ ] 多 Worker 关键并发
```

## CI

```text
[ ] git push 自动跑
[ ] 测试失败 CI 非 0
[ ] 核心失败禁止 Merge
```

全部完成之后，就可以认为项目已经有：

> **真正意义上的全面自动化测试体系。**

---

# 103. 官方资料与设计依据

本文方案在 Webman 官方能力之上进行工程化扩展。

Webman 官方单元测试：

https://webman.workerman.net/doc/zh-cn/components/unitest.html

Webman Database：

https://webman.workerman.net/doc/zh-cn/db/tutorial.html

Webman Redis：

https://webman.workerman.net/doc/zh-cn/db/redis.html

Webman Redis Queue：

https://webman.workerman.net/doc/zh-cn/queue/redis.html

Webman 配置：

https://webman.workerman.net/doc/zh-cn/config.html

Webman 启动/请求流程：

https://webman.workerman.net/doc/zh-cn/others/process.html

Webman Crontab：

https://webman.workerman.net/doc/zh-cn/components/crontab.html

PHPUnit XML Configuration：

https://docs.phpunit.de/en/12.5/xml-configuration-file.html

PHPUnit Test Doubles：

https://docs.phpunit.de/en/12.5/test-doubles.html

---

# 104. 一个重要结论

对于已有大型 Webman 项目，不应该把目标设成：

```text
“把整个项目改造成最适合 Unit Test 的架构”
```

而应该设成：

```text
“从风险最大的业务开始，
让每一次重要修改都可以自动证明自己没有破坏旧功能。”
```

第一批优先把：

```text
订单
支付
退款
余额
uniacid
权限
队列幂等
```

保护起来。

然后测试体系会随着每次开发和每次 Bug 修复自然增长。

最终形成：

```text
历史 Bug
        ↓
Regression Tests
        ↓
      ┌───────┐
      │ 项目   │
      └───────┘
        ↑
Feature Tests
        ↑
Integration
        ↑
Unit Tests
```

测试不是额外写一套“没用的代码”。

它真正的作用是：

> **把以前依赖人工记忆、浏览器点击和上线后观察的问题，变成机器每次提交代码时自动检查。**
