<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\inventory\InventoryInboundFormService;
use app\merchant\service\legacy\LegacyFieldConfigService;
use app\merchant\service\legacy\LegacyPageActionService;
use app\merchant\service\procurement\ProcurementOrderPageService;
use app\merchant\service\procurement\ProcurementOrderPaymentService;
use app\merchant\service\procurement\ProcurementOrderFormService;
use app\merchant\service\procurement\ProcurementService;
use app\merchant\service\procurement\PurchaseOrderTemplateExportService;
use app\merchant\service\system\DataScopeService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;

final class ProcurementController extends BaseController
{
    /** 订单列表允许过滤的请求字段。 */
    private const array ORDER_SEARCH_FIELDS = [
        ['key' => 'bianhao', 'label' => '采购/销售订单编号', 'type' => 'text'],
        ['key' => 'supplier_key', 'label' => '供应商', 'type' => 'text'],
        ['key' => 'djdate', 'label' => '下单日期', 'type' => 'date'],
        ['key' => 'fukuan_status', 'label' => '付款状态', 'type' => 'select', 'options' => [
            ['value' => '未付款', 'label' => '未付款'],
            ['value' => '部分付款', 'label' => '部分付款'],
            ['value' => '全部付款', 'label' => '全部付款'],
        ]],
        ['key' => 'status_view', 'label' => '状态视图', 'type' => 'select', 'options' => [
            ['value' => 'ALL', 'label' => '全部'],
            ['value' => 'ORDERED', 'label' => '已下单'],
            ['value' => 'PREPAID', 'label' => '付预付款'],
            ['value' => 'PAID', 'label' => '已付尾款'],
            ['value' => 'RECEIVED', 'label' => '已收货'],
            ['value' => 'FINISHED', 'label' => '已结束'],
        ]],
    ];

    /** 订单新增或编辑时接收的表单字段。 */
    private const array ORDER_FORM_FIELDS = [
        ['key' => 'supplier_id', 'label' => '供应商', 'type' => 'supplier', 'required' => true],
        ['key' => 'sales_no', 'label' => '销售订单', 'type' => 'readonly'],
        ['key' => 'order_date', 'label' => '下单日期', 'type' => 'date'],
        ['key' => 'expected_delivery_date', 'label' => '预计交付', 'type' => 'date'],
        ['key' => 'purchase_status_code', 'label' => '采购状态', 'type' => 'select', 'optionKey' => 'status_options'],
        ['key' => 'other_fee_amount', 'label' => '其他费用', 'type' => 'number'],
        ['key' => 'discount_amount', 'label' => '折扣金额', 'type' => 'number'],
        ['key' => 'folder_path', 'label' => '文件夹', 'type' => 'text'],
        ['key' => 'shuxing1', 'label' => '属性1', 'type' => 'text'],
        ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
    ];

    /**
     * 获取待采购订单页面结构。
     */
    public function pendingMeta(Request $request): Response
    {
        return $this->success([
            'title' => '待采购订单',
            'searchFields' => [
                ['key' => 'bianhao', 'label' => '销售订单编号', 'type' => 'text'],
                ['key' => 'custom_key', 'label' => '客户', 'type' => 'text'],
                ['key' => 'djdate', 'label' => '订单日期', 'type' => 'date'],
                ['key' => 'purchase_status', 'label' => '采购状态', 'type' => 'select', 'options' => [
                    ['value' => '未采购', 'label' => '未采购'],
                    ['value' => '部分采购', 'label' => '部分采购'],
                    ['value' => '全部采购', 'label' => '全部采购'],
                ]],
            ],
            'columns' => [
                ['key' => 'sales_no', 'label' => '销售订单编号'],
                ['key' => 'customer_name', 'label' => '客户名称'],
                ['key' => 'order_date', 'label' => '订单日期'],
                ['key' => 'delivery_date', 'label' => '交付日期'],
                ['key' => 'product_total_qty', 'label' => '销售数量'],
                ['key' => 'purchased_total_qty', 'label' => '已采购数量'],
                ['key' => 'pending_total_qty', 'label' => '待采购数量'],
                ['key' => 'procurement_status_text', 'label' => '采购状态'],
                ['key' => 'sales_status_text', 'label' => '订单阶段'],
                ['key' => 'receipt_status_text', 'label' => '收款状态'],
                ['key' => 'created_by_name', 'label' => '负责人'],
            ],
        ]);
    }

