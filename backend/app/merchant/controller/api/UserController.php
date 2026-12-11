<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\exception\BusinessException;
use app\dto\PaginationDTO;
use app\dealer\service\sales\DealerOrderService;
use app\dealer\service\sales\DealerReturnService;
use app\merchant\model\Department;
use app\merchant\model\Role;
use app\merchant\model\UserRole;
use app\merchant\repository\system\DepartmentRepository;
use app\merchant\repository\system\UserRepository;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\menu\MerchantMenuService;
use app\merchant\service\system\DataScopeService;
use app\merchant\service\system\RoleService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;
use Throwable;

final class UserController extends BaseController
{
    /**
     * 获取当前登录用户信息。
     */
    public function info(): Response
    {
        return $this->success(CurrentUserContext::userPayload());
    }

    /** 展示本人岗位配置、实际数据范围和套餐生效后的操作授权。 */
    public function access(): Response
    {
        $user = CurrentUserContext::user();
        $userId = CurrentUserContext::userId();
        $roleIds = UserRole::query()->where(['tenant_id' => CurrentUserContext::tenantId(), 'user_id' => $userId])->select('role_id');
        $roles = Role::queryNotDeleted()->whereIn('id', $roleIds)->where('status', 1)
            ->orderBy('id')->get(['id', 'name', 'data_scope'])->toArray();
        if ($roles === [] && (int)$user->is_super === 1) {
            array_unshift($roles, ['id' => 0, 'name' => '商户管理员', 'data_scope' => 'ALL']);
        }

        $canViewCustomers = CurrentUserContext::canAny(['waimao.page.dealer_accounts.view']);
        $canViewOrders = CurrentUserContext::canAny(['waimao.page.dealer_orders.view']);
        $canViewDirectOrders = CurrentUserContext::canAny(['waimao.page.dealer_orders.direct']);
        $dataScope = new DataScopeService();
        $afterSales = (new DealerReturnService())->merchantAccess();

        return $this->success([
            'name' => $user->nickname ?: $user->username,
            'department' => Department::queryNotDeleted()->whereKey((int)$user->department_id)->value('name'),
            'roles' => $roles,
            // 与 H5 客户及订单列表使用相同的数据范围，未授权时不计算数量。
            'customer_count' => $canViewCustomers ? (new SalesStoreService())->dealerCustomers()->count() : null,
            'customer_scope' => $canViewCustomers ? $dataScope->resolve($userId, 'waimao.page.custom_list')['scope'] : null,
            'order_count' => $canViewOrders ? (new DealerOrderService())->merchantOrders()->count() : null,
            'direct_order_scope' => $canViewOrders && $canViewDirectOrders ? $dataScope->resolve($userId, 'waimao.page.dealer_orders')['scope'] : null,
            'menus' => (new MerchantMenuService())->menuListForPermissions(CurrentUserContext::permissions(), $afterSales['afterSalesVisible']),
        ]);
    }

    /**
     * 获取系统用户列表。
     */
    public function list(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new UserRepository())->page($pageQuery, [
            'username' => (string)$request->input('username', $request->input('userName', '')),
            'name' => (string)$request->input('name', ''),
        ]);

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    /**
     * 获取系统用户详情。
     */
    public function detail(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        if ($id <= 0) {
            return $this->error('用户不存在');
        }

        $user = (new UserRepository())->find($id);
        if ($user === null) {
            return $this->error('用户不存在');
        }

        return $this->success($user);
    }

    /**
     * 获取用户表单选项。
     */
    public function options(): Response
    {
        return $this->success([
            'departments' => array_map(static fn (array $row): array => [
                'id' => (int)($row['id'] ?? 0),
                'name' => (string)($row['title'] ?? ''),
                'parentId' => (int)($row['parentId'] ?? 0),
            ], (new DepartmentRepository())->treeForUser()),
            'roles' => array_map(static fn (array $row): array => [
                'id' => (int)($row['id'] ?? 0),
                'name' => (string)($row['name'] ?? ''),
            ], (new RoleService())->list()),
        ]);
    }

