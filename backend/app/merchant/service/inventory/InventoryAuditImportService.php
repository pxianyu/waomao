<?php

declare(strict_types=1);

namespace app\merchant\service\inventory;

use app\exception\BusinessException;
use app\merchant\model\Warehouse;
use app\merchant\model\Product;
use app\merchant\repository\inventory\InventoryRepository;
use DOMDocument;
use Webman\Http\UploadFile;

final class InventoryAuditImportService
{
    /** 单份导入文件允许处理的业务行数。 */
    private const int MAX_ROWS = 200;

    public function importFromFile(UploadFile $file, int $currentUserId): array
    {
        $rows = $this->readRows($file);
        if (count($rows) < 2) {
            throw new BusinessException('导入失败，文件内容为空');
        }

        $header = $this->headerMap($rows[0]);
        $required = ['仓库', '产品编号', '产品货号', '盘点数量'];
        foreach ($required as $column) {
            if (!isset($header[$column])) {
                throw new BusinessException('导入失败，缺少列：' . $column);
            }
        }

        $items = [];
        $warehouseName = '';
        foreach (array_slice($rows, 1) as $row) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }
            if (count($items) >= self::MAX_ROWS) {
                throw new BusinessException('一次导入最多导入 200 条数据');
            }

            $currentWarehouse = trim((string)($row[$header['仓库']] ?? ''));
            if ($currentWarehouse === '') {
                throw new BusinessException('导入失败，仓库不能为空');
            }
            if ($warehouseName === '') {
                $warehouseName = $currentWarehouse;
            } elseif ($warehouseName !== $currentWarehouse) {
                throw new BusinessException('盘点仓库必须唯一，不能多个不同的仓库');
            }

            $product = $this->resolveProduct(
                trim((string)($row[$header['产品编号']] ?? '')),
                trim((string)($row[$header['产品货号']] ?? ''))
            );

            $systemQty = $this->floatValue($row[$header['系统库存']] ?? '0');
            $actualQtyText = trim((string)($row[$header['盘点数量']] ?? ''));
            $actualQty = $actualQtyText === '' ? $systemQty : $this->floatValue($actualQtyText);

            $items[] = [
                'product_id' => (int)$product['id'],
                'actual_qty' => $actualQty,
                'remark' => trim((string)($row[$header['备注']] ?? '')),
            ];
        }

        if ($items === []) {
            throw new BusinessException('盘点明细不能为空');
        }

        $warehouseId = $this->resolveWarehouseId($warehouseName);
        return $this->importItems($warehouseId, $items, $currentUserId);
    }

    public function importItems(int $warehouseId, array $items, int $ownerUserId): array
    {
        if ($warehouseId <= 0) {
            throw new BusinessException('参数错误: 仓库不能为空');
        }
        if ($items === []) {
            throw new BusinessException('参数错误: 盘点明细不能为空');
        }

        return (new InventoryRepository())->importAuditItems($warehouseId, $items, $ownerUserId);
    }

    private function readRows(UploadFile $file): array
    {
        $path = $this->storeFile($file);
        try {
            $extension = strtolower((string)$file->getUploadExtension());
            if ($extension === 'csv') {
                return $this->csvRows($path);
            }

            $content = file_get_contents($path);
            if ($content === false) {
                throw new BusinessException('读取导入文件失败');
            }

            $normalized = $this->normalizeText($content);
            if (stripos($normalized, '<table') !== false) {
                return $this->htmlRows($normalized);
            }

            return $this->textRows($normalized);
        } finally {
            @unlink($path);
        }
    }

    private function storeFile(UploadFile $file): string
    {
        $extension = strtolower((string)$file->getUploadExtension());
        if (!$file->isValid() || !in_array($extension, ['xls', 'csv'], true)) {
            throw new BusinessException('请上传有效的 xls/csv 文件');
        }

        $directory = runtime_path('imports/inventory_audit');
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导入目录创建失败');
        }

        $path = $directory . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $file->move($path);
        return $path;
    }

    private function csvRows(string $path): array
    {
        $reader = fopen($path, 'rb');
        if ($reader === false) {
            throw new BusinessException('读取导入文件失败');
        }

        $rows = [];
        while (($row = fgetcsv($reader)) !== false) {
            $rows[] = array_map(fn ($value): string => $this->normalizeCell((string)$value), $row);
        }
        fclose($reader);
        return $rows;
    }

    private function htmlRows(string $html): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        if ($loaded === false) {
            throw new BusinessException('导入失败，文件格式不正确');
        }

        $rows = [];
        foreach ($dom->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if (!in_array($cell->nodeName, ['td', 'th'], true)) {
                    continue;
                }
                $cells[] = $this->normalizeCell((string)$cell->textContent);
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    private function textRows(string $content): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\n|\r/', $content) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $delimiter = str_contains($trimmed, "\t") ? "\t" : ',';
            $rows[] = array_map(fn ($value): string => $this->normalizeCell((string)$value), str_getcsv($trimmed, $delimiter));
        }

        return $rows;
    }

    private function headerMap(array $header): array
    {
        $map = [];
        foreach ($header as $index => $label) {
            $normalized = trim((string)$label);
            if ($normalized !== '') {
                $map[$normalized] = $index;
            }
        }
        return $map;
    }

    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string)$value) !== '') {
                return false;
            }
        }
        return true;
    }

    private function resolveProduct(string $productNo, string $skuNo): array
    {
        $query = Product::queryNotDeleted()->select(['id']);
        if ($productNo !== '') {
            $product = (clone $query)->where('product_no', $productNo)->first();
            if ($product !== null) {
                return $product->toArray();
            }
        }
        if ($skuNo !== '') {
            $product = (clone $query)->where('sku_no', $skuNo)->first();
            if ($product !== null) {
                return $product->toArray();
            }
        }

        throw new BusinessException('导入失败，存在无法匹配的产品编号或货号');
    }

    private function resolveWarehouseId(string $warehouseName): int
    {
        $warehouse = Warehouse::queryNotDeleted()->where('name', $warehouseName)->first(['id']);
        if ($warehouse === null) {
            throw new BusinessException('导入失败，未找到仓库：' . $warehouseName);
        }

        return (int)$warehouse['id'];
    }

    private function floatValue(mixed $value): float
    {
        return round((float)trim((string)$value), 4);
    }

    private function normalizeText(string $content): string
    {
        $encoding = mb_detect_encoding($content, ['UTF-8', 'GBK', 'GB2312', 'BIG5'], true);
        $text = $encoding === false ? $content : mb_convert_encoding($content, 'UTF-8', $encoding);
        return ltrim($text, "\xEF\xBB\xBF");
    }

    private function normalizeCell(string $value): string
    {
        return trim(str_replace("\xc2\xa0", ' ', $value));
    }

}
