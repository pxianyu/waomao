<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\platform\service\PlatformMenuService;
use app\platform\support\PlatformCurrentContext;
use Webman\Http\Response;

/** 按当前平台账号授权返回后台动态菜单。 */
final class MenuController extends BaseController
{
    /**
     * 获取平台端 Vue 菜单。
     */
    public function index(): Response
    {
        return $this->success((new PlatformMenuService())->menuList(PlatformCurrentContext::permissions()));
    }
}
