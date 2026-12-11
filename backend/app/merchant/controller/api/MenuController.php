<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dealer\service\sales\DealerReturnService;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\auth\TenantPackagePermissionService;
use app\merchant\service\menu\MerchantMenuService;
use app\merchant\service\menu\VueMenuService;
use Webman\Http\Response;

final class MenuController extends BaseController
{
    /** 读取和维护商户角色授权所需的页面权限。 */
    private const string ROLE_PAGE_MARK = 'waimao.page.juese_list';

    /**
     * 获取 Vue 后台菜单。
     */
    public function index(): Response
    {
        return $this->success((new MerchantMenuService())->menuListForPermissions(
            CurrentUserContext::permissions(),
            (new DealerReturnService())->merchantAccess()['afterSalesVisible']
        ));
    }

    /**
     * 获取 Vue 后台权限目录。
     */
    public function permissions(): Response
    {
        if (!CurrentUserContext::canAny([self::ROLE_PAGE_MARK . '.update'])) {
            return $this->error('无权查看权限目录', 403);
        }

        $permissions = (new TenantPackagePermissionService())->permissionsForTenant(CurrentUserContext::tenantId());
        $menus = (new MerchantMenuService())->menuListForPermissions($permissions);
        return $this->success((new VueMenuService())->payloadFromMenus($menus));
    }
}
