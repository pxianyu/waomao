<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\model\BaseModel;
use app\service\ExcelService;
use app\service\Money;
use app\merchant\model\Product;
use app\merchant\model\ProductCategory;
use app\merchant\model\ProductFieldConfig;
use app\merchant\model\Unit;
use app\merchant\repository\product\ProductRepository;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\repository\support\DataScopeFilter;
use Illuminate\Database\UniqueConstraintViolationException;
use support\Db;
use Webman\Http\UploadFile;

final class ProductTransferService
{
    /** 一次导入允许处理的最大记录数。 */
    private const int IMPORT_LIMIT = 200;
    /** 一次导入允许处理的最大记录数。 */
    private const int IMAGE_IMPORT_LIMIT = 100;
    /** 批量编辑商品时允许更新的文本字段。 */
    private const array BULK_TEXT_FIELDS = [
        'spec_en',
        'hs_code',
        'attr1',
        'package_unit',
        'folder_path',
    ];
    /** 批量编辑商品时允许更新的数值字段。 */
    private const array BULK_NUMBER_FIELDS = [
        'purchase_price',
        'sales_price',
        'dealer_standard_price',
        'suggested_retail_price',
        'inner_qty',
        'volume_m3',
        'gross_weight',
        'net_weight',
    ];

    /** 商品批量请求与内部文本字段的映射。 */
    private const array SOURCE_BULK_TEXT_FIELDS = [
        'sku_no',
        'name_zh',
        'name_en',
        'spec_zh',
        'spec_en',
        'hs_code',
        'attr1',
    ];

    /** 商品批量请求与内部数值字段的映射。 */
    private const array SOURCE_BULK_NUMBER_FIELDS = [
        'purchase_price',
        'sales_price',
        'dealer_standard_price',
        'suggested_retail_price',
        'inner_qty',
        'length_cm',
        'width_cm',
        'height_cm',
        'volume_m3',
        'gross_weight',
        'net_weight',
    ];

    /** 商品文件导入允许写入的字段。 */
    private const array IMPORTABLE_FIELD_KEYS = [
        'folder_path',
        'product_no',
        'pic',
        'sku_no',
        'name_zh',
        'name_en',
        'category_name',
        'unit_name',
        'spec_zh',
        'spec_en',
        'hs_code',
        'purchase_price',
        'sales_price',
        'dealer_standard_price',
        'suggested_retail_price',
        'dealer_barcode',
        'dealer_min_quantity',
        'attr1',
        'attr2',
        'attr3',
        'attr4',
        'attr5',
        'attr6',
        'attr7',
        'attr8',
        'attr9',
        'attr10',
        'package_unit',
        'inner_qty',
        'length_cm',
        'width_cm',
        'height_cm',
        'volume_m3',
        'gross_weight',
        'net_weight',
    ];

    /** 导入商品时必须识别的字段。 */
    private const array REQUIRED_IMPORT_FIELD_KEYS = [
        'product_no',
        'name_zh',
        'dealer_standard_price',
    ];

    /** 商品导入文件表头到业务字段的映射。 */
    private const array IMPORT_HEADER_ALIASES = [
        'folder_path' => ['文件夹'],
        'product_no' => ['编号', '产品编号'],
        'pic' => ['图片地址', '产品图片'],
        'sku_no' => ['产品货号'],
        'name_zh' => ['产品名称(中文)'],
        'name_en' => ['产品名称(英文)'],
        'category_name' => ['产品类型'],
        'unit_name' => ['单位'],
        'spec_zh' => ['规格描述(中文)'],
        'spec_en' => ['规格描述(英文)'],
        'hs_code' => ['海关编码'],
        'purchase_price' => ['采购指导价', '采购指导价(RMB)'],
        'sales_price' => ['销售指导价', '销售指导价(USD)'],
        'dealer_standard_price' => ['经销商标准销售价(人民币)'],
        'suggested_retail_price' => ['建议零售价/指导价(人民币)'],
        'dealer_barcode' => ['订货商品条码'],
        'dealer_min_quantity' => ['经销商起订量'],
        'attr1' => ['属性1', '属性1(可自定义)'],
        'attr2' => ['属性2'],
        'attr3' => ['属性3'],
        'attr4' => ['属性4'],
        'attr5' => ['属性5'],
        'attr6' => ['属性6'],
        'attr7' => ['属性7'],
        'attr8' => ['属性8'],
        'attr9' => ['属性9'],
        'attr10' => ['属性10'],
        'package_unit' => ['包装单位'],
        'inner_qty' => ['内装数量'],
        'length_cm' => ['长(cm)'],
        'width_cm' => ['宽(cm)'],
        'height_cm' => ['高(cm)'],
        'volume_m3' => ['体积', '体积(m3)'],
        'gross_weight' => ['毛重', '毛重(kg)'],
        'net_weight' => ['净重', '净重(kg)'],
    ];

