<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\model\BaseModel;
use Carbon\Carbon;
use DOMDocument;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\ProductCategory;
use app\merchant\model\Unit;
use app\merchant\repository\crm\DictRepository;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\crm\QuotationImportRegistry;
use support\Db;
use Webman\Http\UploadFile;

final class QuotationImportService
{
    /** 一次导入允许处理的最大记录数。 */
    private const int MAX_IMPORT_ROWS = 100;

    public function uploadImages(array $files): array
    {
        if ($files === []) {
            throw new BusinessException('请先选择图片');
        }

        $uploaded = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadFile || !$file->isValid()) {
                continue;
            }
            $extension = strtolower((string)$file->getUploadExtension());
            if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                throw new BusinessException('仅支持 jpg/jpeg/png/gif/webp 图片');
            }

            $datePath = Carbon::now()->format('Ymd');
            $relativePath = 'data/imgs/' . $datePath . '/' . bin2hex(random_bytes(12)) . '.' . $extension;
            $fullPath = public_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $directory = dirname($fullPath);
            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new BusinessException('图片目录创建失败');
            }

            $file->move($fullPath);
            $basename = pathinfo((string)$file->getUploadName(), PATHINFO_FILENAME);
            $uploaded[] = [
                'name' => $basename,
                'path' => '/' . $relativePath,
                'preview_url' => '/' . $relativePath,
            ];
        }

        if ($uploaded === []) {
            throw new BusinessException('未找到可上传的图片');
        }

        return [
            'uploaded' => $uploaded,
            'image_map' => $this->imageMap($uploaded),
        ];
    }

    public function template(string $mode): array
    {
        $meta = QuotationImportRegistry::mode($mode);
        $headers = $this->headersForMode($mode);
        $samples = $this->sampleRows($mode);
        $rows = [];
        $rows[] = '<tr>' . implode('', array_map(fn (string $header): string => '<th>' . $this->esc($header) . '</th>', $headers)) . '</tr>';
        foreach ($samples as $sample) {
            $rows[] = '<tr>' . implode('', array_map(fn (string $header): string => '<td>' . $this->esc((string)($sample[$header] ?? '')) . '</td>', $headers)) . '</tr>';
        }

        $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40"><head>'
            . '<meta charset="UTF-8"><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />'
            . '<style>table,th,td{border:1px solid #666;border-collapse:collapse;padding:6px;}th{background:#eaf4ff;}body{font-family:Arial,sans-serif;}</style>'
            . '</head><body><table>' . implode('', $rows) . '</table></body></html>';

        return [
            'file_name' => (string)($meta['template_name'] ?? 'quotation-import-template.xls'),
            'content' => $html,
        ];
    }

    public function import(
        string $mode,
        UploadFile $file,
        array $imageMap,
        int $currentUserId,
        ?array $allowedUserIds = null
    ): array
    {
        $rows = $this->readRows($file);
        if (count($rows) < 2) {
            return $this->quotationImportFailureResult($rows, new BusinessException('导入文件没有可用数据'));
        }

        try {
            return Db::transaction(function () use ($mode, $rows, $imageMap, $currentUserId, $allowedUserIds): array {
                $documents = $this->parseDocuments(
                    $mode,
                    $rows,
                    $this->normalizeImageMap($imageMap),
                    $currentUserId,
                    $allowedUserIds
                );
                $quotationIds = [];
                $quotationNos = [];
                $createdProducts = 0;
                $itemCount = 0;

                foreach ($documents as $document) {
                    $result = (new TradeDocumentOwnedService())->createQuotation($document['payload'], $currentUserId);
                    $quotationIds[] = (int)($result['id'] ?? 0);
                    $quotationNos[] = (string)($result['quotation_no'] ?? '');
                    $createdProducts += (int)($document['created_products'] ?? 0);
                    $itemCount += count((array)($document['payload']['items'] ?? []));
                }

                return [
                    'total_rows' => $itemCount,
                    'success_rows' => $itemCount,
                    'failed_rows' => 0,
                    'failures' => [],
                    'created_quotations' => count($quotationIds),
                    'created_products' => $createdProducts,
                    'created_items' => $itemCount,
                    'quotation_ids' => $quotationIds,
                    'quotation_nos' => array_values(array_filter($quotationNos, static fn (string $value): bool => $value !== '')),
                    'summary' => ['报价单' => count($quotationIds), '产品明细' => $itemCount, '新产品' => $createdProducts],
                ];
            });
        } catch (BusinessException $exception) {
            return $this->quotationImportFailureResult($rows, $exception);
        }
    }

    public function preview(
        string $mode,
        UploadFile $file,
        array $imageMap,
        int $currentUserId,
        ?array $allowedUserIds = null
    ): array
    {
        $rows = $this->readRows($file);
        if (count($rows) < 2) {
            return $this->quotationImportFailureResult($rows, new BusinessException('导入文件没有可用数据'));
        }

        try {
            $documents = $this->parseDocuments(
                $mode,
                $rows,
                $this->normalizeImageMap($imageMap),
                $currentUserId,
                $allowedUserIds,
                false
            );
        } catch (BusinessException $exception) {
            return $this->quotationImportFailureResult($rows, $exception);
        }

        $itemCount = 0;
        $createdProducts = 0;
        $previewDocuments = [];
        foreach ($documents as $index => $document) {
            $payload = (array)($document['payload'] ?? []);
            $items = (array)($payload['items'] ?? []);
            $itemCount += count($items);
            $createdProducts += (int)($document['created_products'] ?? 0);
            $previewDocuments[] = [
                'index' => $index + 1,
                'customer_id' => (int)($payload['customer_id'] ?? 0),
                'quote_date' => (string)($payload['quote_date'] ?? ''),
                'valid_until' => (string)($payload['valid_until'] ?? ''),
                'currency_code' => (string)($payload['currency_code'] ?? ''),
                'items_count' => count($items),
                'created_products' => (int)($document['created_products'] ?? 0),
            ];
        }

        return [
            'total_rows' => $itemCount,
            'success_rows' => $itemCount,
            'failed_rows' => 0,
            'failures' => [],
            'created_quotations' => 0,
            'created_products' => $createdProducts,
            'would_create_products' => $createdProducts,
            'created_items' => $itemCount,
            'quotation_ids' => [],
            'quotation_nos' => [],
            'preview_documents' => $previewDocuments,
            'summary' => ['待创建报价单' => count($documents), '产品明细' => $itemCount, '预计新增产品' => $createdProducts],
        ];
    }

    public function quotationImportFailureResult(array $rows, BusinessException $exception): array
    {
        $message = $exception->getMessage();
        array_shift($rows);
        $totalRows = 0;
        foreach ($rows as $row) {
            foreach ((array)$row as $cell) {
                if (trim((string)$cell) !== '') {
                    $totalRows++;
                    break;
                }
            }
        }

        $lineNo = 0;
        if (preg_match('/第(\d+)行/u', $message, $matches) === 1) {
            $lineNo = (int)$matches[1];
        }

        return [
            'total_rows' => $totalRows,
            'success_rows' => 0,
            'failed_rows' => 1,
            'failures' => [[
                'line' => $lineNo,
                'field' => '',
                'message' => $message,
            ]],
            'created_quotations' => 0,
            'created_products' => 0,
            'created_items' => 0,
            'quotation_ids' => [],
            'quotation_nos' => [],
            'summary' => ['报价单' => 0, '产品明细' => 0, '新产品' => 0, '失败' => 1],
        ];
    }

    private function parseDocuments(
        string $mode,
        array $rows,
        array $imageMap,
        int $currentUserId,
        ?array $allowedUserIds,
        bool $persistNewProducts = true
    ): array
    {
        $headerRow = array_shift($rows);
        $columns = array_map([$this, 'normalizeHeader'], $headerRow ?? []);
        $documents = [];
        $currentDocument = null;
        $dataLineCount = 0;

        foreach ($rows as $offset => $row) {
            $lineNo = $offset + 2;
            $record = $this->record($columns, $row);
            if ($record === []) {
                continue;
            }

            $dataLineCount++;
            if ($dataLineCount > self::MAX_IMPORT_ROWS) {
                throw new BusinessException('导入失败，超出最大导入数量');
            }

            if ($this->hasDocumentFields($record)) {
                if ($currentDocument !== null) {
                    $documents[] = $currentDocument;
                }
                $currentDocument = $this->newDocumentState($record, $lineNo, $allowedUserIds);
            }

            if ($currentDocument === null) {
                throw new BusinessException('请检查第' . $lineNo . '行数据，缺少报价单主信息');
            }

            $item = $this->buildItem($mode, $record, $imageMap, $currentUserId, $lineNo, $allowedUserIds, $persistNewProducts);
            $dedupeKey = (string)($item['dedupe_key'] ?? (string)($item['product_id'] ?? ''));
            if (isset($currentDocument['seen_products'][$dedupeKey])) {
                $duplicateText = $mode === QuotationImportRegistry::MODE_SKU_NO ? '产品货号' : '产品';
                throw new BusinessException('请检查第' . $lineNo . '行数据，当前报价单内存在重复' . $duplicateText);
            }

            $currentDocument['seen_products'][$dedupeKey] = true;
            $currentDocument['payload']['items'][] = $item['item'];
            $currentDocument['created_products'] += $item['created_product'] ? 1 : 0;
        }

        if ($currentDocument !== null) {
            $documents[] = $currentDocument;
        }

        if ($documents === []) {
            throw new BusinessException('导入文件没有可用数据');
        }

        return $documents;
    }

    private function newDocumentState(array $record, int $lineNo, ?array $allowedUserIds): array
    {
        $customerNo = trim((string)($record['customer_no'] ?? ''));
        if ($customerNo === '') {
            throw new BusinessException('请检查第' . $lineNo . '行数据，客户编号不能为空');
        }

        $customer = $this->customerByNo($customerNo, $allowedUserIds);
        $quoteDate = $this->normalizedDate((string)($record['quote_date'] ?? ''), Carbon::now()->format('Y-m-d'), $lineNo, '报价日期');
        $validUntil = $this->normalizedDate((string)($record['valid_until'] ?? ''), $quoteDate, $lineNo, '有效日期');

        return [
            'payload' => [
                'customer_id' => (int)$customer['id'],
                'quote_date' => $quoteDate,
                'valid_until' => $validUntil,
                'currency_code' => $this->resolveDictValue('CURRENCY', (string)($record['currency_code'] ?? '')),
                'exchange_rate' => $this->decimal((string)($record['exchange_rate'] ?? '1'), 1.0, $lineNo, '汇率'),
                'trade_term_code' => $this->resolveDictValue('TRADE_TERM', (string)($record['trade_term_code'] ?? '')),
                'receipt_method_code' => $this->resolveDictValue('RECEIPT_METHOD', (string)($record['receipt_method_code'] ?? '')),
                'loading_port_code' => $this->resolveDictValue('LOADING_PORT', (string)($record['loading_port_code'] ?? '')),
                'destination_port_code' => $this->resolveDictValue('DESTINATION_PORT', (string)($record['destination_port_code'] ?? '')),
                'other_fee_amount' => $this->decimal((string)($record['other_fee_amount'] ?? '0'), 0.0, $lineNo, '其他费用'),
                'discount_amount' => $this->decimal((string)($record['discount_amount'] ?? '0'), 0.0, $lineNo, '优惠金额'),
                'shuxing1' => trim((string)($record['shuxing1'] ?? '')),
                'remark' => trim((string)($record['remark'] ?? '')),
                'folder_path' => trim((string)($record['folder_path'] ?? '')) !== ''
                    ? trim((string)$record['folder_path'])
                    : (string)($customer['folder_path'] ?? ''),
                'items' => [],
            ],
            'seen_products' => [],
            'created_products' => 0,
        ];
    }

    private function buildItem(
        string $mode,
        array $record,
        array $imageMap,
        int $currentUserId,
        int $lineNo,
        ?array $allowedUserIds,
        bool $persistNewProducts
    ): array
    {
        $resolved = match ($mode) {
            QuotationImportRegistry::MODE_PRODUCT_NO => $this->productByNo($record, $lineNo, $allowedUserIds),
            QuotationImportRegistry::MODE_SKU_NO => $this->productBySku($record, $lineNo, $allowedUserIds),
            default => $this->createOrResolveNewProduct($record, $imageMap, $currentUserId, $lineNo, $allowedUserIds, $persistNewProducts),
        };

        $product = $resolved['product'];
        $quantity = $this->decimal((string)($record['quantity'] ?? '1'), 1.0, $lineNo, '产品数量');
        if ($quantity <= 0) {
            throw new BusinessException('请检查第' . $lineNo . '行数据，产品数量必须大于 0');
        }

        $defaultPrice = (float)($product['sales_price'] ?? 0);
        $unitPrice = $this->decimal((string)($record['unit_price'] ?? ''), $defaultPrice, $lineNo, '产品单价');

        return [
            'product_id' => (int)($product['id'] ?? 0),
            'created_product' => (bool)($resolved['created_product'] ?? false),
            'dedupe_key' => (string)($resolved['dedupe_key'] ?? ('product:' . (string)($product['id'] ?? 0))),
            'item' => [
                'product_id' => (int)($product['id'] ?? 0),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'remark' => trim((string)($record['item_remark'] ?? '')),
            ],
        ];
    }

    private function createOrResolveNewProduct(
        array $record,
        array $imageMap,
        int $currentUserId,
        int $lineNo,
        ?array $allowedUserIds,
        bool $persistNewProducts
    ): array
    {
        $productNo = trim((string)($record['product_no'] ?? ''));
        $skuNo = trim((string)($record['sku_no'] ?? ''));

        if ($productNo !== '') {
            $existing = $this->visibleProductByColumn('product_no', $productNo, $allowedUserIds);
            if ($existing !== null) {
                return $this->existingProductResult($existing);
            }
            if (Product::queryNotDeleted()->where('product_no', $productNo)->exists()) {
                throw new BusinessException('请检查第' . $lineNo . '行数据，产品编号不可用');
            }
        }

        if ($skuNo !== '') {
            $existing = $this->visibleProductByColumn('sku_no', $skuNo, $allowedUserIds);
            if ($existing !== null) {
                return $this->existingProductResult($existing);
            }
            if (Product::queryNotDeleted()->where('sku_no', $skuNo)->exists()) {
                throw new BusinessException('请检查第' . $lineNo . '行数据，产品货号不可用');
            }
        }

        $nameZh = trim((string)($record['name_zh'] ?? ''));
        if ($nameZh === '') {
            throw new BusinessException('请检查第' . $lineNo . '行数据，产品名称(中文)不能为空');
        }

        $imageName = trim((string)($record['image_name'] ?? ''));
        $imagePath = '';
        if ($imageName !== '') {
            $lookup = mb_strtolower($imageName);
            $imagePath = (string)($imageMap[$lookup] ?? '');
            if ($imagePath === '') {
                throw new BusinessException('请检查第' . $lineNo . '行数据，未找到对应的图片名称');
            }
        }

        $productPayload = [
            'product_no' => $productNo !== '' ? $this->ensureUniqueProductNo($productNo) : $this->nextProductNo(),
            'sku_no' => $skuNo,
            'category_id' => $this->categoryId((string)($record['category_name'] ?? '')),
            'name_zh' => $nameZh,
            'name_en' => trim((string)($record['name_en'] ?? '')),
            'unit_code' => $this->unitCode((string)($record['unit_name'] ?? '')),
            'spec' => trim((string)($record['spec_en'] ?? '')),
            'spec_en' => trim((string)($record['spec_en'] ?? '')),
            'hs_code' => trim((string)($record['hs_code'] ?? '')),
            'reference_price' => $this->decimal((string)($record['unit_price'] ?? '0'), 0.0, $lineNo, '产品单价'),
            'sales_price' => $this->decimal((string)($record['unit_price'] ?? '0'), 0.0, $lineNo, '产品单价'),
            'purchase_price' => 0,
            'currency_code' => 'USD',
            'status' => 1,
            'pic' => $imagePath,
            'package_unit' => trim((string)($record['package_unit'] ?? '')),
            'inner_qty' => (int)$this->decimal((string)($record['inner_qty'] ?? '0'), 0.0, $lineNo, '内装数量'),
            'volume_m3' => $this->decimal((string)($record['volume_m3'] ?? '0'), 0.0, $lineNo, '体积(m3)'),
            'gross_weight' => $this->decimal((string)($record['gross_weight'] ?? '0'), 0.0, $lineNo, '毛重(kg)'),
            'net_weight' => $this->decimal((string)($record['net_weight'] ?? '0'), 0.0, $lineNo, '净重(kg)'),
            'folder_path' => trim((string)($record['product_folder_path'] ?? '')),
            'attr1' => trim((string)($record['product_attr1'] ?? '')),
            'created_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'created_at' => BaseModel::nowString(),
            'updated_at' => BaseModel::nowString(),
        ];

        if (!$persistNewProducts) {
            return [
                'product' => array_merge(['id' => -$lineNo], $productPayload),
                'created_product' => true,
                'dedupe_key' => $this->newProductDedupeKey($productNo, $skuNo, $nameZh, $lineNo),
            ];
        }

        $product = Product::query()->create(TenantScopeFilter::fill($productPayload));

        return ['product' => $product->toArray(), 'created_product' => true, 'dedupe_key' => 'product:' . (string)$product->id];
    }

    private function productByNo(array $record, int $lineNo, ?array $allowedUserIds): array
    {
        $productNo = trim((string)($record['product_no'] ?? ''));
        if ($productNo === '') {
            throw new BusinessException('请检查第' . $lineNo . '行数据，产品编号不能为空');
        }

        $product = $this->visibleProductByColumn('product_no', $productNo, $allowedUserIds);
        if ($product === null) {
            throw new BusinessException('请检查第' . $lineNo . '行数据，产品编号不存在');
        }

        return $this->existingProductResult($product);
    }

    private function productBySku(array $record, int $lineNo, ?array $allowedUserIds): array
    {
        $skuNo = trim((string)($record['sku_no'] ?? ''));
        if ($skuNo === '') {
            throw new BusinessException('请检查第' . $lineNo . '行数据，产品货号不能为空');
        }

        $product = $this->visibleProductByColumn('sku_no', $skuNo, $allowedUserIds);
        if ($product === null) {
            throw new BusinessException('请检查第' . $lineNo . '行数据，产品货号不存在');
        }

        return $this->existingProductResult($product);
    }

    private function existingProductResult(Product $product): array
    {
        return ['product' => $product->toArray(), 'created_product' => false, 'dedupe_key' => 'product:' . (string)$product->id];
    }

    private function newProductDedupeKey(string $productNo, string $skuNo, string $nameZh, int $lineNo): string
    {
        if ($productNo !== '') {
            return 'new_product_no:' . mb_strtolower($productNo);
        }
        if ($skuNo !== '') {
            return 'new_sku_no:' . mb_strtolower($skuNo);
        }
        return 'new_line:' . (string)$lineNo;
    }

    private function customerByNo(string $customerNo, ?array $allowedUserIds): array
    {
        $query = Customer::queryNotDeleted()->where('customer_no', $customerNo);
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $customer = $query->first(['id', 'customer_no', 'folder_path', 'owner_user_id']);
        if ($customer === null) {
            throw new BusinessException('客户编号填写错误，无此客户');
        }
        return $customer->toArray();
    }

    private function visibleProductByColumn(string $column, string $value, ?array $allowedUserIds): ?Product
    {
        $query = Product::queryNotDeleted()->where($column, $value);
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');

        return $query->first();
    }

    private function categoryId(string $raw): ?int
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        $query = ProductCategory::query();
        if (ctype_digit($value)) {
            $model = $query->where('id', (int)$value)->first(['id']);
            return $model === null ? null : (int)$model->id;
        }

        $model = $query->where('name', $value)->first(['id']);
        return $model === null ? null : (int)$model->id;
    }

    private function unitCode(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $model = Unit::queryNotDeleted()
            ->where(static function ($query) use ($value): void {
                $query->where('unit_code', $value)->orWhere('unit_name', $value);
            })
            ->first(['unit_code']);
        return $model === null ? $value : (string)$model->unit_code;
    }

    private function resolveDictValue(string $dictCode, string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $dictRepository = new DictRepository();
        foreach ($dictRepository->itemsByCode($dictCode) as $item) {
            if ($value === (string)($item['item_value'] ?? '') || $value === (string)($item['item_label'] ?? '')) {
                return (string)($item['item_value'] ?? '');
            }
        }

        return $value;
    }

    private function normalizedDate(string $raw, string $default, int $lineNo, string $label): string
    {
        $value = trim($raw);
        if ($value === '') {
            return $default;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            throw new BusinessException('请检查第' . $lineNo . '行数据，' . $label . '格式不正确');
        }
    }

    private function decimal(string $raw, float $default, int $lineNo, string $label): float
    {
        $value = trim($raw);
        if ($value === '') {
            return $default;
        }

        if (!is_numeric($value)) {
            throw new BusinessException('请检查第' . $lineNo . '行数据，' . $label . '格式不正确');
        }

        return (float)$value;
    }

    private function record(array $columns, array $row): array
    {
        $data = [];
        foreach ($columns as $index => $column) {
            if ($column === '') {
                continue;
            }
            $data[$column] = trim((string)($row[$index] ?? ''));
        }

        return array_filter($data, static fn (string $value): bool => $value !== '');
    }

    private function hasDocumentFields(array $record): bool
    {
        foreach (['customer_no', 'quote_date', 'valid_until', 'currency_code', 'exchange_rate', 'trade_term_code', 'receipt_method_code', 'loading_port_code', 'destination_port_code', 'other_fee_amount', 'discount_amount', 'shuxing1', 'remark', 'folder_path'] as $field) {
            if (trim((string)($record[$field] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private function headersForMode(string $mode): array
    {
        $common = ['客户编号', '报价日期', '有效日期', '币种', '汇率', '价格条款', '收汇方式', '装运港口', '目的港口', '其他费用', '优惠金额', '自定义属性1', '报价备注', '专属文件夹地址'];
        if ($mode === QuotationImportRegistry::MODE_PRODUCT_NO) {
            return array_merge($common, ['产品编号', '产品单价', '产品数量', '产品备注']);
        }
        if ($mode === QuotationImportRegistry::MODE_SKU_NO) {
            return array_merge($common, ['产品货号', '产品单价', '产品数量', '产品备注']);
        }

        return array_merge($common, ['图片名称', '产品编号', '产品货号', '产品名称(中文)', '产品名称(英文)', '产品类型', '单位', '规格描述(英文)', '海关编码', '产品属性1', '包装单位', '内装数量', '体积(m3)', '毛重(kg)', '净重(kg)', '产品专属文件夹地址', '产品单价', '产品数量', '产品备注']);
    }

    private function sampleRows(string $mode): array
    {
        if ($mode === QuotationImportRegistry::MODE_PRODUCT_NO) {
            return [
                ['客户编号' => 'CN202112', '报价日期' => '2026-03-14', '有效日期' => '2026-03-31', '币种' => 'USD', '汇率' => '7.2', '产品编号' => 'PN202122', '产品单价' => '100', '产品数量' => '2', '产品备注' => '第一行产品'],
                ['产品编号' => 'PN202121', '产品单价' => '88', '产品数量' => '1', '产品备注' => '同一报价单第二行产品'],
            ];
        }
        if ($mode === QuotationImportRegistry::MODE_SKU_NO) {
            return [
                ['客户编号' => 'CN202112', '报价日期' => '2026-03-14', '有效日期' => '2026-03-31', '币种' => 'USD', '汇率' => '7.2', '产品货号' => 'ST001', '产品单价' => '100', '产品数量' => '2', '产品备注' => '第一行产品'],
                ['产品货号' => 'BY0003', '产品单价' => '88', '产品数量' => '1', '产品备注' => '同一报价单第二行产品'],
            ];
        }

        return [
            ['客户编号' => 'CN202112', '报价日期' => '2026-03-14', '有效日期' => '2026-03-31', '币种' => 'USD', '汇率' => '7.2', '图片名称' => 'demo-forklift', '产品货号' => 'AUTO-001', '产品名称(中文)' => '自动导入叉车', '产品名称(英文)' => 'Auto Import Forklift', '产品类型' => '机械产品', '单位' => '件', '规格描述(英文)' => 'Sample spec', '海关编码' => '84272090', '产品属性1' => '演示属性', '包装单位' => '箱', '内装数量' => '1', '体积(m3)' => '0.5', '毛重(kg)' => '120', '净重(kg)' => '110', '产品单价' => '100', '产品数量' => '2', '产品备注' => '第一行产品'],
            ['产品货号' => 'AUTO-002', '产品名称(中文)' => '自动导入配件', '产品名称(英文)' => 'Auto Import Part', '产品类型' => '机械产品', '单位' => '件', '规格描述(英文)' => 'Second item', '产品单价' => '50', '产品数量' => '3', '产品备注' => '同一报价单第二行产品'],
        ];
    }

    private function normalizeHeader(string $header): string
    {
        $value = ltrim(trim($header), "\xEF\xBB\xBF");
        $map = [
            '客户编号' => 'customer_no',
            '报价日期' => 'quote_date',
            '有效日期' => 'valid_until',
            '币种' => 'currency_code',
            '汇率' => 'exchange_rate',
            '价格条款' => 'trade_term_code',
            '收汇方式' => 'receipt_method_code',
            '装运港口' => 'loading_port_code',
            '装运港' => 'loading_port_code',
            '目的港口' => 'destination_port_code',
            '目的港' => 'destination_port_code',
            '其他费用' => 'other_fee_amount',
            '优惠金额' => 'discount_amount',
            '自定义属性1' => 'shuxing1',
            '报价备注' => 'remark',
            '备注' => 'remark',
            '专属文件夹地址' => 'folder_path',
            '图片名称' => 'image_name',
            '产品编号' => 'product_no',
            '编号' => 'product_no',
            '产品货号' => 'sku_no',
            '产品名称(中文)' => 'name_zh',
            '产品名称(英文)' => 'name_en',
            '产品类型' => 'category_name',
            '单位' => 'unit_name',
            '规格描述(英文)' => 'spec_en',
            '海关编码' => 'hs_code',
            '产品属性1' => 'product_attr1',
            '包装单位' => 'package_unit',
            '内装数量' => 'inner_qty',
            '体积(m3)' => 'volume_m3',
            '毛重(kg)' => 'gross_weight',
            '净重(kg)' => 'net_weight',
            '产品专属文件夹地址' => 'product_folder_path',
            '产品单价' => 'unit_price',
            '单价' => 'unit_price',
            '产品数量' => 'quantity',
            '数量' => 'quantity',
            '产品备注' => 'item_remark',
            '产品明细备注' => 'item_remark',
        ];

        return $map[$value] ?? '';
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

    private function storeFile(UploadFile $file): string
    {
        $extension = strtolower((string)$file->getUploadExtension());
        if (!$file->isValid() || !in_array($extension, ['xls', 'csv'], true)) {
            throw new BusinessException('请上传有效的 xls/csv 文件');
        }

        $directory = runtime_path('imports/quotation');
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('导入目录创建失败');
        }

        $path = $directory . DIRECTORY_SEPARATOR . Carbon::now()->format('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $file->move($path);
        return $path;
    }

    private function imageMap(array $uploaded): array
    {
        $map = [];
        foreach ($uploaded as $item) {
            $name = mb_strtolower(trim((string)($item['name'] ?? '')));
            if ($name === '') {
                continue;
            }
            $map[$name] = (string)($item['path'] ?? '');
        }
        return $map;
    }

    private function normalizeImageMap(array $imageMap): array
    {
        $normalized = [];
        foreach ($imageMap as $name => $path) {
            $key = mb_strtolower(trim((string)$name));
            if ($key === '') {
                continue;
            }
            $normalized[$key] = trim((string)$path);
        }
        return $normalized;
    }

    private function ensureUniqueProductNo(string $productNo): string
    {
        $candidate = $productNo;
        $suffix = 1;
        while (Product::queryNotDeleted()->where('product_no', $candidate)->exists()) {
            $candidate = $productNo . '-' . $suffix;
            $suffix++;
        }
        return $candidate;
    }

    private function nextProductNo(): string
    {
        do {
            $candidate = 'PN' . Carbon::now()->format('YmdHis') . str_pad((string)random_int(0, 99), 2, '0', STR_PAD_LEFT);
        } while (Product::queryNotDeleted()->where('product_no', $candidate)->exists());

        return $candidate;
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

}
