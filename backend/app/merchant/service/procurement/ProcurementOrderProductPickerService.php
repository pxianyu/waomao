<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\dto\PaginationDTO;
use app\service\Money;
use app\merchant\repository\product\SupplierRepository;
use app\merchant\model\Product;
use app\merchant\model\ProductSupplierRel;
use app\merchant\model\StockLedger;

final class ProcurementOrderProductPickerService
{
    /** 聚合查询使用的分组列。 */
    private const array GROUP_COLUMNS = [
        'p.id', 'p.product_no', 'p.sku_no', 'p.name_zh', 'p.pic', 'p.unit_code', 'u.unit_name',
        'pc.name', 'p.purchase_price', 'p.package_unit', 'p.inner_qty', 'p.length_cm',
        'p.width_cm', 'p.height_cm', 'p.volume_m3', 'p.gross_weight', 'p.net_weight',
    ];

    /** 列表或详情查询选取的字段和别名。 */
    private const array SELECT_COLUMNS = [
        'p.id',
        'p.product_no',
        'p.sku_no',
        'p.name_zh',
        'p.pic',
        'p.unit_code',
        'u.unit_name',
        'pc.name as category_name',
        'p.purchase_price',
        'p.package_unit',
        'p.inner_qty',
        'p.length_cm',
        'p.width_cm',
        'p.height_cm',
        'p.volume_m3',
        'p.gross_weight',
        'p.net_weight',
    ];

    public function supplierPage(PaginationDTO $pageQuery, array $filters): array
    {
        return (new SupplierRepository())->page($pageQuery, $filters);
    }

    public function productPage(PaginationDTO $pageQuery, array $filters): array
    {
        $supplierId = max(0, (int)($filters['supplier_id'] ?? 0));
        $query = Product::queryNotDeleted('p')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.unit_code', '=', 'p.unit_code')
            ->leftJoin('product_supplier_rel as psr', function ($join) use ($supplierId): void {
                $join->on('psr.product_id', '=', 'p.id');
                if ($supplierId > 0) {
                    $join->where('psr.supplier_id', '=', $supplierId);
                }
            });

        $this->applyProductFilters($query, $filters, $supplierId);
        $total = (int)(clone $query)->distinct('p.id')->count('p.id');
        $rows = $query->groupBy(self::GROUP_COLUMNS)
            ->orderByDesc('p.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(self::SELECT_COLUMNS)
            ->toArray();

        $productIds = array_map(static fn (array $row): int => (int)($row['id'] ?? 0), $rows);
        $supplierPriceMap = $this->supplierPriceMap($productIds, $supplierId);
        $stockMap = StockLedger::stockQtyMapByProductIds($productIds);

        $items = [];
        foreach ($rows as $row) {
            $row['supplier_price'] = $supplierPriceMap[(int)($row['id'] ?? 0)] ?? 0;
            $row['supplier_sku'] = '';
            $items[] = (new ProcurementOrderFormItemBuilder())->fromPickerRow(
                $row,
                (float)($stockMap[(int)($row['id'] ?? 0)] ?? 0)
            );
        }

        return ['items' => $items, 'total' => $total];
    }

    private function applyProductFilters($query, array $filters, int $supplierId): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('p.product_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_zh', 'like', '%' . $keyword . '%');
            });
        }

        $categoryId = max(0, (int)($filters['type_id'] ?? 0));
        if ($categoryId > 0) {
            $query->where('p.category_id', $categoryId);
        }

        if ((int)($filters['supplier_only'] ?? 0) > 0 && $supplierId > 0) {
            $query->whereNotNull('psr.id');
        }
    }

    private function supplierPriceMap(array $productIds, int $supplierId): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = ProductSupplierRel::query()
            ->whereIn('product_id', $productIds)
            ->when($supplierId > 0, static fn ($builder) => $builder->where('supplier_id', $supplierId))
            ->get(['product_id', 'purchase_price'])
            ->toArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['product_id'] ?? 0)] = Money::format($row['purchase_price'] ?? '0');
        }
        return $map;
    }

}
