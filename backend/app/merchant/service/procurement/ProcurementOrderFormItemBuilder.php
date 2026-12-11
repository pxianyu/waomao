<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\service\Money;
use app\merchant\model\PurchaseOrder;

final class ProcurementOrderFormItemBuilder
{
    public function fromPickerRow(array $row, float $stockQty): array
    {
        $supplierPrice = Money::format($row['supplier_price'] ?? '0');
        $purchasePrice = Money::format($row['purchase_price'] ?? '0');
        $unitPrice = Money::gt($supplierPrice, '0') ? $supplierPrice : $purchasePrice;

        return $this->build($row, [
            'stock_qty' => $stockQty,
            'order_qty' => 0.0,
            'purchased_qty' => 0.0,
            'current_purchase_qty' => 1.0,
            'unit_price' => $unitPrice,
        ]);
    }

    public function fromDetailRow(array $row, float $stockQty): array
    {
        $quantity = (float)($row['quantity'] ?? 0);
        return $this->build($row, [
            'stock_qty' => $stockQty,
            'order_qty' => (float)($row['order_qty'] ?? $quantity),
            'purchased_qty' => (float)($row['purchased_qty'] ?? 0),
            'current_purchase_qty' => (float)($row['current_purchase_qty'] ?? $quantity),
            'unit_price' => Money::format($row['unit_price'] ?? '0'),
        ]);
    }

    public function fromSalesRow(array $row, float $stockQty, float $purchasedQty): array
    {
        return $this->build($row, [
            'stock_qty' => $stockQty,
            'order_qty' => (float)($row['order_qty'] ?? 0),
            'purchased_qty' => $purchasedQty,
            'current_purchase_qty' => 0.0,
            'unit_price' => $this->salesPurchaseUnitPrice($row),
        ]);
    }

    public function salesPurchaseUnitPrice(array $row): string
    {
        $purchasePrice = Money::format($row['purchase_price'] ?? '0');
        $salesUnitPrice = Money::format($row['unit_price'] ?? '0');

        return Money::gt($purchasePrice, '0') ? $purchasePrice : $salesUnitPrice;
    }

    private function build(array $row, array $options): array
    {
        $stockQty = (float)($options['stock_qty'] ?? 0);
        $orderQty = (float)($options['order_qty'] ?? 0);
        $purchasedQty = (float)($options['purchased_qty'] ?? 0);
        $currentPurchaseQty = (float)($options['current_purchase_qty'] ?? 0);
        $quantity = $currentPurchaseQty;
        $unitPrice = Money::format($options['unit_price'] ?? '0');
        $innerQty = max(0.0, (float)($row['inner_qty'] ?? 0));
        $boxCount = $innerQty > 0 ? $quantity / $innerQty : $quantity;
        $netWeight = (float)($row['net_weight'] ?? 0);
        $grossWeight = (float)($row['gross_weight'] ?? 0);

        return [
            'product_id' => (int)($row['product_id'] ?? $row['id'] ?? 0),
            'product_no' => (string)($row['product_no'] ?? ''),
            'sku_no' => (string)($row['sku_no'] ?? ''),
            'supplier_sku' => (string)($row['supplier_sku'] ?? ''),
            'name_zh' => (string)($row['name_zh'] ?? ''),
            'pic' => (string)($row['pic'] ?? ''),
            'unit_code' => (string)($row['unit_code'] ?? ''),
            'unit_name' => (string)($row['unit_name'] ?? $row['unit_code'] ?? ''),
            'purchase_price' => Money::format($row['purchase_price'] ?? '0'),
            'supplier_price' => Money::format($row['supplier_price'] ?? '0'),
            'unit_price' => $unitPrice,
            'order_qty' => $orderQty,
            'purchased_qty' => $purchasedQty,
            'current_purchase_qty' => $currentPurchaseQty,
            'quantity' => $quantity,
            'inventory_qty' => $stockQty,
            'amount' => Money::mul((string)$quantity, $unitPrice),
            'package_unit' => (string)($row['package_unit'] ?? ''),
            'inner_qty' => $innerQty,
            'length_cm' => (float)($row['length_cm'] ?? 0),
            'width_cm' => (float)($row['width_cm'] ?? 0),
            'height_cm' => (float)($row['height_cm'] ?? 0),
            'volume_m3' => (float)($row['volume_m3'] ?? 0),
            'gross_weight' => $grossWeight,
            'net_weight' => $netWeight,
            'box_count' => $boxCount,
            'total_net_weight' => round($boxCount * $netWeight, 4),
            'total_gross_weight' => round($boxCount * $grossWeight, 4),
        ];
    }

    public function totals(array $items, string $otherFeeAmount, string $discountAmount): array
    {
        $detailAmount = array_reduce(
            $items,
            static fn (string $sum, array $item): string => Money::add($sum, $item['amount'] ?? '0'),
            '0.0000'
        );
        $totalAmount = Money::sub(Money::add($detailAmount, $otherFeeAmount), $discountAmount);

        return [
            'detail_amount' => Money::format($detailAmount, 2),
            'total_amount' => Money::format($totalAmount, 2),
        ];
    }
}
