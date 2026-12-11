<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\SampleOrder;
use app\merchant\model\ServiceProvider;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SampleOrderFormService;
use app\merchant\service\crm\SampleOrderTemplateExportService;
use app\merchant\service\crm\TradeDocumentService;
use app\merchant\service\sales\SalesService;
use app\merchant\service\system\DataScopeService;
use Webman\Http\Request;
use Webman\Http\Response;

final class SampleOrderController extends BaseController
{
    /**
     * 获取寄样单页面结构。
     */
    public function meta(Request $request): Response
    {
        return $this->success([
            'title' => '寄样管理',
            'statusViews' => [
                ['value' => 'ALL', 'label' => '全部样品单'],
                ['value' => 'CREATED', 'label' => '备样中'],
                ['value' => 'SHIPPED', 'label' => '已发出'],
                ['value' => 'DONE', 'label' => '已签收'],
                ['value' => 'EXCEPTION', 'label' => '异常备注'],
            ],
            'searchFields' => [
                ['key' => 'sample_no', 'label' => '寄样单编号', 'type' => 'text'],
                ['key' => 'sample_date', 'label' => '寄样日期', 'type' => 'date'],
                ['key' => 'customer_keyword', 'label' => '客户', 'type' => 'text'],
                ['key' => 'logistics_no', 'label' => '快递单号', 'type' => 'text'],
                ['key' => 'receiver_info', 'label' => '收件信息', 'type' => 'text'],
                ['key' => 'remark_keyword', 'label' => '备注', 'type' => 'text'],
            ],
            'columns' => [
                ['key' => 'sample_no', 'label' => '寄样单编号'],
                ['key' => 'status_text', 'label' => '状态'],
                ['key' => 'sample_summary', 'label' => '寄样数量'],
                ['key' => 'customer_name', 'label' => '客户名称'],
                ['key' => 'sample_date', 'label' => '寄样日期'],
                ['key' => 'service_company', 'label' => '服务商'],
                ['key' => 'logistics_no', 'label' => '快递单号'],
                ['key' => 'receiver_name', 'label' => '收件人'],
                ['key' => 'country_name', 'label' => '国家'],
                ['key' => 'receiver_phone', 'label' => '电话'],
                ['key' => 'zip_code', 'label' => '邮编'],
                ['key' => 'receiver_address', 'label' => '详细地址'],
                ['key' => 'customer_fee', 'label' => '收客户样品费运费'],
                ['key' => 'exchange_rate', 'label' => '汇率'],
                ['key' => 'rmb_amount', 'label' => '兑人民币金额(RMB)'],
                ['key' => 'sample_fee_amount', 'label' => '我方付样品费(RMB)'],
                ['key' => 'self_shipping_fee', 'label' => '我方付运费(RMB)'],
                ['key' => 'remark', 'label' => '备注'],
                ['key' => 'created_by_name', 'label' => '创建人'],
                ['key' => 'created_at', 'label' => '创建时间'],
                ['key' => 'updated_by_name', 'label' => '更新人'],
                ['key' => 'updated_at', 'label' => '更新时间'],
            ],
            'formFields' => [
                ['key' => 'customer_id', 'label' => '客户', 'type' => 'customer', 'required' => true],
                ['key' => 'sample_date', 'label' => '寄样日期', 'type' => 'date', 'required' => true],
                ['key' => 'status', 'label' => '状态', 'type' => 'select', 'optionKey' => 'statuses'],
                ['key' => 'service_provider_id', 'label' => '服务商', 'type' => 'service_provider'],
                ['key' => 'logistics_no', 'label' => '快递单号', 'type' => 'text'],
                ['key' => 'receiver_name', 'label' => '收件人', 'type' => 'text'],
                ['key' => 'receiver_country', 'label' => '国家', 'type' => 'text'],
                ['key' => 'receiver_phone', 'label' => '电话', 'type' => 'text'],
                ['key' => 'receiver_zip_code', 'label' => '邮编', 'type' => 'text'],
                ['key' => 'receiver_address', 'label' => '地址', 'type' => 'textarea'],
                ['key' => 'customer_fee', 'label' => '客户样品费运费', 'type' => 'number'],
                ['key' => 'exchange_rate', 'label' => '汇率', 'type' => 'number'],
                ['key' => 'rmb_amount', 'label' => '兑人民币金额', 'type' => 'number'],
                ['key' => 'sample_fee_amount', 'label' => '我方付样品费', 'type' => 'number'],
                ['key' => 'self_shipping_fee', 'label' => '我方付运费', 'type' => 'number'],
                ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
                ['key' => 'shuxing1', 'label' => '属性1', 'type' => 'text'],
            ],
        ]);
    }

