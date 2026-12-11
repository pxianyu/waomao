<?php

declare(strict_types=1);

namespace app\exception;

use app\common\ApiResponse;
use support\exception\PageNotFoundException;
use Throwable;
use Webman\Http\Request;
use Webman\Http\Response;

class Handler extends \support\exception\Handler
{
    /** 正常的业务拒绝由接口说明原因，无需记录异常堆栈。 */
    public $dontReport = [BusinessException::class, \Webman\Exception\BusinessException::class];

    public function render(Request $request, Throwable $exception): Response
    {
        if ($exception instanceof PageNotFoundException && $request->expectsJson()) {
            $status = (int)$exception->getCode();
            $status = $status >= 400 && $status <= 599 ? $status : 404;
            return ApiResponse::fail($exception->getMessage(), $status)->withStatus($status);
        }

        if ($exception instanceof BusinessException) {
            return ApiResponse::fail($exception->getMessage(), max(1, $exception->getCode()));
        }

        if (config('app.debug', false)) {
            return parent::render($request, $exception);
        }

        return ApiResponse::fail('服务器内部错误', 500);
    }
}
