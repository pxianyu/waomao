<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\model\BaseModel;
use app\service\ExcelService;
use app\merchant\model\Competitor;
use app\merchant\model\Supplier;
use app\merchant\repository\product\CompetitorRepository;
use app\merchant\repository\product\SupplierRepository;
use app\merchant\repository\support\TenantScopeFilter;
use Webman\Http\UploadFile;

final class PartyTransferService
{
    public function importSuppliers(UploadFile $file, int $userId): array
    {
        return $this->importCsv($file, 'supplier', $userId);
    }

    public function previewSuppliers(UploadFile $file, int $userId): array
    {
        return $this->previewCsv($file, 'supplier', $userId);
    }

    public function supplierImportTemplate(): string
    {
        $headers = ['编号', '供应商名称', '类型', '联系人', '电话', '地址', '开户银行', '银行账号', '纳税人识别号', '文件夹', '备注'];
        return ExcelService::csv($headers, []);
    }

    public function importCompetitors(UploadFile $file, int $userId): array
    {
        return $this->importCsv($file, 'competitor', $userId);
    }

    public function exportSuppliersCurrent(PaginationDTO $pageQuery, array $filters): array
    {
        return $this->exportRows('supplier_current', 'supplier', (new SupplierRepository())->exportRows($filters, $pageQuery));
    }

    public function exportSuppliersAll(array $filters): array
    {
        return $this->exportRows('supplier_all', 'supplier', (new SupplierRepository())->exportRows($filters));
    }

    public function exportSuppliersSelected(string $idsRaw): array
    {
        return $this->exportRows('supplier_selected', 'supplier', (new SupplierRepository())->byIds($this->parseIds($idsRaw)));
    }

    public function exportCompetitorsCurrent(PaginationDTO $pageQuery, array $filters): array
    {
        return $this->exportRows('competitor_current', 'competitor', (new CompetitorRepository())->exportRows($filters, $pageQuery));
    }

    public function exportCompetitorsAll(array $filters): array
    {
        return $this->exportRows('competitor_all', 'competitor', (new CompetitorRepository())->exportRows($filters));
    }

    public function exportCompetitorsSelected(string $idsRaw): array
    {
        return $this->exportRows('competitor_selected', 'competitor', (new CompetitorRepository())->byIds($this->parseIds($idsRaw)));
    }

    public function bulkUpdateSupplierType(string $idsRaw, string $typeCode): int
    {
        $ids = $this->parseIds($idsRaw);
        $code = $this->resolveSupplierTypeCode($typeCode);
        if ($code === '') {
            throw new BusinessException('供应商类型无效');
        }

        return Supplier::queryNotDeleted()->whereIn('id', $ids)->update(['type_code' => $code, 'updated_at' => BaseModel::nowString()]);
    }

    public function supplierTypeOptions(): array
    {
        return (new SupplierRepository())->typeOptions();
    }

    private function importCsv(UploadFile $file, string $scene, int $userId): array
    {
        $path = $this->storeCsv($file);
        $reader = fopen($path, 'rb');
        if ($reader === false) {
            throw new BusinessException('读取导入文件失败');
        }

        $columns = array_map(fn ($header): string => $this->normalizeHeader($scene, (string)$header), fgetcsv($reader) ?: []);
        $inserted = 0;
        $updated = 0;
        while (($row = fgetcsv($reader)) !== false) {
            $payload = $this->buildPayload($scene, $columns, $row);
            if (($payload['name'] ?? '') === '') {
                continue;
            }
            $existingId = $this->findExistingId($scene, $payload);
            $now = BaseModel::nowString();
            $payload['updated_at'] = $now;
            if ($existingId > 0) {
                $query = $this->modelClass($scene)::query()->where('id', $existingId);
                TenantScopeFilter::apply($query);
                $query->update($payload);
                $updated++;
                continue;
            }
            $payload['created_at'] = $now;
            $this->modelClass($scene)::query()->create(TenantScopeFilter::fill($payload));
            $inserted++;
        }
        fclose($reader);
        @unlink($path);
        return ['inserted' => $inserted, 'updated' => $updated, 'updated_by' => $userId];
    }

