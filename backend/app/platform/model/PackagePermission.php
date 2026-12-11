<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 记录套餐允许使用的后台页面或动作。 */
class PackagePermission extends BaseModel
{
    protected $table = 'waimao_package_permissions';

    public $timestamps = false;
}