    /**
     * 获取寄样单列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new SalesService())->sampleOrderPage(
            $pageQuery,
            CurrentUserContext::userId(),
            [
                'sample_no' => trim((string)$request->input('sample_no', '')),
                'sample_date' => trim((string)$request->input('sample_date', '')),
                'customer_keyword' => trim((string)$request->input('customer_keyword', '')),
                'logistics_no' => trim((string)$request->input('logistics_no', '')),
                'receiver_info' => trim((string)$request->input('receiver_info', '')),
                'remark_keyword' => trim((string)$request->input('remark_keyword', '')),
                'status_view' => trim((string)$request->input('status_view', '')),
            ]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取寄样单表单数据。
     */
    public function detail(Request $request): Response
    {
        $sampleOrderId = (int)$request->input('id', 0);
        $customerId = (int)$request->input('customer_id', 0);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        $this->assertVisibleSampleOrder($sampleOrderId, $allowedUserIds);
        $this->assertVisibleCustomer($customerId, $allowedUserIds);

        $payload = (new SampleOrderFormService())->pagePayload(
            $customerId,
            $sampleOrderId,
            CurrentUserContext::userId()
        );

        return $this->success([
            'payload' => [
                'type' => 'sample_order',
                'title' => (string)($payload['title'] ?? '寄样单'),
                'defaults' => (array)($payload['defaults'] ?? []),
                'options' => (array)($payload['options'] ?? []),
            ],
        ]);
    }