    private function previewCsv(UploadFile $file, string $scene, int $userId): array
    {
        $path = $this->storeCsv($file);
        $reader = fopen($path, 'rb');
        if ($reader === false) {
            @unlink($path);
            throw new BusinessException('读取导入文件失败');
        }

        $inserted = 0;
        $updated = 0;
        $previewRows = [];
        try {
            $columns = array_map(fn ($header): string => $this->normalizeHeader($scene, (string)$header), fgetcsv($reader) ?: []);
            while (($row = fgetcsv($reader)) !== false) {
                $payload = $this->buildPayload($scene, $columns, $row);
                if (($payload['name'] ?? '') === '') {
                    continue;
                }

                $existingId = $this->findExistingId($scene, $payload);
                $action = $existingId > 0 ? 'update' : 'insert';
                if ($existingId > 0) {
                    $updated++;
                } else {
                    $inserted++;
                }

                $previewRows[] = [
                    'line' => count($previewRows) + 2,
                    'name' => (string)($payload['name'] ?? ''),
                    'code' => (string)($payload[$scene === 'supplier' ? 'supplier_no' : 'competitor_no'] ?? ''),
                    'action' => $action,
                ];
            }
        } finally {
            fclose($reader);
            @unlink($path);
        }

        return [
            'total_rows' => $inserted + $updated,
            'success_rows' => $inserted + $updated,
            'failed_rows' => 0,
            'failures' => [],
            'inserted' => 0,
            'updated' => 0,
            'would_insert' => $inserted,
            'would_update' => $updated,
            'updated_by' => $userId,
            'preview_rows' => $previewRows,
            'summary' => ['预计新增' => $inserted, '预计更新' => $updated],
        ];
    }

    private function buildPayload(string $scene, array $columns, array $row): array
    {
        $data = [];
        foreach ($columns as $index => $column) {
            if ($column !== '') {
                $data[$column] = trim((string)($row[$index] ?? ''));
            }
        }

        return $scene === 'supplier' ? $this->supplierPayload($data) : $this->competitorPayload($data);
    }

    private function supplierPayload(array $data): array
    {
        return [
            'supplier_no' => (string)($data['supplier_no'] ?? ''),
            'name' => (string)($data['name'] ?? ''),
            'type_code' => $this->resolveSupplierTypeCode((string)($data['type_code'] ?? '')),
            'contact_name' => (string)($data['contact_name'] ?? ''),
            'phone' => (string)($data['phone'] ?? ''),
            'address' => (string)($data['address'] ?? ''),
            'bank_name' => (string)($data['bank_name'] ?? ''),
            'bank_account' => (string)($data['bank_account'] ?? ''),
            'taxpayer_no' => (string)($data['taxpayer_no'] ?? ''),
            'folder_path' => (string)($data['folder_path'] ?? ''),
            'attr1' => (string)($data['attr1'] ?? ''), 'attr2' => (string)($data['attr2'] ?? ''), 'attr3' => (string)($data['attr3'] ?? ''),
            'attr4' => (string)($data['attr4'] ?? ''), 'attr5' => (string)($data['attr5'] ?? ''), 'attr6' => (string)($data['attr6'] ?? ''),
            'attr7' => (string)($data['attr7'] ?? ''), 'attr8' => (string)($data['attr8'] ?? ''), 'attr9' => (string)($data['attr9'] ?? ''),
            'attr10' => (string)($data['attr10'] ?? ''), 'remark' => (string)($data['remark'] ?? ''),
        ];
    }

    private function competitorPayload(array $data): array
    {
        return [
            'competitor_no' => (string)($data['competitor_no'] ?? ''),
            'name' => (string)($data['name'] ?? ''),
            'company_type' => (string)($data['company_type'] ?? '贸易公司'),
            'main_products' => (string)($data['main_products'] ?? ''),
            'company_address' => (string)($data['company_address'] ?? ''),
            'strength_scale' => (string)($data['strength_scale'] ?? ''),
            'business_platform' => (string)($data['business_platform'] ?? ''),
            'website' => (string)($data['website'] ?? ''),
            'attr1' => (string)($data['attr1'] ?? ''), 'attr2' => (string)($data['attr2'] ?? ''), 'attr3' => (string)($data['attr3'] ?? ''),
            'attr4' => (string)($data['attr4'] ?? ''), 'attr5' => (string)($data['attr5'] ?? ''), 'attr6' => (string)($data['attr6'] ?? ''),
            'attr7' => (string)($data['attr7'] ?? ''), 'attr8' => (string)($data['attr8'] ?? ''), 'attr9' => (string)($data['attr9'] ?? ''),
            'attr10' => (string)($data['attr10'] ?? ''), 'remark' => (string)($data['remark'] ?? ''),
        ];
    }

