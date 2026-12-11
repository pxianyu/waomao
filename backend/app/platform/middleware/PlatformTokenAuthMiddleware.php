<?php

declare(strict_types=1);

namespace app\platform\middleware;

use app\common\ApiResponse;
use app\merchant\service\auth\TokenService;
use app\platform\model\PlatformAdmin;
use app\platform\model\PlatformToken;
use app\platform\service\PlatformApiPermissionPolicy;
use app\platform\service\PlatformAuthService;
use app\platform\support\PlatformCurrentContext;
use Webman\Http\Request;
use Webman\Http\Response;

/** 隔离超管令牌与其余两端身份，并执行平台路由权限。 */
final class PlatformTokenAuthMiddleware
{
    /** 验证平台会话后写入请求上下文，再检查当前路由所需权限。 */
    public function process(Request $request, callable $handler): Response
    {
        $authorization = trim((string)$request->header('authorization', ''));
        $accessToken = stripos($authorization, 'Bearer ') === 0 ? trim(substr($authorization, 7)) : '';
        if ($accessToken === '') {
            return ApiResponse::fail('未登录', 401)->withStatus(401);
        }
        if (str_starts_with($accessToken, 'dealer_')) {
            return ApiResponse::fail('经销商身份不能访问平台端', 403)->withStatus(403);
        }

        $resolved = (new PlatformAuthService())->resolveAccessToken($accessToken);
        if (!is_array($resolved)) {
            if ((new TokenService())->resolveAccessToken($accessToken) !== null) {
                return ApiResponse::fail('商户身份不能访问平台端', 403)->withStatus(403);
            }
            return ApiResponse::fail('登录已过期，请重新登录', 401)->withStatus(401);
        }

        $admin = $resolved['admin'] ?? null;
        $token = $resolved['token'] ?? null;
        if (!$admin instanceof PlatformAdmin || !$token instanceof PlatformToken) {
            return ApiResponse::fail('登录已过期，请重新登录', 401)->withStatus(401);
        }

        PlatformCurrentContext::set(
            $admin,
            $token,
            (array)($resolved['roles'] ?? []),
            (array)($resolved['permissions'] ?? [])
        );

        $requiredPermissions = (new PlatformApiPermissionPolicy())->requiredPermissions($request);
        if ($requiredPermissions === null) {
            return ApiResponse::fail('无权操作', 403)->withStatus(403);
        }

        if ($requiredPermissions !== [] && !PlatformCurrentContext::canAny($requiredPermissions)) {
            return ApiResponse::fail('无权操作', 403)->withStatus(403);
        }

        return $handler($request);
    }
}
