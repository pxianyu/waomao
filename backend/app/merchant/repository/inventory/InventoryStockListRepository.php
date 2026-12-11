<?php

declare(strict_types=1);

namespace app\merchant\repository\inventory;

use app\dto\PaginationDTO;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\StockLedger;
use app\merchant\support\PublicImageUrl;
use support\Db;

final class InventoryStockListRepository
{
    public function stockPage(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = $this->stockRowsQuery($filters);
        $total = (int)(clone $query)->getQuery()->getCountForPagination();
        $stockTotal = (float)Db::connection()->query()
            ->fromSub((clone $query), 'stock_rows')
            ->sum('stock_qty');

        $pageQueryBuilder = clone $query;
        $this->applySorting($pageQueryBuilder, $pageQuery);
        $items = $pageQueryBuilder
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->map(fn ($row) => $this->normalizeRow($row->toArray()))
            ->values()
            ->toArray();

        return [
            'items' => $items,
            'total' => $total,
            'summary' => [
                'stock_total' => $this->displayNumber($stockTotal),
                'summary_text' => '库存：' . $this->displayNumber($stockTotal),
            ],
        ];
    }

    public function stockRowsQuery(array $filters = []): Builder
    {
        $query = StockLedger::queryStockList();
        $this->applyFilters($query, $filters);

        return $query;
    }

    public function applyFilters(Builder $query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $builder) use ($keyword): void {
                $builder->where('p.product_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_zh', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_en', 'like', '%' . $keyword . '%')
                    ->orWhere('p.spec_en', 'like', '%' . $keyword . '%');
            });
        }

        $attr1 = trim((string)($filters['attr1'] ?? ''));
        if ($attr1 !== '') {
            $query->where('p.attr1', 'like', '%' . $attr1 . '%');
        }

        $categoryId = (int)($filters['category_id'] ?? 0);
        if ($categoryId > 0) {
            $query->where('p.category_id', $categoryId);
        }

        $warehouseInput = trim((string)($filters['warehouse_id'] ?? ''));
        if ($warehouseInput === '') {
            return;
        }

        if (ctype_digit($warehouseInput)) {
            $query->where('sl.warehouse_id', (int)$warehouseInput);
            return;
        }

        $query->where('w.name', 'like', '%' . $warehouseInput . '%');
    }

    public function applySorting(Builder $query, PaginationDTO $pageQuery): void
    {
        $sortMap = [
            'product_no' => 'MAX(p.product_no)',
            'warehouse_name' => 'MAX(w.name)',
            'stock_qty' => StockLedger::stockQtyExpression('sl'),
            'sku_no' => 'MAX(p.sku_no)',
            'name_zh' => 'MAX(p.name_zh)',
            'name_en' => 'MAX(p.name_en)',
            'category_name' => 'MAX(pc.name)',
            'unit_name' => 'MAX(COALESCE(u.name_zh, p.unit_name, p.unit_code))',
            'spec_en' => 'MAX(p.spec_en)',
            'attr1' => 'MAX(p.attr1)',
        ];
        $sortExpression = $sortMap[$pageQuery->sortBy ?? ''] ?? 'MIN(sl.id)';
        $direction = $pageQuery->sortBy ? strtoupper($pageQuery->sortOrder) : 'ASC';
        $query->orderByRaw($sortExpression . ' ' . $direction);
    }

    public function normalizeRow(array $row): array
    {
        $row['id'] = (string)((int)($row['warehouse_id'] ?? 0)) . '-' . (string)((int)($row['product_id'] ?? 0));
        $row['detail_text'] = '明细';
        $row['unit_name'] = $this->displayUnit(
            (string)($row['unit_name'] ?? ''),
            (string)($row['unit_code'] ?? '')
        );
        $row['package_unit'] = $this->displayUnit(
            (string)($row['package_unit'] ?? ''),
            (string)($row['package_unit_code'] ?? '')
        );
        $row['pic_url'] = PublicImageUrl::normalize((string)($row['pic'] ?? ''));

        return $row;
    }

    public function displayUnit(string $name, string $code): string
    {
        $name = trim($name);
        $code = trim($code);
        if ($name === '') {
            return $code;
        }
        if ($code === '' || strcasecmp($name, $code) === 0) {
            return $name;
        }

        return $name . $code;
    }

    public function displayNumber(float $value): string
    {
        $text = number_format($value, 4, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');

        return $text === '' ? '0' : $text;
    }
}
