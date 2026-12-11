<?php

declare(strict_types=1);

namespace app\merchant\repository\support;

use app\exception\BusinessException;
use app\merchant\support\TenantScope;

final class TenantScopeFilter
{
    public static function apply($query, string $column = 'tenant_id'): void
    {
        $tenantId = TenantScope::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('租户上下文缺失');
        }

        $query->where($column, $tenantId);
    }

    public static function fill(array $payload): array
    {
        $tenantId = TenantScope::currentTenantId();
        if ($tenantId > 0) {
            $payload[TenantScope::column()] = $tenantId;
            return $payload;
        }

        if ((int)($payload[TenantScope::column()] ?? 0) <= 0) {
            throw new BusinessException('租户上下文缺失');
        }

        return $payload;
    }

    public static function fillRows(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        foreach ($rows as $index => $row) {
            if (is_array($row)) {
                $rows[$index] = self::fill($row);
            }
        }

        return $rows;
    }

    public static function currentTenantId(): int
    {
        return TenantScope::currentTenantId();
    }
}