    public function importProducts(
        UploadFile $file,
        int $userId,
        string $mode = 'upsert',
        array $imageMap = [],
        ?array $allowedUserIds = null
    ): array
    {
        return $this->processProductImport($file, $userId, $mode, true, $imageMap, $allowedUserIds);
    }

    public function previewProducts(
        UploadFile $file,
        int $userId,
        string $mode = 'upsert',
        array $imageMap = [],
        ?array $allowedUserIds = null
    ): array
    {
        $result = $this->processProductImport($file, $userId, $mode, false, $imageMap, $allowedUserIds);
        $result['summary'] = [
            '预计新增' => $result['inserted'],
            '预计更新' => $result['updated'],
            '失败' => $result['failed_rows'],
        ];

        return $result;
    }

    private function processProductImport(
        UploadFile $file,
        int $userId,
        string $mode,
        bool $persist,
        array $imageMap,
        ?array $allowedUserIds
    ): array
    {
        $path = $this->storeCsv($file);
        $reader = fopen($path, 'rb');
        if ($reader === false) {
            throw new BusinessException('读取导入文件失败');
        }

        try {
            $headerMap = $this->importHeaderMap();
            $columns = array_map(fn (string $header): string => $this->normalizeHeader($header, $headerMap), fgetcsv($reader) ?: []);
            $inserted = 0;
            $updated = 0;
            $totalRows = 0;
            $failures = [];
            $plannedProductNos = [];
            $line = 1;
            while (($row = fgetcsv($reader)) !== false) {
                $line++;
                if (!$this->rowHasContent($row)) {
                    continue;
                }

                $totalRows++;
                $limit = $imageMap === [] ? self::IMPORT_LIMIT : self::IMAGE_IMPORT_LIMIT;
                if ($totalRows > $limit) {
                    $failures[] = ['line' => $line, 'field' => '', 'message' => "一次导入最多 {$limit} 条数据"];
                    break;
                }

                $payload = $this->buildPayload($columns, $row, $userId, $imageMap);
                if (($payload['name_zh'] ?? '') === '') {
                    $failures[] = ['line' => $line, 'field' => 'name_zh', 'message' => '产品名称不能为空'];
                    continue;
                }
                if (!Money::gt($payload['dealer_standard_price'], '0')) {
                    $failures[] = ['line' => $line, 'field' => 'dealer_standard_price', 'message' => '经销商标准销售价必须大于0'];
                    continue;
                }
                if (Money::cmp($payload['suggested_retail_price'], '0') < 0) {
                    $failures[] = ['line' => $line, 'field' => 'suggested_retail_price', 'message' => '建议零售价不能小于0'];
                    continue;
                }
                if (mb_strlen($payload['dealer_barcode'] ?? '') > 64) {
                    $failures[] = ['line' => $line, 'field' => 'dealer_barcode', 'message' => '订货条码最多 64 字'];
                    continue;
                }
                if (array_key_exists('dealer_min_quantity', $payload) && $payload['dealer_min_quantity'] === false) {
                    $failures[] = ['line' => $line, 'field' => 'dealer_min_quantity', 'message' => '起订量须为 1 至 999999 的整数'];
                    continue;
                }

                $productNo = (string)($payload['product_no'] ?? '');
                $existingId = $this->findExistingId($productNo);
                if ($existingId > 0 && $allowedUserIds !== null) {
                    $existing = Product::queryNotDeleted()->whereKey($existingId);
                    DataScopeFilter::apply($existing, $allowedUserIds, 'created_by');
                    if (!$existing->exists()) {
                        $failures[] = ['line' => $line, 'field' => 'product_no', 'message' => '产品编号已存在，不能更新此商品'];
                        continue;
                    }
                }
                $plannedKey = strtolower($productNo);
                $isPlannedUpdate = !$persist && $plannedKey !== '' && isset($plannedProductNos[$plannedKey]);
                if ($existingId === 0 && $this->hasDeletedProductNo($productNo)) {
                    $failures[] = ['line' => $line, 'field' => 'product_no', 'message' => '产品编号已存在'];
                    continue;
                }
                if ($existingId > 0 || $isPlannedUpdate) {
                    if ($persist) {
                        try {
                            Product::queryNotDeleted()->where('id', $existingId)->update($payload);
                        } catch (UniqueConstraintViolationException) {
                            $failures[] = ['line' => $line, 'field' => 'sku_no', 'message' => '同组 SKU 编码或规格描述重复'];
                            continue;
                        }
                    }
                    $updated++;
                    continue;
                }
                if ($mode === 'update_only') {
                    $failures[] = ['line' => $line, 'field' => 'product_no', 'message' => '产品编号不存在'];
                    continue;
                }

                if ((string)($payload['product_no'] ?? '') === '') {
                    $payload['product_no'] = 'P' . date('YmdHis') . random_int(10, 99);
                }
                if ($persist) {
                    Product::query()->create(TenantScopeFilter::fill($payload));
                } else {
                    $plannedProductNos[strtolower((string)$payload['product_no'])] = true;
                }
                $inserted++;
            }

            return [
                'total_rows' => $totalRows,
                'success_rows' => $inserted + $updated,
                'failed_rows' => count($failures),
                'failures' => $failures,
                'inserted' => $inserted,
                'updated' => $updated,
                'summary' => ['新增' => $inserted, '更新' => $updated],
            ];
        } finally {
            fclose($reader);
            @unlink($path);
        }
    }

