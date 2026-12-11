<?php

declare(strict_types=1);

namespace app\merchant\repository\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\SalesOrder;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\service\procurement\ProcurementOrderFormPayloadService;
use app\merchant\service\procurement\PurchaseOrderPayableSyncService;
use support\Db;

class PurchaseTriggerRepository
{
    /** 系统为采购单生成编号时使用的前缀。 */
    private const string PURCHASE_NO_PREFIX = 'PO';
    /** 单据编号随机后缀最小值。 */
    private const int RANDOM_SUFFIX_MIN = 0;
    /** 单据编号随机后缀最大值。 */
    private const int RANDOM_SUFFIX_MAX = 999;
    /** 单据编号随机后缀的补零宽度。 */
    private const int RANDOM_SUFFIX_LENGTH = 3;

    public function createFromSalesOrder(int $salesOrderId, int $supplierId, ?array $allowedUserIds = null): array
    {
        return Db::connection()->transaction(function () use ($salesOrderId, $supplierId, $allowedUserIds): array {
            $salesOrder = $this->findSalesOrder($salesOrderId, $allowedUserIds);
            $items = $this->listSalesItems($salesOrderId);
            $purchaseOrder = $this->createPurchaseOrder([
                'sales_order_id' => $salesOrderId,
                'supplier_id' => $supplierId,
                'owner_user_id' => (int)($salesOrder['owner_user_id'] ?? 0),
                'items' => $items,
            ]);
            $inserted = $this->createPurchaseItems((int)$purchaseOrder->id, $items);
            (new PurchaseOrderPayableSyncService())->sync($purchaseOrder);

            return [
                'purchase_order' => $purchaseOrder->toArray(),
                'item_count' => $inserted,
                'sales_no' => $salesOrder['sales_no'],
            ];
        });
    }

    private function findSalesOrder(int $salesOrderId, ?array $allowedUserIds): array
    {
        $query = SalesOrder::queryNotDeleted()->where('id', $salesOrderId);
        DataScopeFilter::apply($query, $allowedUserIds, 'owner_user_id');
        $salesOrder = $query->first();
        if ($salesOrder === null) {
            throw new BusinessException('销售单不存在、已删除或无权限');
        }
        return $salesOrder->toArray();
    }

    private function listSalesItems(int $salesOrderId): array
    {
        $rows = (new ProcurementOrderFormPayloadService())->remainingSalesItems($salesOrderId);
        if ($rows === []) {
            throw new BusinessException('销售单没有待采购明细，无法创建采购单');
        }

        return array_map(static function (array $row): array {
            $quantity = (float)($row['current_purchase_qty'] ?? 0);
            $unitPrice = Money::format($row['unit_price'] ?? '0');

            return [
                'product_id' => (int)($row['product_id'] ?? 0),
                'quantity' => $quantity,
                'unit_code' => (string)($row['unit_code'] ?? ''),
                'unit_price' => $unitPrice,
                'amount' => Money::mul((string)$quantity, $unitPrice),
            ];
        }, $rows);
    }

    private function createPurchaseOrder(array $input): PurchaseOrder
    {
        $salesOrderId = (int)($input['sales_order_id'] ?? 0);
        $supplierId = (int)($input['supplier_id'] ?? 0);
        $ownerUserId = (int)($input['owner_user_id'] ?? 0);
        $items = is_array($input['items'] ?? null) ? $input['items'] : [];
        $totalAmount = '0';
        foreach ($items as $item) {
            $totalAmount = Money::add($totalAmount, $item['amount'] ?? '0');
        }

        $now = PurchaseOrder::nowString();
        $numbers = new DocumentNumberService();
        $model = PurchaseOrder::query()->create(TenantScopeFilter::fill([
            'purchase_no' => $numbers->temporary('caigoudingdan', 'CG'),
            'sales_order_id' => $salesOrderId,
            'supplier_id' => $supplierId,
            'order_date' => date('Y-m-d'),
            'purchase_status_code' => 'ORDERED',
            'total_amount' => Money::format($totalAmount),
            'paid_amount' => '0.0000',
            'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        $numbers->assign($model, 'purchase_no', 'caigoudingdan', 'CG');
        return $model;
    }

    private function createPurchaseItems(int $purchaseOrderId, array $items): int
    {
        $rows = [];
        $now = PurchaseOrderItem::nowString();
        foreach ($items as $item) {
            $rows[] = TenantScopeFilter::fill([
                'purchase_order_id' => $purchaseOrderId,
                'product_id' => (int)$item['product_id'],
                'quantity' => (float)$item['quantity'],
                'received_qty' => 0,
                'unit_code' => (string)$item['unit_code'],
                'unit_price' => Money::format($item['unit_price'] ?? '0'),
                'amount' => Money::format($item['amount'] ?? '0'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            PurchaseOrderItem::query()->insert($chunk);
        }

        return count($rows);
    }

}
