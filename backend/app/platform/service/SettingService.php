<?php

declare(strict_types=1);

namespace app\platform\service;

use app\exception\BusinessException;
use app\platform\model\Package;
use app\platform\model\PlatformSetting;
use app\platform\support\PlatformCurrentContext;

/** 维护平台的试用、注册和运营信息。 */
final class SettingService
{
    /** 平台可编辑字段白名单及首次读取所用默认值。 */
    private const array DEFAULTS = [
        'default_trial_package_id' => '1',
        'default_trial_days' => '14',
        'register_enabled' => '1',
        'sales_contact' => '',
        'maintenance_notice' => '',
    ];

    /** 返回平台默认设置与实际已保存设置的合并结果。 */
    public function all(): array
    {
        $rows = PlatformSetting::query()->get();
        $settings = self::DEFAULTS;
        foreach ($rows as $row) {
            $settings[(string)$row->key] = (string)($row->value ?? '');
        }
        return $settings;
    }

    /** 校验试用套餐并持久化提交的已知平台设置。 */
    public function save(array $payload): array
    {
        if (array_key_exists('default_trial_package_id', $payload)) {
            $packageId = (int)$payload['default_trial_package_id'];
            $package = Package::query()
                ->where('id', $packageId)
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->first();
            if (!$package instanceof Package) {
                throw new BusinessException('默认体验套餐不存在或已停用');
            }
            $payload['default_trial_package_id'] = (string)$packageId;
        }

        if (array_key_exists('default_trial_days', $payload)) {
            $payload['default_trial_days'] = (string)max(1, (int)$payload['default_trial_days']);
        }

        if (array_key_exists('register_enabled', $payload)) {
            $payload['register_enabled'] = (string)$payload['register_enabled'] === '1' ? '1' : '0';
        }

        $now = PlatformSetting::nowString();
        foreach (self::DEFAULTS as $key => $default) {
            if (!array_key_exists($key, $payload)) {
                continue;
            }
            PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => is_scalar($payload[$key]) ? (string)$payload[$key] : $default,
                    'type' => 'string',
                    'remark' => '',
                    'updated_by' => PlatformCurrentContext::adminId(),
                    'updated_at' => $now,
                ]
            );
        }

        return $this->all();
    }
}
