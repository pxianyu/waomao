<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\Warehouse;
use app\merchant\repository\inventory\InventoryRepository;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\inventory\InventoryOutOrderFormService;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\inventory\InventoryOutboundFormService;
use app\merchant\service\legacy\LegacyPageDetailService;
use app\merchant\service\product\ProductCrudService;
use app\merchant\service\system\DataScopeService;
use app\merchant\support\inventory\InventoryPageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;

final class InventoryOutboundController extends BaseController
{
    /**
     * 获取待出库页面结构。
     */
    public function pendingMeta(Request $request): Response
    {
        $meta = InventoryPageRegistry::scene('kc_daichuku_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '待出库销售订单'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? [])),
            'warehouseOptions' => Warehouse::enabledOptions(true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取待出库销售订单列表。
     */
    public function pendingList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->pendingOutPage(
            $pageQuery,
            [
                'bianhao' => trim((string)($request->input('bianhao', '') ?: $request->input('keyword', ''))),
                'djdate' => trim((string)$request->input('djdate', '')),
                'outbound_status' => trim((string)$request->input('outbound_status', '')),
            ],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取出库仓库选项。
     */
    public function warehouses(Request $request): Response
    {
        return $this->success(['options' => Warehouse::enabledOptions(true)]);
    }

    /**
     * 获取销售出库表单。
     */
    public function pendingForm(Request $request): Response
    {
        return $this->success([
            'payload' => (new InventoryOutboundFormService())->pagePayload(
                (int)$request->input('sales_order_id', 0),
                CurrentUserContext::userId(),
                (int)$request->input('warehouse_id', 0)
            ),
        ]);
    }

    /**
     * 从销售订单创建出库单。
     */
    public function createOrder(Request $request): Response
    {
        $service = new InventoryOutboundFormService();
        $items = $request->post('items', null);
        if (!is_array($items)) {
            return $this->success($service->quickCreate(
                (int)$request->post('sales_order_id', 0),
                (int)$request->post('warehouse_id', 0),
                CurrentUserContext::userId()
            ), '出库单已创建');
        }

        return $this->success($service->save([
            'sales_order_id' => (int)$request->post('sales_order_id', 0),
            'warehouse_id' => (int)$request->post('warehouse_id', 0),
            'out_date' => trim((string)$request->post('out_date', '')),
            'remark' => trim((string)$request->post('remark', '')),
            'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], CurrentUserContext::userId()), '出库单已创建');
    }

    /**
     * 获取出库单页面结构。
     */
    public function orderMeta(Request $request): Response
    {
        $meta = InventoryPageRegistry::scene('kc_chuku_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '出库单管理'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? [])),
            'warehouseOptions' => Warehouse::enabledOptions(true),
            'productCategoryOptions' => (new ProductCrudService())->productCategoryOptions(),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取出库单列表。
     */
    public function orderList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->outOrderPage(
            $pageQuery,
            [
                'bianhao' => trim((string)$request->input('bianhao', '')),
                'djdate' => trim((string)$request->input('djdate', '')),
                'source_type' => trim((string)$request->input('source_type', '')),
                'warehouse_name' => trim((string)$request->input('warehouse_name', '')),
                'beizhu' => trim((string)$request->input('beizhu', '')),
            ],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取出库单明细。
     */
    public function orderDetail(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        if ($id <= 0) {
            throw new BusinessException('出库单不存在');
        }

        $query = InventoryOutOrder::query()->whereKey($id);
        TenantScopeFilter::apply($query);
        DataScopeFilter::apply(
            $query,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId()),
            'owner_user_id'
        );
        if (!$query->exists()) {
            throw new BusinessException('出库单不存在');
        }

        return $this->success(['payload' => (new LegacyPageDetailService())->outOrderDetail($id)]);
    }

    /**
     * 获取其他出库单可选产品列表。
     */
    public function orderProducts(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryOutOrderFormService())->productPage(
            $pageQuery,
            [
                'warehouse_id' => (int)$request->input('warehouse_id', 0),
                'keyword' => trim((string)$request->input('keyword', '')),
                'name_zh' => trim((string)$request->input('name_zh', '')),
                'spec_zh' => trim((string)$request->input('spec_zh', '')),
                'attr1' => trim((string)$request->input('attr1', '')),
                'batch_keyword' => trim((string)$request->input('batch_keyword', '')),
                'category_id' => (int)$request->input('category_id', 0),
            ]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存其他出库单。
     */
    public function saveOrder(Request $request): Response
    {
        $payload = [
            'warehouse_id' => (int)$request->input('warehouse_id', $request->input('cangku_id', 0)),
            'out_date' => trim((string)$request->input('out_date', $request->input('djdate', ''))),
            'remark' => trim((string)$request->input('remark', $request->input('beizhu', ''))),
            'customer_name' => trim((string)$request->input('customer_name', '')),
            'items_json' => $request->input('items_json', null),
            'items' => $request->input('items', []),
        ];

        for ($index = 1; $index <= 10; $index++) {
            $fieldKey = 'attr' . $index;
            $payload[$fieldKey] = trim((string)$request->input($fieldKey, ''));
        }

        return $this->success((new InventoryOutOrderFormService())->save($payload, CurrentUserContext::userId()), '出库单已保存');
    }

    /**
     * 删除出库单。
     */
    public function deleteOrder(Request $request): Response
    {
        return $this->success([
            'deleted' => (new InventoryOutboundFormService())->deleteOrders(
                $this->parseIds($request->post('ids', [])),
                CurrentUserContext::userId()
            ),
        ], '出库单已删除');
    }

}
