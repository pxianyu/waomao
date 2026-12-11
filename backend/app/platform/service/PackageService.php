<?php

declare(strict_types=1);

namespace app\platform\service;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use app\merchant\service\menu\MerchantMenuService;
use app\merchant\service\menu\VueMenuService;
use app\platform\model\Package;
use app\platform\model\PackagePermission;
use app\platform\model\Tenant;
use support\Db;

/** 维护套餐与商户权限目录之间的授权关系。 */
final class PackageService
{
    /** 按名称、编码和状态筛选可管理套餐。 */
    public function page(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = Package::query()->whereNull('deleted_at');
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('code', 'like', '%' . $keyword . '%');
            });
        }
        if (($filters['status'] ?? '') !== '') {
            $query->where('status', (int)$filters['status']);
        }

        $total = (int)(clone $query)->count();
        $items = $query->orderBy('sort')->orderByDesc('id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->map(fn (Package $package): array => $this->format($package))
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    /** 为租户分配套餐提供选择项。 */
    public function allOptions(): array
    {
        return Package::query()
            ->whereNull('deleted_at')
            ->orderBy('sort')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Package $package): array => [
                'id' => (int)$package->id,
                'name' => (string)$package->name,
                'code' => (string)$package->code,
                'durationDays' => (int)$package->duration_days,
                'isTrial' => (int)$package->is_trial,
                'status' => (int)$package->status,
            ])
            ->toArray();
    }

    /** 校验套餐编码与期限并创建或修改套餐。 */
    public function save(array $form): array
    {
        $id = (int)($form['id'] ?? 0);
        $name = trim($form['name']);
        $code = trim($form['code']);
        if ($name === '' || $code === '') {
            throw new BusinessException('请输入套餐名称和编码');
        }

        $exists = Package::query()
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->when($id > 0, static fn ($query) => $query->where('id', '<>', $id))
            ->exists();
        if ($exists) {
            throw new BusinessException('套餐编码已存在');
        }

        $now = Package::nowString();
        $data = [
            'name' => $name,
            'code' => $code,
            'description' => trim($form['description'] ?? ''),
            'duration_days' => (int)($form['durationDays'] ?? 30),
            'is_trial' => (int)($form['isTrial'] ?? 0),
            'price' => Money::format((string)($form['price'] ?? '0')),
            'status' => (int)($form['status'] ?? 1),
            'sort' => (int)($form['sort'] ?? 100),
            'updated_at' => $now,
        ];

        if ($id > 0) {
            $package = Package::query()->where('id', $id)->whereNull('deleted_at')->first();
            if (!$package instanceof Package) {
                throw new BusinessException('套餐不存在');
            }
            $package->update($data);
        } else {
            $package = Package::query()->create($data + ['created_at' => $now]);
        }

        return $this->format($package->refresh());
    }

    /** 仅允许删除无现存租户使用的套餐。 */
    public function delete(int $id): void
    {
        $package = Package::query()->where('id', $id)->whereNull('deleted_at')->first();
        if (!$package instanceof Package) {
            throw new BusinessException('套餐不存在');
        }
        if (Tenant::query()->where('package_id', $id)->whereNull('deleted_at')->exists()) {
            $package->status = 0;
            $package->updated_at = Package::nowString();
            $package->save();
            return;
        }

        $package->deleted_at = Package::nowString();
        $package->save();
    }

    /** 返回数据库中的全部可分配商户菜单。 */
    public function permissionCatalog(): array
    {
        $service = new MerchantMenuService();
        $actionsByPage = [];
        foreach ((new VueMenuService())->permissionPayload()['actions'] as $action) {
            $actionsByPage[$action['pageAuthMark']][$action['actionAuthMark']] = $action;
        }
        $menus = [];
        $pages = [];
        $actions = [];
        foreach ($service->menuTree() as $group) {
            $children = [];
            foreach ($group['children'] as $page) {
                $mark = $service->menuMark($page['name']);
                $pageActions = $actionsByPage[$page['permission']] ?? [];
                if (isset(MerchantMenuService::MENU_ACTIONS[$page['name']])) {
                    $pageActions = array_intersect_key($pageActions, array_fill_keys(MerchantMenuService::MENU_ACTIONS[$page['name']], true));
                }
                $required = $page['required_actions'] === null ? [] : json_decode($page['required_actions'], true, flags: JSON_THROW_ON_ERROR);
                foreach ($pageActions as $key => $action) {
                    $actions[$action['authMark']] = $action;
                    $pageActions[$key]['title'] = \Illuminate\Support\Str::after($action['title'], ' / ');
                    $pageActions[$key]['required'] = $key === 'view' || in_array($key, $required, true);
                }
                $pages[] = ['title' => $page['title'], 'authMark' => $mark, 'routeName' => $page['name'], 'path' => $page['path']];
                $children[] = [
                    'name' => $page['name'],
                    'path' => $page['path'],
                    'meta' => ['title' => $page['title'], 'authMark' => $mark],
                    'permission' => $page['permission'],
                    'actions' => array_values($pageActions),
                ];
            }
            $menus[] = ['name' => $group['name'], 'meta' => ['title' => $group['title'], 'icon' => $group['icon']], 'children' => $children];
        }

        return ['menus' => $menus, 'pages' => $pages, 'actions' => array_values($actions), 'permissions' => array_column($pages, 'authMark')];
    }

    /** 安装已选菜单及其业务权限，拒绝目录外的授权项。 */
    public function savePermissions(int $packageId, array $permissions, array $actionPermissions): array
    {
        $package = Package::query()->where('id', $packageId)->whereNull('deleted_at')->first();
        if (!$package instanceof Package) {
            throw new BusinessException('套餐不存在');
        }

        $available = [];
        foreach ($this->permissionCatalog()['menus'] as $group) {
            foreach ($group['children'] as $menu) {
                $available[$menu['meta']['authMark']] = $menu;
            }
        }
        $selected = array_fill_keys($permissions, true);
        if (array_diff_key($selected, $available)) {
            throw new BusinessException('请选择当前目录中的菜单', 422);
        }

        $types = array_fill_keys($permissions, 'menu');
        $requestedActions = array_fill_keys($actionPermissions, true);
        $availableActions = [];
        foreach (array_intersect_key($available, $selected) as $menu) {
            $types[$menu['permission']] = 'page';
            foreach ($menu['actions'] as $action) {
                $mark = $action['authMark'];
                $availableActions[$mark] = true;
                if ($action['required'] || isset($requestedActions[$mark])) {
                    $types[$mark] = 'action';
                }
            }
        }
        if (array_diff_key($requestedActions, $availableActions)) {
            throw new BusinessException('请选择已开通菜单中的操作权限', 422);
        }

        $now = PackagePermission::nowString();
        $rows = [];
        foreach ($types as $mark => $type) {
            $rows[] = ['package_id' => $packageId, 'permission_key' => $mark, 'permission_type' => $type, 'created_at' => $now];
        }

        Db::transaction(static function () use ($packageId, $rows): void {
            PackagePermission::query()->where('package_id', $packageId)->delete();
            if ($rows !== []) {
                PackagePermission::query()->insert($rows);
            }
        });

        return $this->permissionsForPackage($packageId);
    }

    /** 读取套餐已授予的业务动作。 */
    public function actionPermissionsForPackage(int $packageId): array
    {
        return PackagePermission::query()->where('package_id', $packageId)
            ->where('permission_type', 'action')->pluck('permission_key')->all();
    }

    /** 读取套餐授权弹窗应勾选的菜单键。 */
    public function permissionsForPackage(int $packageId): array
    {
        if ($packageId <= 0) {
            return [];
        }

        return PackagePermission::query()
            ->where('package_id', $packageId)
            ->where('permission_type', 'menu')
            ->pluck('permission_key')
            ->map(static fn ($value): string => trim((string)$value))
            ->filter(static fn (string $value): bool => $value !== '')
            ->values()
            ->toArray();
    }

    /** 整理后台表格使用的套餐信息及权限列表。 */
    private function format(Package $package): array
    {
        $permissions = $this->permissionsForPackage((int)$package->id);
        return [
            'id' => (int)$package->id,
            'name' => (string)$package->name,
            'code' => (string)$package->code,
            'description' => (string)($package->description ?? ''),
            'durationDays' => (int)($package->duration_days ?? 0),
            'isTrial' => (int)($package->is_trial ?? 0),
            'price' => Money::format((string)($package->price ?? '0')),
            'status' => (int)($package->status ?? 1),
            'sort' => (int)($package->sort ?? 100),
            'permissionCount' => count($permissions),
            'permissions' => $permissions,
            'createdAt' => (string)($package->created_at ?? ''),
            'updatedAt' => (string)($package->updated_at ?? ''),
        ];
    }

}
