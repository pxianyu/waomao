<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\platform\service\OperationLogService;
use app\platform\service\SettingService;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供平台注册、默认试用套餐及运营公告设置接口。 */
final class SettingController extends BaseController
{
    /**
     * 获取平台系统设置。
     */
    public function detail(): Response
    {
        return $this->success((new SettingService())->all());
    }

    /**
     * 保存平台系统设置。
     */
    public function save(Request $request): Response
    {
        $payload = [];
        foreach (['default_trial_package_id', 'default_trial_days', 'register_enabled', 'sales_contact', 'maintenance_notice'] as $key) {
            $value = $request->input($key);
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        $settings = (new SettingService())->save($payload);
        (new OperationLogService())->record('setting.save', 'platform_setting', 0, $settings, $request);
        return $this->success($settings, '系统设置已保存');
    }
}
