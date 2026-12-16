<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\auth\TenantPackagePermissionService;
use app\merchant\service\menu\VueMenuService;
use app\merchant\service\menu\MerchantMenuService;
use app\dealer\service\sales\DealerReturnService;
use app\merchant\service\system\RoleService;
use Webman\Http\Request;
use Webman\Http\Response;

final class RoleController extends BaseController
{
    /** 读取和维护商户角色授权所需的页面权限。 */
    private const string ROLE_PAGE_MARK = 'waimao.page.juese_list';

    /**
     * 获取角色列表。
     */
    public function list(Request $request): Response
    {
        if (!CurrentUserContext::canAny([self::ROLE_PAGE_MARK, self::ROLE_PAGE_MARK . '.view'])) {
            return $this->error('无权查看角色', 403);
        }

        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new RoleService())->page($pageQuery, [
            'roleName' => (string)$request->input('roleName', ''),
            'roleCode' => (string)$request->input('roleCode', ''),
            'description' => (string)$request->input('description', ''),
            'enabled' => $request->input('enabled'),
            'startTime' => (string)$request->input('startTime', ''),
            'endTime' => (string)$request->input('endTime', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 保存角色。
     */
    public function save(Request $request): Response
    {
        $roleId = (int)$request->input('roleId', 0);
        if (!CurrentUserContext::canAny([self::ROLE_PAGE_MARK . '.' . ($roleId > 0 ? 'update' : 'create')])) {
            return $this->error('无权保存角色', 403);
        }

        $roleId = (new RoleService())->save([
            'roleId' => (int)$request->input('roleId', 0),
            'roleName' => (string)$request->input('roleName', ''),
            'roleCode' => (string)$request->input('roleCode', ''),
            'description' => (string)$request->input('description', ''),
            'dataScope' => (string)$request->input('dataScope', 'SELF'),
            'enabled' => $request->input('enabled', true),
        ], CurrentUserContext::userLabel());

        return $this->success(['roleId' => $roleId], '角色已保存');
    }

    public function saveDataScope(Request $request): Response
    {
        (new RoleService())->saveDataScope(
            (int)$request->post('roleId'),
            (string)$request->post('dataScope')
        );
        return $this->success([], '数据范围已保存');
    }

    /**
     * 删除角色。
     */
    public function delete(Request $request): Response
    {
        if (!CurrentUserContext::canAny([self::ROLE_PAGE_MARK . '.delete'])) {
            return $this->error('无权删除角色', 403);
        }

        $ids = $this->parseIds($request->input('ids', []));
        if ($ids === []) {
            return $this->error('请选择要删除的角色');
        }

        if (!(new RoleService())->delete($ids)) {
            throw new BusinessException('至少保留一个角色');
        }

        return $this->success([], '角色已删除');
    }

    /**
     * 获取角色已授权权限标识。
     */
    public function permissions(Request $request): Response
    {
        if (!CurrentUserContext::canAny([self::ROLE_PAGE_MARK . '.update'])) {
            return $this->error('无权查看角色权限', 403);
        }

        $roleId = (int)$request->input('roleId', $request->input('role_id', 0));

        $permissions = (new TenantPackagePermissionService())->filterSubmittedPermissions(
            (new RoleService())->rolePermissionMarks($roleId),
            CurrentUserContext::tenantId()
        );

        return $this->success([
            'roleId' => $roleId,
            'permissions' => $permissions,
            'preview' => (new MerchantMenuService())->menuListForPermissions(
                (new TenantPackagePermissionService())->applyPackageLimit($permissions, CurrentUserContext::tenantId()),
                (new DealerReturnService())->merchantAccess()['afterSalesVisible']
            ),
        ]);
    }

    /**
     * 保存角色权限。
     */
    public function savePermissions(Request $request): Response
    {
        if (!CurrentUserContext::canAny([self::ROLE_PAGE_MARK . '.update'])) {
            return $this->error('无权保存角色权限', 403);
        }

        $roleId = (int)$request->input('roleId', $request->input('role_id', 0));
        $permissions = (array)$request->input('permissions', []);

        $catalog = (new VueMenuService())->permissionPayload();
        $limitedPermissions = (new TenantPackagePermissionService())->filterSubmittedPermissions(
            $permissions,
            CurrentUserContext::tenantId()
        );
        (new RoleService())->saveRolePermissionMarks($roleId, $limitedPermissions, $catalog);

        return $this->success(['permissions' => $limitedPermissions], '角色权限已保存');
    }

}
