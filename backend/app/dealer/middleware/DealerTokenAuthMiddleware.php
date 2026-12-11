<?php

declare(strict_types=1);

namespace app\dealer\middleware;

use app\common\ApiResponse;
use app\exception\BusinessException;
use app\dealer\service\auth\DealerAccountService;
use app\merchant\support\ContextKeys;
use support\Context;
use Webman\Http\Request;
use Webman\Http\Response;

/** 校验经销商会话，并将已认证账号放入当前请求上下文。 */
final class DealerTokenAuthMiddleware
{
    /** 经销商上下文独立于平台和商户令牌。 */
    public const string ACCOUNT = 'dealer.account';

    /** 校验经销商令牌、账号状态及会话有效期。 */
    public function process(Request $request, callable $handler): Response
    {
        $authorization = (string)$request->header('authorization', '');
        if (!preg_match('/^Bearer (dealer_[0-9a-f]{64})$/iD', $authorization, $matches)) {
            $status = str_starts_with(strtolower($authorization), 'bearer ') ? 403 : 401;
            return ApiResponse::fail($status === 403 ? '请使用经销商账号' : '请先登录', $status)->withStatus($status);
        }
        try {
            $account = (new DealerAccountService())->resolve($matches[1]);
        } catch (BusinessException $exception) {
            return ApiResponse::fail($exception->getMessage(), 403)->withStatus(403);
        }
        if ($account === null) {
            return ApiResponse::fail('经销商会话已失效', 401)->withStatus(401);
        }
        Context::set(self::ACCOUNT, $account);
        Context::set(ContextKeys::CURRENT_TENANT_ID, (int)$account->tenant_id);
        return $handler($request);
    }
}
