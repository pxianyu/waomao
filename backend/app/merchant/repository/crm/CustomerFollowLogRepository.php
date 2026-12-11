<?php

declare(strict_types=1);

namespace app\merchant\repository\crm;

use app\merchant\model\CustomerFollowLog;
use app\merchant\repository\support\TenantScopeFilter;

class CustomerFollowLogRepository
{
    public function create(array $payload): void
    {
        CustomerFollowLog::query()->create(TenantScopeFilter::fill($payload));
    }
}
