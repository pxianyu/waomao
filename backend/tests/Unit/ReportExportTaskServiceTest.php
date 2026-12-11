<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\exception\BusinessException;
use app\merchant\service\report\ReportExportTaskService;
use Tests\Support\TestCase;

final class ReportExportTaskServiceTest extends TestCase
{
    public function testCreateRejectsMissingUserBeforePersistence(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('当前用户无效，无法创建导出任务');

        (new ReportExportTaskService())->createTask('employee_stats', 0, []);
    }

    public function testCreateRejectsUnknownDatasetBeforePersistence(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('不支持的统计数据集');

        (new ReportExportTaskService())->createTask('unknown', 1, []);
    }
}
