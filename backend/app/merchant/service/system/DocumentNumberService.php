<?php

declare(strict_types=1);

namespace app\merchant\service\system;

use app\merchant\model\SystemSetting;
use app\merchant\repository\support\TenantScopeFilter;

/** 按当前租户的单据编号规则生成临时号和正式号。 */
final class DocumentNumberService
{
    /** 插入记录前生成临时编号，因为此时尚未取得主键。 */
    public function temporary(string $group, string $defaultPrefix): string
    {
        $query = SystemSetting::query()->where('setting_key', $group . '_wenben');
        TenantScopeFilter::apply($query);
        $prefix = $query->value('setting_value');
        return $this->prefix($prefix, $defaultPrefix)
            . date('YmdHis')
            . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** 取得主键后，用租户配置的日期格式和主键生成正式编号并写回。 */
    public function assign(object $model, string $field, string $group, string $defaultPrefix): string
    {
        $query = SystemSetting::query()->whereIn('setting_key', [$group . '_wenben', $group . '_wenben1']);
        TenantScopeFilter::apply($query);
        $settings = $query->pluck('setting_value', 'setting_key');
        $mode = trim((string)($settings[$group . '_wenben1'] ?? ''));
        $datePart = match ($mode) {
            '年月日+ID' => date('Ymd'),
            '年月+ID' => date('Ym'),
            default => date('Y'),
        };

        $number = $this->prefix($settings[$group . '_wenben'] ?? null, $defaultPrefix) . $datePart . $model->id;
        $model->{$field} = $number;
        $model->save();
        return $number;
    }

    /** 空白配置表示使用各单据类型约定的默认前缀。 */
    private function prefix(?string $value, string $defaultPrefix): string
    {
        $prefix = trim((string)$value);
        return $prefix !== '' ? $prefix : $defaultPrefix;
    }
}
