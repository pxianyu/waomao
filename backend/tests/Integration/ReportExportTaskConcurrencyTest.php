<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Illuminate\Database\ConnectionInterface;
use app\merchant\repository\report\ReportExportTaskRepository;
use app\merchant\support\ContextKeys;
use support\Context;
use support\Db;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;

final class ReportExportTaskConcurrencyTest extends TestCase
{
    private ConnectionInterface $connection;
    private int $tenantId;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_DB_TESTS') !== '1') {
            self::markTestSkipped('Set RUN_DB_TESTS=1 with an isolated test database.');
        }

        TestEnvironment::assertSafe(TestEnvironment::current());
        TestEnvironment::bootWebman();
        $this->connection = Db::connection('mysql');
        $user = $this->connection->table('users')
            ->where('username', 'admin')
            ->whereNull('deleted_at')
            ->first(['id', 'tenant_id']);
        self::assertNotNull($user);
        $this->userId = (int)$user->id;
        $this->tenantId = (int)$user->tenant_id;
        self::assertGreaterThan(0, $this->userId);
        self::assertGreaterThan(0, $this->tenantId);

        Context::reset(new ArrayObject([
            ContextKeys::CURRENT_USER_ID => $this->userId,
            ContextKeys::CURRENT_TENANT_ID => $this->tenantId,
            ContextKeys::CURRENT_MERCHANT_ID => $this->tenantId,
        ], ArrayObject::ARRAY_AS_PROPS));
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->transactionLevel() > 0) {
            $this->connection->rollBack();
        }
        Context::reset(new ArrayObject([], ArrayObject::ARRAY_AS_PROPS));
        parent::tearDown();
    }

    public function testOnlyOneWorkerCanClaimPendingTask(): void
    {
        $repository = new ReportExportTaskRepository();
        $task = $repository->create($this->userId, 'employee_stats', [], []);
        $taskId = (int)($task['id'] ?? 0);
        self::assertGreaterThan(0, $taskId);

        self::assertTrue($repository->markRunning($taskId));
        self::assertFalse($repository->markRunning($taskId));
        self::assertSame(
            'RUNNING',
            $this->connection->table('report_export_tasks')->where('id', $taskId)->value('status')
        );
    }

    public function testTaskLookupAndResetCannotCrossTenantBoundary(): void
    {
        $repository = new ReportExportTaskRepository();
        $task = $repository->create($this->userId, 'employee_stats', [3, 0, -1], ['keyword' => 'scope']);
        $taskId = (int)($task['id'] ?? 0);
        self::assertGreaterThan(0, $taskId);
        $this->connection->table('report_export_tasks')->where('id', $taskId)->update(['status' => 'FAILED']);

        Context::set(ContextKeys::CURRENT_TENANT_ID, $this->tenantId + 1000000);
        Context::set(ContextKeys::CURRENT_MERCHANT_ID, $this->tenantId + 1000000);

        self::assertNull($repository->findById($taskId));
        $repository->resetToPending($taskId);
        self::assertSame(
            'FAILED',
            $this->connection->table('report_export_tasks')->where('id', $taskId)->value('status')
        );
    }
}
