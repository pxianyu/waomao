<?php

declare(strict_types=1);

namespace Tests\Unit;

use app\dealer\service\sales\DealerCartImportService;
use app\exception\BusinessException;
use app\service\ExcelService;
use PHPUnit\Framework\TestCase;
use Vtiful\Kernel\Excel;

/** 验证编码、源行号及工作簿输入边界。 */
final class DealerCartImportTest extends TestCase
{
    public function testSpreadsheetPastePreservesLeadingZerosAndSourceLineNumbers(): void
    {
        $rows = (new DealerCartImportService())->read("\xEF\xBB\xBF\r\nSKU\tunit\tqty\r\n000123\t件\t2\r\n\r\n000124,3", null);
        self::assertSame([2 => ['SKU', 'unit', 'qty'], 3 => ['000123', '件', '2'], 5 => ['000124', '3']], $rows);
    }

    public function testReadsFirstWorksheetAndRejectsFormulas(): void
    {
        $directory = sys_get_temp_dir();
        $path = $directory . DIRECTORY_SEPARATOR . bin2hex(random_bytes(8)) . '.xlsx';
        try {
            ExcelService::export($path, '订货', ['SKU', 'unit', 'qty'], [['000123', '件', 2]]);
            self::assertSame(['000123', '件', '2'], (new DealerCartImportService())->workbook($path)[2]);

            $excel = new Excel(['path' => $directory . DIRECTORY_SEPARATOR]);
            $excel->fileName(basename($path), '订货')->insertFormula(0, 0, '=1+2')->output();
            $this->expectException(BusinessException::class);
            $this->expectExceptionMessage('工作簿包含公式');
            (new DealerCartImportService())->workbook($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
