<?php

declare(strict_types=1);

namespace app\merchant\middleware;

use app\common\ApiResponse;
use app\merchant\model\User;
use app\merchant\model\UserToken;
use app\merchant\service\auth\ApiPermissionPolicy;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\auth\TokenService;
use app\platform\service\PlatformAuthService;
use Webman\Http\Request;
use Webman\Http\Response;

final class TokenAuthMiddleware
{
    public function process(Request $request, callable $handler): Response
    {
        $authorization = trim((string)$request->header('authorization', ''));
        $accessToken = stripos($authorization, 'Bearer ') === 0 ? trim(substr($authorization, 7)) : '';
        if ($accessToken === '') {
            return ApiResponse::fail('未登录', 401)->withStatus(401);
        }
        if (str_starts_with($accessToken, 'dealer_')) {
            return ApiResponse::fail('经销商身份不能访问商户端', 403)->withStatus(403);
        }

        $resolved = (new TokenService())->resolveAccessToken($accessToken);
        if (!is_array($resolved)) {
            if ((new PlatformAuthService())->resolveAccessToken($accessToken) !== null) {
                return ApiResponse::fail('平台身份不能访问商户端', 403)->withStatus(403);
            }
            return ApiResponse::fail('登录已过期，请重新登录', 401)->withStatus(401);
        }

        $user = $resolved['user'] ?? null;
        $token = $resolved['token'] ?? null;
        if (!$user instanceof User || !$token instanceof UserToken) {
            return ApiResponse::fail('登录已过期，请重新登录', 401)->withStatus(401);
        }

        CurrentUserContext::set(
            $user,
            $token,
            (array)($resolved['roles'] ?? []),
            (array)($resolved['permissions'] ?? [])
        );

        $policy = new ApiPermissionPolicy();
        $requiredPermissions = $policy->requiredPermissions($request);
        $requiredMenus = $policy->requiredPackageMenus($request);
        if (($requiredPermissions !== [] && !CurrentUserContext::canAny($requiredPermissions))
            || ($requiredMenus !== [] && !CurrentUserContext::canAny($requiredMenus))) {
            return ApiResponse::fail('无权操作', 403)->withStatus(403);
        }

        return $handler($request);
    }
}
