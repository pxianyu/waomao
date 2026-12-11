<?php

declare(strict_types=1);

namespace app\service;

use Closure;
use app\merchant\service\system\DataScopeService;
use support\Db;

abstract class BaseService
{
    protected function transaction(Closure $callback): mixed
    {
        return Db::connection()->transaction($callback);
    }

    protected function dataScopeUserIds(int $currentUserId, ?string $pageMark = null): ?array
    {
        return (new DataScopeService())->resolveAllowedUserIds($currentUserId, $pageMark);
    }
}
