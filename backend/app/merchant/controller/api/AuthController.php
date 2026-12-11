<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\auth\TokenService;
use app\platform\service\PlatformAuthService;
use app\platform\service\RegistrationService;
use Webman\Http\Request;
use Webman\Http\Response;

final class AuthController extends BaseController
{
    /**
     * 账号密码登录并签发 token。
     */
    public function login(Request $request): Response
    {
        $username = (string)$request->input('username', '');
        $password = (string)$request->input('password', '');
        $loginIp = $request->getRealIp(false);
        $userAgent = (string)$request->header('user-agent', '');

        if ($request->path() === '/api/auth/login') {
            $platformSession = (new PlatformAuthService())->login($username, $password, $loginIp, $userAgent);
            if (is_array($platformSession)) {
                return $this->success($platformSession, '登录成功');
            }
        }

        return $this->success((new TokenService())->login($username, $password, $loginIp, $userAgent), '登录成功');
    }

    /**
     * 刷新登录 token。
     */
    public function refresh(Request $request): Response
    {
        $refreshToken = (string)$request->input('refreshToken', '');
        $loginIp = $request->getRealIp(false);
        $userAgent = (string)$request->header('user-agent', '');

        $platformSession = (new PlatformAuthService())->refresh($refreshToken, $loginIp, $userAgent);
        if (is_array($platformSession)) {
            return $this->success($platformSession, '刷新成功');
        }

        return $this->success((new TokenService())->refresh($refreshToken, $loginIp, $userAgent), '刷新成功');
    }

    /**
     * 注册体验套餐租户和默认管理员。
     */
    public function register(Request $request): Response
    {
        return $this->success((new RegistrationService())->register([
            'tenantName' => (string)$request->input('tenantName', $request->input('tenant_name', '')),
            'username' => (string)$request->input('username', ''),
            'password' => (string)$request->input('password', ''),
            'contactName' => (string)$request->input('contactName', $request->input('contact_name', '')),
            'contactMobile' => (string)$request->input('contactMobile', $request->input('contact_mobile', '')),
            'contactEmail' => (string)$request->input('contactEmail', $request->input('contact_email', '')),
        ]), '注册成功，请登录');
    }

    /**
     * 退出登录并吊销当前 token。
     */
    public function logout(Request $request): Response
    {
        $authorization = trim((string)$request->header('authorization', ''));
        $accessToken = stripos($authorization, 'Bearer ') === 0 ? trim(substr($authorization, 7)) : '';
        if ($accessToken !== '' && (new PlatformAuthService())->revokeAccessToken($accessToken)) {
            return $this->success([], '已退出登录');
        }

        if ($accessToken !== '' && (new TokenService())->revokeAccessToken($accessToken)) {
            return $this->success([], '已退出登录');
        }

        $token = CurrentUserContext::token();
        if ($token !== null) {
            (new TokenService())->revoke($token);
        }
        return $this->success([], '已退出登录');
    }
}
