<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 记录租户每次套餐期限或版本调整。 */
class TenantPackageLog extends BaseModel
{
    protected $table = 'waimao_tenant_package_logs';

    /** 套餐变更日志只记录发生时间。 */
    public const UPDATED_AT = null;
}
