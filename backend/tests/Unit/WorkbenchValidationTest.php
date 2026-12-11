<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\exception\BusinessException;
use PHPUnit\Framework\Attributes\DataProvider;
use app\merchant\repository\workbench\WorkbenchRepository;
use app\merchant\service\workbench\WorkbenchDashboardService;
use app\merchant\service\workbench\WorkbenchService;
use Tests\Support\TestCase;

final class WorkbenchValidationTest extends TestCase
{
    #[DataProvider('invalidSchedules')]
    public function testScheduleValidation(int $userId, string $date, string $title, string $message): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage($message);

        (new WorkbenchDashboardService())->saveSchedule(0, $userId, $date, $title, 'content');
    }

    #[DataProvider('invalidNotes')]
    public function testNoteValidation(int $userId, string $title, string $content, string $message): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage($message);

        (new WorkbenchService())->saveNote(0, $userId, $title, $content, 0);
    }

    #[DataProvider('invalidTasks')]
    public function testTaskValidation(array $payload, string $message): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage($message);

        (new WorkbenchRepository())->taskSave($payload, 1, [1]);
    }

    public static function invalidSchedules(): iterable
    {
        yield 'missing user' => [0, '2026-09-04', '日程', '当前用户不存在'];
        yield 'missing date' => [1, '', '日程', '日期格式错误'];
        yield 'missing title' => [1, '2026-09-04', ' ', '日程标题不能为空'];
    }

    public static function invalidNotes(): iterable
    {
        yield 'missing user' => [0, '笔记', '内容', '用户ID不能为空'];
        yield 'missing title' => [1, '', '内容', '笔记标题不能为空'];
        yield 'html only content' => [1, '笔记', '<br>', '笔记内容不能为空'];
    }

    public static function invalidTasks(): iterable
    {
        yield 'missing content' => [['riqi' => '2026-09-04', 'rwnr' => ' '], '任务内容不能为空'];
        yield 'missing due date' => [['riqi' => '', 'rwnr' => '任务'], '要求完成日期不能为空'];
    }
}
