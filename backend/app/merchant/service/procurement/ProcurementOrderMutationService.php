<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\Product;
use app\merchant\model\RecycleRecord;
use app\merchant\model\Supplier;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use support\Db;

final class ProcurementOrderMutationService
{
    public function save(array $payload, int $currentUserId): array
    {
        $orderId = max(0, (int)($payload['id'] ?? 0));
        $supplierId = max(0, (int)($payload['supplier_id'] ?? 0));
        $items = $this->resolveItems((array)json_decode((string)($payload['items_json'] ?? '[]'), true));
        if ($supplierId <= 0) {
            throw new BusinessException('请选择供应商');
        }
        if ($items === []) {
            throw new BusinessException('请至少添加一个产品');
        }

        return Db::connection()->transaction(function () use ($payload, $currentUserId, $orderId, $supplierId, $items): array {
            $supplier = Supplier::queryNotDeleted()->find($supplierId);
            if ($supplier === null) {
                throw new BusinessException('供应商不存在');
            }

            $now = PurchaseOrder::nowString();
            $data = $this->payloadData($payload, $currentUserId, $supplierId, $items, $now);
            $order = $orderId > 0
                ? $this->updateOrder($orderId, $data)
                : $this->createOrder($data, $now);

            $this->replaceItems((int)$order->id, $items, $now);
            (new PurchaseOrderPayableSyncService())->sync($order);

            return ['id' => (int)$order->id, 'purchase_no' => (string)$order->purchase_no];
        });
    }

    public function delete(array $ids, int $currentUserId): int
    {
        $idList = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($idList === []) {
            throw new BusinessException('请先勾选记录');
        }

        return Db::connection()->transaction(function () use ($idList, $currentUserId): int {
            $now = PurchaseOrder::nowString();

            $orders = PurchaseOrder::queryNotDeleted()->whereIn('id', $idList)->get();
            $payableSync = new PurchaseOrderPayableSyncService();
            foreach ($orders as $order) {
                if ($order instanceof PurchaseOrder) {
                    $payableSync->deleteForOrder($order);
                }
            }

            $count = PurchaseOrder::queryNotDeleted()->whereIn('id', $idList)->update([
                'deleted_at' => $now,
                'deleted_by' => $currentUserId > 0 ? $currentUserId : null,
                'updated_at' => $now,
            ]);

            foreach ($idList as $id) {
                RecycleRecord::query()->create(TenantScopeFilter::fill([
                    'entity_type' => 'purchase',
                    'entity_id' => $id,
                    'deleted_by' => $currentUserId > 0 ? $currentUserId : null,
                    'deleted_at' => $now,
                    'status' => 'DELETED',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }

            return (int)$count;
        });
    }

    private function payloadData(array $payload, int $currentUserId, int $supplierId, array $items, string $now): array
    {
        $otherFeeAmount = Money::format($payload['other_fee_amount'] ?? '0');
        $discountAmount = Money::format($payload['discount_amount'] ?? '0');
        $detailAmount = array_reduce(
            $items,
            static fn (string $sum, array $item): string => Money::add($sum, $item['amount'] ?? '0'),
            '0.0000'
        );
        $totalAmount = Money::format(Money::sub(Money::add($detailAmount, $otherFeeAmount), $discountAmount));

        $data = [
            'sales_order_id' => $this->salesOrderId($payload),
            'supplier_id' => $supplierId,
            'order_date' => trim((string)($payload['order_date'] ?? '')) ?: date('Y-m-d'),
            'expected_delivery_date' => trim((string)($payload['expected_delivery_date'] ?? '')) ?: null,
            'purchase_status_code' => trim((string)($payload['purchase_status_code'] ?? '已下单')) ?: '已下单',
            'total_amount' => $totalAmount,
            'owner_user_id' => $currentUserId > 0 ? $currentUserId : null,
            'remark' => trim((string)($payload['remark'] ?? '')),
            'folder_path' => trim((string)($payload['folder_path'] ?? '')),
            'other_fee_amount' => $otherFeeAmount,
            'discount_amount' => $discountAmount,
            'updated_at' => $now,
        ];
        foreach (range(1, 10) as $index) {
            $data['shuxing' . $index] = trim((string)($payload['shuxing' . $index] ?? ''));
        }
        return $data;
    }

    private function updateOrder(int $orderId, array $data): PurchaseOrder
    {
        $order = PurchaseOrder::queryNotDeleted()->find($orderId);
        if ($order === null) {
            throw new BusinessException('采购订单不存在');
        }
        $data['owner_user_id'] = (int)($order->owner_user_id ?? 0) > 0 ? (int)$order->owner_user_id : $data['owner_user_id'];
        $order->fill($data)->save();
        PurchaseOrderItem::queryByPurchaseOrderId($orderId)->delete();
        return $order;
    }

    private function createOrder(array $data, string $now): PurchaseOrder
    {
        $numbers = new DocumentNumberService();
        $data['purchase_no'] = $numbers->temporary('caigoudingdan', 'CG');
        $data['paid_amount'] = 0;
        $data['created_at'] = $now;
        $order = PurchaseOrder::query()->create(TenantScopeFilter::fill($data));
        $numbers->assign($order, 'purchase_no', 'caigoudingdan', 'CG');
        return $order;
    }

    private function replaceItems(int $purchaseOrderId, array $items, string $now): void
    {
        foreach ($items as $item) {
            PurchaseOrderItem::query()->create(TenantScopeFilter::fill([
                'purchase_order_id' => $purchaseOrderId,
                'product_id' => (int)$item['product_id'],
                'quantity' => (float)$item['quantity'],
                'received_qty' => 0,
                'unit_code' => (string)$item['unit_code'],
                'unit_price' => Money::format($item['unit_price'] ?? '0'),
                'amount' => Money::format($item['amount'] ?? '0'),
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    private function resolveItems(array $items): array
    {
        $productIds = array_values(array_unique(array_filter(array_map(static fn (array $item): int => (int)($item['product_id'] ?? 0), $items))));
        $products = Product::queryNotDeleted()->whereIn('id', $productIds)->get(['id', 'unit_code', 'purchase_price'])->keyBy('id')->toArray();
        $resolved = [];
        foreach ($items as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $product = $products[$productId] ?? null;
            if (!is_array($product)) {
                continue;
            }
            $quantity = round((float)($item['current_purchase_qty'] ?? ($item['quantity'] ?? 0)), 4);
            if ($quantity <= 0) {
                continue;
            }
            $unitPrice = Money::format($item['unit_price'] ?? ($product['purchase_price'] ?? '0'));
            $resolved[] = [
                'product_id' => $productId,
                'unit_code' => (string)($product['unit_code'] ?? ''),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => Money::mul((string)$quantity, $unitPrice),
            ];
        }
        return $resolved;
    }

    private function salesOrderId(array $payload): ?int
    {
        $salesOrderId = max(0, (int)($payload['sales_order_id'] ?? 0));
        return $salesOrderId > 0 ? $salesOrderId : null;
    }
}
