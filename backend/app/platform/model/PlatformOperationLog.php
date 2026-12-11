<?php

declare(strict_types=1);

namespace app\platform\model;

use app\model\BaseModel;

/** 保存平台主动操作的操作者、目标及请求来源。 */
class PlatformOperationLog extends BaseModel
{
    protected $table = 'waimao_platform_operation_logs';

    /** 审计记录只保存发生时间。 */
    public const UPDATED_AT = null;
}
