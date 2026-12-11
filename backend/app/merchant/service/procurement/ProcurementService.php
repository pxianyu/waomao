<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\repository\procurement\ProcurementRepository;
use app\merchant\repository\product\SupplierRepository;
use app\merchant\repository\sales\PurchaseTriggerRepository;

class ProcurementService extends BaseService
{
    /** 采购单查询与操作使用的商户权限。 */
    private const string PAGE_PURCHASE_ORDER_LIST = 'waimao.page.yw_caigoudingdan_list';

    public function pendingSalesOrderPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ProcurementRepository())->pendingSalesOrderPage(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId),
            $filters
        );
    }

    public function purchaseOrderPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ProcurementRepository())->purchaseOrderPage(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_PURCHASE_ORDER_LIST),
            $filters
        );
    }

    public function boardStats(int $currentUserId): array
    {
        return (new ProcurementRepository())->boardStats(
            $this->dataScopeUserIds($currentUserId, self::PAGE_PURCHASE_ORDER_LIST)
        );
    }

    public function batchCreateFromSales(array $salesOrderIds, int $supplierId, int $currentUserId): array
    {
        $filteredIds = array_values(array_unique(array_filter(array_map('intval', $salesOrderIds), static fn (int $id): bool => $id > 0)));
        if ($filteredIds === [] || $supplierId <= 0) {
            throw new BusinessException('参数错误: 销售单列表和供应商不能为空');
        }
        if ((new SupplierRepository())->find($supplierId) === null) {
            throw new BusinessException('供应商不存在或已删除');
        }

        $triggerRepository = new PurchaseTriggerRepository();
        $allowedUserIds = $this->dataScopeUserIds($currentUserId);
        $created = [];
        $errors = [];
        foreach ($filteredIds as $salesOrderId) {
            try {
                $created[] = $triggerRepository->createFromSalesOrder($salesOrderId, $supplierId, $allowedUserIds);
            } catch (\Throwable $exception) {
                $errors[] = ['sales_order_id' => $salesOrderId, 'error' => $exception->getMessage()];
            }
        }

        if ($created === []) {
            throw new BusinessException('批量采购失败: ' . ($errors[0]['error'] ?? '未知错误'));
        }

        return [
            'success_count' => count($created),
            'fail_count' => count($errors),
            'items' => $created,
            'errors' => $errors,
        ];
    }

}
