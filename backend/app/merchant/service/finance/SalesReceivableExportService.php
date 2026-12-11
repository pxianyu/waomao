<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\service\ExcelService;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\repository\finance\FinanceReceivableRepository;
use app\merchant\repository\support\TenantScopeFilter;

final class SalesReceivableExportService extends BaseService
{
    /** 浏览器保存销售应收工作簿时使用的文件名。 */
    private const string DOWNLOAD_NAME = '销售应收款数据.xlsx';
    /** 销售应收工作簿内的工作表名称。 */
    private const string SHEET_NAME = '销售应收款';
    /** 销售应收工作簿在运行时目录下的存放位置。 */
    private const string EXPORT_DIR = 'exports/finance_receivable';

    public function exportCurrent(PaginationDTO $pageQuery, array $filters, int $currentUserId): array
    {
        return $this->writeExport(
            (new FinanceReceivableRepository())->receivableExportCurrent($pageQuery, $this->dataScopeUserIds($currentUserId), $filters)
        );
    }

    public function exportSelected(string $idsRaw, int $currentUserId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $idsRaw)), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            throw new BusinessException('请先勾选记录');
        }

        return $this->writeExport(
            (new FinanceReceivableRepository())->receivableExportSelected($ids, $this->dataScopeUserIds($currentUserId))
        );
    }

    public function exportAll(array $filters, int $currentUserId): array
    {
        return $this->writeExport(
            (new FinanceReceivableRepository())->receivableExportAll($this->dataScopeUserIds($currentUserId), $filters)
        );
    }

    private function writeExport(array $rows): array
    {
        if ($rows === []) {
            throw new BusinessException('未找到可导出的数据');
        }
        $dir = $this->tenantExportDir();
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导出目录创建失败');
        }

        $expireAt = time() - 86400;
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.xlsx') ?: [] as $file) {
            if (is_file($file) && filemtime($file) !== false && filemtime($file) < $expireAt) {
                @unlink($file);
            }
        }

        $storageName = 'sales-receivable-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.xlsx';
        $columns = (new SalesReceivableColumnService())->exportColumns();
        $exportRows = (static function () use ($rows, $columns): \Generator {
            foreach ($rows as $index => $row) {
                $mapped = [];
                foreach ($columns as $column) {
                    $key = $column['key'];
                    $mapped[] = $key === 'row_no' ? $index + 1 : (string)($row[$key] ?? '');
                }
                yield $mapped;
            }
        })();
        $output = ExcelService::export($dir . DIRECTORY_SEPARATOR . $storageName, self::SHEET_NAME, array_column($columns, 'label'), $exportRows);

        return [
            'file_name' => self::DOWNLOAD_NAME,
            'file_path' => $output,
            'storage_name' => $storageName,
        ];
    }

    public function downloadPath(string $storageName): string
    {
        $safeName = basename(trim($storageName));
        if ($safeName === '' || pathinfo($safeName, PATHINFO_EXTENSION) !== 'xlsx') {
            throw new BusinessException('导出文件不存在');
        }
        $path = $this->tenantExportDir() . DIRECTORY_SEPARATOR . $safeName;
        if (!is_file($path)) {
            throw new BusinessException('导出文件不存在');
        }
        return $path;
    }

    public function downloadName(): string
    {
        return self::DOWNLOAD_NAME;
    }

    private function tenantExportDir(): string
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        return runtime_path(self::EXPORT_DIR . DIRECTORY_SEPARATOR . 'tenant_' . $tenantId);
    }

}
