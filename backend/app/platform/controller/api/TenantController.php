<?php

declare(strict_types=1);

namespace app\platform\controller\api;

use app\dto\PaginationDTO;
use app\platform\service\OperationLogService;
use app\platform\service\TenantService;
use Webman\Http\Request;
use Webman\Http\Response;

/** 管理商户租户状态、套餐、管理员账号和平台代登录。 */
final class TenantController extends BaseController
{
    /**
     * 获取租户分页列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new TenantService())->page($pageQuery, [
            'keyword' => (string)$request->input('keyword', ''),
            'status' => $request->input('status', ''),
            'packageId' => $request->input('packageId', $request->input('package_id', '')),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取租户详情。
     */
    public function detail(Request $request): Response
    {
        return $this->success((new TenantService())->detail((int)$request->input('id', 0)));
    }

    /**
     * 保存租户信息。
     */
    public function save(Request $request): Response
    {
        $service = new TenantService();
        $tenant = $service->save([
            'id' => (int)$request->input('id', 0),
            'name' => (string)$request->input('name', ''),
            'code' => (string)$request->input('code', ''),
            'contactName' => (string)$request->input('contactName', $request->input('contact_name', '')),
            'contactMobile' => (string)$request->input('contactMobile', $request->input('contact_mobile', '')),
            'contactEmail' => (string)$request->input('contactEmail', $request->input('contact_email', '')),
            'status' => (int)$request->input('status', 1),
            'packageId' => (int)$request->input('packageId', $request->input('package_id', 0)),
            'packageStartedAt' => $request->input('packageStartedAt', $request->input('package_started_at')),
            'packageExpiredAt' => $request->input('packageExpiredAt', $request->input('package_expired_at')),
            'trialEndedAt' => $request->input('trialEndedAt', $request->input('trial_ended_at')),
            'adminUsername' => (string)$request->input('adminUsername', $request->input('admin_username', '')),
            'adminPassword' => (string)$request->input('adminPassword', $request->input('admin_password', '')),
            'adminNickname' => (string)$request->input('adminNickname', $request->input('admin_nickname', '')),
        ]);
        (new OperationLogService())->record('tenant.save', 'tenant', (int)$tenant['id'], $tenant, $request, (int)$tenant['id']);
        return $this->success($tenant, '租户已保存');
    }

    /**
     * 更新租户状态。
     */
    public function status(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        $status = (int)$request->input('status', 1);
        (new TenantService())->updateStatus($id, $status);
        (new OperationLogService())->record('tenant.status', 'tenant', $id, ['status' => $status], $request, $id);
        return $this->success([], '租户状态已更新');
    }

    /**
     * 修改租户套餐。
     */
    public function package(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        $packageId = (int)$request->input('packageId', $request->input('package_id', 0));
        $tenant = (new TenantService())->changePackage(
            $id,
            $packageId,
            $request->input('packageExpiredAt', $request->input('package_expired_at')),
            (string)$request->input('remark', '')
        );
        (new OperationLogService())->record('tenant.package', 'tenant', $id, ['package_id' => $packageId], $request, $id);
        return $this->success($tenant, '租户套餐已更新');
    }

    /**
     * 重置租户管理员密码。
     */
    public function resetPassword(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        $password = (string)$request->input('password', '');
        $result = (new TenantService())->resetAdminPassword($id, $password);
        (new OperationLogService())->record(
            'tenant.reset_password',
            'tenant',
            $id,
            ['user_id' => (int)($result['userId'] ?? 0), 'username' => (string)($result['username'] ?? '')],
            $request,
            $id
        );
        return $this->success($result, '租户管理员密码已重置');
    }

    /**
     * 平台管理员代理进入商户系统。
     */
    public function impersonate(Request $request, string $id): Response
    {
        return $this->success((new TenantService())->impersonate((int)$id, $request), '进入商户成功');
    }
}
