<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\InventoryInOrder;
use app\merchant\model\Warehouse;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\inventory\InventoryRepository;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\inventory\InventoryInboundFormService;
use app\merchant\service\legacy\LegacyPageDetailService;
use app\merchant\service\system\DataScopeService;
use app\merchant\support\inventory\InventoryPageRegistry;
use Webman\Http\Request;
use Webman\Http\Response;

final class InventoryInboundController extends BaseController
{
    /**
     * 获取待入库页面结构。
     */
    public function pendingMeta(Request $request): Response
    {
        $meta = InventoryPageRegistry::scene('kc_dairuku_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '待入库采购订单'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? [])),
            'warehouseOptions' => Warehouse::enabledOptions(true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取待入库采购订单列表。
     */
    public function pendingList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->pendingInPage(
            $pageQuery,
            [
                'bianhao' => trim((string)$request->input('bianhao', (string)$request->input('keyword', ''))),
                'djdate' => trim((string)$request->input('djdate', '')),
                'inbound_status' => trim((string)$request->input('inbound_status', '')),
            ],
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId())
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取入库仓库选项。
     */
    public function warehouses(Request $request): Response
    {
        return $this->success(['options' => Warehouse::enabledOptions(true)]);
    }

    /**
     * 获取采购入库表单。
     */
    public function pendingForm(Request $request): Response
    {
        return $this->success([
            'payload' => (new InventoryInboundFormService())->pagePayload(
                (int)$request->input('purchase_order_id', 0),
                CurrentUserContext::userId()
            ),
        ]);
    }

    /**
     * 从采购订单创建入库单。
     */
    public function createOrder(Request $request): Response
    {
        $service = new InventoryInboundFormService();
        $items = $request->post('items', null);
        if (!is_array($items)) {
            return $this->success($service->quickCreate(
                (int)$request->post('purchase_order_id', 0),
                (int)$request->post('warehouse_id', 0),
                CurrentUserContext::userId()
            ), '入库单已创建');
        }

        return $this->success($service->save([
            'purchase_order_id' => (int)$request->post('purchase_order_id', 0),
            'warehouse_id' => (int)$request->post('warehouse_id', 0),
            'in_date' => trim((string)$request->post('in_date', '')),
            'remark' => trim((string)$request->post('remark', '')),
            'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], CurrentUserContext::userId()), '入库单已创建');
    }

    /**
     * 获取入库单页面结构。
     */
    public function orderMeta(Request $request): Response
    {
        $meta = InventoryPageRegistry::scene('kc_ruku_list');

        return $this->success([
            'title' => (string)($meta['title'] ?? '入库单管理'),
            'searchFields' => $this->pageSearchFields((array)($meta['filters'] ?? [])),
            'warehouseOptions' => Warehouse::enabledOptions(true),
            'columns' => $this->pageColumns((array)($meta['columns'] ?? [])),
        ]);
    }

    /**
     * 获取入库单列表。
     */
    public function orderList(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new InventoryRepository())->inOrderPage(
            $pageQuery,
            [
                'bianhao' => trim((string)$request->input('bianhao', (string)$request->input('keyword', ''))),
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
     * 获取入库单明细。
     */
    public function orderDetail(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        if ($id <= 0) {
            throw new BusinessException('入库单不存在');
        }

        $query = InventoryInOrder::query()->whereKey($id);
        TenantScopeFilter::apply($query);
        DataScopeFilter::apply(
            $query,
            (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId()),
            'owner_user_id'
        );
        if (!$query->exists()) {
            throw new BusinessException('入库单不存在');
        }

        return $this->success(['payload' => (new LegacyPageDetailService())->inOrderDetail($id)]);
    }

    /**
     * 获取其他入库单可选产品列表。
     */
    public function orderProducts(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new \app\merchant\service\inventory\InventoryInOrderFormService())->productPage(
            $pageQuery,
            [
                'warehouse_id' => (int)$request->input('warehouse_id', 0),
                'keyword' => trim((string)$request->input('keyword', '')),
                'name_zh' => trim((string)$request->input('name_zh', '')),
                'spec_en' => trim((string)$request->input('spec_en', '')),
                'attr1' => trim((string)$request->input('attr1', '')),
                'batch_keyword' => trim((string)$request->input('batch_keyword', '')),
                'category_id' => (int)$request->input('category_id', 0),
            ]
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存其他入库单。
     */
    public function saveOrder(Request $request): Response
    {
        return $this->success((new \app\merchant\service\inventory\InventoryInOrderFormService())->save(
            [
                'warehouse_id' => (int)$request->input('warehouse_id', $request->input('cangku_id', 0)),
                'in_date' => trim((string)$request->input('in_date', $request->input('djdate', ''))),
                'remark' => trim((string)$request->input('remark', $request->input('beizhu', ''))),
                'items_json' => $request->input('items_json', null),
                'items' => $request->input('items', []),
            ],
            CurrentUserContext::userId()
        ), '入库单已保存');
    }

    /**
     * 删除入库单。
     */
    public function deleteOrder(Request $request): Response
    {
        return $this->success([
            'deleted' => (new InventoryInboundFormService())->deleteOrders(
                $this->parseIds($request->post('ids', [])),
                CurrentUserContext::userId()
            ),
        ], '入库单已删除');
    }

}
