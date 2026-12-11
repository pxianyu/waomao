<?php

declare(strict_types=1);

namespace app\merchant\service\system;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\repository\system\RolePermissionRepository;
use app\merchant\repository\system\RoleRepository;

class RoleService extends BaseService
{
    public function list(): array
    {
        return (new RoleRepository())->list();
    }

    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $result = (new RoleRepository())->page($pageQuery, $filters);
        $protectedCode = $this->tenantAdminRoleCode();
        $result['items'] = array_map(static function (array $row) use ($protectedCode): array {
            $row['protectedRole'] = (string)($row['roleCode'] ?? '') === $protectedCode;
            return $row;
        }, $result['items']);

        return $result;
    }

    public function rolePermissionIds(int $roleId): array
    {
        return (new RolePermissionRepository())->permissionIdsByRole($roleId);
    }

    public function rolePermissionMarks(int $roleId): array
    {
        $this->ensureRoleExists($roleId);
        return (new RolePermissionRepository())->permissionMarksByRole($roleId);
    }

    public function saveRolePermissions(int $roleId, array $permissionIds): void
    {
        $this->transaction(function () use ($roleId, $permissionIds): void {
            (new RolePermissionRepository())->replaceRolePermissions($roleId, $permissionIds);
        });
    }

    public function saveRolePermissionMarks(int $roleId, array $permissionMarks, array $permissionCatalog): void
    {
        $this->ensureRoleExists($roleId);
        $this->ensureRoleMutable($roleId);
        $this->transaction(function () use ($roleId, $permissionMarks, $permissionCatalog): void {
            (new RolePermissionRepository())->replaceRolePermissionMarks($roleId, $permissionMarks, $permissionCatalog);
        });
    }

    public function save(array $payload, string $operator): int
    {
        $roleId = (int)($payload['roleId'] ?? 0);
        $roleName = trim((string)($payload['roleName'] ?? ''));
        if ($roleName === '') {
            throw new BusinessException('请输入角色名称');
        }

        if ($roleId > 0) {
            $this->ensureRoleExists($roleId);
            $this->ensureRoleMutable($roleId);
        }

        $roleCode = trim((string)($payload['roleCode'] ?? ''));
        if ($roleCode === '') {
            throw new BusinessException('请输入角色编码');
        }

        if ((new RoleRepository())->existsCode($roleCode, $roleId)) {
            throw new BusinessException('角色编码已存在');
        }

        $dataScope = strtoupper(trim((string)($payload['dataScope'] ?? 'SELF')));
        if (!in_array($dataScope, ['SELF', 'DEPT', 'DEPT_AND_CHILD', 'ALL'], true)) {
            throw new BusinessException('数据范围无效');
        }

        return (new RoleRepository())->saveFromApi([
            'roleId' => $roleId,
            'roleName' => $roleName,
            'roleCode' => $roleCode,
            'description' => trim((string)($payload['description'] ?? '')),
            'dataScope' => $dataScope,
            'enabled' => !empty($payload['enabled']),
        ], $operator);
    }

    public function delete(array $ids): bool
    {
        foreach ($ids as $id) {
            if ((int)$id > 0) {
                $this->ensureRoleMutable((int)$id);
            }
        }

        return (new RoleRepository())->deleteByIds($ids);
    }

    public function saveDataScope(int $roleId, string $scope): void
    {
        if (!in_array($scope, ['SELF', 'DEPT', 'DEPT_AND_CHILD', 'ALL'], true)) {
            throw new BusinessException('数据范围无效');
        }
        $this->ensureRoleExists($roleId);
        $this->ensureRoleMutable($roleId);
        (new RoleRepository())->updateDataScope($roleId, $scope, CurrentUserContext::userLabel());
    }

    private function ensureRoleExists(int $roleId): void
    {
        if ($roleId <= 0 || !(new RoleRepository())->existsActive($roleId)) {
            throw new BusinessException('角色不存在');
        }
    }

    private function ensureRoleMutable(int $roleId): void
    {
        if ((new RoleRepository())->codeById($roleId) === $this->tenantAdminRoleCode()) {
            throw new BusinessException('租户超级管理员角色不可更改');
        }
    }

    private function tenantAdminRoleCode(): string
    {
        return 'TENANT_ADMIN_' . CurrentUserContext::tenantId();
    }

}
