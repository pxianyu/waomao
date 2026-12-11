<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\database\MenuPermissionSchemaService;
use app\platform\service\MaintenanceService;
use app\platform\service\OperationLogService;
use Webman\Http\Request;
use Webman\Http\Response;

/** 提供维护状态、数据库初始化和菜单权限同步入口。 */
final class MaintenanceController extends BaseController
{
    /**
     * 获取数据库连接与受管表状态。
     */
    public function databaseStatus(Request $request): Response
    {
        return $this->success((new MaintenanceService())->databaseStatus());
    }

    /** 安装应用表和后台菜单，并登记操作审计。 */
    public function database(Request $request): Response
    {
        $result = MenuPermissionSchemaService::initMenuPermissionSystem();
        (new OperationLogService())->record('maintenance.database', 'maintenance', 0, $result, $request);
        return $this->success($result, '数据表初始化完成');
    }

    /**
     * 重建平台和商户权限菜单目录。
     */
    public function menu(Request $request): Response
    {
        $result = (new MaintenanceService())->setVueMenu();
        (new OperationLogService())->record('maintenance.menu', 'maintenance', 0, $result, $request);
        return $this->success($result, '菜单更新完成');
    }
}
