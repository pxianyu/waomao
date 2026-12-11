<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\platform\service\DashboardService;
use Webman\Http\Response;

/** 提供平台首页全局经营摘要的 HTTP 入口。 */
final class DashboardController extends BaseController
{
    /**
     * 获取平台首页统计。
     */
    public function index(): Response
    {
        return $this->success((new DashboardService())->summary());
    }
}
