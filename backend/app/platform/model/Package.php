<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 保存 SaaS 套餐期限、状态及功能授权配置。 */
class Package extends BaseModel
{
    protected $table = 'waimao_packages';

    /** 关联组成套餐权限上限的页面和动作授权。 */
    public function permissions(): HasMany
    {
        return $this->hasMany(PackagePermission::class, 'package_id');
    }
}
