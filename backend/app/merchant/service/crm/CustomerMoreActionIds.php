<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;

final class CustomerMoreActionIds
{
    public static function parseRequired(string $idsRaw, string $message): array
    {
        $ids = self::parseOptional($idsRaw);
        if ($ids === []) {
            throw new BusinessException($message);
        }
        return $ids;
    }

    public static function parseOptional(string $idsRaw): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', explode(',', $idsRaw)),
            static fn (int $id): bool => $id > 0
        )));
    }
}
