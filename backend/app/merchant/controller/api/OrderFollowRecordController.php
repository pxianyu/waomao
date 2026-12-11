<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\order\OrderFollowRecordService;
use Webman\Http\Request;
use Webman\Http\Response;

final class OrderFollowRecordController extends BaseController
{
    public function salesMeta(): Response
    {
        return $this->success((new OrderFollowRecordService())->meta(OrderFollowRecordService::SALES));
    }

    public function purchaseMeta(): Response
    {
        return $this->success((new OrderFollowRecordService())->meta(OrderFollowRecordService::PURCHASE));
    }

    public function salesList(Request $request): Response
    {
        return $this->list($request, OrderFollowRecordService::SALES);
    }

    public function purchaseList(Request $request): Response
    {
        return $this->list($request, OrderFollowRecordService::PURCHASE);
    }

    public function salesDetail(Request $request): Response
    {
        return $this->detail($request, OrderFollowRecordService::SALES);
    }

    public function purchaseDetail(Request $request): Response
    {
        return $this->detail($request, OrderFollowRecordService::PURCHASE);
    }

    public function updateSales(Request $request): Response
    {
        return $this->update($request, OrderFollowRecordService::SALES);
    }

    public function updatePurchase(Request $request): Response
    {
        return $this->update($request, OrderFollowRecordService::PURCHASE);
    }

    public function deleteSales(Request $request): Response
    {
        return $this->deleteRecords($request, OrderFollowRecordService::SALES);
    }

    public function deletePurchase(Request $request): Response
    {
        return $this->deleteRecords($request, OrderFollowRecordService::PURCHASE);
    }

    private function list(Request $request, string $domain): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new OrderFollowRecordService())->page(
            $domain,
            $pageQuery,
            (string)$request->input('order_no', ''),
            CurrentUserContext::userId()
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    private function detail(Request $request, string $domain): Response
    {
        return $this->success([
            'detail' => (new OrderFollowRecordService())->detail(
                $domain,
                (int)$request->input('id', 0),
                CurrentUserContext::userId()
            ),
        ]);
    }

    private function update(Request $request, string $domain): Response
    {
        return $this->success([
            'detail' => (new OrderFollowRecordService())->update(
                $domain,
                (array)$request->post(),
                CurrentUserContext::userId()
            ),
        ], '跟踪记录已保存');
    }

    private function deleteRecords(Request $request, string $domain): Response
    {
        return $this->success([
            'deleted_count' => (new OrderFollowRecordService())->delete(
                $domain,
                $this->parseIds($request->post('ids', [])),
                CurrentUserContext::userId()
            ),
        ], '跟踪记录已删除');
    }
}
