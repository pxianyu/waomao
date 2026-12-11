<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\SalesOrder;
use app\merchant\repository\sales\SalesOrderRepository;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SampleOrderFormService;
use app\merchant\service\crm\TradeDocumentService;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\service\procurement\ProcurementOrderFormService;
use app\merchant\service\sales\SalesService;
use app\merchant\service\sales\SalesOrderDetailService;
use app\merchant\service\sales\SalesOrderFlowPageService;
use app\merchant\service\sales\SalesOrderMoreActionService;
use app\merchant\service\sales\SalesOrderPaymentMutationService;
use app\merchant\service\sales\SalesOrderPaymentPayloadService;
use app\merchant\service\sales\SalesOrderReceiptMutationService;
use app\merchant\service\sales\SalesOrderReceiptPayloadService;
use app\merchant\service\sales\SalesOrderReceivableSyncService;
use app\merchant\service\sales\SalesOrderTemplateExportService;
use app\merchant\service\sales\SalesOrderVisibilityService;
use app\merchant\service\report\ReportExportTaskService;
use app\merchant\service\system\DataScopeService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;
use support\Db;

final class SalesOrderController extends BaseController
{
    /** 单据表单允许提交的业务字段。 */
    private const array FORM_FIELDS = [
        ['key' => 'customer_id', 'label' => '客户', 'type' => 'customer', 'required' => true],
        ['key' => 'order_date', 'label' => '订单日期', 'type' => 'date'],
        ['key' => 'delivery_date', 'label' => '交付日期', 'type' => 'date'],
        ['key' => 'sales_status_code', 'label' => '销售状态', 'type' => 'select', 'optionKey' => 'sales_statuses'],
        ['key' => 'currency_code', 'label' => '币种', 'type' => 'select', 'optionKey' => 'currencies'],
        ['key' => 'exchange_rate', 'label' => '汇率', 'type' => 'number'],
        ['key' => 'trade_term_code', 'label' => '价格条款', 'type' => 'select', 'optionKey' => 'trade_terms'],
        ['key' => 'receipt_method_code', 'label' => '收汇方式', 'type' => 'select', 'optionKey' => 'receipt_methods'],
        ['key' => 'loading_port_code', 'label' => '装运港口', 'type' => 'select', 'optionKey' => 'loading_ports'],
        ['key' => 'destination_port_code', 'label' => '目的港口', 'type' => 'select', 'optionKey' => 'destination_ports'],
        ['key' => 'transport_method_code', 'label' => '运输方式', 'type' => 'select', 'optionKey' => 'transport_modes'],
        ['key' => 'other_fee_amount', 'label' => '其他费用', 'type' => 'number'],
        ['key' => 'discount_amount', 'label' => '折扣金额', 'type' => 'number'],
        ['key' => 'maitou', 'label' => '唛头', 'type' => 'text'],
        ['key' => 'folder_path', 'label' => '文件夹', 'type' => 'text'],
        ['key' => 'shuxing1', 'label' => '属性1', 'type' => 'text'],
        ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
    ];

