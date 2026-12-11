<?php

declare(strict_types=1);

namespace app\common;

final class TreeBuilder
{
    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function make(array $rows, string $idKey = 'id', string $parentKey = 'parent_id'): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int)($row[$parentKey] ?? 0)][] = $row;
        }

        return self::buildChildren($grouped, 0, $idKey);
    }

    /**
     * @param array<int, array<int, array<string, mixed>>> $grouped
     * @return array<int, array<string, mixed>>
     */
    private static function buildChildren(array $grouped, int $parentId, string $idKey): array
    {
        $children = $grouped[$parentId] ?? [];
        foreach ($children as &$child) {
            $childId = (int)($child[$idKey] ?? 0);
            $child['children'] = self::buildChildren($grouped, $childId, $idKey);
        }

        return $children;
    }
}
