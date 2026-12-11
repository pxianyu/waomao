<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Illuminate\Database\ConnectionInterface;
use app\merchant\model\Customer;
use app\merchant\support\ContextKeys;
use support\Context;
use support\Db;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

final class DatabaseIsolationTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_DB_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_DB_TESTS=1 with an isolated test database.');
        }

        TestEnvironment::assertSafe(TestEnvironment::current());
        TestEnvironment::bootWebman();
        $this->connection = Db::connection('mysql');
        $this->connection->statement('DROP TEMPORARY TABLE IF EXISTS automation_tenant_records');
        $this->connection->statement(
            'CREATE TEMPORARY TABLE automation_tenant_records (id INT PRIMARY KEY AUTO_INCREMENT, tenant_id BIGINT NOT NULL, value VARCHAR(64) NOT NULL)'
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->statement('DROP TEMPORARY TABLE IF EXISTS automation_tenant_records');
        }
        parent::tearDown();
    }

    public function testConnectionUsesFusedTestDatabase(): void
    {
        $row = $this->connection->selectOne('SELECT DATABASE() AS database_name');
        $database = strtolower((string)($row->database_name ?? ''));

        self::assertMatchesRegularExpression('/_(?:test|testing)$/', $database);
    }

    public function testTenantFilterDoesNotReturnAnotherTenant(): void
    {
        $this->connection->table('automation_tenant_records')->insert([
            ['tenant_id' => 1001, 'value' => 'tenant-a'],
            ['tenant_id' => 2002, 'value' => 'tenant-b'],
        ]);

        $values = $this->connection->table('automation_tenant_records')->where('tenant_id', 1001)->pluck('value')->all();
        self::assertSame(['tenant-a'], $values);
    }

    public function testTransactionRollbackRestoresState(): void
    {
        $this->connection->table('automation_tenant_records')->insert(['tenant_id' => 1001, 'value' => 'kept']);
        $this->connection->beginTransaction();
        $this->connection->table('automation_tenant_records')->insert(['tenant_id' => 1001, 'value' => 'rolled-back']);
        $this->connection->rollBack();

        self::assertSame(1, $this->connection->table('automation_tenant_records')->count());
    }

    public function testNewTenantModelPersistsCurrentTenantInsteadOfDatabaseDefault(): void
    {
        $tenantId = (int)$this->connection->table('users')
            ->where('username', 'admin')
            ->whereNull('deleted_at')
            ->value('tenant_id');
        self::assertGreaterThan(0, $tenantId);
        Context::reset(new ArrayObject([ContextKeys::CURRENT_TENANT_ID => $tenantId], ArrayObject::ARRAY_AS_PROPS));

        $this->connection->beginTransaction();
        try {
            $customer = Customer::query()->create([
                'customer_no' => 'AUTOMATION-' . bin2hex(random_bytes(5)),
                'name_zh' => 'Tenant Assignment Regression',
                'tenant_id' => $tenantId + 1000000,
            ]);

            self::assertSame($tenantId, (int)$customer->tenant_id);
            self::assertSame(
                $tenantId,
                (int)$this->connection->table('customers')->where('id', $customer->id)->value('tenant_id')
            );
        } finally {
            $this->connection->rollBack();
            Context::reset(new ArrayObject([], ArrayObject::ARRAY_AS_PROPS));
        }
    }
}
