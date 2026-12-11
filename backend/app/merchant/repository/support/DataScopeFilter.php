<?php

declare(strict_types=1);

namespace app\merchant\repository\support;

class DataScopeFilter
{
    public static function apply($query, ?array $allowedUserIds, string $column): void
    {
        if ($allowedUserIds === null) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $allowedUserIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            $query->whereRaw('1 = 0');
            return;
        }
        if (count($ids) === 1) {
            $query->where($column, $ids[0]);
            return;
        }
        $query->whereIn($column, $ids);
    }
}
