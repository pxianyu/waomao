<?php

declare(strict_types=1);

namespace app\merchant\service\shipping;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\repository\shipping\ShippingRepository;

class ShippingService extends BaseService
{
    /** 出运单查询与操作使用的商户权限。 */
    private const string PAGE_SHIPPING_ORDER_LIST = 'waimao.page.yw_chuyun_list';

    public function pendingSalesOrderPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ShippingRepository())->pendingSalesOrderPage(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId),
            $filters
        );
    }

    public function shippingOrderPage(PaginationDTO $pageQuery, int $currentUserId, array $filters = []): array
    {
        return (new ShippingRepository())->shippingOrderPage(
            $pageQuery,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST),
            $filters
        );
    }

    public function createFromSalesOrder(int $salesOrderId, int $currentUserId): array
    {
        if ($salesOrderId <= 0) {
            throw new BusinessException('参数错误: 销售订单不能为空');
        }
        return (new ShippingRepository())->createFromSalesOrder(
            $salesOrderId,
            $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST)
        );
    }

    public function boardStats(int $currentUserId): array
    {
        return (new ShippingRepository())->boardStats(
            $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST)
        );
    }

    public function boardPageData(int $currentUserId, array $filters = [], int $page = 1, int $limit = 30): array
    {
        return (new ShippingRepository())->boardPage(
            $this->dataScopeUserIds($currentUserId, self::PAGE_SHIPPING_ORDER_LIST),
            $filters,
            $page,
            $limit
        );
    }
}