    /**
     * 获取销售订单页面结构。
     */
    public function meta(Request $request): Response
    {
        $fieldMeta = (new LegacyFieldConfigService())->meta('sales_order_list');
        $searchFields = [
            ['key' => 'bianhao', 'label' => '销售订单编号', 'type' => 'text'],
            ['key' => 'custom_key', 'label' => '客户', 'type' => 'text'],
            ['key' => 'djdate', 'label' => '订单日期', 'type' => 'date'],
            ['key' => 'owner_name', 'label' => '所属人员', 'type' => 'text'],
            ['key' => 'sales_status_text', 'label' => '订单状态', 'type' => 'text'],
            ['key' => 'receipt_status_text', 'label' => '收款状态', 'type' => 'text'],
            ['key' => 'shipping_status_text', 'label' => '出运状态', 'type' => 'text'],
            ['key' => 'procurement_status_text', 'label' => '采购状态', 'type' => 'text'],
            ['key' => 'delivery_date', 'label' => '交货日期', 'type' => 'date'],
            ['key' => 'trade_term_code', 'label' => '价格条款', 'type' => 'text'],
            ['key' => 'currency_code', 'label' => '币种', 'type' => 'text'],
            ['key' => 'receipt_method_code', 'label' => '收汇方式', 'type' => 'text'],
            ['key' => 'loading_port_code', 'label' => '装运港口', 'type' => 'text'],
            ['key' => 'destination_port_code', 'label' => '目的港口', 'type' => 'text'],
            ['key' => 'transport_method_code', 'label' => '运输方式', 'type' => 'text'],
            ['key' => 'maitou', 'label' => '唛头', 'type' => 'text'],
            ['key' => 'remark', 'label' => '备注', 'type' => 'text'],
        ];
        $seenSearchFields = array_fill_keys(array_column($searchFields, 'key'), true);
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
        $hiddenColumnKeys = ['operation', 'payment_status_text', 'procurement_status_text', 'owner_name'];
        foreach ([
            [
                ['key' => 'folder_path', 'label' => '文件夹'],
                ['key' => 'sales_no', 'label' => '销售订单编号'],
                ['key' => 'customer_name', 'label' => '客户名称'],
                ['key' => 'product_summary', 'label' => '产品总数量'],
            ],
            array_map(static fn (array $field): array => [
                'key' => (string)($field['field_key'] ?? ''),
                'label' => (string)($field['field_label_zh'] ?? ''),
            ], $fieldMeta['list_fields'] ?? []),
            [
                ['key' => 'sales_status_text', 'label' => '订单状态'],
                ['key' => 'shipping_status_text', 'label' => '出运状态'],
                ['key' => 'payment_status_text', 'label' => '收款状态'],
                ['key' => 'procurement_status_text', 'label' => '采购状态'],
                ['key' => 'final_amount', 'label' => '总金额'],
                ['key' => 'owner_name', 'label' => '负责人'],
                ['key' => 'updated_at', 'label' => '更新时间'],
            ],
        ] as $group) {
            foreach ($group as $column) {
                $key = trim((string)($column['key'] ?? ''));
                $label = trim((string)($column['label'] ?? ''));
                if (
                    $key === ''
                    || $label === ''
                    || isset($seenColumns[$key])
                    || in_array($key, $hiddenColumnKeys, true)
                ) {
                    continue;
                }
                $columns[] = ['key' => $key, 'label' => $label];
                $seenColumns[$key] = true;
            }
        }

        return $this->success([
            'title' => '销售订单',
            'statusViews' => [
                ['value' => 'ALL', 'label' => '全部订单'],
                ['value' => 'ORDERED', 'label' => '已下单'],
                ['value' => 'PREPAID', 'label' => '付预付款'],
                ['value' => 'SCHEDULED', 'label' => '已排货'],
                ['value' => 'PAID', 'label' => '已付尾款'],
                ['value' => 'SHIPPING', 'label' => '运输中'],
                ['value' => 'RECEIVED', 'label' => '已收货'],
                ['value' => 'FINISHED', 'label' => '已结束'],
            ],
            'searchFields' => $searchFields,
            'columns' => $columns,
            'formFields' => self::FORM_FIELDS,
        ]);
    }

    /**
     * 获取销售订单列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new SalesService())->salesOrderPage(
            $pageQuery,
            CurrentUserContext::userId(),
            $this->filters($request)
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取销售订单表单数据。
     */
    public function detail(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        $customerId = (int)$request->input('customer_id', 0);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        (new SalesOrderVisibilityService())->assertSalesOrderVisible($salesOrderId, $allowedUserIds);
        (new SalesOrderVisibilityService())->assertCustomerVisible($customerId, $allowedUserIds);

        $payload = (new TradeDocumentService())->pagePayload('sales_order', $customerId, $salesOrderId);

        return $this->success([
            'payload' => [
                'type' => (string)($payload['type'] ?? 'sales_order'),
                'title' => (string)($payload['title'] ?? '销售订单'),
                'defaults' => (array)($payload['defaults'] ?? []),
                'options' => (array)($payload['options'] ?? []),
            ],
        ]);
    }

