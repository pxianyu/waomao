<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class ExportTaskLifecycleHttpTest extends HttpTestCase
{
    #[DataProvider('specializedDownloadRoutes')]
    public function testSpecializedDownloadRequiresMatchingDataset(
        string $route,
        string $dataset,
        string $wrongDatasetMessage
    ): void {
        [$token, $tenantId, $userId] = $this->merchantIdentity();
        $filePath = runtime_path('exports/http-' . $dataset . '-' . bin2hex(random_bytes(4)) . '.csv');
        $content = "\xEF\xBB\xBFdataset\n{$dataset}\n";
        if (file_put_contents($filePath, $content) === false) {
            self::fail('无法创建导出下载夹具');
        }
        $validId = $this->insertTask($tenantId, $userId, 'SUCCESS', $dataset, $filePath);
        $wrongDataset = $dataset === 'employee_stats' ? 'sales' : 'employee_stats';
        $wrongId = $this->insertTask($tenantId, $userId, 'SUCCESS', $wrongDataset, $filePath);
        $headers = ['Authorization' => 'Bearer ' . $token];

        try {
            [$status, $body] = $this->request('GET', $route . $validId, $headers);
            self::assertSame(200, $status);
            self::assertSame($content, $body);

            [$wrongStatus, $wrongBody] = $this->request('GET', $route . $wrongId, $headers);
            self::assertSame(404, $wrongStatus);
            self::assertSame($wrongDatasetMessage, $wrongBody);
        } finally {
            $this->cleanupTasks([$validId, $wrongId]);
        }
    }

    public function testTaskListAndNotificationsAreTenantScoped(): void
    {
        [$token, $tenantId, $userId] = $this->merchantIdentity();
        TestEnvironment::bootWebman();
        [, $before] = $this->json('GET', '/api/export-tasks/notifications', null, $token);
        $beforeTotal = (int)($before['data']['total'] ?? 0);
        $beforeFailed = (int)($before['data']['status_counts']['FAILED'] ?? 0);
        $beforeSuccess = (int)($before['data']['status_counts']['SUCCESS'] ?? 0);
        $ownFailedId = $this->insertTask($tenantId, $userId, 'FAILED');
        $ownSuccessId = $this->insertTask($tenantId, $userId, 'SUCCESS');
        $foreignId = $this->insertTask($tenantId + 1000000, $userId, 'FAILED');

        try {
            [, $list] = $this->json('GET', '/api/export-tasks?status=FAILED&limit=100', null, $token);
            self::assertSame(0, $list['code'] ?? null, json_encode($list, JSON_UNESCAPED_UNICODE));
            $ids = array_map(
                static fn (array $row): int => (int)($row['id'] ?? 0),
                (array)($list['data']['records'] ?? [])
            );
            self::assertContains($ownFailedId, $ids);
            self::assertNotContains($ownSuccessId, $ids);
            self::assertNotContains($foreignId, $ids);

            [, $after] = $this->json('GET', '/api/export-tasks/notifications', null, $token);
            self::assertSame($beforeTotal + 2, $after['data']['total'] ?? null);
            self::assertSame($beforeFailed + 1, $after['data']['status_counts']['FAILED'] ?? null);
            self::assertSame($beforeSuccess + 1, $after['data']['status_counts']['SUCCESS'] ?? null);
        } finally {
            $this->cleanupTasks([$ownFailedId, $ownSuccessId, $foreignId]);
        }
    }

    public function testFailedTaskRetriesToSuccessAndDownloadsCsv(): void
    {
        [$token, $tenantId, $userId] = $this->merchantIdentity();
        TestEnvironment::bootWebman();
        $taskId = $this->insertTask($tenantId, $userId, 'FAILED');

        try {
            [, $retried] = $this->json('POST', '/api/export-tasks/retry', ['task_id' => $taskId], $token);
            self::assertSame(0, $retried['code'] ?? null, json_encode($retried, JSON_UNESCAPED_UNICODE));
            self::assertContains($retried['data']['status'] ?? null, ['PENDING', 'RUNNING', 'SUCCESS']);

            $task = $this->waitForTask($taskId, 'SUCCESS');
            self::assertSame('SUCCESS', $task->status ?? null, (string)($task->error_message ?? ''));
            self::assertNotSame('', (string)($task->file_path ?? ''));
            self::assertFileExists((string)$task->file_path);

            [$status, $body] = $this->request(
                'GET',
                '/api/export-tasks/download?task_id=' . $taskId,
                ['Authorization' => 'Bearer ' . $token]
            );
            self::assertSame(200, $status);
            self::assertSame('EFBBBF', strtoupper(bin2hex(substr($body, 0, 3))));
            self::assertGreaterThan(3, strlen($body));

            [, $duplicateRetry] = $this->json(
                'POST',
                '/api/export-tasks/retry',
                ['task_id' => $taskId],
                $token
            );
            self::assertSame(1, $duplicateRetry['code'] ?? null);
            self::assertSame('只有失败的导出任务可以重试', $duplicateRetry['msg'] ?? null);
        } finally {
            $this->cleanupTasks([$taskId]);
        }
    }

    public function testDownloadRejectsForeignPendingAndMissingFiles(): void
    {
        [$token, $tenantId, $userId] = $this->merchantIdentity();
        TestEnvironment::bootWebman();
        $foreignId = $this->insertTask($tenantId + 1000000, $userId, 'SUCCESS');
        $pendingId = $this->insertTask($tenantId, $userId, 'PENDING');
        $missingId = $this->insertTask($tenantId, $userId, 'SUCCESS');
        $headers = ['Authorization' => 'Bearer ' . $token];

        try {
            [$foreignStatus, $foreignBody] = $this->request(
                'GET',
                '/api/export-tasks/download?task_id=' . $foreignId,
                $headers
            );
            self::assertSame(404, $foreignStatus);
            self::assertSame('导出任务不存在或无权限', $foreignBody);

            [$pendingStatus, $pendingBody] = $this->request(
                'GET',
                '/api/export-tasks/download?task_id=' . $pendingId,
                $headers
            );
            self::assertSame(400, $pendingStatus);
            self::assertSame('任务尚未完成', $pendingBody);

            [$missingStatus, $missingBody] = $this->request(
                'GET',
                '/api/export-tasks/download?task_id=' . $missingId,
                $headers
            );
            self::assertSame(404, $missingStatus);
            self::assertSame('导出文件不存在', $missingBody);
        } finally {
            $this->cleanupTasks([$foreignId, $pendingId, $missingId]);
        }
    }

    private function merchantIdentity(): array
    {
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $token = (string)($login['data']['accessToken'] ?? '');
        $tenantId = (int)($login['data']['user']['tenantId'] ?? 0);
        self::assertSame(0, $login['code'] ?? null);
        self::assertNotSame('', $token);
        self::assertGreaterThan(0, $tenantId);
        TestEnvironment::bootWebman();
        $userId = (int)Db::table('users')
            ->where('tenant_id', $tenantId)
            ->where('username', 'admin')
            ->whereNull('deleted_at')
            ->value('id');
        self::assertGreaterThan(0, $userId);
        return [$token, $tenantId, $userId];
    }

    public static function specializedDownloadRoutes(): iterable
    {
        yield 'quotation' => ['/api/quotations/export-tasks/download?task_id=', 'quotation', '导出任务不属于报价单'];
        yield 'procurement report' => ['/api/reports/procurement-details/export-tasks/download?task_id=', 'purchase_stats', '导出任务不属于当前统计页'];
        yield 'quotation report' => ['/api/reports/quotation-details/export-tasks/download?task_id=', 'quotation_stats', '导出任务不属于当前统计页'];
        yield 'sales report' => ['/api/reports/sales-details/export-tasks/download?task_id=', 'sales_stats', '导出任务不属于当前统计页'];
        yield 'shipping report' => ['/api/reports/shipping-details/export-tasks/download?task_id=', 'shipping_stats', '导出任务不属于当前统计页'];
        yield 'employee report' => ['/api/reports/employee-performance/export-tasks/download?task_id=', 'employee_stats', '导出任务不属于当前统计页'];
        yield 'sales order' => ['/api/sales-orders/export-tasks/download?task_id=', 'sales', '导出任务不属于销售订单'];
        yield 'shipping order' => ['/api/shipping/orders/export-tasks/download?task_id=', 'shipping', '导出任务不属于出运单'];
    }

    private function insertTask(
        int $tenantId,
        int $userId,
        string $status,
        string $dataset = 'employee_stats',
        ?string $filePath = null
    ): int
    {
        $now = date('Y-m-d H:i:s');
        $successPath = $filePath ?? runtime_path('exports/report/missing.csv');
        return (int)Db::table('report_export_tasks')->insertGetId([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'dataset' => $dataset,
            'selected_ids' => null,
            'filter_params' => null,
            'status' => $status,
            'file_path' => $status === 'SUCCESS' ? $successPath : null,
            'file_name' => $status === 'SUCCESS' ? basename($successPath) : null,
            'row_count' => 0,
            'error_message' => $status === 'FAILED' ? 'HTTP 自动化构造的可重试失败' : null,
            'finished_at' => in_array($status, ['SUCCESS', 'FAILED'], true) ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function waitForTask(int $taskId, string $status): object
    {
        $deadline = microtime(true) + 15;
        do {
            $task = Db::table('report_export_tasks')->where('id', $taskId)->first();
            if ($task !== null && (string)($task->status ?? '') === $status) {
                return $task;
            }
            if ($task !== null && (string)($task->status ?? '') === 'FAILED') {
                self::fail('导出任务重试失败: ' . (string)($task->error_message ?? ''));
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        self::fail('导出任务未在 15 秒内进入状态: ' . $status);
    }

    private function cleanupTasks(array $taskIds): void
    {
        $rows = Db::table('report_export_tasks')->whereIn('id', $taskIds)->get(['file_path']);
        $allowedRoot = realpath(runtime_path('exports'));
        foreach ($rows as $row) {
            $path = realpath((string)($row->file_path ?? ''));
            if ($path !== false && $allowedRoot !== false && str_starts_with($path, $allowedRoot . DIRECTORY_SEPARATOR)) {
                unlink($path);
            }
        }
        Db::table('report_export_tasks')->whereIn('id', $taskIds)->delete();
    }
}