    private function findExistingId(string $scene, array $payload): int
    {
        $codeField = $scene === 'supplier' ? 'supplier_no' : 'competitor_no';
        $modelClass = $this->modelClass($scene);
        $query = $modelClass::queryNotDeleted();
        $code = trim((string)($payload[$codeField] ?? ''));
        if ($code !== '') {
            return (int)($query->where($codeField, $code)->value('id') ?? 0);
        }

        return (int)($query->where('name', (string)($payload['name'] ?? ''))->value('id') ?? 0);
    }

    private function exportRows(string $prefix, string $scene, array $items): array
    {
        if ($items === []) {
            throw new BusinessException('未找到可导出的数据');
        }
        [$headers, $keys] = $this->exportSpec($scene);
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        $dir = base_path('public/exports/party_transfer/tenant_' . $tenantId);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导出目录创建失败');
        }
        $filename = $prefix . '_' . date('YmdHis') . '_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT) . '.csv';
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        $rows = array_map(
            static fn (array $row): array => array_map(static fn (string $key): string => (string)($row[$key] ?? ''), $keys),
            $items
        );
        ExcelService::csv($headers, $rows, $path);
        return [
            'file_name' => $filename,
            'file_path' => $path,
            'download_url' => '/exports/party_transfer/tenant_' . $tenantId . '/' . $filename,
        ];
    }

    private function exportSpec(string $scene): array
    {
        return $scene === 'supplier'
            ? [['编号', '供应商名称', '类型', '联系人', '电话', '地址', '开户银行', '银行账号', '纳税人识别号', '文件夹', '备注', '更新人', '更新时间', '产品信息'], ['supplier_no', 'name', 'type_name', 'contact_name', 'phone', 'address', 'bank_name', 'bank_account', 'taxpayer_no', 'folder_path', 'remark', 'updated_by_name', 'updated_at', 'product_info']]
            : [['编号', '同行公司名称', '公司类型', '主要产品', '公司地址', '实力规模', '经营平台', '网址', '备注', '更新人', '更新时间', '产品信息'], ['competitor_no', 'name', 'company_type', 'main_products', 'company_address', 'strength_scale', 'business_platform', 'website', 'remark', 'updated_by_name', 'updated_at', 'product_info']];
    }

    private function storeCsv(UploadFile $file): string
    {
        if (!$file->isValid() || strtolower((string)$file->getUploadExtension()) !== 'csv') {
            throw new BusinessException('请上传有效的 CSV 文件');
        }
        $dir = runtime_path('imports/party_transfer');
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导入目录创建失败');
        }
        $path = $dir . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.csv';
        $file->move($path);
        return $path;
    }

    private function parseIds(string $idsRaw): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $idsRaw)), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            throw new BusinessException('请先勾选记录');
        }
        return $ids;
    }

    private function normalizeHeader(string $scene, string $header): string
    {
        $header = ltrim(trim($header), "\xEF\xBB\xBF");
        if ($scene === 'competitor' && ($header === '编号' || $header === '同行公司编号' || $header === '同行编号')) {
            return 'competitor_no';
        }
        $map = [
            '编号' => 'supplier_no', '供应商编号' => 'supplier_no', '同行公司编号' => 'competitor_no', '同行编号' => 'competitor_no',
            '供应商名称' => 'name', '同行公司名称' => 'name', '类型' => 'type_code', '公司类型' => 'company_type',
            '联系人' => 'contact_name', '电话' => 'phone', '地址' => 'address', '公司地址' => 'company_address',
            '开户银行' => 'bank_name', '银行账号' => 'bank_account', '纳税人识别号' => 'taxpayer_no',
            '主要产品' => 'main_products', '实力规模' => 'strength_scale', '经营平台' => 'business_platform', '网址' => 'website',
            '文件夹' => 'folder_path', '供应商专属文件夹地址' => 'folder_path', '备注' => 'remark',
            '属性1' => 'attr1', '属性2' => 'attr2', '属性3' => 'attr3', '属性4' => 'attr4', '属性5' => 'attr5',
            '属性6' => 'attr6', '属性7' => 'attr7', '属性8' => 'attr8', '属性9' => 'attr9', '属性10' => 'attr10',
        ];
        return $map[$header] ?? '';
    }

    private function resolveSupplierTypeCode(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }
        foreach ((new SupplierRepository())->typeOptions() as $option) {
            if ($value === (string)$option['value'] || $value === (string)$option['label']) {
                return (string)$option['value'];
            }
        }
        return strtoupper($value);
    }

    private function modelClass(string $scene): string
    {
        return $scene === 'supplier' ? Supplier::class : Competitor::class;
    }

}
