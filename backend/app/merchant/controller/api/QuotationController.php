<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\Quotation;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\QuotationImportService;
use app\merchant\service\crm\TradeDocumentService;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\repository\sales\QuotationRepository;
use app\merchant\service\report\ReportExportTaskService;
use app\merchant\service\sales\SalesService;
use app\merchant\service\sales\QuotationTemplateExportService;
use app\merchant\service\system\DataScopeService;
use app\merchant\support\crm\QuotationImportRegistry;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class QuotationController extends BaseController
{
    /** 单据表单允许提交的业务字段。 */
    private const array FORM_FIELDS = [
        ['key' => 'customer_id', 'label' => '客户', 'type' => 'customer', 'required' => true],
        ['key' => 'quote_date', 'label' => '报价日期', 'type' => 'date'],
        ['key' => 'valid_until', 'label' => '有效日期', 'type' => 'date'],
        ['key' => 'currency_code', 'label' => '币种', 'type' => 'select', 'optionKey' => 'currencies'],
        ['key' => 'exchange_rate', 'label' => '汇率', 'type' => 'number'],
        ['key' => 'trade_term_code', 'label' => '价格条款', 'type' => 'select', 'optionKey' => 'trade_terms'],
        ['key' => 'receipt_method_code', 'label' => '收汇方式', 'type' => 'select', 'optionKey' => 'receipt_methods'],
        ['key' => 'loading_port_code', 'label' => '装运港口', 'type' => 'select', 'optionKey' => 'loading_ports'],
        ['key' => 'destination_port_code', 'label' => '目的港口', 'type' => 'select', 'optionKey' => 'destination_ports'],
        ['key' => 'other_fee_amount', 'label' => '其他费用', 'type' => 'number'],
        ['key' => 'discount_amount', 'label' => '折扣金额', 'type' => 'number'],
        ['key' => 'folder_path', 'label' => '文件夹', 'type' => 'text'],
        ['key' => 'shuxing1', 'label' => '属性1', 'type' => 'text'],
        ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
    ];

    /**
     * 获取报价单页面结构。
     */
    public function meta(Request $request): Response
    {
        $fieldMeta = (new LegacyFieldConfigService())->meta('quotation_list');
        $searchFields = [
            ['key' => 'bianhao', 'label' => '报价单编号', 'type' => 'text'],
            ['key' => 'custom_key', 'label' => '客户', 'type' => 'text'],
            ['key' => 'riqi', 'label' => '有效日期', 'type' => 'date'],
        ];
        $seenSearchFields = ['bianhao' => true, 'custom_key' => true, 'riqi' => true];
        foreach ($fieldMeta['search_fields'] ?? [] as $field) {
            $queryKey = trim((string)($field['query_key'] ?? ''));
            if ($queryKey === '' || isset($seenSearchFields[$queryKey])) {
                continue;
            }
            $searchFields[] = [
                'key' => $queryKey,
                'label' => trim((string)($field['label'] ?? $queryKey)),
                'type' => 'text',
            ];
            $seenSearchFields[$queryKey] = true;
        }

        $columns = [];
        $seenColumns = [];
        foreach ([
            [
                ['key' => 'folder_path', 'label' => '文件夹'],
                ['key' => 'quotation_no', 'label' => '报价单编号'],
                ['key' => 'customer_name', 'label' => '客户名称'],
                ['key' => 'product_summary', 'label' => '产品总数量'],
            ],
            array_map(static fn (array $field): array => [
                'key' => (string)($field['field_key'] ?? ''),
                'label' => (string)($field['field_label_zh'] ?? ''),
            ], $fieldMeta['list_fields'] ?? []),
            [
                ['key' => 'final_amount', 'label' => '总金额'],
                ['key' => 'status_text', 'label' => '状态'],
                ['key' => 'created_by', 'label' => '负责人'],
                ['key' => 'created_at', 'label' => '创建时间'],
            ],
        ] as $group) {
            foreach ($group as $column) {
                $key = trim((string)($column['key'] ?? ''));
                $label = trim((string)($column['label'] ?? ''));
                if ($key === '' || $label === '' || isset($seenColumns[$key])) {
                    continue;
                }
                $columns[] = ['key' => $key, 'label' => $label];
                $seenColumns[$key] = true;
            }
        }

        return $this->success([
            'title' => '报价单',
            'searchFields' => $searchFields,
            'columns' => $columns,
            'formFields' => self::FORM_FIELDS,
        ]);
    }

    /**
     * 获取报价单列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new SalesService())->quotationPage(
            $pageQuery,
            CurrentUserContext::userId(),
            $this->filters($request)
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取报价单表单数据。
     */
    public function detail(Request $request): Response
    {
        $quotationId = (int)$request->input('id', 0);
        $customerId = (int)$request->input('customer_id', 0);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        $this->assertVisibleQuotation($quotationId, $allowedUserIds);
        $this->assertVisibleCustomer($customerId, $allowedUserIds);

        $payload = (new TradeDocumentService())->pagePayload('quotation', $customerId, $quotationId);

        return $this->success([
            'payload' => [
                'type' => (string)($payload['type'] ?? 'quotation'),
                'title' => (string)($payload['title'] ?? '报价单'),
                'defaults' => (array)($payload['defaults'] ?? []),
                'options' => (array)($payload['options'] ?? []),
            ],
        ]);
    }

    /**
     * 获取报价单客户选择项。
     */
    public function customers(Request $request): Response
    {
        $keyword = trim((string)$request->input('keyword', ''));
        $query = Customer::queryNotDeleted('c');
        DataScopeFilter::apply(
            $query,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId()),
            'c.owner_user_id'
        );

        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('c.customer_no', 'like', '%' . $keyword . '%')
                    ->orWhere('c.name_zh', 'like', '%' . $keyword . '%')
                    ->orWhere('c.name_en', 'like', '%' . $keyword . '%');
            });
        }

        $items = $query->orderByDesc('c.id')
            ->limit(50)
            ->get(['c.id', 'c.customer_no', 'c.name_zh'])
            ->map(static function (Customer $customer): array {
                $label = trim((string)$customer->customer_no . ' ' . (string)$customer->name_zh);
                return [
                    'value' => (int)$customer->id,
                    'label' => $label !== '' ? $label : (string)$customer->id,
                ];
            })
            ->values()
            ->all();

        return $this->success(['items' => $items]);
    }

    /**
     * 获取报价单产品选择项。
     */
    public function products(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new TradeDocumentService())->productPicker(
            $pageQuery,
            [
                'keyword' => trim((string)$request->input('keyword', '')),
                'type_id' => (int)$request->input('type_id', 0),
            ],
            CurrentUserContext::userId()
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存报价单。
     */
    public function save(Request $request): Response
    {
        $payload = $this->quotationPayload($request);
        $this->validateQuotationPayload($payload);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        $this->assertVisibleQuotation((int)$payload['id'], $allowedUserIds);
        $this->assertVisibleCustomer((int)$payload['customer_id'], $allowedUserIds);
        $this->assertVisibleProducts($payload['items'], $allowedUserIds);

        return $this->success((int)$payload['id'] > 0
            ? (new TradeDocumentService())->updateQuotation($payload, CurrentUserContext::userId())
            : (new TradeDocumentService())->createQuotation($payload, CurrentUserContext::userId()), '报价单已保存');
    }

    /**
     * 删除报价单。
     */
    public function delete(Request $request): Response
    {
        $ids = $this->parseIds($request->post('ids', ''));
        if ($ids === []) {
            throw new BusinessException('请选择要删除的报价单');
        }

        $this->assertVisibleQuotationIds(
            $ids,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $deleted = Quotation::queryNotDeleted()
            ->whereIn('id', $ids)
            ->update(['deleted_at' => Quotation::nowString()]);
        if ($deleted <= 0) {
            throw new BusinessException('请选择要删除的报价单');
        }

        return $this->success([], '报价单已删除');
    }

    /**
     * 报价单返单。
     */
    public function clone(Request $request): Response
    {
        $quotationId = (int)$request->post('id', 0);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        $this->assertVisibleQuotation($quotationId, $allowedUserIds);

        return $this->success([
            'quotation' => (new SalesService())->cloneQuotation($quotationId, CurrentUserContext::userId()),
        ], '返单成功');
    }

    /**
     * 获取报价单批量打印数据。
     */
    public function batchPrint(Request $request): Response
    {
        $ids = $this->parseIds(trim((string)$request->input('ids', '')));
        if ($ids === []) {
            throw new BusinessException('请先选择报价单');
        }

        $rows = (new QuotationRepository())->printRowsByIds(
            $ids,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        if ($rows === []) {
            throw new BusinessException('未找到可打印的报价单');
        }

        return $this->success(['rows' => $rows]);
    }

    /**
     * 下载报价单导入模板。
     */
    public function importTemplate(Request $request): Response
    {
        $template = (new QuotationImportService())->template($this->quotationImportMode($request));
        $fileName = (string)($template['file_name'] ?? 'quotation-import-template.xls');

        return response((string)($template['content'] ?? ''))->withHeaders([
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8\'' . '\'' . rawurlencode($fileName),
        ]);
    }

    /**
     * 上传报价单导入图片。
     */
    public function uploadImportImages(Request $request): Response
    {
        $images = $request->file('images');
        if ($images instanceof UploadFile) {
            $images = [$images];
        } elseif (!is_array($images)) {
            $images = [];
        } else {
            $images = array_values(array_filter($images, static fn ($file): bool => $file instanceof UploadFile));
        }

        return $this->success((new QuotationImportService())->uploadImages($images), '图片已上传');
    }

    /**
     * 预览报价单导入结果，不写入产品或报价单。
     */
    public function importPreview(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请先选择文件');
        }

        $imageMap = json_decode(trim((string)$request->post('image_map_json', '{}')), true);
        if (!is_array($imageMap)) {
            $imageMap = [];
        }

        return $this->success((new QuotationImportService())->preview(
            $this->quotationImportMode($request),
            $file,
            $imageMap,
            CurrentUserContext::userId(),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        ), '导入预览完成');
    }

    /**
     * 导入报价单。
     */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        if (!$file instanceof UploadFile) {
            throw new BusinessException('请先选择文件');
        }

        $imageMap = json_decode(trim((string)$request->post('image_map_json', '{}')), true);
        if (!is_array($imageMap)) {
            $imageMap = [];
        }

        return $this->success((new QuotationImportService())->import(
            $this->quotationImportMode($request),
            $file,
            $imageMap,
            CurrentUserContext::userId(),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        ), '报价单导入完成');
    }

    /**
     * 创建报价单完整导出任务。
     */
    public function exportRange(Request $request): Response
    {
        $start = (int)$request->post('num1', 0);
        $end = (int)$request->post('num2', 0);
        if ($start <= 0) {
            throw new BusinessException('起始条不能为空 !');
        }
        if ($end <= 0) {
            throw new BusinessException('结束条不能为空 !');
        }
        if ($end < $start) {
            throw new BusinessException('结束条不能小于开始条数 !');
        }

        $length = $end - $start + 1;
        if ($length > 200) {
            throw new BusinessException('超出最大导出数量,请分批次导出 !');
        }

        $ids = (new QuotationRepository())->idRange(
            $this->filters($request),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId()),
            $start - 1,
            $length,
            trim((string)$request->post('sortBy', '')) ?: null,
            trim((string)$request->post('sortOrder', '')) ?: 'desc'
        );
        if ($ids === []) {
            throw new BusinessException('当前范围内没有可导出的记录');
        }

        return $this->success((new ReportExportTaskService())->createTask('quotation', CurrentUserContext::userId(), $ids), '导出任务已创建');
    }

    /**
     * 获取报价单导出任务列表。
     */
    public function exportTasks(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ReportExportTaskService())->taskPage($pageQuery, CurrentUserContext::userId(), [
            'dataset' => 'quotation',
            'status' => trim((string)$request->input('status', '')),
        ]);

        return $this->paginated($result['items'] ?? [], (int)($result['total'] ?? 0), $pageQuery);
    }

    /**
     * 重试报价单导出任务。
     */
    public function retryExportTask(Request $request): Response
    {
        $taskId = (int)$request->input('task_id', 0);
        $this->quotationExportTask($taskId);

        return $this->success((new ReportExportTaskService())->retry($taskId, CurrentUserContext::userId()), '导出任务已重新提交');
    }

    /**
     * 下载报价单导出任务文件。
     */
    public function downloadExportTask(Request $request): Response
    {
        try {
            $task = $this->quotationExportTask((int)$request->input('task_id', 0));
            return $this->exportTaskFileResponse($task);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    /**
     * 获取报价单模板导出列表。
     */
    public function templates(Request $request): Response
    {
        $quotationId = (int)$request->input('id', 0);
        if ($quotationId <= 0) {
            throw new BusinessException('报价单不存在');
        }

        $this->assertVisibleQuotation(
            $quotationId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $payload = (new QuotationTemplateExportService())->pagePayload($quotationId);
        $sections = [];
        foreach ((array)($payload['sections'] ?? []) as $section) {
            $rows = [];
            foreach (array_values((array)($section['rows'] ?? [])) as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                unset($row['download_url']);
                $row['template_id'] = (int)($row['template_id'] ?? 0) ?: $index + 1;
                $rows[] = $row;
            }

            $sections[] = [
                'title' => (string)($section['title'] ?? ''),
                'headers' => array_values((array)($section['headers'] ?? [])),
                'rows' => $rows,
            ];
        }

        return $this->success([
            'title' => (string)($payload['title'] ?? '模板导出'),
            'summary_label' => (string)($payload['summary_label'] ?? ''),
            'summary_value' => (string)($payload['summary_value'] ?? ''),
            'sections' => $sections,
        ]);
    }

    /**
     * 下载报价单模板导出文件。
     */
    public function downloadTemplate(Request $request): Response
    {
        try {
            $quotationId = (int)$request->input('id', 0);
            $templateId = (int)$request->input('template_id', 0);
            if ($quotationId <= 0) {
                throw new BusinessException('报价单不存在');
            }

            $this->assertVisibleQuotation(
                $quotationId,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );

            $data = (new QuotationTemplateExportService())->downloadPayload($quotationId, $templateId);
            $fileName = trim((string)($data['file_name'] ?? 'quotation.xls'));
            if ($fileName === '') {
                $fileName = 'quotation.xls';
            }

            return response((string)($data['content'] ?? ''))->withHeaders([
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404);
        }
    }

    private function quotationPayload(Request $request): array
    {
        $rawItems = $request->post('items', []);
        $items = is_array($rawItems) ? array_values(array_filter($rawItems, 'is_array')) : [];
        $validUntil = trim((string)$request->post('valid_until', ''));

        return [
            'id' => (int)$request->post('id', 0),
            'customer_id' => (int)$request->post('customer_id', 0),
            'quote_date' => trim((string)$request->post('quote_date', '')),
            'valid_until' => $validUntil === '' ? null : $validUntil,
            'currency_code' => trim((string)$request->post('currency_code', '')),
            'exchange_rate' => (string)$request->post('exchange_rate', '1'),
            'trade_term_code' => trim((string)$request->post('trade_term_code', '')),
            'loading_port_code' => trim((string)$request->post('loading_port_code', '')),
            'destination_port_code' => trim((string)$request->post('destination_port_code', '')),
            'receipt_method_code' => trim((string)$request->post('receipt_method_code', '')),
            'other_fee_amount' => (string)$request->post('other_fee_amount', '0'),
            'discount_amount' => (string)$request->post('discount_amount', '0'),
            'remark' => trim((string)$request->post('remark', '')),
            'folder_path' => trim((string)$request->post('folder_path', '')),
            'shuxing1' => trim((string)$request->post('shuxing1', '')),
            'shuxing2' => trim((string)$request->post('shuxing2', '')),
            'shuxing3' => trim((string)$request->post('shuxing3', '')),
            'shuxing4' => trim((string)$request->post('shuxing4', '')),
            'shuxing5' => trim((string)$request->post('shuxing5', '')),
            'shuxing6' => trim((string)$request->post('shuxing6', '')),
            'shuxing7' => trim((string)$request->post('shuxing7', '')),
            'shuxing8' => trim((string)$request->post('shuxing8', '')),
            'shuxing9' => trim((string)$request->post('shuxing9', '')),
            'shuxing10' => trim((string)$request->post('shuxing10', '')),
            'items' => array_values(array_map(static fn (array $item): array => [
                'product_id' => (int)($item['product_id'] ?? 0),
                'quantity' => (string)($item['quantity'] ?? '1'),
                'unit_price' => (string)($item['unit_price'] ?? '0'),
                'remark' => trim((string)($item['remark'] ?? '')),
            ], $items)),
        ];
    }

    private function validateQuotationPayload(array $payload): void
    {
        $quoteDate = trim((string)($payload['quote_date'] ?? ''));
        if ($quoteDate === '') {
            throw new BusinessException('报价日期不能为空');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $quoteDate);
        if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $quoteDate) {
            throw new BusinessException('报价日期格式错误');
        }
        $validUntil = $payload['valid_until'] ?? null;
        if ($validUntil !== null) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$validUntil);
            if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $validUntil) {
                throw new BusinessException('有效期格式错误');
            }
        }

        $exchangeRate = $this->numberValue($payload['exchange_rate'] ?? null, '汇率');
        if ($exchangeRate <= 0) {
            throw new BusinessException('汇率必须大于0');
        }

        $this->numberValue($payload['other_fee_amount'] ?? null, '其他费用');
        $otherFeeAmount = Money::format($payload['other_fee_amount'] ?? '0');
        if (Money::cmp($otherFeeAmount, '0') < 0) {
            throw new BusinessException('其他费用不能为负数');
        }

        $this->numberValue($payload['discount_amount'] ?? null, '折扣金额');
        $discountAmount = Money::format($payload['discount_amount'] ?? '0');
        if (Money::cmp($discountAmount, '0') < 0) {
            throw new BusinessException('折扣金额不能为负数');
        }

        $items = (array)($payload['items'] ?? []);
        if ($items === []) {
            throw new BusinessException('请至少添加一个产品');
        }

        $detailTotal = '0';
        foreach ($items as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new BusinessException('存在无效产品');
            }

            $quantity = $this->numberValue($item['quantity'] ?? null, '产品数量');
            if ($quantity <= 0) {
                throw new BusinessException('产品数量必须大于0');
            }

            $this->numberValue($item['unit_price'] ?? null, '产品单价');
            $unitPrice = Money::format($item['unit_price'] ?? '0');
            if (Money::cmp($unitPrice, '0') < 0) {
                throw new BusinessException('产品单价不能为负数');
            }

            $detailTotal = Money::add($detailTotal, Money::mul($unitPrice, (string)$quantity));
        }

        if (Money::cmp($discountAmount, Money::add($detailTotal, $otherFeeAmount)) > 0) {
            throw new BusinessException('折扣金额不能大于产品金额与其他费用合计');
        }
    }

    private function numberValue(mixed $value, string $label): float
    {
        if (!is_numeric($value)) {
            throw new BusinessException($label . '格式不正确');
        }

        return (float)$value;
    }

    private function filters(Request $request): array
    {
        return [
            'bianhao' => trim((string)$request->input('bianhao', '')),
            'custom_key' => trim((string)$request->input('custom_key', '')),
            'riqi' => trim((string)$request->input('riqi', '')),
        ];
    }

    private function assertVisibleQuotation(int $quotationId, ?array $allowedUserIds): void
    {
        if ($quotationId <= 0) {
            return;
        }

        $this->assertVisibleQuotationIds([$quotationId], $allowedUserIds);
    }

    private function assertVisibleQuotationIds(array $ids, ?array $allowedUserIds): void
    {
        if ($ids === []) {
            return;
        }

        $query = Quotation::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $visibleCount = (int)$query->whereIn('id', $ids)->count();
        if ($visibleCount !== count($ids)) {
            throw new BusinessException('报价单不存在');
        }
    }

    private function assertVisibleCustomer(int $customerId, ?array $allowedUserIds): void
    {
        if ($customerId <= 0) {
            return;
        }

        $query = Customer::queryNotDeleted('c');
        DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');
        if (!$query->where('c.id', $customerId)->exists()) {
            throw new BusinessException('客户不存在');
        }
    }

    private function assertVisibleProducts(array $items, ?array $allowedUserIds): void
    {
        $productIds = array_values(array_unique(array_filter(
            array_map(static fn (array $item): int => (int)($item['product_id'] ?? 0), $items),
            static fn (int $id): bool => $id > 0
        )));
        if ($productIds === []) {
            return;
        }

        $query = Product::queryListBase()->whereIn('p.id', $productIds);
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
        $visibleCount = (int)$query->distinct('p.id')->count('p.id');
        if ($visibleCount !== count($productIds)) {
            throw new BusinessException('存在无效产品');
        }
    }

    private function quotationExportTask(int $taskId): array
    {
        $task = (new ReportExportTaskService())->taskDetail($taskId, CurrentUserContext::userId());
        if ((string)($task['dataset'] ?? '') !== 'quotation') {
            throw new BusinessException('导出任务不属于报价单');
        }

        return $task;
    }

    private function quotationImportMode(Request $request): string
    {
        $mode = trim((string)$request->input('mode', QuotationImportRegistry::MODE_NEW_PRODUCT));
        if (!in_array($mode, [
            QuotationImportRegistry::MODE_NEW_PRODUCT,
            QuotationImportRegistry::MODE_PRODUCT_NO,
            QuotationImportRegistry::MODE_SKU_NO,
        ], true)) {
            throw new BusinessException('导入模式无效');
        }

        return $mode;
    }

}
