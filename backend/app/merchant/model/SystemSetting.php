<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;

/** 保存商户租户的运营、编号与单据输出配置。 */
class SystemSetting extends BaseModel
{
    /** 新售后申请的租户级开关。 */
    public const string DEALER_AFTER_SALES = 'dealer_after_sales_enabled';

    protected $table = 'system_settings';

    /** 已运营的商户沿用开启状态，新建商户显式写入关闭。 */
    public static function dealerAfterSalesEnabled(int $tenantId): bool
    {
        return self::query()->where(['tenant_id' => $tenantId, 'setting_key' => self::DEALER_AFTER_SALES])
            ->value('setting_value') !== '0';
    }
}