    /**
     * 获取寄样单客户选择项。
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

    public function serviceProviders(Request $request): Response
    {
        $keyword = trim((string)$request->input('keyword', ''));
        $query = ServiceProvider::queryNotDeleted();
        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('contact_name', 'like', '%' . $keyword . '%');
            });
        }

        $items = $query->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'name'])
            ->map(static fn (ServiceProvider $provider): array => [
                'value' => (int)$provider->id,
                'label' => trim((string)$provider->name) ?: (string)$provider->id,
            ])
            ->values()
            ->all();

        return $this->success(['items' => $items]);
    }

    /**
     * 获取寄样单产品选择项。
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
     * 保存寄样单。
     */
    public function save(Request $request): Response
    {
        $payload = $this->sampleOrderPayload($request);
        $this->validateSampleOrderPayload($payload);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        $this->assertVisibleSampleOrder((int)$payload['id'], $allowedUserIds);
        $this->assertVisibleCustomer((int)$payload['customer_id'], $allowedUserIds);
        $this->assertVisibleProducts((array)$payload['items'], $allowedUserIds);

        $itemsJson = json_encode($payload['items'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($itemsJson === false) {
            throw new BusinessException('产品数据格式错误');
        }

        return $this->success((new SampleOrderFormService())->save(
            $payload + ['items_json' => $itemsJson],
            CurrentUserContext::userId()
        ), '寄样单已保存');
    }

    /**
     * 删除寄样单。
     */
    public function delete(Request $request): Response
    {
        $ids = $this->parseIds($request->post('ids', ''));
        if ($ids === []) {
            throw new BusinessException('请选择要删除的寄样单');
        }

        $this->assertVisibleSampleOrderIds(
            $ids,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $deleted = SampleOrder::queryNotDeleted()->whereIn('id', $ids)->update([
            'deleted_at' => SampleOrder::nowString(),
        ]);
        if ($deleted <= 0) {
            throw new BusinessException('请选择要删除的寄样单');
        }

        return $this->success([], '寄样单已删除');
    }

    /**
     * 获取寄样单模板导出列表。
     */
    public function templates(Request $request): Response
    {
        $sampleOrderId = (int)$request->input('id', 0);
        if ($sampleOrderId <= 0) {
            throw new BusinessException('寄样单不存在');
        }

        $this->assertVisibleSampleOrder(
            $sampleOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $payload = (new SampleOrderTemplateExportService())->pagePayload($sampleOrderId);
        $sections = [];
        foreach ((array)($payload['sections'] ?? []) as $section) {
            $rows = [];
            foreach (array_values((array)($section['rows'] ?? [])) as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                unset($row['download_url']);
                $row['template_id'] = $index + 1;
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
            'show_summary' => (bool)($payload['show_summary'] ?? false),
            'sections' => $sections,
        ]);
    }

    /**
     * 下载寄样单模板导出文件。
     */
    public function downloadTemplate(Request $request): Response
    {
        try {
            $sampleOrderId = (int)$request->input('id', 0);
            $templateId = (int)$request->input('template_id', 0);
            if ($sampleOrderId <= 0) {
                throw new BusinessException('寄样单不存在');
            }

            $this->assertVisibleSampleOrder(
                $sampleOrderId,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );

            $data = (new SampleOrderTemplateExportService())->downloadPayload($sampleOrderId, $templateId);
            $fileName = trim((string)($data['file_name'] ?? 'sample-order.xls'));
            if ($fileName === '') {
                $fileName = 'sample-order.xls';
            }

            return response((string)($data['content'] ?? ''))->withHeaders([
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404);
        }
    }

    private function sampleOrderPayload(Request $request): array
    {
        $rawItems = $request->post('items', []);
        $items = is_array($rawItems) ? array_values(array_filter($rawItems, 'is_array')) : [];

        return [
            'id' => (int)$request->post('id', 0),
            'customer_id' => (int)$request->post('customer_id', 0),
            'quotation_id' => (int)$request->post('quotation_id', 0),
            'service_provider_id' => (int)$request->post('service_provider_id', 0),
            'service_provider_name' => trim((string)$request->post('service_provider_name', '')),
            'status' => trim((string)$request->post('status', 'CREATED')),
            'sample_date' => trim((string)$request->post('sample_date', '')),
            'logistics_no' => trim((string)$request->post('logistics_no', '')),
            'receiver_name' => trim((string)$request->post('receiver_name', '')),
            'receiver_country' => trim((string)$request->post('receiver_country', '')),
            'receiver_phone' => trim((string)$request->post('receiver_phone', '')),
            'receiver_zip_code' => trim((string)$request->post('receiver_zip_code', '')),
            'receiver_address' => trim((string)$request->post('receiver_address', '')),
            'customer_fee' => (string)$request->post('customer_fee', '0'),
            'exchange_rate' => (string)$request->post('exchange_rate', '0'),
            'rmb_amount' => (string)$request->post('rmb_amount', '0'),
            'sample_fee_amount' => (string)$request->post('sample_fee_amount', '0'),
            'self_shipping_fee' => (string)$request->post('self_shipping_fee', '0'),
            'remark' => trim((string)$request->post('remark', '')),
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
                'remark' => trim((string)($item['remark'] ?? '')),
            ], $items)),
        ];
    }

    private function validateSampleOrderPayload(array $payload): void
    {
        if ((int)($payload['customer_id'] ?? 0) <= 0) {
            throw new BusinessException('请选择客户');
        }
        if (trim((string)($payload['sample_date'] ?? '')) === '') {
            throw new BusinessException('寄样日期不能为空');
        }

        foreach (['customer_fee' => '客户样品费运费', 'exchange_rate' => '汇率', 'rmb_amount' => '兑人民币金额', 'sample_fee_amount' => '我方付样品费', 'self_shipping_fee' => '我方付运费'] as $key => $label) {
            $this->numberValue($payload[$key] ?? null, $label);
            $amount = Money::format($payload[$key] ?? '0');
            if (Money::cmp($amount, '0') < 0) {
                throw new BusinessException($label . '不能为负数');
            }
        }

        $items = (array)($payload['items'] ?? []);
        if ($items === []) {
            throw new BusinessException('请至少添加一个寄样产品');
        }

        foreach ($items as $item) {
            if ((int)($item['product_id'] ?? 0) <= 0) {
                throw new BusinessException('存在无效产品');
            }
            if ($this->numberValue($item['quantity'] ?? null, '寄样数量') <= 0) {
                throw new BusinessException('寄样数量必须大于0');
            }
        }
    }

    private function numberValue(mixed $value, string $label): float
    {
        $text = trim((string)$value);
        if ($text === '' || !preg_match('/^\d{1,12}(\.\d{1,4})?$/', $text)) {
            throw new BusinessException($label . '格式不正确');
        }

        return (float)$text;
    }

    private function assertVisibleSampleOrder(int $sampleOrderId, ?array $allowedUserIds): void
    {
        if ($sampleOrderId <= 0) {
            return;
        }

        $this->assertVisibleSampleOrderIds([$sampleOrderId], $allowedUserIds);
    }

    private function assertVisibleSampleOrderIds(array $ids, ?array $allowedUserIds): void
    {
        if ($ids === []) {
            return;
        }

        $query = SampleOrder::queryNotDeleted('so');
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');
        $visibleCount = (int)$query->whereIn('so.id', $ids)->count();
        if ($visibleCount !== count($ids)) {
            throw new BusinessException('寄样单不存在');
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

}
