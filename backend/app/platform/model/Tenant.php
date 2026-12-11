<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 保存 SaaS 商户租户、可用状态及套餐期限。 */
class Tenant extends BaseModel
{
    protected $table = 'waimao_tenants';

    /** 关联该租户当前签订的套餐。 */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'package_id');
    }
}
