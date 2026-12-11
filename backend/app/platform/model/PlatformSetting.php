<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 保存平台运营参数及最后修改人。 */
class PlatformSetting extends BaseModel
{
    protected $table = 'waimao_platform_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /** 平台设置表只记录最后更新时间。 */
    public const CREATED_AT = null;
}