    public function importTemplateContent(): string
    {
        return ExcelService::csv($this->importTemplateHeaders(), []);
    }

    public function exportCurrent(PaginationDTO $pageQuery, array $filters, bool $withImage, ?array $allowedUserIds): array
    {
        return $this->exportRows('product_current', $withImage, (new ProductRepository())->exportRows($filters, $pageQuery, $allowedUserIds));
    }
    public function exportAll(array $filters, bool $withImage, ?array $allowedUserIds): array
    {
        return $this->exportRows('product_all', $withImage, (new ProductRepository())->exportRows($filters, null, $allowedUserIds));
    }

    public function exportSelected(string $idsRaw, bool $withImage, ?array $allowedUserIds): array
    {
        return $this->exportRows('product_selected', $withImage, (new ProductRepository())->byIds($this->parseIds($idsRaw), $allowedUserIds));
    }

    public function bulkUpdateCategory(string $idsRaw, int $categoryId, ?array $allowedUserIds = null): int
    {
        if ($categoryId <= 0) {
            throw new BusinessException('请选择产品类型');
        }
        if (!ProductCategory::queryNotDeleted()->where('id', $categoryId)->exists()) {
            throw new BusinessException('产品类型不存在');
        }

        $query = Product::queryNotDeleted()->whereIn('id', $this->parseIds($idsRaw));
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        return $query->update([
            'category_id' => $categoryId,
            'updated_at' => BaseModel::nowString(),
        ]);
    }

    public function bulkUpdateContent(string $idsRaw, array $input, ?array $allowedUserIds = null): int
    {
        if (trim((string)($input['field_key'] ?? '')) !== '') {
            return $this->bulkUpdateSourceContent($idsRaw, $input, $allowedUserIds);
        }

        $payload = $this->buildBulkPayload($input);
        if ($payload === []) {
            throw new BusinessException('请至少填写一项要修改的内容');
        }

        $payload['updated_at'] = BaseModel::nowString();
        $query = Product::queryNotDeleted()->whereIn('id', $this->parseIds($idsRaw));
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        return $query->update($payload);
    }

