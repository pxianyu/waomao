<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;

class RolePermission extends BaseModel
{
    protected $table = 'role_permissions';

    public $timestamps = false;
}
