<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\report\ReportExportTaskService;
use app\merchant\service\shipping\ShippingInteractionService;
use app\merchant\service\shipping\ShippingOrderFormService;
use app\merchant\service\shipping\ShippingOrderMoreActionService;
use app\merchant\service\shipping\ShippingOrderTemplateExportService;
use app\merchant\service\shipping\ShippingService;
use app\merchant\service\system\DataScopeService;
use app\merchant\support\shipping\ShippingPageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;

final class ShippingController extends BaseController
{
    /**
     * 获取待出运销售订单页面结构。
     */
    public function pendingMeta(Request $request): Response
    {
        $meta = ShippingPageRegistry::scene('yw_daichuyun_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '待出运销售订单'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? [])),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取待出运销售订单列表。
     */
    public function pendingList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ShippingService())->pendingSalesOrderPage(
            $pageQuery,
            CurrentUserContext::userId(),
            [
                'bianhao' => trim((string)$request->input('bianhao', '')),
                'djdate' => trim((string)$request->input('djdate', '')),
                'custom_key' => trim((string)$request->input('custom_key', '')),
                'other_key' => trim((string)$request->input('other_key', '')),
                'shipping_status' => trim((string)$request->input('shipping_status', '')),
            ]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 从待出运销售订单创建出运单。
     */
    public function createOrder(Request $request): Response
    {
        return $this->success((new ShippingService())->createFromSalesOrder(
            (int)$request->post('sales_order_id', 0),
            CurrentUserContext::userId()
        ), '出运单已创建');
    }

    /**
     * 获取出运单页面结构。
     */
    public function orderMeta(Request $request): Response
    {
        $meta = ShippingPageRegistry::scene('yw_chuyun_list');
        $statusTabs = array_values(array_filter(array_map(static function (array $tab): array {
            $value = trim((string)($tab['value'] ?? ''));
            $label = trim((string)($tab['label'] ?? ''));
            if ($value === '' || $label === '') {
                return [];
            }

            return ['value' => $value, 'label' => $label];
        }, (array)($meta['status_tabs'] ?? []))));

        return $this->success([
            'title' => (string)($meta['title'] ?? '出运单管理'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? [])),
            'statusTabs' => $statusTabs,
            'statusOptions' => array_values(array_filter(
                $statusTabs,
                static fn (array $tab): bool => (string)($tab['value'] ?? '') !== 'ALL'
            )),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取出运单列表。
     */
    public function orderList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ShippingService())->shippingOrderPage(
            $pageQuery,
            CurrentUserContext::userId(),
            $this->orderFilters($request)
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取出运单表单数据。
     */
    public function orderDetail(Request $request): Response
    {
        $payload = (new ShippingOrderFormService())->pagePayload(
            (int)$request->input('sales_order_id', 0),
            (int)$request->input('id', 0),
            CurrentUserContext::userId()
        );
        unset(
            $payload['save_url'],
            $payload['service_provider_api'],
            $payload['field_meta_url'],
            $payload['config_url']
        );

        return $this->success(['payload' => $payload]);
    }

    /**
     * 获取出运单服务商选择项。
     */
    public function serviceProviders(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all(), 50);
        $result = (new ShippingOrderFormService())->serviceProviderPage(
            $pageQuery,
            ['keyword' => trim((string)$request->input('keyword', ''))]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存出运单。
     */
    public function saveOrder(Request $request): Response
    {
        return $this->success((new ShippingOrderFormService())->save(
            $this->orderPayload($request),
            CurrentUserContext::userId()
        ), '出运单已保存');
    }

    /**
     * 删除出运单。
     */
    public function deleteOrder(Request $request): Response
    {
        return $this->success([
            'deleted' => (new ShippingOrderFormService())->delete(
                $this->parseIds($request->post('ids', [])),
                CurrentUserContext::userId()
            ),
        ], '出运单已删除');
    }

    /**
     * 快速更新出运单运输状态。
     */
    public function updateOrderStatus(Request $request): Response
    {
        $status = trim((string)$request->post('status', ''));

        (new ShippingInteractionService())->updateStatus(
            (int)$request->post('id', 0),
            $status !== '' ? $status : trim((string)$request->post('yw_chuyun_flg', '')),
            CurrentUserContext::userId(),
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->success([], '运输状态已更新');
    }

    /**
     * 创建出运单完整导出任务。
     */
    public function exportRange(Request $request): Response
    {
        return $this->success((new ShippingOrderMoreActionService())->exportRange(
            array_merge($this->orderFilters($request), [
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
     * 获取出运单导出任务列表。
     */
    public function exportTasks(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new ReportExportTaskService())->taskPage($pageQuery, CurrentUserContext::userId(), [
            'dataset' => 'shipping',
            'status' => trim((string)$request->input('status', '')),
        ]);

        return $this->paginated($result['items'] ?? [], (int)($result['total'] ?? 0), $pageQuery);
    }

    /**
     * 重试出运单导出任务。
     */
    public function retryExportTask(Request $request): Response
    {
        $taskId = (int)$request->input('task_id', 0);
        $this->shippingExportTask($taskId);

        return $this->success((new ReportExportTaskService())->retry($taskId, CurrentUserContext::userId()), '导出任务已重新提交');
    }

    /**
     * 下载出运单导出任务文件。
     */
    public function downloadExportTask(Request $request): Response
    {
        try {
            return $this->exportTaskFileResponse($this->shippingExportTask((int)$request->input('task_id', 0)));
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    public function templates(Request $request): Response
    {
        $mode = trim((string)$request->input('mode', ''));
        $ids = $this->parseIds($request->input('ids', ''));
        $service = new ShippingOrderTemplateExportService();
        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId());

        if ($mode === 'merge' || $ids !== []) {
            if ($ids === []) {
                throw new BusinessException('请选择要导出的出运单');
            }
            $this->assertVisibleShippingOrderIds($ids, $allowedUserIds);

            $result = [
                'mode' => 'merge',
                'ids' => $ids,
                'payload' => $service->mergePagePayload($ids),
            ];
        } else {
            $id = (int)$request->input('id', 0);
            if ($id <= 0) {
                throw new BusinessException('请选择要导出的出运单');
            }
            $this->assertVisibleShippingOrderIds([$id], $allowedUserIds);

            $result = [
                'mode' => 'single',
                'id' => $id,
                'payload' => $service->pagePayload($id),
            ];
        }

        foreach ((array)($result['payload']['sections'] ?? []) as $sectionIndex => $section) {
            foreach ((array)($section['rows'] ?? []) as $rowIndex => $row) {
                unset($row['download_url'], $row['update_url']);
                if (empty($row['template_id']) && !empty($row['update_id'])) {
                    $row['template_id'] = (int)$row['update_id'];
                }
                $result['payload']['sections'][$sectionIndex]['rows'][$rowIndex] = $row;
            }
        }

        return $this->success($result);
    }

    /**
     * 下载单个出运单模板文件。
     */
    public function downloadTemplate(Request $request): Response
    {
        try {
            $id = (int)$request->input('id', 0);
            $templateId = (int)$request->input('template_id', 0);
            if ($id <= 0 || $templateId <= 0) {
                throw new BusinessException('出运单或模板参数错误');
            }

            $this->assertVisibleShippingOrderIds(
                [$id],
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );
            $payload = (new ShippingOrderTemplateExportService())->downloadPayload($id, $templateId);

            return $this->downloadResponse($payload);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 下载多个出运单合并模板文件。
     */
    public function downloadMergeTemplate(Request $request): Response
    {
        try {
            $ids = $this->parseIds($request->input('ids', ''));
            $templateId = (int)$request->input('template_id', 0);
            if ($ids === [] || $templateId <= 0) {
                throw new BusinessException('出运单或模板参数错误');
            }

            $this->assertVisibleShippingOrderIds(
                $ids,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
            );
            $payload = (new ShippingOrderTemplateExportService())->mergeDownloadPayload($templateId, $ids);

            return $this->downloadResponse($payload);
        } catch (BusinessException $exception) {
            return response($exception->getMessage(), 400);
        }
    }

    /**
     * 获取出运看板数据。
     */
    public function board(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all(), 30);

        return $this->success((new ShippingService())->boardPageData(
            CurrentUserContext::userId(),
            [
                'bianhao' => trim((string)$request->input('bianhao', '')),
                'djdate' => trim((string)$request->input('djdate', '')),
                'custom_key' => trim((string)$request->input('custom_key', '')),
                'other_key' => trim((string)$request->input('other_key', '')),
                'shipping_status' => trim((string)$request->input('shipping_status', '')),
                'p_bianhao' => trim((string)$request->input('p_bianhao', '')),
                'create_user' => trim((string)$request->input('create_user', '')),
            ],
            $pageQuery->page,
            $pageQuery->limit
        ));
    }

    private function orderFilters(Request $request): array
    {
        return [
            'keyword' => trim((string)$request->input('keyword', '')),
            'consignment_date' => trim((string)$request->input('consignment_date', '')),
            'bill_key' => trim((string)$request->input('bill_key', '')),
            'ship_key' => trim((string)$request->input('ship_key', '')),
            'provider_key' => trim((string)$request->input('provider_key', '')),
            'consignee_key' => trim((string)$request->input('consignee_key', '')),
            'remark_key' => trim((string)$request->input('remark_key', '')),
            'status_view' => trim((string)$request->input('status_view', '')),
        ];
    }

    private function orderPayload(Request $request): array
    {
        $payload = [
            'id' => (int)$request->post('id', 0),
            'sales_order_id' => (int)$request->post('sales_order_id', 0),
            'service_provider_id' => (int)$request->post('service_provider_id', 0),
            'export_company' => trim((string)$request->post('export_company', '')),
            'export_company_contact' => trim((string)$request->post('export_company_contact', '')),
            'export_company_phone' => trim((string)$request->post('export_company_phone', '')),
            'export_company_email' => trim((string)$request->post('export_company_email', '')),
            'export_company_address' => trim((string)$request->post('export_company_address', '')),
            'consignee_company' => trim((string)$request->post('consignee_company', '')),
            'consignee_contact' => trim((string)$request->post('consignee_contact', '')),
            'consignee_phone' => trim((string)$request->post('consignee_phone', '')),
            'consignee_email' => trim((string)$request->post('consignee_email', '')),
            'consignee_address' => trim((string)$request->post('consignee_address', '')),
            'order_date' => trim((string)$request->post('order_date', '')),
            'ship_name' => trim((string)$request->post('ship_name', '')),
            'voyage_no' => trim((string)$request->post('voyage_no', '')),
            'container_no' => trim((string)$request->post('container_no', '')),
            'seal_no' => trim((string)$request->post('seal_no', '')),
            'customs_declaration_no' => trim((string)$request->post('customs_declaration_no', '')),
            'bill_of_lading_no' => trim((string)$request->post('bill_of_lading_no', '')),
            'logistics_no' => trim((string)$request->post('logistics_no', '')),
            'inspection_date' => trim((string)$request->post('inspection_date', '')),
            'consignment_date' => trim((string)$request->post('consignment_date', '')),
            'etd' => trim((string)$request->post('etd', '')),
            'eta' => trim((string)$request->post('eta', '')),
            'container_loaded_at' => trim((string)$request->post('container_loaded_at', '')),
            'actual_departure_date' => trim((string)$request->post('actual_departure_date', '')),
            'loading_port_code' => trim((string)$request->post('loading_port_code', '')),
            'destination_port_code' => trim((string)$request->post('destination_port_code', '')),
            'transport_mode_code' => trim((string)$request->post('transport_mode_code', '')),
            'status' => trim((string)$request->post('status', 'CREATED')),
            'remark' => trim((string)$request->post('remark', '')),
            'items_json' => (string)json_encode($this->orderItems($request), JSON_UNESCAPED_UNICODE),
        ];

        foreach (range(1, 10) as $index) {
            $payload['shuxing' . $index] = trim((string)$request->post('shuxing' . $index, ''));
        }

        return $payload;
    }

    private function orderItems(Request $request): array
    {
        $rawItems = $request->post('items', []);
        $items = is_array($rawItems) ? array_values(array_filter($rawItems, 'is_array')) : [];

        return array_map(static fn (array $item): array => [
            'sales_order_item_id' => (int)($item['sales_order_item_id'] ?? 0),
            'quantity' => (string)($item['quantity'] ?? '0'),
        ], $items);
    }

    private function downloadResponse(array $payload): Response
    {
        $content = (string)($payload['content'] ?? '');
        $fileName = trim((string)($payload['file_name'] ?? 'shipping-document.xls'));
        if ($fileName === '') {
            $fileName = 'shipping-document.xls';
        }

        return response($content)->withHeaders([
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8' . "''" . rawurlencode($fileName),
        ]);
    }

    private function assertVisibleShippingOrderIds(array $ids, ?array $allowedUserIds): void
    {
        if ($ids === []) {
            throw new BusinessException('请选择出运单');
        }

        $query = ShippingOrder::queryNotDeleted();
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $visibleCount = (int)$query->whereIn('id', $ids)->count();
        if ($visibleCount !== count($ids)) {
            throw new BusinessException('出运单不存在或无权操作');
        }
    }

    private function shippingExportTask(int $taskId): array
    {
        $task = (new ReportExportTaskService())->taskDetail($taskId, CurrentUserContext::userId());
        if ((string)($task['dataset'] ?? '') !== 'shipping') {
            throw new BusinessException('导出任务不属于出运单');
        }

        return $task;
    }

}