    /**
     * 从报价单获取销售订单预填表单。
     */
    public function fromQuotation(Request $request): Response
    {
        $quotationId = (int)$request->input('id', 0);
        if ($quotationId <= 0) {
            throw new BusinessException('报价单不存在');
        }

        (new SalesOrderVisibilityService())->assertQuotationVisible(
            $quotationId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $payload = (new TradeDocumentService())->salesOrderPagePayloadFromQuotation($quotationId);

        return $this->success([
            'payload' => [
                'type' => (string)($payload['type'] ?? 'sales_order'),
                'title' => (string)($payload['title'] ?? '销售订单'),
                'defaults' => (array)($payload['defaults'] ?? []),
                'options' => (array)($payload['options'] ?? []),
            ],
        ]);
    }

    public function fromSample(Request $request): Response
    {
        $sampleOrderId = (int)$request->input('id', 0);
        if ($sampleOrderId <= 0) {
            throw new BusinessException('寄样单不存在');
        }

        $defaults = (new SampleOrderFormService())->salesOrderDraftDefaults(
            $sampleOrderId,
            CurrentUserContext::userId()
        );
        $payload = (new TradeDocumentService())->pagePayload('sales_order', 0, 0);

        return $this->success([
            'payload' => [
                'type' => 'sales_order',
                'title' => '添加销售订单',
                'defaults' => $defaults,
                'options' => (array)($payload['options'] ?? []),
            ],
        ]);
    }

    /**
     * 获取销售订单客户选择项。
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
     * 获取销售订单产品选择项。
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
     * 保存销售订单。
     */
    public function save(Request $request): Response
    {
        $payload = $this->salesOrderPayload($request);
        $this->validateSalesOrderPayload($payload);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        (new SalesOrderVisibilityService())->assertSalesOrderVisible((int)$payload['id'], $allowedUserIds);
        (new SalesOrderVisibilityService())->assertQuotationVisible((int)$payload['quotation_id'], $allowedUserIds);
        (new SalesOrderVisibilityService())->assertCustomerVisible((int)$payload['customer_id'], $allowedUserIds);
        (new SalesOrderVisibilityService())->assertProductsVisible($payload['items'], $allowedUserIds);

        return $this->success((int)$payload['id'] > 0
            ? (new TradeDocumentService())->updateSalesOrder($payload, CurrentUserContext::userId())
            : (new TradeDocumentService())->createSalesOrder($payload, CurrentUserContext::userId()), '销售订单已保存');
    }

    /** 保存销售订单备注。 */
    public function saveRemark(Request $request): Response
    {
        $salesOrderId = (int)$request->post('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        (new SalesOrderRepository())->updateRemark(
            $salesOrderId,
            trim((string)$request->post('remark', ''))
        );

        return $this->success(['id' => $salesOrderId], '销售订单备注已保存');
    }

    /**
     * 删除销售订单。
     */
    public function delete(Request $request): Response
    {
        $ids = $this->parseIds($request->post('ids', ''));
        (new SalesOrderVisibilityService())->assertSalesOrdersVisible(
            $ids,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $this->assertSalesOrdersHaveNoDownstream($ids);
        $deleted = Db::connection()->transaction(function () use ($ids): int {
            $orders = SalesOrder::queryNotDeleted()->whereIn('id', $ids)->get();
            $receivableSync = new SalesOrderReceivableSyncService();
            $paymentMutation = new SalesOrderPaymentMutationService();
            foreach ($orders as $order) {
                if ($order instanceof SalesOrder) {
                    $receivableSync->deleteForOrder($order);
                    $paymentMutation->deletePayableForOrder($order);
                }
            }

            return SalesOrder::queryNotDeleted()->whereIn('id', $ids)->update([
                'deleted_at' => SalesOrder::nowString(),
                'deleted_by' => CurrentUserContext::userId() ?: null,
            ]);
        });
        if (!$deleted) {
            throw new BusinessException('请选择要删除的销售订单');
        }

        return $this->success([], '销售订单已删除');
    }

    private function assertSalesOrdersHaveNoDownstream(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $paymentQuery = Db::table('payables as p')
            ->join('payable_payments as pp', 'pp.payable_id', '=', 'p.id')
            ->where('p.source_type', 'SALES')
            ->whereIn('p.source_id', $ids);
        TenantScopeFilter::apply($paymentQuery, 'p.tenant_id');
        TenantScopeFilter::apply($paymentQuery, 'pp.tenant_id');
        if ($paymentQuery->exists()) {
            throw new BusinessException('销售订单已有付款记录，不能删除，请先删除付款记录');
        }

        $paymentPlanQuery = Db::table('payables as p')
            ->where('p.source_type', 'SALES')
            ->whereIn('p.source_id', $ids)
            ->where('p.total_amount', '>', 0);
        TenantScopeFilter::apply($paymentPlanQuery, 'p.tenant_id');
        if ($paymentPlanQuery->exists()) {
            throw new BusinessException('销售订单已有付款计划，不能删除，请先清空付款计划');
        }

        $references = [
            ['table' => 'purchase_orders', 'column' => 'sales_order_id', 'label' => '采购订单'],
            ['table' => 'shipping_orders', 'column' => 'sales_order_id', 'label' => '出运单'],
        ];
        foreach ($references as $reference) {
            $query = Db::table($reference['table'])
                ->whereIn($reference['column'], $ids)
                ->whereNull('deleted_at');
            TenantScopeFilter::apply($query);
            if ($query->exists()) {
                throw new BusinessException('销售订单已有' . $reference['label'] . '，不能删除');
            }
        }

        $outboundQuery = Db::table('inventory_out_orders')
            ->where('source_type', 'SALES')
            ->whereIn('source_id', $ids);
        TenantScopeFilter::apply($outboundQuery);
        if ($outboundQuery->exists()) {
            throw new BusinessException('销售订单已有出库单，不能删除');
        }
    }

    /**
     * 销售订单返单。
     */
    public function clone(Request $request): Response
    {
        $salesOrderId = (int)$request->post('id', 0);
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());
        (new SalesOrderVisibilityService())->assertSalesOrderVisible($salesOrderId, $allowedUserIds);

        return $this->success([
            'salesOrder' => (new SalesService())->cloneSalesOrder($salesOrderId, CurrentUserContext::userId()),
        ], '返单成功');
    }

    /**
     * 创建销售订单完整导出任务。
     */
    public function exportRange(Request $request): Response
    {
        $ids = $this->parseIds($request->post('ids', ''));
        if ($ids !== []) {
            (new SalesOrderVisibilityService())->assertSalesOrdersVisible(
                $ids,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );
        }

        return $this->success((new SalesOrderMoreActionService())->exportRange(
            array_merge($this->filters($request), [
                'ids' => $ids,
                'num1' => (int)$request->post('num1', 0),
                'num2' => (int)$request->post('num2', 0),
                'sortBy' => trim((string)$request->post('sortBy', '')),
                'sortOrder' => trim((string)$request->post('sortOrder', '')),
            ]),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId()),
            CurrentUserContext::userId()
        ), '导出任务已创建');
    }

