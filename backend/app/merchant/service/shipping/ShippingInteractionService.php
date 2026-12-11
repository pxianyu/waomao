<?php

declare(strict_types=1);

namespace app\merchant\service\shipping;

use app\exception\BusinessException;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\shipping\ShippingRepository;
use app\merchant\repository\support\DataScopeFilter;

final class ShippingInteractionService
{
    /** 当前单据对外提供的状态筛选项。 */
    private const array STATUS_OPTIONS = ['CREATED', 'SHIPPING', 'COMPLETED', 'EXCEPTION'];

    /** 更新出运单运输状态并同步销售单出运状态。 */
    public function updateStatus(int $shippingOrderId, string $status, int $currentUserId, ?array $allowedUserIds): void
    {
        $status = match (trim($status)) {
            '准备运输' => 'CREATED',
            '运输中' => 'SHIPPING',
            '已完成' => 'COMPLETED',
            '运输异常' => 'EXCEPTION',
            default => strtoupper(trim($status)),
        };
        if (!in_array($status, self::STATUS_OPTIONS, true)) {
            throw new BusinessException('运输状态不正确');
        }

        $row = $this->shippingOrderRow($shippingOrderId, $allowedUserIds);
        if (strtoupper((string)($row['status'] ?? '')) === $status) {
            return;
        }

        $now = ShippingOrder::nowString();
        ShippingOrder::queryNotDeleted()->where('id', $shippingOrderId)->update([
            'status' => $status,
            'owner_user_id' => $currentUserId > 0 ? $currentUserId : ((int)($row['owner_user_id'] ?? 0) ?: null),
            'updated_at' => $now,
        ]);

        (new ShippingRepository())->syncSalesOrderShippingStatusByIds([(int)($row['sales_order_id'] ?? 0)]);
    }

    private function shippingOrderRow(int $shippingOrderId, ?array $allowedUserIds): array
    {
        $query = ShippingOrder::queryNotDeleted('sho')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'sho.sales_order_id')
            ->where('sho.id', $shippingOrderId)
            ->select([
                'sho.id',
                'sho.shipping_no',
                'sho.sales_order_id',
                'sho.status',
                'sho.owner_user_id',
                'so.sales_no',
            ]);
        DataScopeFilter::apply($query, $allowedUserIds, 'sho.owner_user_id');

        $row = $query->first();
        if ($row === null) {
            throw new BusinessException('出运单不存在或无权限');
        }

        return $row->toArray();
    }

}