    private function bulkUpdateSourceContent(string $idsRaw, array $input, ?array $allowedUserIds): int
    {
        $field = trim((string)($input['field_key'] ?? ''));
        $mode = trim((string)($input['mode'] ?? 'replace'));
        $content = (string)($input['content'] ?? '');
        $textField = in_array($field, self::SOURCE_BULK_TEXT_FIELDS, true);
        $numberField = in_array($field, self::SOURCE_BULK_NUMBER_FIELDS, true);
        if (!$textField && !$numberField) {
            throw new BusinessException('请选择要修改的产品内容');
        }
        if (!in_array($mode, ['prepend', 'append', 'replace'], true)) {
            throw new BusinessException('批量修改方式无效');
        }
        if ($numberField && $mode !== 'replace') {
            throw new BusinessException('数字字段只能完全替换');
        }
        if ($numberField && !is_numeric(trim($content))) {
            throw new BusinessException('数字字段请输入有效数字');
        }
        if ($field === 'dealer_standard_price' && !Money::gt($content, '0')) {
            throw new BusinessException('经销商标准销售价必须大于0');
        }
        if ($field === 'suggested_retail_price' && Money::cmp($content, '0') < 0) {
            throw new BusinessException('建议零售价不能小于0');
        }

        $unitCode = trim((string)($input['unit_code'] ?? ''));
        $packageUnit = trim((string)($input['package_unit'] ?? ''));
        $query = Product::queryNotDeleted()->whereIn('id', $this->parseIds($idsRaw));
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        $rows = $query
            ->orderBy('id')
            ->get(['id', $field]);
        $changes = [];
        foreach ($rows as $row) {
            $current = (string)($row->{$field} ?? '');
            $value = match ($mode) {
                'prepend' => $content . $current,
                'append' => $current . $content,
                default => $content,
            };
            $payload = [
                $field => $numberField
                    ? (str_contains(trim($value), '.') ? (float)$value : (int)$value)
                    : $value,
                'updated_at' => BaseModel::nowString(),
            ];
            if ($field === 'spec_en') {
                $payload['spec'] = $value;
            }
            if ($field === 'purchase_price') {
                $payload['purchase_price'] = Money::format($value);
                $payload['reference_price'] = $payload['purchase_price'];
            }
            if ($field === 'sales_price') {
                $payload['sales_price'] = Money::format($value);
            }
            if ($field === 'dealer_standard_price' || $field === 'suggested_retail_price') {
                $payload[$field] = Money::format($value);
            }
            if ($unitCode !== '') {
                $payload['unit_code'] = $unitCode;
            }
            if ($packageUnit !== '') {
                $payload['package_unit'] = $packageUnit;
            }
            $changes[(int)$row->id] = $payload;
        }

        try {
            // 一条规格与同组冲突时撤销此次批量修改的其他行。
            return Db::transaction(static function () use ($changes, $allowedUserIds): int {
                $updated = 0;
                foreach ($changes as $id => $payload) {
                    $query = Product::queryNotDeleted()->whereKey($id);
                    DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
                    $updated += $query->update($payload);
                }
                return $updated;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('同组 SKU 编码或规格描述重复，批量修改未保存', 409);
        }
    }

    public function categoryOptions(): array
    {
        return ProductCategory::queryNotDeleted()->orderBy('name')->get(['id', 'name'])->map(
            static fn (ProductCategory $item): array => ['value' => $item->id, 'label' => (string)$item->name]
        )->all();
    }

    public function unitOptions(): array
    {
        return Unit::queryNotDeleted()->orderBy('unit_name')->get(['unit_code', 'unit_name'])->map(
            static fn (Unit $item): array => ['value' => (string)$item->unit_code, 'label' => (string)$item->unit_name]
        )->all();
    }

    private function buildPayload(array $columns, array $row, int $userId, array $imageMap): array
    {
        $data = [];
        foreach ($columns as $index => $column) {
            if ($column !== '') {
                $data[$column] = trim((string)($row[$index] ?? ''));
            }
        }

        $now = BaseModel::nowString();
        $payload = [
            'product_no' => trim((string)($data['product_no'] ?? '')),
            'sku_no' => trim((string)($data['sku_no'] ?? '')),
            'category_id' => $this->resolveCategoryId((string)($data['category_name'] ?? '')),
            'name_zh' => trim((string)($data['name_zh'] ?? '')),
            'name_en' => trim((string)($data['name_en'] ?? '')),
            'unit_code' => $this->resolveUnitCode((string)($data['unit_name'] ?? '')),
            'spec_zh' => trim((string)($data['spec_zh'] ?? '')),
            'spec_en' => trim((string)($data['spec_en'] ?? '')),
            'spec' => trim((string)($data['spec_en'] ?? '')),
            'hs_code' => trim((string)($data['hs_code'] ?? '')),
            'purchase_price' => Money::format((string)($data['purchase_price'] ?? '0')),
            'sales_price' => Money::format((string)($data['sales_price'] ?? '0')),
            'dealer_standard_price' => Money::format((string)($data['dealer_standard_price'] ?? '0')),
            'suggested_retail_price' => Money::format((string)($data['suggested_retail_price'] ?? '0')),
            'reference_price' => Money::format((string)($data['purchase_price'] ?? '0')),
            'package_unit' => trim((string)($data['package_unit'] ?? '')),
            'inner_qty' => (int)($data['inner_qty'] ?? 0),
            'length_cm' => (float)($data['length_cm'] ?? 0),
            'width_cm' => (float)($data['width_cm'] ?? 0),
            'height_cm' => (float)($data['height_cm'] ?? 0),
            'volume_m3' => (float)($data['volume_m3'] ?? 0),
            'gross_weight' => (float)($data['gross_weight'] ?? 0),
            'net_weight' => (float)($data['net_weight'] ?? 0),
            'folder_path' => trim((string)($data['folder_path'] ?? '')),
            'pic' => $this->resolveImportedImage((string)($data['pic'] ?? ''), $imageMap),
            'currency_code' => 'CNY',
            'updated_by' => $userId > 0 ? $userId : null,
            'updated_at' => $now,
            'created_by' => $userId > 0 ? $userId : null,
            'created_at' => $now,
        ];

        foreach (range(1, 10) as $index) {
            $fieldKey = 'attr' . $index;
            $payload[$fieldKey] = trim((string)($data[$fieldKey] ?? ''));
        }
        if (array_key_exists('dealer_barcode', $data)) {
            $payload['dealer_barcode'] = $data['dealer_barcode'];
        }
        if (($data['dealer_min_quantity'] ?? '') !== '') {
            $payload['dealer_min_quantity'] = filter_var($data['dealer_min_quantity'], FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 999999]]);
        }

        return $payload;
    }

