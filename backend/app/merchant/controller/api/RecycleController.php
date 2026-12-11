<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\recycle\RecycleRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\system\DataScopeService;
use Webman\Http\Request;
use Webman\Http\Response;

final class RecycleController extends BaseController
{
    /** 获取客户回收站列表。 */
    public function customers(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new RecycleRepository())->customerPage($pageQuery, [
            'customer_no' => trim((string)$request->input('customer_no', '')),
            'name_zh' => trim((string)$request->input('name_zh', '')),
            'country_keyword' => trim((string)$request->input('country_keyword', '')),
            'source_code' => trim((string)$request->input('source_code', '')),
            'contact_name' => trim((string)$request->input('contact_name', '')),
            'email' => trim((string)$request->input('email', '')),
            'phone' => trim((string)$request->input('phone', '')),
            'follow_status_code' => trim((string)$request->input('follow_status_code', '')),
            'owner_user_id' => trim((string)$request->input('owner_user_id', '')),
            'whatsapp' => trim((string)$request->input('whatsapp', '')),
            'remark' => trim((string)$request->input('remark', '')),
        ], $this->customerDataScopeUserIds());

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /** 获取产品回收站列表。 */
    public function products(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new RecycleRepository())->productPage($pageQuery, [
            'product_no' => trim((string)$request->input('product_no', '')),
            'sku_no' => trim((string)$request->input('sku_no', '')),
            'name_zh' => trim((string)$request->input('name_zh', '')),
            'name_en' => trim((string)$request->input('name_en', '')),
            'spec_en' => trim((string)$request->input('spec_en', '')),
            'hs_code' => trim((string)$request->input('hs_code', '')),
            'attr1' => trim((string)$request->input('attr1', '')),
        ], $this->productDataScopeUserIds());

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /** 获取采购订单回收站列表。 */
    public function procurementOrders(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new RecycleRepository())->purchasePage($pageQuery, $this->purchaseDataScopeUserIds());

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /** 获取销售订单回收站列表。 */
    public function salesOrders(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new RecycleRepository())->salesPage($pageQuery, $this->salesDataScopeUserIds());

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /** 恢复回收站记录。 */
    public function restore(Request $request): Response
    {
        $id = (int)$request->post('id', 0);
        if ($id <= 0) {
            throw new BusinessException('恢复ID不能为空');
        }

        $entityType = trim((string)$request->post('entityType', ''));
        if (!(new RecycleRepository())->restore(
            $entityType,
            $id,
            CurrentUserContext::userId(),
            $this->entityDataScopeUserIds($entityType)
        )) {
            throw new BusinessException('恢复失败，请检查实体类型和ID');
        }

        return $this->success([], '记录已恢复');
    }

    /** 彻底删除回收站记录及其受管明细。 */
    public function hardDelete(Request $request): Response
    {
        $id = (int)$request->post('id', 0);
        if ($id <= 0) {
            throw new BusinessException('删除ID不能为空');
        }

        $entityType = trim((string)$request->post('entityType', ''));
        if (!(new RecycleRepository())->hardDelete(
            $entityType,
            $id,
            $this->entityDataScopeUserIds($entityType)
        )) {
            throw new BusinessException('彻底删除失败，请检查实体类型和ID');
        }

        return $this->success([], '记录已彻底删除');
    }

    private function customerDataScopeUserIds(): ?array
    {
        return (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(),
            'waimao.page.custom_list'
        );
    }

    private function productDataScopeUserIds(): ?array
    {
        return (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(),
            'waimao.page.product_list'
        );
    }

    private function purchaseDataScopeUserIds(): ?array
    {
        return (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(),
            'waimao.page.yw_caigoudingdan_list'
        );
    }

    private function salesDataScopeUserIds(): ?array
    {
        return (new DataScopeService())->resolveAllowedUserIds(
            CurrentUserContext::userId(),
            'waimao.page.yw_xiaoshoudingdan_list'
        );
    }

    private function entityDataScopeUserIds(string $entityType): ?array
    {
        return match ($entityType) {
            'customer' => $this->customerDataScopeUserIds(),
            'product' => $this->productDataScopeUserIds(),
            'purchase' => $this->purchaseDataScopeUserIds(),
            'sales' => $this->salesDataScopeUserIds(),
            default => null,
        };
    }
}
