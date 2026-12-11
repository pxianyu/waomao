<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use support\Db;
use Tests\Support\TestEnvironment;

TestEnvironment::assertSafe(TestEnvironment::current());
TestEnvironment::bootWebman();

$taskId = (int)($argv[1] ?? 0);
if ($taskId <= 0) {
    throw new RuntimeException('Usage: php e2e-export-task-fixture.php <task-id>');
}
$task = Db::table('report_export_tasks')->where('id', $taskId)->first(['file_path']);
if ($task !== null) {
    $path = realpath((string)($task->file_path ?? ''));
    $root = realpath(runtime_path('exports'));
    if ($path !== false && $root !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
        unlink($path);
    }
    Db::table('report_export_tasks')->where('id', $taskId)->delete();
}
echo json_encode(['taskId' => $taskId, 'cleaned' => true], JSON_THROW_ON_ERROR) . PHP_EOL;