    private function resolveImportedImage(string $value, array $imageMap): string
    {
        $value = trim($value);
        if ($value === '' || $imageMap === []) {
            return $value;
        }

        $filename = strtolower(basename(str_replace('\\', '/', $value)));
        return trim((string)($imageMap[$filename] ?? $value));
    }

    private function buildBulkPayload(array $input): array
    {
        $payload = [];
        $categoryId = (int)($input['category_id'] ?? 0);
        if ($categoryId > 0) {
            $payload['category_id'] = $categoryId;
        }

        $unitCode = trim((string)($input['unit_code'] ?? ''));
        if ($unitCode !== '') {
            $payload['unit_code'] = $unitCode;
        }

        foreach (self::BULK_TEXT_FIELDS as $field) {
            $value = trim((string)($input[$field] ?? ''));
            if ($value !== '') {
                $payload[$field] = $value;
            }
        }

        foreach (self::BULK_NUMBER_FIELDS as $field) {
            $value = trim((string)($input[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($field === 'dealer_standard_price' && !Money::gt($value, '0')) {
                throw new BusinessException('经销商标准销售价必须大于0');
            }
            if ($field === 'suggested_retail_price' && Money::cmp($value, '0') < 0) {
                throw new BusinessException('建议零售价不能小于0');
            }
            if (in_array($field, ['purchase_price', 'sales_price', 'dealer_standard_price', 'suggested_retail_price'], true)) {
                $payload[$field] = Money::format($value);
                continue;
            }

            $payload[$field] = str_contains($value, '.') ? (float)$value : (int)$value;
        }

        if (isset($payload['purchase_price'])) {
            $payload['reference_price'] = $payload['purchase_price'];
        }
        return $payload;
    }

    private function exportRows(string $prefix, bool $withImage, array $items): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        $dir = public_path('exports/product_transfer/tenant_' . $tenantId);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导出目录创建失败');
        }

        $filename = $prefix . '_' . date('YmdHis') . '_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT) . '.csv';
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        $headers = ['编号', '供应商', '产品货号', '产品名称(中文)', '产品名称(英文)', '产品类型', '单位', '规格描述(英文)', '海关编码', '采购指导价(RMB)', '销售指导价(USD)', '经销商标准销售价(人民币)', '建议零售价/指导价(人民币)', '订货商品条码', '经销商起订量', '属性1(可自定义)', '包装单位', '内装数量', '体积(m3)', '毛重(kg)', '净重(kg)', '文件夹', '更新人', '更新时间'];
        $keys = ['product_no', 'product_info', 'sku_no', 'name_zh', 'name_en', 'category_name', 'unit_name', 'spec_en', 'hs_code', 'purchase_price', 'sales_price', 'dealer_standard_price', 'suggested_retail_price', 'dealer_barcode', 'dealer_min_quantity', 'attr1', 'package_unit', 'inner_qty', 'volume_m3', 'gross_weight', 'net_weight', 'folder_path', 'updated_by_name', 'updated_at'];
        if ($withImage) {
            $headers[] = '图片地址';
            $keys[] = 'pic_url';
        }

        $rows = array_map(
            static fn (array $row): array => array_map(static fn (string $key): string => (string)($row[$key] ?? ''), $keys),
            $items
        );
        ExcelService::csv($headers, $rows, $path);

        return [
            'file_name' => $filename,
            'file_path' => $path,
            'download_url' => '/exports/product_transfer/tenant_' . $tenantId . '/' . $filename,
        ];
    }

    private function rowHasContent(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string)$value) !== '') {
                return true;
            }
        }

        return false;
    }

    private function storeCsv(UploadFile $file): string
    {
        if (!$file->isValid() || strtolower((string)$file->getUploadExtension()) !== 'csv') {
            throw new BusinessException('请上传有效的 CSV 文件');
        }

        $dir = runtime_path('imports/product_transfer');
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导入目录创建失败');
        }

        $path = $dir . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.csv';
        $file->move($path);
        return $path;
    }

    private function normalizeHeader(string $header, array $map): string
    {
        $key = ltrim(trim($header), "\xEF\xBB\xBF");
        return $map[$key] ?? '';
    }

    private function importHeaderMap(): array
    {
        $map = [];
        foreach (self::IMPORT_HEADER_ALIASES as $fieldKey => $aliases) {
            foreach ($aliases as $alias) {
                $map[$alias] = $fieldKey;
            }
        }

        ProductFieldConfig::queryOrdered()
            ->whereIn('field_key', self::IMPORTABLE_FIELD_KEYS)
            ->get(['field_key', 'field_label_zh', 'field_label_en'])
            ->each(static function (ProductFieldConfig $config) use (&$map): void {
                $fieldKey = (string)$config->field_key;
                $zh = trim((string)$config->field_label_zh);
                $en = trim((string)$config->field_label_en);
                if ($zh !== '' && !isset($map[$zh])) {
                    $map[$zh] = $fieldKey;
                }
                if ($en !== '' && !isset($map[$en])) {
                    $map[$en] = $fieldKey;
                }
            });

        return $map;
    }

    private function importTemplateHeaders(): array
    {
        $headers = [];
        $labels = [];
        $enabledKeys = [];
        ProductFieldConfig::queryOrdered()
            ->whereIn('field_key', self::IMPORTABLE_FIELD_KEYS)
            ->get(['field_key', 'field_label_zh', 'enabled'])
            ->each(static function (ProductFieldConfig $config) use (&$labels, &$enabledKeys): void {
                $fieldKey = (string)$config->field_key;
                $label = trim((string)$config->field_label_zh);
                if ($label !== '') {
                    $labels[$fieldKey] = $label;
                }
                if ((int)$config->enabled > 0) {
                    $enabledKeys[] = $fieldKey;
                }
            });

        $fieldKeys = [];
        foreach (array_merge(self::REQUIRED_IMPORT_FIELD_KEYS, $enabledKeys) as $fieldKey) {
            if (!in_array($fieldKey, $fieldKeys, true)) {
                $fieldKeys[] = $fieldKey;
            }
        }

        $usedHeaders = [];
        foreach ($fieldKeys as $fieldKey) {
            $header = $this->importLabel($fieldKey, $labels, $usedHeaders);
            $headers[] = $header;
            $usedHeaders[$header] = true;
        }

        return $headers !== [] ? $headers : $this->defaultImportHeaders();
    }

    private function importLabel(string $fieldKey, array $labels, array $usedHeaders): string
    {
        $label = trim((string)($labels[$fieldKey] ?? ''));
        if ($label !== '' && !isset($usedHeaders[$label]) && !$this->isImportHeaderReservedByAnotherField($label, $fieldKey)) {
            return $label;
        }

        foreach (self::IMPORT_HEADER_ALIASES[$fieldKey] ?? [] as $alias) {
            if (!isset($usedHeaders[$alias])) {
                return $alias;
            }
        }

        return $fieldKey;
    }

    private function isImportHeaderReservedByAnotherField(string $label, string $fieldKey): bool
    {
        foreach (self::IMPORT_HEADER_ALIASES as $aliasFieldKey => $aliases) {
            if ($aliasFieldKey !== $fieldKey && in_array($label, $aliases, true)) {
                return true;
            }
        }

        return false;
    }

    private function defaultImportHeaders(): array
    {
        return [
            '编号',
            '产品货号',
            '产品名称(中文)',
            '产品名称(英文)',
            '产品类型',
            '单位',
            '规格描述(中文)',
            '规格描述(英文)',
            '海关编码',
            '采购指导价(RMB)',
            '销售指导价(USD)',
            '经销商标准销售价(人民币)',
            '建议零售价/指导价(人民币)',
            '属性1(可自定义)',
            '包装单位',
            '内装数量',
            '长(cm)',
            '宽(cm)',
            '高(cm)',
            '体积(m3)',
            '毛重(kg)',
            '净重(kg)',
            '文件夹',
            '产品图片',
        ];
    }

    private function parseIds(string $idsRaw): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $idsRaw)), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            throw new BusinessException('请先勾选记录');
        }
        if (Product::queryNotDeleted()->whereIn('id', $ids)->count() !== count($ids)) {
            throw new BusinessException('产品不存在');
        }

        return $ids;
    }

    private function findExistingId(string $productNo): int
    {
        if ($productNo === '') {
            return 0;
        }
        return (int)(Product::queryNotDeleted()->where('product_no', $productNo)->value('id') ?? 0);
    }

    private function hasDeletedProductNo(string $productNo): bool
    {
        if ($productNo === '') {
            return false;
        }

        return Product::query()
            ->where('product_no', $productNo)
            ->whereNotNull('deleted_at')
            ->exists();
    }

    private function resolveCategoryId(string $name): ?int
    {
        if ($name === '') {
            return null;
        }
        $id = (int)(ProductCategory::queryNotDeleted()->where('name', $name)->value('id') ?? 0);
        return $id > 0 ? $id : null;
    }

    private function resolveUnitCode(string $name): string
    {
        if ($name === '') {
            return '';
        }
        return (string)(Unit::queryNotDeleted()->where('unit_name', $name)->value('unit_code') ?? '');
    }

}