    /**
     * 获取待采购订单列表。
     */
    public function pendingList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ProcurementService())->pendingSalesOrderPage(
            $pageQuery,
            CurrentUserContext::userId(),
            [
                'bianhao' => trim((string)$request->input('bianhao', '')),
                'custom_key' => trim((string)$request->input('custom_key', '')),
                'djdate' => trim((string)$request->input('djdate', '')),
                'purchase_status' => trim((string)$request->input('purchase_status', '')),
            ]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取待采购订单供应商选择项。
     */
    public function suppliers(Request $request): Response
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
     * 从待采购销售订单批量创建采购单。
     */
    public function batchCreate(Request $request): Response
    {
        $salesOrderIds = $request->post('sales_order_ids', []);
        $salesOrderIds = is_string($salesOrderIds) ? explode(',', $salesOrderIds) : $salesOrderIds;

        return $this->success((new ProcurementService())->batchCreateFromSales(
            is_array($salesOrderIds) ? $salesOrderIds : [],
            (int)$request->post('supplier_id', 0),
            CurrentUserContext::userId()
        ), '批量采购完成');
    }

    /**
     * 获取采购订单页面结构。
     */
    public function orderMeta(Request $request): Response
    {
        $fieldMeta = (new LegacyFieldConfigService())->meta('purchase_order_list');
        $columns = [];
        $seenColumns = [];
        foreach ([
            [
                ['key' => 'folder_path', 'label' => '文件夹'],
                ['key' => 'purchase_no', 'label' => '采购订单编号'],
                ['key' => 'sales_no', 'label' => '销售订单编号'],
                ['key' => 'supplier_name', 'label' => '供应商'],
                ['key' => 'product_summary', 'label' => '产品总数量'],
            ],
            array_map(static fn (array $field): array => [
                'key' => (string)($field['field_key'] ?? ''),
                'label' => (string)($field['field_label_zh'] ?? ''),
            ], $fieldMeta['list_fields'] ?? []),
            [
                ['key' => 'purchase_status_text', 'label' => '订单状态'],
                ['key' => 'payment_status_text', 'label' => '付款状态'],
                ['key' => 'detail_amount', 'label' => '产品金额'],
                ['key' => 'total_amount', 'label' => '总金额'],
                ['key' => 'created_by_name', 'label' => '负责人'],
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
            'title' => '采购订单',
            'searchFields' => self::ORDER_SEARCH_FIELDS,
            'columns' => $columns,
            'formFields' => self::ORDER_FORM_FIELDS,
        ]);
    }

    /**
     * 获取采购订单列表。
     */
    public function orderList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ProcurementService())->purchaseOrderPage(
            $pageQuery,
            CurrentUserContext::userId(),
            [
                'bianhao' => trim((string)$request->input('bianhao', '')),
                'supplier_key' => trim((string)$request->input('supplier_key', '')),
                'djdate' => trim((string)$request->input('djdate', '')),
                'riqi1' => trim((string)$request->input('riqi1', '')),
                'riqi2' => trim((string)$request->input('riqi2', '')),
                'fukuan_status' => trim((string)$request->input('fukuan_status', '')),
                'status_view' => trim((string)$request->input('status_view', '')),
            ]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取采购订单表单数据。
     */
    public function orderBoard(Request $request): Response
    {
        return $this->success(
            (new ProcurementService())->boardStats(CurrentUserContext::userId())
        );
    }

    public function orderDetail(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('id', 0);
        $salesOrderId = (int)$request->input('sales_order_id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $payload = (new ProcurementOrderFormService())->pagePayload(
            $salesOrderId,
            $purchaseOrderId,
            CurrentUserContext::userId()
        );

        return $this->success([
            'payload' => [
                'title' => (string)($payload['title'] ?? '采购订单'),
                'submit_label' => (string)($payload['submit_label'] ?? '保存'),
                'status_options' => (array)($payload['status_options'] ?? []),
                'defaults' => (array)($payload['defaults'] ?? []),
            ],
        ]);
    }

    /**
     * 获取采购订单供应商选择项。
     */
    public function orderSuppliers(Request $request): Response
    {
        return $this->suppliers($request);
    }

    /**
     * 获取采购订单产品选择项。
     */
    public function orderProducts(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ProcurementOrderFormService())->productPage($pageQuery, [
            'keyword' => trim((string)$request->input('keyword', '')),
            'type_id' => (int)$request->input('type_id', 0),
            'supplier_id' => (int)$request->input('supplier_id', 0),
            'supplier_only' => (int)$request->input('supplier_only', 0),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 按销售订单和供应商获取采购明细。
     */
    public function orderSalesItems(Request $request): Response
    {
        return $this->success([
            'items' => (new ProcurementOrderFormService())->salesItemsBySupplier(
                (int)$request->input('sales_order_id', 0),
                (int)$request->input('supplier_id', 0),
                CurrentUserContext::userId()
            ),
        ]);
    }

    /**
     * 保存采购订单。
     */
    public function saveOrder(Request $request): Response
    {
        $payload = $this->orderPayload($request);
        $this->validateOrderPayload($payload);
        $this->assertVisiblePurchaseOrder(
            (int)$payload['id'],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new ProcurementOrderFormService())->save($payload, CurrentUserContext::userId()), '采购订单已保存');
    }

    /**
     * 删除采购订单。
     */
    public function deleteOrder(Request $request): Response
    {
        $ids = $this->parseIds(trim((string)$request->post('ids', '')));
        $this->assertVisiblePurchaseOrderIds(
            $ids,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $deleted = (new ProcurementOrderFormService())->delete($ids, CurrentUserContext::userId());
        if ($deleted <= 0) {
            throw new BusinessException('请选择要删除的采购订单');
        }

        return $this->success(['deleted' => $deleted], '采购订单已删除');
    }

    /**
     * 采购订单返单。
     */
    public function cloneOrder(Request $request): Response
    {
        $purchaseOrderId = (int)$request->post('id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new LegacyPageActionService())->clonePurchaseOrder($purchaseOrderId), '返单成功');
    }

    /**
     * 合并导出采购订单 CSV。
     */
    public function exportMerge(Request $request): Response
    {
        try {
            $ids = $this->parseIds(trim((string)$request->post('ids', '')));
            if ($ids === []) {
                throw new BusinessException('请选择要导出的采购订单');
            }

            $this->assertVisiblePurchaseOrderIds(
                $ids,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );
            $data = (new LegacyPageActionService())->exportPurchaseOrders(implode(',', $ids));
            $filePath = (string)($data['file_path'] ?? '');
            if ($filePath === '' || !is_file($filePath)) {
                throw new BusinessException('导出文件不存在');
            }

            $content = file_get_contents($filePath);
            if ($content === false) {
                throw new BusinessException('读取导出文件失败');
            }

            $fileName = trim((string)($data['file_name'] ?? basename($filePath)));
            if ($fileName === '') {
                $fileName = 'procurement-orders.csv';
            }

            return response($content)->withHeaders([
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8\'' . '\'' . rawurlencode($fileName),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 获取采购订单模板导出列表。
     */
    public function templates(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('id', 0);
        if ($purchaseOrderId <= 0) {
            throw new BusinessException('采购订单不存在');
        }

        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $payload = (new ProcurementOrderPageService())->exportTemplatePage($purchaseOrderId);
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
     * 下载采购订单模板导出文件。
     */
    public function downloadTemplate(Request $request): Response
    {
        try {
            $purchaseOrderId = (int)$request->input('id', 0);
            $templateId = (int)$request->input('template_id', 0);
            if ($purchaseOrderId <= 0) {
                throw new BusinessException('采购订单不存在');
            }

            $this->assertVisiblePurchaseOrder(
                $purchaseOrderId,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );

            $data = (new PurchaseOrderTemplateExportService())->downloadPayload($purchaseOrderId, $templateId);
            $fileName = trim((string)($data['file_name'] ?? 'purchase-order.xls'));
            if ($fileName === '') {
                $fileName = 'purchase-order.xls';
            }

            return response((string)($data['content'] ?? ''))->withHeaders([
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8\'' . '\'' . rawurlencode($fileName),
            ]);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404);
        }
    }

    public function inboundInfo(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new ProcurementOrderPageService())->inboundPage($purchaseOrderId));
    }

    public function inboundOptions(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('purchase_order_id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        $payload = (new InventoryInboundFormService())->pagePayload(
            $purchaseOrderId,
            CurrentUserContext::userId()
        );
        $defaults = (array)($payload['defaults'] ?? []);

        return $this->success([
            'warehouseOptions' => (array)($payload['warehouse_options'] ?? []),
            'defaults' => [
                'purchase_order_id' => (int)($defaults['purchase_order_id'] ?? $purchaseOrderId),
                'purchase_no' => (string)($defaults['purchase_no'] ?? ''),
                'supplier_name' => (string)($defaults['supplier_name'] ?? ''),
                'warehouse_id' => (int)($defaults['warehouse_id'] ?? 0),
                'in_date' => (string)($defaults['in_date'] ?? ''),
            ],
        ]);
    }

    /**
     * 从采购订单创建入库单。
     */
    public function createInbound(Request $request): Response
    {
        $purchaseOrderId = (int)$request->post('purchase_order_id', 0);
        $warehouseId = (int)$request->post('warehouse_id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new InventoryInboundFormService())->quickCreate(
            $purchaseOrderId,
            $warehouseId,
            CurrentUserContext::userId()
        ), '入库单已创建');
    }

    /**
     * 获取采购订单付款信息。
     */
    public function paymentInfo(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $payload = (new ProcurementOrderPaymentService())->listPayload($purchaseOrderId);
        unset(
            $payload['add_url'],
            $payload['edit_url'],
            $payload['save_url'],
            $payload['delete_url'],
            $payload['status_update_url']
        );

        return $this->success($payload);
    }

    /**
     * 获取采购订单付款表单。
     */
    public function paymentForm(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $payload = (new ProcurementOrderPaymentService())->formPayload(
            $purchaseOrderId,
            (int)$request->input('payment_id', 0)
        );
        unset($payload['save_url']);

        return $this->success(['form' => $payload]);
    }

    /**
     * 保存采购订单付款信息。
     */
    public function savePayment(Request $request): Response
    {
        $payload = [
            'purchase_order_id' => (int)$request->post('purchase_order_id', 0),
            'payment_id' => (int)$request->post('payment_id', 0),
            'payee_name' => trim((string)$request->post('payee_name', '')),
            'payee_account_name' => trim((string)$request->post('payee_account_name', '')),
            'payee_bank_name' => trim((string)$request->post('payee_bank_name', '')),
            'payee_account_no' => trim((string)$request->post('payee_account_no', '')),
            'settlement_account_id' => (int)$request->post('settlement_account_id', 0),
            'payment_date' => trim((string)$request->post('payment_date', '')),
            'amount' => (string)$request->post('amount', '0'),
            'payment_type_code' => trim((string)$request->post('payment_type_code', 'DEPOSIT')),
            'remark' => trim((string)$request->post('remark', '')),
            'voucher_image' => trim((string)$request->post('voucher_image', '')),
        ];
        $this->assertVisiblePurchaseOrder(
            (int)$payload['purchase_order_id'],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        $file = $request->file('voucher_file');
        return $this->success((new ProcurementOrderPaymentService())->save(
            $payload,
            CurrentUserContext::userId(),
            $file instanceof UploadFile && trim((string)$file->getUploadName()) !== '' ? $file : null
        ), '付款记录已保存');
    }

    /**
     * 删除采购订单付款信息。
     */
    public function deletePayment(Request $request): Response
    {
        $purchaseOrderId = (int)$request->post('purchase_order_id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success([
            'deleted' => (new ProcurementOrderPaymentService())->delete(
                $purchaseOrderId,
                $this->parseIds(trim((string)$request->post('ids', '')))
            ),
        ], '付款记录已删除');
    }

    /**
     * 更新采购订单付款状态。
     */
    public function updatePaymentStatus(Request $request): Response
    {
        $purchaseOrderId = (int)$request->post('purchase_order_id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );
        (new ProcurementOrderPaymentService())->updatePayableStatus(
            $purchaseOrderId,
            trim((string)$request->post('status', ''))
        );

        return $this->success([], '付款状态已更新');
    }

    /**
     * 获取采购订单跟踪记录。
     */
    public function followInfo(Request $request): Response
    {
        $purchaseOrderId = (int)$request->input('id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new ProcurementOrderPageService())->followPage($purchaseOrderId));
    }

    /**
     * 新增采购订单跟踪记录。
     */
    public function saveFollow(Request $request): Response
    {
        $purchaseOrderId = (int)$request->post('purchase_order_id', 0);
        $this->assertVisiblePurchaseOrder(
            $purchaseOrderId,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success((new ProcurementOrderPageService())->createFollowLog(
            $purchaseOrderId,
            trim((string)$request->post('follow_date', '')),
            trim((string)$request->post('content', '')),
            CurrentUserContext::userId()
        ), '跟踪记录已保存');
    }

    private function orderPayload(Request $request): array
    {
        $items = $this->orderItems($request);

        $payload = [
            'id' => (int)$request->post('id', 0),
            'supplier_id' => (int)$request->post('supplier_id', 0),
            'sales_order_id' => (int)$request->post('sales_order_id', 0),
            'order_date' => trim((string)$request->post('order_date', '')),
            'expected_delivery_date' => trim((string)$request->post('expected_delivery_date', '')),
            'purchase_status_code' => trim((string)$request->post('purchase_status_code', '已下单')),
            'other_fee_amount' => (string)$request->post('other_fee_amount', '0'),
            'discount_amount' => (string)$request->post('discount_amount', '0'),
            'remark' => trim((string)$request->post('remark', '')),
            'folder_path' => trim((string)$request->post('folder_path', '')),
            'items_json' => (string)json_encode($items, JSON_UNESCAPED_UNICODE),
        ];

        foreach (range(1, 10) as $index) {
            $payload['shuxing' . $index] = trim((string)$request->post('shuxing' . $index, ''));
        }

        return $payload;
    }

    private function orderItems(Request $request): array
    {
        $body = json_decode($request->rawBody(), true);
        $bodyItems = is_array($body) && is_array($body['items'] ?? null) ? $body['items'] : [];
        $paramItems = is_array($body) && is_array($body['params'] ?? null) && is_array($body['params']['items'] ?? null)
            ? $body['params']['items']
            : [];
        $inputItems = $request->input('items', []);
        $postItems = $request->post('items', []);
        $rawItems = $bodyItems !== []
            ? $bodyItems
            : ($paramItems !== [] ? $paramItems : (is_array($inputItems) ? $inputItems : (is_array($postItems) ? $postItems : [])));
        $items = is_array($rawItems) ? array_values(array_filter($rawItems, 'is_array')) : [];

        return array_values(array_map(static fn (array $item): array => [
            'product_id' => (int)($item['product_id'] ?? 0),
            'current_purchase_qty' => (string)($item['current_purchase_qty'] ?? ($item['quantity'] ?? '0')),
            'quantity' => (string)($item['quantity'] ?? ($item['current_purchase_qty'] ?? '0')),
            'unit_price' => (string)($item['unit_price'] ?? '0'),
        ], $items));
    }

    private function validateOrderPayload(array $payload): void
    {
        if ((int)($payload['supplier_id'] ?? 0) <= 0) {
            throw new BusinessException('请选择供应商');
        }

        $otherFee = $this->numberValue($payload['other_fee_amount'] ?? null, '其他费用');
        if ($otherFee < 0) {
            throw new BusinessException('其他费用不能为负数');
        }
        $otherFeeAmount = Money::format($payload['other_fee_amount'] ?? '0');

        $discount = $this->numberValue($payload['discount_amount'] ?? null, '折扣金额');
        if ($discount < 0) {
            throw new BusinessException('折扣金额不能为负数');
        }
        $discountAmount = Money::format($payload['discount_amount'] ?? '0');

        $items = (array)json_decode((string)($payload['items_json'] ?? '[]'), true);
        if ($items === []) {
            throw new BusinessException('请至少添加一个产品');
        }

        $detailTotal = '0.0000';
        foreach ($items as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new BusinessException('存在无效产品');
            }

            $quantity = $this->numberValue($item['current_purchase_qty'] ?? null, '采购数量');
            if ($quantity <= 0) {
                throw new BusinessException('采购数量必须大于0');
            }

            $unitPrice = $this->numberValue($item['unit_price'] ?? null, '采购单价');
            if ($unitPrice < 0) {
                throw new BusinessException('采购单价不能为负数');
            }

            $detailTotal = Money::add($detailTotal, Money::mul((string)$quantity, (string)$unitPrice));
        }

        if (Money::gt($discountAmount, Money::add($detailTotal, $otherFeeAmount))) {
            throw new BusinessException('折扣金额不能大于产品金额与其他费用合计');
        }
    }

    private function numberValue(mixed $value, string $label): float
    {
        $text = trim((string)$value);
        if ($text === '' || !preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $text)) {
            throw new BusinessException($label . '格式不正确');
        }

        return (float)$text;
    }

    private function assertVisiblePurchaseOrder(int $purchaseOrderId, ?array $allowedUserIds): void
    {
        if ($purchaseOrderId <= 0) {
            return;
        }

        $this->assertVisiblePurchaseOrderIds([$purchaseOrderId], $allowedUserIds);
    }

    private function assertVisiblePurchaseOrderIds(array $ids, ?array $allowedUserIds): void
    {
        if ($ids === []) {
            return;
        }

        $query = PurchaseOrder::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $visibleCount = (int)$query->whereIn('id', $ids)->count();
        if ($visibleCount !== count($ids)) {
            throw new BusinessException('采购订单不存在');
        }
    }

}
