<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\ExcelService;
use app\service\Money;
use app\merchant\model\Product;
use app\merchant\model\ProductSupplierRel;
use app\merchant\model\Supplier;
use app\merchant\repository\product\SupplierRelationRepository;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use support\Db;
use Webman\Http\UploadFile;

final class SupplierService
{
    /** 一次导入允许处理的最大记录数。 */
    private const int IMPORT_LIMIT = 200;

    /** 保存当前租户的供应商并返回供应商 ID。 */
    public function save(array $payload): int
    {
        $data = $this->normalizePayload($payload);
        if ($data['name'] === '') {
            throw new BusinessException('供应商名称不能为空');
        }

        $id = (int)($payload['id'] ?? 0);
        $now = Supplier::nowString();
        if ($id > 0) {
            $query = Supplier::queryNotDeleted()->where('id', $id);
            $query->update($data + ['updated_at' => $now]);
            return $id;
        }

        return Db::transaction(static function () use ($data, $now): int {
            $numbers = new DocumentNumberService();
            $supplier = Supplier::query()->create(TenantScopeFilter::fill($data + [
                'supplier_no' => $numbers->temporary('gongyingshang', 'GYS'),
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $numbers->assign($supplier, 'supplier_no', 'gongyingshang', 'GYS');
            return (int)$supplier->id;
        });
    }

    public function delete(string $idsRaw): bool
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', $idsRaw))));
        if ($ids === []) {
            return false;
        }

        $query = Supplier::queryNotDeleted()->whereIn('id', $ids);
        $affected = $query->update(['deleted_at' => Supplier::nowString()]);

        return $affected > 0;
    }

    public function summaryPage(PaginationDTO $pageQuery, array $filters, int $supplierId): array
    {
        return (new SupplierRelationRepository())->page($pageQuery, $filters, $supplierId);
    }

    public function exportSummary(array $filters, int $supplierId): array
    {
        $filename = 'supplier_summary_' . date('YmdHis') . '_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT) . '.csv';
        return [
            'file_name' => $filename,
            'content' => $this->summaryCsvContent((new SupplierRelationRepository())->exportRows($filters, $supplierId)),
        ];
    }

    public function importTemplate(): string
    {
        $headers = ['供应商编号', '供应商名称', '产品编号', '产品货号', '供应商货号', '采购价', '税率', '币种', '最小起订量', '交期天数', '是否默认', '备注'];
        return ExcelService::csv($headers, []);
    }

    public function importRelations(UploadFile $file, int $updatedBy = 0): array
    {
        $path = $this->storeUpload($file);
        [$rows, $errors] = $this->parseImportRows($path);
        @unlink($path);

        if ($errors !== []) {
            return $this->importErrorResult($rows, $errors);
        }

        $inserted = 0;
        $updated = 0;
        $repository = new SupplierRelationRepository();
        Db::connection('mysql')->transaction(function () use ($rows, $repository, $updatedBy, &$inserted, &$updated): void {
            foreach ($rows as $row) {
                if ((int)($row['is_default'] ?? 0) === 1) {
                    $repository->clearProductDefault((int)$row['product_id'], (int)$row['supplier_id']);
                }
                $row['updated_by'] = $updatedBy > 0 ? $updatedBy : null;
                $result = $repository->upsert($row);
                if ($result === 'inserted') {
                    $inserted++;
                    continue;
                }
                $updated++;
            }
        });

        return $this->importSuccessResult(count($rows), $inserted, $updated);
    }

    public function previewRelations(UploadFile $file): array
    {
        $path = $this->storeUpload($file);
        [$rows, $errors] = $this->parseImportRows($path);
        @unlink($path);

        if ($errors !== []) {
            return $this->importErrorResult($rows, $errors);
        }

        $inserted = 0;
        $updated = 0;
        $plannedRelations = [];
        $repository = new SupplierRelationRepository();
        foreach ($rows as $row) {
            $relationKey = (int)$row['supplier_id'] . ':' . (int)$row['product_id'];
            if (!isset($plannedRelations[$relationKey]) && $repository->upsertAction($row) === 'inserted') {
                $inserted++;
                $plannedRelations[$relationKey] = true;
                continue;
            }
            $updated++;
        }

        $result = $this->importSuccessResult(count($rows), $inserted, $updated);
        $result['summary'] = ['预计新增' => $inserted, '预计更新' => $updated];
        return $result;
    }

    private function importErrorResult(array $rows, array $errors): array
    {
        $totalRows = count($rows) + count($errors);
        return [
            'total_rows' => $totalRows,
            'success_rows' => 0,
            'failed_rows' => $totalRows,
            'failures' => array_map([$this, 'importFailure'], $errors),
            'inserted' => 0,
            'updated' => 0,
            'summary' => ['新增' => 0, '更新' => 0, '已取消' => count($rows)],
        ];
    }

    private function importSuccessResult(int $totalRows, int $inserted, int $updated): array
    {
        return [
            'total_rows' => $totalRows,
            'success_rows' => $inserted + $updated,
            'failed_rows' => 0,
            'failures' => [],
            'inserted' => $inserted,
            'updated' => $updated,
            'summary' => ['新增' => $inserted, '更新' => $updated],
        ];
    }

    public function saveRelation(array $payload): string
    {
        $supplierId = (int)($payload['supplier_id'] ?? 0);
        $supplierQuery = Supplier::queryNotDeleted()->where('id', $supplierId);
        if ($supplierId <= 0 || !$supplierQuery->exists()) {
            throw new BusinessException('供应商不存在');
        }

        $productId = (int)($payload['product_id'] ?? 0);
        $repository = new SupplierRelationRepository();
        if ($productId <= 0) {
            $productId = $repository->findProductId(
                trim((string)($payload['product_no'] ?? '')),
                trim((string)($payload['sku_no'] ?? ''))
            );
        } elseif (!Product::queryNotDeleted()->where('id', $productId)->exists()) {
            $productId = 0;
        }
        if ($productId <= 0) {
            throw new BusinessException('产品不存在');
        }

        $now = ProductSupplierRel::nowString();
        $isDefault = (int)($payload['is_default'] ?? 0) === 1;
        if ($isDefault) {
            $repository->clearProductDefault($productId, $supplierId);
        }
        return $repository->upsert([
            'supplier_id' => $supplierId,
            'product_id' => $productId,
            'supplier_sku' => trim((string)($payload['supplier_sku'] ?? '')),
            'purchase_price' => Money::format($payload['purchase_price'] ?? '0'),
            'tax_rate' => (float)($payload['tax_rate'] ?? 0),
            'currency_code' => trim((string)($payload['currency_code'] ?? 'CNY')) ?: 'CNY',
            'min_order_qty' => (float)($payload['min_order_qty'] ?? 0),
            'lead_time_days' => (int)($payload['lead_time_days'] ?? 0),
            'is_default' => $isDefault ? 1 : 0,
            'remark' => trim((string)($payload['remark'] ?? '')),
            'updated_by' => (int)($payload['updated_by'] ?? 0) ?: null,
            'updated_at' => $now,
            'created_at' => $now,
        ]);
    }

    public function deleteRelation(int $id, int $supplierId): bool
    {
        return (new SupplierRelationRepository())->delete($id, $supplierId);
    }

    private function parseImportRows(string $path): array
    {
        $reader = fopen($path, 'rb');
        if ($reader === false) {
            throw new BusinessException('读取导入文件失败');
        }

        $columns = array_map([$this, 'normalizeHeader'], fgetcsv($reader) ?: []);
        $rows = [];
        $errors = [];
        $line = 1;
        while (($dataRow = fgetcsv($reader)) !== false) {
            $line++;
            if (count($rows) >= self::IMPORT_LIMIT) {
                $errors[] = '一次导入最多 200 条数据';
                break;
            }
            [$payload, $error] = $this->buildImportPayload($columns, $dataRow, $line);
            if ($error !== '') {
                $errors[] = $error;
                continue;
            }
            $rows[] = $payload;
        }

        fclose($reader);
        return [$rows, $errors];
    }

    private function buildImportPayload(array $columns, array $row, int $line): array
    {
        $data = [];
        foreach ($columns as $index => $column) {
            if ($column !== '') {
                $data[$column] = trim((string)($row[$index] ?? ''));
            }
        }

        $repository = new SupplierRelationRepository();
        $supplierId = $repository->findSupplierId(
            (string)($data['supplier_no'] ?? ''),
            (string)($data['supplier_name'] ?? '')
        );
        if ($supplierId <= 0) {
            return [[], '第' . $line . '行供应商不存在'];
        }

        $productId = $repository->findProductId(
            (string)($data['product_no'] ?? ''),
            (string)($data['sku_no'] ?? '')
        );
        if ($productId <= 0) {
            return [[], '第' . $line . '行产品不存在'];
        }

        $now = ProductSupplierRel::nowString();
        return [[
            'supplier_id' => $supplierId,
            'product_id' => $productId,
            'supplier_sku' => (string)($data['supplier_sku'] ?? ''),
            'purchase_price' => Money::format($data['purchase_price'] ?? '0'),
            'tax_rate' => (float)($data['tax_rate'] ?? 0),
            'currency_code' => (string)($data['currency_code'] ?? 'CNY'),
            'min_order_qty' => (float)($data['min_order_qty'] ?? 0),
            'lead_time_days' => (int)($data['lead_time_days'] ?? 0),
            'is_default' => in_array(strtolower((string)($data['is_default'] ?? '')), ['1', 'yes', 'true', '是'], true) ? 1 : 0,
            'remark' => (string)($data['rel_remark'] ?? ''),
            'updated_at' => $now,
            'created_at' => $now,
        ], ''];
    }

    private function importFailure(string $message): array
    {
        $line = 0;
        if (preg_match('/第(\d+)行/u', $message, $matches) === 1) {
            $line = (int)$matches[1];
        }

        return ['line' => $line, 'field' => '', 'message' => $message];
    }

    private function normalizePayload(array $payload): array
    {
        $keys = ['name', 'type_code', 'contact_name', 'phone', 'address', 'bank_name', 'bank_account', 'taxpayer_no', 'remark', 'folder_path'];
        for ($index = 1; $index <= 10; $index++) {
            $keys[] = 'attr' . $index;
        }
        $data = [];
        foreach ($keys as $key) {
            $data[$key] = trim((string)($payload[$key] ?? ''));
        }
        return $data;
    }

    private function normalizeHeader(string $header): string
    {
        return match (ltrim(trim($header), "\xEF\xBB\xBF")) {
            '供应商编号' => 'supplier_no',
            '供应商名称' => 'supplier_name',
            '产品编号' => 'product_no',
            '产品货号' => 'sku_no',
            '供应商货号' => 'supplier_sku',
            '采购价' => 'purchase_price',
            '税率' => 'tax_rate',
            '币种' => 'currency_code',
            '最小起订量' => 'min_order_qty',
            '交期天数' => 'lead_time_days',
            '是否默认' => 'is_default',
            '备注' => 'rel_remark',
            default => '',
        };
    }

    private function summaryCsvContent(array $rows): string
    {
        $headers = ['供应商编号', '供应商名称', '产品编号', '产品货号', '供应商货号', '产品名称', '英文名称', '分类', '单位', '采购价', '税率', '币种', '最小起订量', '交期天数', '是否默认', '关系备注', '规格', '海关编码', '更新时间'];
        $keys = ['supplier_no', 'supplier_name', 'product_no', 'sku_no', 'supplier_sku', 'name_zh', 'name_en', 'category_name', 'unit_name', 'purchase_price', 'tax_rate', 'currency_code', 'min_order_qty', 'lead_time_days', 'is_default_text', 'rel_remark', 'spec_en', 'hs_code', 'updated_at_display'];
        return ExcelService::csv($headers, array_map(
            static fn (array $row): array => array_map(static fn (string $key): string => (string)($row[$key] ?? ''), $keys),
            $rows
        ));
    }

    private function storeUpload(UploadFile $file): string
    {
        if (!$file->isValid()) {
            throw new BusinessException('请选择有效文件');
        }
        $extension = strtolower($file->getUploadExtension());
        if ($extension !== 'csv') {
            throw new BusinessException('仅支持 CSV 文件');
        }
        $path = runtime_path('imports/' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $extension);
        $file->move($path);
        return $path;
    }

}
