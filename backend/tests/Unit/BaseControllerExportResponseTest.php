<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\merchant\controller\api\BaseController;
use Tests\Support\TestCase;
use Tests\Support\TestEnvironment;
use Webman\Http\Response;

final class BaseControllerExportResponseTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        TestEnvironment::bootWebman();
        $directory = runtime_path('exports');
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
    }

    public function testPendingTaskIsRejectedBeforeFileLookup(): void
    {
        $response = $this->exportResponse(['status' => 'PENDING']);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('任务尚未完成', $response->rawBody());
    }

    public function testMissingFileIsRejected(): void
    {
        $response = $this->exportResponse([
            'status' => 'SUCCESS',
            'file_path' => runtime_path('exports/missing-unit-export.csv'),
        ]);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('导出文件不存在', $response->rawBody());
    }

    public function testFileOutsideManagedExportRootsIsRejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'waimao-export-unit-');
        self::assertNotFalse($path);
        file_put_contents($path, 'outside');

        try {
            $response = $this->exportResponse(['status' => 'SUCCESS', 'file_path' => $path]);
            self::assertSame(403, $response->getStatusCode());
            self::assertSame('导出文件无权访问', $response->rawBody());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testUnsupportedManagedFileTypeIsRejected(): void
    {
        $path = runtime_path('exports/unit-export-' . bin2hex(random_bytes(4)) . '.txt');
        file_put_contents($path, 'unsupported');

        try {
            $response = $this->exportResponse(['status' => 'SUCCESS', 'file_path' => $path]);
            self::assertSame(415, $response->getStatusCode());
            self::assertSame('不支持的导出文件类型', $response->rawBody());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testManagedCsvReturnsContentAndDownloadHeaders(): void
    {
        $path = runtime_path('exports/unit-export-' . bin2hex(random_bytes(4)) . '.csv');
        $content = "\xEF\xBB\xBFname\n测试\n";
        file_put_contents($path, $content);

        try {
            $response = $this->exportResponse([
                'status' => 'SUCCESS',
                'file_path' => $path,
                'file_name' => 'unit.csv',
            ]);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame($content, $response->rawBody());
            self::assertSame('text/csv; charset=UTF-8', $response->getHeader('Content-Type'));
            self::assertStringContainsString('unit.csv', (string)$response->getHeader('Content-Disposition'));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function exportResponse(array $task): Response
    {
        $controller = new class extends BaseController {
            public function responseFor(array $task): Response
            {
                return $this->exportTaskFileResponse($task);
            }
        };

        return $controller->responseFor($task);
    }
}