    /**
     * 保存系统用户。
     */
    public function save(Request $request): Response
    {
        $id = (int)$request->input('id', 0);
        $username = trim((string)$request->input('username', ''));
        if ($username === '') {
            return $this->error('请输入用户名');
        }

        if ($id > 0 && (new UserRepository())->find($id) === null) {
            return $this->error('用户不存在');
        }

        $password = trim((string)$request->input('password', ''));
        if ($id <= 0 && $password === '') {
            return $this->error('请输入登录密码');
        }

        $enabled = $request->input('enabled', $request->input('flg', '是'));
        $enabledText = is_bool($enabled)
            ? ($enabled ? '是' : '否')
            : (in_array(trim((string)$enabled), ['1', 'true', '是', '启用'], true) ? '是' : '否');

        if ($id === CurrentUserContext::userId() && $enabledText !== '是') {
            throw new BusinessException('当前登录用户不能禁用');
        }

        $repository = new UserRepository();
        $oldAvatar = $id > 0 ? trim((string)($repository->find($id)['head'] ?? '')) : '';
        $newAvatar = '';
        $avatarFile = $request->file('avatar_file');
        if ($avatarFile !== null) {
            $newAvatar = $this->storeAvatar($avatarFile);
        }

        try {
            $savedId = $repository->save([
                'id' => $id,
                'head' => $newAvatar !== '' ? $newAvatar : trim((string)$request->input('head', '')),
                'username' => $username,
                'password' => $password,
                'name' => trim((string)$request->input('name', '')),
                'tel' => trim((string)$request->input('tel', '')),
                'email' => trim((string)$request->input('email', '')),
                'bumen_id' => (int)$request->input('bumen_id', 0),
                'juese_id' => (int)$request->input('juese_id', 0),
                'beizhu' => trim((string)$request->input('beizhu', '')),
                'flg' => $enabledText,
            ], CurrentUserContext::userLabel());
        } catch (Throwable $throwable) {
            $this->removeManagedAvatar($newAvatar);
            throw $throwable;
        }

        $savedAvatar = $newAvatar !== '' ? $newAvatar : trim((string)$request->input('head', ''));
        if ($oldAvatar !== $savedAvatar) {
            $this->removeManagedAvatar($oldAvatar);
        }

        return $this->success(['id' => $savedId], '用户已保存');
    }

    /**
     * 删除系统用户。
     */
    public function delete(Request $request): Response
    {
        $rawIds = $request->input('ids', '');
        $ids = is_array($rawIds)
            ? array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $id): bool => $id > 0)))
            : $this->parseIds(trim((string)$rawIds));
        if ($ids === []) {
            return $this->error('请选择要删除的用户');
        }

        $repository = new UserRepository();
        $avatars = [];
        foreach ($ids as $id) {
            $avatar = trim((string)($repository->find($id)['head'] ?? ''));
            if ($avatar !== '') {
                $avatars[] = $avatar;
            }
        }

        if (!$repository->delete($ids, CurrentUserContext::userId())) {
            throw new BusinessException('至少保留一个用户');
        }
        foreach ($avatars as $avatar) {
            $this->removeManagedAvatar($avatar);
        }

        return $this->success([], '用户已删除');
    }

    /**
     * 获取系统用户登录日志。
     */
    public function logs(Request $request): Response
    {
        $pageQuery = PaginationDTO::fromArray($request->all());
        $result = (new UserRepository())->logPage(
            $pageQuery,
            (int)$request->input('user_id', $request->input('userId', 0))
        );

        return $this->paginated($result['items'], (int)$result['total'], $pageQuery);
    }

    private function storeAvatar(mixed $file): string
    {
        if (!$file instanceof UploadFile || !$file->isValid()) {
            throw new BusinessException('请选择有效头像图片');
        }
        if ((int)$file->getSize() > 5 * 1024 * 1024) {
            throw new BusinessException('用户头像不能超过 5 MB');
        }

        $extension = strtolower((string)$file->getUploadExtension());
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            throw new BusinessException('头像仅支持 jpg/jpeg/png/gif/webp');
        }

        $relativePath = 'data/imgs/' . date('Ymd') . '/user_avatar_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $fullPath = public_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($fullPath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new BusinessException('创建头像目录失败');
        }
        if ($file->move($fullPath) === false) {
            throw new BusinessException('保存头像失败');
        }

        return '/' . $relativePath;
    }

    private function removeManagedAvatar(string $path): void
    {
        if (!preg_match('#^/data/imgs/\d{8}/user_avatar_[a-f0-9]{32}\.(?:jpg|jpeg|png|gif|webp)$#', $path)) {
            return;
        }

        $fullPath = public_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/'));
        if (is_file($fullPath)) {
            unlink($fullPath);
        }
    }
}