    /**
     * 获取销售订单导出任务列表。
     */
    public function exportTasks(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ReportExportTaskService())->taskPage($pageQuery, CurrentUserContext::userId(), [
            'dataset' => 'sales',
            'status' => trim((string)$request->input('status', '')),
        ]);

        return $this->paginated($result['items'] ?? [], (int)($result['total'] ?? 0), $pageQuery);
    }

    /**
     * 重试销售订单导出任务。
     */
    public function retryExportTask(Request $request): Response
    {
        $taskId = (int)$request->input('task_id', 0);
        $this->salesExportTask($taskId);

        return $this->success((new ReportExportTaskService())->retry($taskId, CurrentUserContext::userId()), '导出任务已重新提交');
    }

    /**
     * 下载销售订单导出任务文件。
     */
    public function downloadExportTask(Request $request): Response
    {
        try {
            $task = $this->salesExportTask((int)$request->input('task_id', 0));
            return $this->exportTaskFileResponse($task);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    /**
     * 获取销售订单采购信息。
     */
    public function purchaseInfo(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderFlowPageService())->purchaseInfo($salesOrderId));
    }

    /**
     * 获取销售订单触发采购的供应商选择项。
     */
    public function purchaseSuppliers(Request $request): Response
    {
        $result = (new ProcurementOrderFormService())->supplierPage(
            PaginationDTO::fromArray($request->all(), 50),
            ['keyword' => trim((string)$request->input('keyword', ''))]
        );

        $items = array_map(static function (array $supplier): array {
            $supplierNo = trim((string)($supplier['supplier_no'] ?? ''));
            $name = trim((string)($supplier['name'] ?? ''));
            $label = trim($supplierNo . ' ' . $name);

            return [
                'value' => (int)($supplier['id'] ?? 0),
                'label' => $label !== '' ? $label : (string)($supplier['id'] ?? ''),
            ];
        }, $result['items']);

        return $this->success(['items' => $items]);
    }

    /**
     * 从销售订单创建采购单。
     */
    public function createPurchase(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesService())->createPurchaseFromSales(
            $salesOrderId,
            (int)$request->post('supplier_id', 0),
            CurrentUserContext::userId()
        ), '采购单已创建');
    }

    /**
     * 更新销售订单采购状态。
     */
    public function updatePurchaseStatus(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderFlowPageService())->updatePurchaseStatus(
            $salesOrderId,
            trim((string)$request->post('status', ''))
        ), '采购状态已更新');
    }

    /**
     * 获取销售订单关联的出运信息。
     */
    public function shippingInfo(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderFlowPageService())->shippingPage($salesOrderId));
    }

    /**
     * 更新销售订单出运状态。
     */
    public function updateShippingStatus(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderFlowPageService())->updateShippingStatus(
            $salesOrderId,
            trim((string)$request->post('status', ''))
        ), '出运状态已更新');
    }

    /**
     * 获取销售订单关联的出库信息。
     */
    public function outboundInfo(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderFlowPageService())->outboundPage($salesOrderId));
    }

    /**
     * 获取销售订单收款信息。
     */
    public function receiptInfo(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderReceiptPayloadService())->listPayload($salesOrderId));
    }

    /**
     * 获取销售订单付款信息。
     */
    public function paymentInfo(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderPaymentPayloadService())->listPayload($salesOrderId));
    }

    /**
     * 保存销售订单采购成本总金额。
     */
    public function savePurchaseCostAmount(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        (new SalesOrderPaymentMutationService())->savePurchaseCostAmount(
            $salesOrderId,
            (string)$request->post('purchase_cost_amount', '0')
        );

        return $this->success(['purchase_cost_amount' => (string)$request->post('purchase_cost_amount', '0')], '采购成本总金额已保存');
    }

    /**
     * 获取销售订单收款登记表单。
     */
    public function receiptForm(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', (int)$request->input('sales_order_id', 0));
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $payload = (new SalesOrderReceiptPayloadService())->formPayload(
            $salesOrderId,
            (int)$request->input('payment_id', 0)
        );
        unset($payload['save_url']);

        return $this->success(['form' => $payload]);
    }

    /**
     * 保存销售订单收款记录。
     */
    public function saveReceipt(Request $request): Response
    {
        $payload = [
            'sales_order_id' => (int)$request->post('sales_order_id', 0),
            'payment_id' => (int)$request->post('payment_id', 0),
            'settlement_account_id' => (int)$request->post('settlement_account_id', 0),
            'receipt_type_code' => trim((string)$request->post('receipt_type_code', '')),
            'payment_date' => trim((string)$request->post('payment_date', '')),
            'amount' => (string)$request->post('amount', '0'),
            'exchange_rate' => (string)$request->post('exchange_rate', '0'),
            'remark' => trim((string)$request->post('remark', '')),
            'voucher_image' => trim((string)$request->post('voucher_image', '')),
        ];
        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            (int)$payload['sales_order_id'],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderReceiptMutationService())->save(
            $payload,
            CurrentUserContext::userId(),
            $this->uploadedVoucherFile($request)
        ), '收款记录已保存');
    }

    /**
     * 删除销售订单收款记录。
     */
    public function deleteReceipt(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        $ids = $this->parseIds((string)$request->post('ids', ''));
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }
        if ($ids === []) {
            throw new BusinessException('请选择要删除的收款记录');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $deleted = (new SalesOrderReceiptMutationService())->delete($salesOrderId, $ids);
        if ($deleted <= 0) {
            throw new BusinessException('收款记录不存在');
        }

        return $this->success(['deleted' => $deleted], '收款记录已删除');
    }

    public function updateReceiptStatus(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $status = trim((string)$request->post('status', ''));
        (new SalesOrderReceiptMutationService())->updateReceiptStatus($salesOrderId, $status);

        return $this->success(['status' => $status], '收款状态已保存');
    }

    public function updateTaxRebateAmount(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $amount = (new SalesOrderReceiptMutationService())->updateTaxRebateAmount(
            $salesOrderId,
            (string)$request->post('tax_rebate_amount', '0')
        );

        return $this->success(['tax_rebate_amount' => $amount], '退税金额已保存');
    }

    /**
     * 获取销售订单付款登记表单。
     */
    public function paymentForm(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', (int)$request->input('sales_order_id', 0));
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $payload = (new SalesOrderPaymentPayloadService())->formPayload($salesOrderId, (int)$request->input('payment_id', 0));
        unset($payload['save_url']);

        return $this->success(['form' => $payload]);
    }

    /**
     * 保存销售订单付款记录。
     */
    public function savePayment(Request $request): Response
    {
        $payload = [
            'sales_order_id' => (int)$request->post('sales_order_id', 0),
            'payment_id' => (int)$request->post('payment_id', 0),
            'payee_name' => trim((string)$request->post('payee_name', '')),
            'payee_account_name' => trim((string)$request->post('payee_account_name', '')),
            'payee_bank_name' => trim((string)$request->post('payee_bank_name', '')),
            'payee_account_no' => trim((string)$request->post('payee_account_no', '')),
            'settlement_account_id' => (int)$request->post('settlement_account_id', 0),
            'payment_date' => trim((string)$request->post('payment_date', '')),
            'amount' => (string)$request->post('amount', '0'),
            'payment_type_code' => trim((string)$request->post('payment_type_code', '')),
            'is_paid' => (int)$request->post('is_paid', 0),
            'remark' => trim((string)$request->post('remark', '')),
            'voucher_image' => trim((string)$request->post('voucher_image', '')),
        ];
        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            (int)$payload['sales_order_id'],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderPaymentMutationService())->save(
            $payload,
            CurrentUserContext::userId(),
            $this->uploadedVoucherFile($request)
        ), '付款记录已保存');
    }

    /**
     * 删除销售订单付款记录。
     */
    public function deletePayment(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        $ids = $this->parseIds((string)$request->post('ids', ''));
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }
        if ($ids === []) {
            throw new BusinessException('请选择要删除的付款记录');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $deleted = (new SalesOrderPaymentMutationService())->delete($salesOrderId, $ids);
        if ($deleted <= 0) {
            throw new BusinessException('付款记录不存在');
        }

        return $this->success(['deleted' => $deleted], '付款记录已删除');
    }

    /**
     * 获取销售订单跟踪记录。
     */
    public function followLogs(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderDetailService())->followLogs($salesOrderId));
    }

    /**
     * 新增销售订单跟踪记录。
     */
    public function saveFollow(Request $request): Response
    {
        $salesOrderId = (int)$request->post('sales_order_id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new SalesOrderDetailService())->createFollowLog(
            $salesOrderId,
            trim((string)$request->post('follow_at', '')),
            trim((string)$request->post('content', '')),
            CurrentUserContext::userId()
        ), '跟踪记录已保存');
    }

    /**
     * 获取销售订单模板导出列表。
     */
    public function templates(Request $request): Response
    {
        $salesOrderId = (int)$request->input('id', 0);
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售订单不存在');
        }

        (new SalesOrderVisibilityService())->assertSalesOrderVisible(
            $salesOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $payload = (new SalesOrderTemplateExportService())->pagePayload($salesOrderId);
        $rows = [];
        foreach (array_values((array)($payload['rows'] ?? [])) as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            unset($row['download_url']);
            $row['template_id'] = $index + 1;
            $rows[] = $row;
        }

        return $this->success([
            'title' => (string)($payload['title'] ?? '模板导出'),
            'summary_label' => '销售订单',
            'summary_value' => (string)($payload['subject'] ?? ''),
            'sections' => [[
                'title' => '模板列表',
                'headers' => array_values((array)($payload['headers'] ?? [])),
                'rows' => $rows,
            ]],
        ]);
    }

    /**
     * 下载销售订单模板导出文件。
     */
    public function downloadTemplate(Request $request): Response
    {
        try {
            $salesOrderId = (int)$request->input('id', 0);
            $templateId = (int)$request->input('template_id', 0);
            if ($salesOrderId <= 0) {
                throw new BusinessException('销售订单不存在');
            }

            (new SalesOrderVisibilityService())->assertSalesOrderVisible(
                $salesOrderId,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );

            $data = (new SalesOrderTemplateExportService())->downloadPayload($salesOrderId, $templateId);
            $fileName = trim((string)($data['file_name'] ?? 'sales-order.xls'));
            if ($fileName === '') {
                $fileName = 'sales-order.xls';
            }

            return response((string)($data['content'] ?? ''))->withHeaders([
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"" . rawurlencode($fileName) . "\"; filename*=UTF-8''" . rawurlencode($fileName),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404);
        }
    }

    private function salesOrderPayload(Request $request): array
    {
        $rawItems = $request->post('items', []);
        $items = is_array($rawItems) ? array_values(array_filter($rawItems, 'is_array')) : [];
        $deliveryDate = trim((string)$request->post('delivery_date', ''));

        return [
            'id' => (int)$request->post('id', 0),
            'customer_id' => (int)$request->post('customer_id', 0),
            'quotation_id' => (int)$request->post('quotation_id', 0),
            'order_date' => trim((string)$request->post('order_date', '')),
            'delivery_date' => $deliveryDate === '' ? null : $deliveryDate,
            'currency_code' => trim((string)$request->post('currency_code', '')),
            'exchange_rate' => (string)$request->post('exchange_rate', '1'),
            'sales_status_code' => trim((string)$request->post('sales_status_code', 'ORDERED')),
            'trade_term_code' => trim((string)$request->post('trade_term_code', '')),
            'loading_port_code' => trim((string)$request->post('loading_port_code', '')),
            'destination_port_code' => trim((string)$request->post('destination_port_code', '')),
            'receipt_method_code' => trim((string)$request->post('receipt_method_code', '')),
            'transport_method_code' => trim((string)$request->post('transport_method_code', '')),
            'other_fee_amount' => (string)$request->post('other_fee_amount', '0'),
            'discount_amount' => (string)$request->post('discount_amount', '0'),
            'maitou' => trim((string)$request->post('maitou', '')),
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

    private function uploadedVoucherFile(Request $request): ?UploadFile
    {
        $file = $request->file('voucher_file');
        return $file instanceof UploadFile && trim((string)$file->getUploadName()) !== '' ? $file : null;
    }

    private function validateSalesOrderPayload(array $payload): void
    {
        $orderDate = trim((string)($payload['order_date'] ?? ''));
        if ($orderDate === '') {
            throw new BusinessException('订单日期不能为空');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $orderDate);
        if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $orderDate) {
            throw new BusinessException('订单日期格式错误');
        }
        $deliveryDate = $payload['delivery_date'] ?? null;
        if ($deliveryDate !== null) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$deliveryDate);
            if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $deliveryDate) {
                throw new BusinessException('交货日期格式错误');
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
        $text = trim((string)$value);
        if ($text === '' || !preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $text)) {
            throw new BusinessException($label . '格式不正确');
        }

        $number = (float)$text;
        if (!is_finite($number)) {
            throw new BusinessException($label . '格式不正确');
        }

        return $number;
    }

    private function filters(Request $request): array
    {
        return [
            'bianhao' => trim((string)$request->input('bianhao', '')),
            'custom_key' => trim((string)$request->input('custom_key', (string)$request->input('custom_name', ''))),
            'djdate' => trim((string)$request->input('djdate', '')),
            'riqi1' => trim((string)$request->input('riqi1', '')),
            'riqi2' => trim((string)$request->input('riqi2', '')),
            'owner_name' => trim((string)$request->input('owner_name', '')),
            'sales_status_text' => trim((string)$request->input('sales_status_text', '')),
            'receipt_status_text' => trim((string)$request->input('receipt_status_text', '')),
            'shipping_status_text' => trim((string)$request->input('shipping_status_text', '')),
            'procurement_status_text' => trim((string)$request->input('procurement_status_text', '')),
            'delivery_date' => trim((string)$request->input('delivery_date', (string)$request->input('yxdate', ''))),
            'trade_term_code' => trim((string)$request->input('trade_term_code', '')),
            'currency_code' => trim((string)$request->input('currency_code', '')),
            'receipt_method_code' => trim((string)$request->input('receipt_method_code', '')),
            'loading_port_code' => trim((string)$request->input('loading_port_code', '')),
            'destination_port_code' => trim((string)$request->input('destination_port_code', '')),
            'transport_method_code' => trim((string)$request->input('transport_method_code', '')),
            'shuxing1' => trim((string)$request->input('shuxing1', '')),
            'shuxing2' => trim((string)$request->input('shuxing2', '')),
            'shuxing3' => trim((string)$request->input('shuxing3', '')),
            'shuxing4' => trim((string)$request->input('shuxing4', '')),
            'shuxing5' => trim((string)$request->input('shuxing5', '')),
            'shuxing6' => trim((string)$request->input('shuxing6', '')),
            'shuxing7' => trim((string)$request->input('shuxing7', '')),
            'shuxing8' => trim((string)$request->input('shuxing8', '')),
            'shuxing9' => trim((string)$request->input('shuxing9', '')),
            'shuxing10' => trim((string)$request->input('shuxing10', '')),
            'maitou' => trim((string)$request->input('maitou', '')),
            'remark' => trim((string)$request->input('remark', (string)$request->input('beizhu', ''))),
            'status_view' => trim((string)$request->input('status_view', 'ALL')),
        ];
    }

    private function salesExportTask(int $taskId): array
    {
        $task = (new ReportExportTaskService())->taskDetail($taskId, CurrentUserContext::userId());
        if ((string)($task['dataset'] ?? '') !== 'sales') {
            throw new BusinessException('导出任务不属于销售订单');
        }

        return $task;
    }

}
