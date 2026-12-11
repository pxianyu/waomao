<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\platform\support\PlatformCurrentContext;
use Webman\Http\Response;

/** 提供超管后台的当前会话和账号资料入口。 */
final class UserController extends BaseController
{
    /**
     * 获取当前平台管理员信息。
     */
    public function info(): Response
    {
        return $this->success(PlatformCurrentContext::userPayload());
    }
}
