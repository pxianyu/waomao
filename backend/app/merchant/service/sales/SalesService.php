<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\repository\sales\PurchaseTriggerRepository;
use app\merchant\repository\sales\QuotationRepository;
use app\merchant\repository\sales\SalesOrderRepository;
use app\merchant\repository\sales\SampleOrderRepository;
use app\service\BaseService;

class SalesService extends BaseService
{
    /** 报价单查询与操作使用的商户权限。 */
    private const string PAGE_QUOTATION_LIST = 'waimao.page.yw_baojiadan_list';
    /** 样品单查询与操作使用的商户权限。 */
    private const string PAGE_SAMPLE_ORDER_LIST = 'waimao.page.yw_yangpindan_list';
    /** 销售单查询与操作使用的商户权限。 */
    private const string PAGE_SALES_ORDER_LIST = 'waimao.page.yw_xiaoshoudingdan_list';

    public function quotationPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new QuotationRepository())->page(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_QUOTATION_LIST),
            $filters
        );
    }

    public function sampleOrderPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new SampleOrderRepository())->page(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SAMPLE_ORDER_LIST),
            $filters
        );
    }

    public function salesOrderPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new SalesOrderRepository())->page(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_ORDER_LIST),
            $filters
        );
    }

    public function cloneQuotation(int $quotationId, int $currentUserId = 0): array
    {
        if ($quotationId <= 0) {
            throw new BusinessException('报价单ID不能为空');
        }

        $allowedUserIds = $currentUserId > 0 ? $this->dataScopeUserIds($currentUserId, self::PAGE_QUOTATION_LIST) : null;
        return (new QuotationRepository())->cloneById($quotationId, $allowedUserIds);
    }

    public function cloneSalesOrder(int $salesOrderId, int $currentUserId = 0): array
    {
        if ($salesOrderId <= 0) {
            throw new BusinessException('销售单ID不能为空');
        }

        $allowedUserIds = $currentUserId > 0 ? $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_ORDER_LIST) : null;
        return (new SalesOrderRepository())->cloneById($salesOrderId, $allowedUserIds);
    }

    public function createPurchaseFromSales(int $salesOrderId, int $supplierId, int $currentUserId): array
    {
        if ($salesOrderId <= 0 || $supplierId <= 0) {
            throw new BusinessException('销售单和供应商参数必填');
        }

        return (new PurchaseTriggerRepository())->createFromSalesOrder(
            $salesOrderId,
            $supplierId,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SALES_ORDER_LIST)
        );
    }
}
