<?php

declare(strict_types=1);

namespace app\platform\service;

use Webman\Http\Request;

/** 将平台 HTTP 方法和路径映射到授权规则。 */
final class PlatformApiPermissionPolicy
{
    /** 这些自助接口只要求已登录的平台会话。 */
    private const array OPEN_API = [
        'GET user/info' => true,
        'GET system/menus' => true,
    ];

    /** 逐条声明平台业务 API 需要的权限键。 */
    private const array EXACT_RULES = [
        'GET dashboard' => ['platform.dashboard.view'],
        'GET tenants' => ['platform.tenant.view'],
        'GET tenants/detail' => ['platform.tenant.view'],
        'POST tenants/save' => ['platform.tenant.update'],
        'POST tenants/status' => ['platform.tenant.update'],
        'POST tenants/package' => ['platform.tenant.update'],
        'POST tenants/reset-password' => ['platform.tenant.update'],
        'GET packages' => ['platform.package.view'],
        'GET packages/permissions' => ['platform.package.view'],
        'POST packages/save' => ['platform.package.update'],
        'POST packages/delete' => ['platform.package.update'],
        'POST packages/permissions/save' => ['platform.package.update'],
        'GET settings' => ['platform.setting.view'],
        'POST settings/save' => ['platform.setting.update'],
        'GET maintenance/database-status' => ['platform.maintenance.execute'],
        'POST maintenance/database' => ['platform.maintenance.execute'],
        'POST maintenance/menu' => ['platform.maintenance.execute'],
        'GET operation-logs' => ['platform.operation_log.view'],
    ];

    /**
     * 获取当前平台接口所需权限；空数组表示公开平台接口，null 表示未登记接口。
     */
    public function requiredPermissions(Request $request): ?array
    {
        $method = strtoupper($request->method());
        $path = trim($request->path(), '/');
        if (str_starts_with($path, 'api/platform/')) {
            $path = substr($path, strlen('api/platform/'));
        }

        $key = $method . ' ' . trim($path, '/');
        if (isset(self::OPEN_API[$key])) {
            return [];
        }
        if (isset(self::EXACT_RULES[$key])) {
            return self::EXACT_RULES[$key];
        }

        if (preg_match('#^POST tenants/\d+/impersonate$#', $key) === 1) {
            return ['platform.tenant.impersonate'];
        }

        return null;
    }
}
