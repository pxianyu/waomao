<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\dto\PaginationDTO;
use app\platform\service\OperationLogService;
use app\platform\service\PackageService;
use app\platform\validate\PackageValidate;
use Webman\Http\Request;
use Webman\Http\Response;

/** 维护 SaaS 套餐及其商户功能权限上限。 */
final class PackageController extends BaseController
{
    /**
     * 获取套餐分页列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $service = new PackageService();
        $result = $service->page($pageQuery, [
            'keyword' => (string)$request->input('keyword', ''),
            'status' => $request->input('status', ''),
        ]);

        return $this->success([
            'records' => $result['items'],
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => (int)$result['total'],
            'options' => $service->allOptions(),
        ]);
    }

    /**
     * 保存套餐。
     */
    public function save(Request $request): Response
    {
        $form = PackageValidate::make($request->post())->goCheck('save');
        $package = (new PackageService())->save($form);
        (new OperationLogService())->record('package.save', 'package', (int)$package['id'], $package, $request);
        return $this->success($package, '套餐已保存');
    }

    /**
     * 删除或停用套餐。
     */
    public function delete(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        (new PackageService())->delete($id);
        (new OperationLogService())->record('package.delete', 'package', $id, [], $request);
        return $this->success([], '套餐已处理');
    }

    /**
     * 获取套餐可选权限目录。
     */
    public function permissions(Request $request): Response
    {
        $packageId = (int)$request->input('packageId', $request->input('package_id', 0));
        $service = new PackageService();
        return $this->success([
            'catalog' => $service->permissionCatalog(),
            'checked' => $service->permissionsForPackage($packageId),
            'checkedActions' => $service->actionPermissionsForPackage($packageId),
        ]);
    }

    /**
     * 保存套餐权限。
     */
    public function savePermissions(Request $request): Response
    {
        $form = PackageValidate::make($request->post())->goCheck('savePermissions');
        $packageId = (int)$form['packageId'];
        $service = new PackageService();
        $checked = $service->savePermissions($packageId, $form['permissions'], $form['actions']);
        $checkedActions = $service->actionPermissionsForPackage($packageId);
        (new OperationLogService())->record('package.permissions', 'package', $packageId, ['permissions' => $checked, 'actions' => $checkedActions], $request);
        return $this->success(['checked' => $checked, 'checkedActions' => $checkedActions], '套餐权限已保存');
    }
}
