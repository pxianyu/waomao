<?php

declare(strict_types=1);

namespace Tests\Http;

use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class WorkbenchLifecycleHttpTest extends HttpTestCase
{
    public function testScheduleCreateUpdateDeleteAndValidation(): void
    {
        [$token, $tenantId, $userId] = $this->merchantIdentity();
        $marker = 'HTTP Schedule ' . bin2hex(random_bytes(5));
        $scheduleId = 0;

        try {
            [, $created] = $this->json('POST', '/api/workbench/schedules/save', [
                'date' => date('Y-m-d'),
                'title' => $marker,
                'content' => 'created',
            ], $token);
            $scheduleId = (int)($created['data']['id'] ?? 0);
            self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));
            self::assertGreaterThan(0, $scheduleId);

            [, $listed] = $this->json('GET', '/api/workbench/schedules?scope=self&period=today&limit=100', null, $token);
            self::assertSame($marker, $this->recordById($listed, $scheduleId)['title'] ?? null);

            [, $updated] = $this->json('POST', '/api/workbench/schedules/save', [
                'id' => $scheduleId,
                'date' => date('Y-m-d'),
                'title' => $marker . ' Updated',
                'content' => 'updated',
            ], $token);
            self::assertSame(0, $updated['code'] ?? null, json_encode($updated, JSON_UNESCAPED_UNICODE));
            self::assertSame($marker . ' Updated', $updated['data']['title'] ?? null);

            [, $invalid] = $this->json('POST', '/api/workbench/schedules/save', [
                'date' => date('Y-m-d'),
                'title' => ' ',
            ], $token);
            self::assertSame(1, $invalid['code'] ?? null);
            self::assertSame('日程标题不能为空', $invalid['msg'] ?? null);

            [, $deleted] = $this->json('POST', '/api/workbench/schedules/delete', ['id' => $scheduleId], $token);
            self::assertSame(0, $deleted['code'] ?? null);
            [, $deletedAgain] = $this->json('POST', '/api/workbench/schedules/delete', ['id' => $scheduleId], $token);
            self::assertSame(1, $deletedAgain['code'] ?? null);
            self::assertSame('日程不存在或无权限', $deletedAgain['msg'] ?? null);
        } finally {
            if ($scheduleId > 0) {
                Db::table('work_tasks')->where('tenant_id', $tenantId)->where('id', $scheduleId)->delete();
            }
        }
    }

    public function testTaskCreateUpdateAssignDeleteAndValidation(): void
    {
        [$token, $tenantId, $userId] = $this->merchantIdentity();
        $marker = 'HTTP Task ' . bin2hex(random_bytes(5));
        $taskId = 0;

        try {
            [, $created] = $this->json('POST', '/api/workbench/tasks/save', [
                'riqi' => date('Y-m-d'),
                'rwnr' => $marker,
                'sfwc' => '否',
            ], $token);
            self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));

            [, $listed] = $this->json('GET', '/api/workbench/tasks?rwnr=' . rawurlencode($marker) . '&limit=20', null, $token);
            $taskId = (int)($listed['data']['records'][0]['id'] ?? 0);
            self::assertGreaterThan(0, $taskId, json_encode($listed, JSON_UNESCAPED_UNICODE));

            [, $updated] = $this->json('POST', '/api/workbench/tasks/save', [
                'id' => $taskId,
                'riqi' => date('Y-m-d', strtotime('+1 day')),
                'rwnr' => $marker . ' Updated',
                'sfwc' => '进行中',
            ], $token);
            self::assertSame(0, $updated['code'] ?? null, json_encode($updated, JSON_UNESCAPED_UNICODE));

            for ($attempt = 0; $attempt < 2; $attempt++) {
                [, $completed] = $this->json('POST', '/api/workbench/tasks/save', [
                    'id' => $taskId,
                    'action' => 'complete',
                ], $token);
                self::assertSame(0, $completed['code'] ?? null);
            }

            [, $readBack] = $this->json('GET', '/api/workbench/tasks?rwnr=' . rawurlencode($marker . ' Updated') . '&limit=20', null, $token);
            $record = $this->recordById($readBack, $taskId);
            self::assertSame('是', $record['sfwc_text'] ?? null);
            self::assertSame(date('Y-m-d', strtotime('+1 day')), $record['riqi'] ?? null);
            self::assertSame($marker . ' Updated', $record['rwnr'] ?? null);

            [, $assigned] = $this->json('POST', '/api/workbench/tasks/assign', [
                'task_id' => $taskId,
                'assign_user_id' => $userId,
            ], $token);
            self::assertSame(0, $assigned['code'] ?? null, json_encode($assigned, JSON_UNESCAPED_UNICODE));
            self::assertSame($userId, (int)Db::table('work_tasks')->where('id', $taskId)->value('assign_user_id'));

            [, $invalid] = $this->json('POST', '/api/workbench/tasks/save', [
                'riqi' => date('Y-m-d'),
                'rwnr' => ' ',
            ], $token);
            self::assertSame(1, $invalid['code'] ?? null);
            self::assertSame('任务内容不能为空', $invalid['msg'] ?? null);

            [, $deleted] = $this->json('POST', '/api/workbench/tasks/delete', ['ids' => [$taskId]], $token);
            self::assertSame(0, $deleted['code'] ?? null);
            [, $deletedAgain] = $this->json('POST', '/api/workbench/tasks/delete', ['ids' => [$taskId]], $token);
            self::assertSame(0, $deletedAgain['code'] ?? null);
        } finally {
            if ($taskId > 0) {
                Db::table('work_tasks')->where('tenant_id', $tenantId)->where('id', $taskId)->delete();
            }
        }
    }

    public function testNoteCreateUpdateDeleteAndValidation(): void
    {
        [$token, $tenantId] = $this->merchantIdentity();
        $marker = 'HTTP Note ' . bin2hex(random_bytes(5));
        $noteId = 0;

        try {
            [, $created] = $this->json('POST', '/api/workbench/notes/save', [
                'title' => $marker,
                'content' => '<p>created</p>',
                'pinned' => 0,
            ], $token);
            $noteId = (int)($created['data']['id'] ?? 0);
            self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));
            self::assertGreaterThan(0, $noteId);

            [, $listed] = $this->json('GET', '/api/workbench/notes?title=' . rawurlencode($marker) . '&limit=20', null, $token);
            self::assertSame('<p>created</p>', $this->recordById($listed, $noteId)['content'] ?? null);

            [, $updated] = $this->json('POST', '/api/workbench/notes/save', [
                'id' => $noteId,
                'title' => $marker . ' Updated',
                'content' => '<p>updated</p>',
                'pinned' => 1,
            ], $token);
            self::assertSame(0, $updated['code'] ?? null, json_encode($updated, JSON_UNESCAPED_UNICODE));
            self::assertSame(1, $updated['data']['pinned'] ?? null);

            [, $readBack] = $this->json('GET', '/api/workbench/notes?title=' . rawurlencode($marker . ' Updated') . '&limit=20', null, $token);
            self::assertSame('公开', $this->recordById($readBack, $noteId)['is_public'] ?? null);

            [, $invalid] = $this->json('POST', '/api/workbench/notes/save', [
                'title' => 'Invalid',
                'content' => '<br>',
            ], $token);
            self::assertSame(1, $invalid['code'] ?? null);
            self::assertSame('笔记内容不能为空', $invalid['msg'] ?? null);

            [, $deleted] = $this->json('POST', '/api/workbench/notes/delete', ['ids' => [$noteId]], $token);
            self::assertSame(0, $deleted['code'] ?? null);
            [, $deletedAgain] = $this->json('POST', '/api/workbench/notes/delete', ['ids' => [$noteId]], $token);
            self::assertSame(0, $deletedAgain['code'] ?? null);
        } finally {
            if ($noteId > 0) {
                Db::table('notes')->where('tenant_id', $tenantId)->where('id', $noteId)->delete();
            }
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
        self::assertSame(0, $login['code'] ?? null, json_encode($login, JSON_UNESCAPED_UNICODE));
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

    private function recordById(array $payload, int $id): array
    {
        foreach ((array)($payload['data']['records'] ?? []) as $record) {
            if ((int)($record['id'] ?? 0) === $id) {
                return $record;
            }
        }
        return [];
    }
}
