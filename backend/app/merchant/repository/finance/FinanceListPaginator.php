<?php

declare(strict_types=1);

namespace app\merchant\repository\finance;

use app\dto\PaginationDTO;

final class FinanceListPaginator
{
    public function page(
        $query,
        PaginationDTO $pageQuery,
        array $columns,
        string $defaultSortColumn,
        array $sortMap = [],
        ?string $tieBreakerColumn = null
    ): array {
        $sortBy = trim((string)$pageQuery->sortBy);
        if ($sortBy === '') {
            $sortBy = $defaultSortColumn;
        }

        $total = (int)$query->count();
        $sortColumn = $sortMap[$sortBy] ?? $sortBy;
        if (str_contains($sortColumn, '(') || str_contains($sortColumn, 'CASE ')) {
            $query->orderByRaw($sortColumn . ' ' . strtoupper($pageQuery->sortOrder));
        } else {
            $query->orderBy($sortColumn, $pageQuery->sortOrder);
        }

        if ($tieBreakerColumn !== null && $sortBy !== $tieBreakerColumn) {
            $query->orderBy($tieBreakerColumn, $pageQuery->sortOrder);
        }

        $items = $query
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get($columns)
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }
}
