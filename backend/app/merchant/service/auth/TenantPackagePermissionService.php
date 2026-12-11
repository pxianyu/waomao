<?php

declare(strict_types=1);

namespace app\merchant\service\auth;

use app\exception\BusinessException;
use app\merchant\service\menu\MerchantMenuService;
use app\database\tables\VueMenusDataBase;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use app\platform\model\Package;
use app\platform\model\PackagePermission;
use app\platform\model\Tenant;
use support\Db;

final class TenantPackagePermissionService
{
    public function assertTenantAccessible(int $tenantId): void
    {
        $tenant = $this->findTenant($tenantId);
        if (!$tenant instanceof Tenant) {
            throw new BusinessException('租户不存在或已停用', 403);
        }
        if ((int)$tenant->status !== 1) {
            throw new BusinessException('租户已禁用', 403);
        }
        if ($this->isPackageExpired($tenant)) {
            throw new BusinessException('租户套餐已到期', 403);
        }
        if ((int)($tenant->package_id ?? 0) <= 0) {
            throw new BusinessException('租户未开通套餐', 403);
        }
        if (!$this->isPackageActive((int)$tenant->package_id)) {
            throw new BusinessException('租户套餐已停用', 403);
        }
    }

    public function permissionsForTenant(int $tenantId): array
    {
        if ($tenantId <= 0) {
            return [];
        }

        $tenant = $this->findTenant($tenantId);
        if (!$tenant instanceof Tenant || (int)$tenant->status !== 1 || $this->isPackageExpired($tenant)) {
            return [];
        }

        $packageId = (int)($tenant->package_id ?? 0);
        if ($packageId <= 0) {
            return [];
        }
        if (!$this->isPackageActive($packageId)) {
            return [];
        }

        $grants = PackagePermission::query()
            ->where('package_id', $packageId)
            ->pluck('permission_key')
            ->all();
        $menuNames = [];
        foreach ($grants as $mark) {
            if (str_starts_with($mark, MerchantMenuService::MENU_PREFIX)) {
                $menuNames[] = substr($mark, strlen(MerchantMenuService::MENU_PREFIX));
            }
        }
        if ($menuNames === []) {
            return [];
        }

        $allowed = [];
        $allActions = [];
        $menuRows = Db::table(VueMenusDataBase::TABLE)->where('application', 'merchant')
            ->whereIn('name', $menuNames)->where('parent_id', '>', 0)->get(['name', 'permission']);
        foreach ($menuRows as $menu) {
            $allowed[MerchantMenuService::MENU_PREFIX . $menu->name] = true;
            $allowed[$menu->permission] = true;
            if (!isset(MerchantMenuService::MENU_ACTIONS[$menu->name])) {
                $allActions[$menu->permission] = true;
                continue;
            }
            foreach (MerchantMenuService::MENU_ACTIONS[$menu->name] as $action) {
                $allowed[$menu->permission . '.' . $action] = true;
            }
        }

        return array_values(array_filter($grants, static function (string $mark) use ($allowed, $allActions): bool {
            $page = substr($mark, 0, (int)strrpos($mark, '.'));
            return isset($allowed[$mark]) || isset($allActions[$page]);
        }));
    }

    public function applyPackageLimit(array $rolePermissions, int $tenantId, bool $roleHasAll = false): array
    {
        $packagePermissions = $this->permissionsForTenant($tenantId);
        if ($packagePermissions === []) {
            return [];
        }

        if ($roleHasAll || in_array('*', $rolePermissions, true)) {
            return $packagePermissions;
        }

        $role = array_fill_keys($rolePermissions, true);
        // 菜单开通属于套餐。角色仍决定员工可用的页面和业务动作。
        return array_values(array_filter($packagePermissions, static fn (string $mark): bool =>
            str_starts_with($mark, MerchantMenuService::MENU_PREFIX) || isset($role[$mark])));
    }

    public function filterSubmittedPermissions(array $permissions, int $tenantId): array
    {
        $packagePermissions = $this->permissionsForTenant($tenantId);
        if ($packagePermissions === []) {
            return [];
        }

        return array_values(array_intersect(
            $this->normalize($permissions),
            array_filter($packagePermissions, static fn (string $mark): bool => !str_starts_with($mark, MerchantMenuService::MENU_PREFIX))
        ));
    }

    private function normalize(array $permissions): array
    {
        $values = [];
        foreach ($permissions as $permission) {
            $permission = trim((string)$permission);
            if ($permission !== '') {
                $values[] = $permission;
            }
        }

        return array_values(array_unique($values));
    }

    private function findTenant(int $tenantId): ?Tenant
    {
        if ($tenantId <= 0) {
            return null;
        }

        $tenant = Tenant::query()
            ->where('id', $tenantId)
            ->whereNull('deleted_at')
            ->first(['id', 'package_id', 'package_expired_at', 'status']);

        return $tenant instanceof Tenant ? $tenant : null;
    }

    private function isPackageExpired(Model $tenant): bool
    {
        $expiredAt = trim((string)($tenant->package_expired_at ?? ''));
        if ($expiredAt === '') {
            return false;
        }

        return Carbon::parse($expiredAt)->lte(Carbon::now());
    }

    private function isPackageActive(int $packageId): bool
    {
        if ($packageId <= 0) {
            return false;
        }

        return Package::query()
            ->where('id', $packageId)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->exists();
    }
}
