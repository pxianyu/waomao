<?php

declare(strict_types=1);

namespace Tests\Http;

use app\merchant\model\SystemSetting;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class PlatformTenantLifecycleHttpTest extends HttpTestCase
{
    public function testPlatformTenantCreateEditPackageAndImpersonationLifecycle(): void
    {
        $token = $this->platformToken();
        [$initialPackageId, $targetPackageId] = $this->packageIds();
        $code = 'http_lifecycle_' . bin2hex(random_bytes(5));
        $username = $code . '_admin';
        $tenantId = 0;

        try {
            $tenantId = $this->createTenant($token, $code, $username, $initialPackageId);
            self::assertSame('0', Db::table('system_settings')->where([
                'tenant_id' => $tenantId, 'setting_key' => SystemSetting::DEALER_AFTER_SALES,
            ])->value('setting_value'));
            [, $createdDetail] = $this->json(
                'GET',
                '/api/platform/tenants/detail?id=' . $tenantId,
                null,
                $token
            );
            self::assertSame(0, $createdDetail['code'] ?? null);
            self::assertSame($initialPackageId, $createdDetail['data']['packageId'] ?? null);
            self::assertNotEmpty($createdDetail['data']['adminUsers'] ?? []);

            $adminUserIds = $this->tenantAdminUserIds($tenantId);
            $packageLogCount = $this->packageLogCount($tenantId);
            self::assertNotEmpty($adminUserIds);
            self::assertSame(1, $packageLogCount);

            [, $edited] = $this->json('POST', '/api/platform/tenants/save', [
                'id' => $tenantId,
                'name' => 'HTTP 生命周期已编辑 ' . $code,
                'code' => $code,
                'contactName' => 'Edited Contact',
                'contactMobile' => '13900000001',
                'contactEmail' => $code . '-edited@example.test',
                'status' => 1,
            ], $token);
            self::assertSame(0, $edited['code'] ?? null, json_encode($edited, JSON_UNESCAPED_UNICODE));
            self::assertSame($adminUserIds, $this->tenantAdminUserIds($tenantId));
            self::assertSame($packageLogCount, $this->packageLogCount($tenantId));

            [, $changed] = $this->json('POST', '/api/platform/tenants/package', [
                'id' => $tenantId,
                'packageId' => $targetPackageId,
                'remark' => 'HTTP 生命周期套餐切换',
            ], $token);
            self::assertSame(0, $changed['code'] ?? null, json_encode($changed, JSON_UNESCAPED_UNICODE));
            self::assertSame($targetPackageId, $changed['data']['packageId'] ?? null);
            self::assertSame($packageLogCount + 1, $this->packageLogCount($tenantId));

            [, $impersonated] = $this->json(
                'POST',
                '/api/platform/tenants/' . $tenantId . '/impersonate',
                [],
                $token
            );
            $merchantToken = (string)($impersonated['data']['accessToken'] ?? '');
            self::assertSame(0, $impersonated['code'] ?? null, json_encode($impersonated, JSON_UNESCAPED_UNICODE));
            self::assertSame('merchant_impersonation', $impersonated['data']['identityType'] ?? null);
            self::assertSame($tenantId, $impersonated['data']['user']['tenantId'] ?? null);
            self::assertNotSame('', $merchantToken);

            [$merchantStatus, $merchantInfo] = $this->json('GET', '/api/user/info', null, $merchantToken);
            self::assertSame(200, $merchantStatus);
            self::assertSame($tenantId, $merchantInfo['data']['tenantId'] ?? null);
            self::assertFalse($merchantInfo['data']['afterSalesEnabled']);
            self::assertFalse($merchantInfo['data']['afterSalesVisible']);
            [, $menus] = $this->json('GET', '/api/v3/system/menus', null, $merchantToken);
            self::assertSame(0, $menus['code']);
            foreach ($menus['data'] as $group) {
                self::assertNotContains('DmsAfterSales', array_column($group['children'], 'name'));
            }
            [$platformStatus] = $this->json('GET', '/api/platform/user/info', null, $merchantToken);
            self::assertSame(403, $platformStatus);

            $actions = $this->operationActions($tenantId);
            self::assertContains('tenant.save', $actions);
            self::assertContains('tenant.package', $actions);
            self::assertContains('tenant.impersonate', $actions);
        } finally {
            $this->cleanupTenant($code, $tenantId);
        }
    }

    public function testTenantStatusAndPasswordResetChangeLoginBehavior(): void
    {
        $token = $this->platformToken();
        [$packageId] = $this->packageIds();
        $code = 'http_login_' . bin2hex(random_bytes(5));
        $username = $code . '_admin';
        $password = 'Before!123456';
        $newPassword = 'After!123456';
        $tenantId = 0;

        try {
            $tenantId = $this->createTenant($token, $code, $username, $packageId, $password);
            [, $beforeDisable] = $this->json('POST', '/api/auth/login', [
                'username' => $username,
                'password' => $password,
            ]);
            self::assertSame(0, $beforeDisable['code'] ?? null);
            $tenant = Db::table('waimao_tenants')->where('id', $tenantId);
            $originalExpiry = $tenant->value('package_expired_at');
            $tenant->update(['package_expired_at' => date('Y-m-d H:i:s', strtotime('-1 day'))]);
            [, $expired] = $this->json('POST', '/api/auth/login', ['username' => $username, 'password' => $password]);
            self::assertNotSame(0, $expired['code']);
            self::assertArrayNotHasKey('accessToken', (array)$expired['data']);
            $tenant->update(['package_expired_at' => $originalExpiry]);

            [, $disabled] = $this->json('POST', '/api/platform/tenants/status', [
                'id' => $tenantId,
                'status' => 0,
            ], $token);
            self::assertSame(0, $disabled['code'] ?? null);
            [, $edited] = $this->json('POST', '/api/platform/tenants/save', [
                'id' => $tenantId,
                'code' => $code,
                'name' => $code . ' edited',
            ], $token);
            self::assertSame(0, $edited['code'] ?? null);
            self::assertSame(0, $edited['data']['status'] ?? null);
            [, $disabledLogin] = $this->json('POST', '/api/auth/login', [
                'username' => $username,
                'password' => $password,
            ]);
            self::assertNotSame(0, $disabledLogin['code'] ?? null);
            self::assertArrayNotHasKey('accessToken', (array)($disabledLogin['data'] ?? []));

            [, $enabled] = $this->json('POST', '/api/platform/tenants/status', [
                'id' => $tenantId,
                'status' => 1,
            ], $token);
            self::assertSame(0, $enabled['code'] ?? null);
            [, $reset] = $this->json('POST', '/api/platform/tenants/reset-password', [
                'id' => $tenantId,
                'password' => $newPassword,
            ], $token);
            self::assertSame(0, $reset['code'] ?? null, json_encode($reset, JSON_UNESCAPED_UNICODE));
            self::assertSame($username, $reset['data']['username'] ?? null);

            [, $oldCredential] = $this->json('POST', '/api/auth/login', [
                'username' => $username,
                'password' => $password,
            ]);
            self::assertNotSame(0, $oldCredential['code'] ?? null);
            [, $newCredential] = $this->json('POST', '/api/auth/login', [
                'username' => $username,
                'password' => $newPassword,
            ]);
            self::assertSame(0, $newCredential['code'] ?? null, json_encode($newCredential, JSON_UNESCAPED_UNICODE));
            self::assertSame($tenantId, $newCredential['data']['user']['tenantId'] ?? null);

            $actions = $this->operationActions($tenantId);
            self::assertSame(2, count(array_filter($actions, static fn (string $action): bool => $action === 'tenant.status')));
            self::assertContains('tenant.reset_password', $actions);
        } finally {
            $this->cleanupTenant($code, $tenantId);
        }
    }

    private function platformToken(): string
    {
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => 'platform_admin',
            'password' => 'Platform@123456',
        ]);
        $token = (string)($login['data']['accessToken'] ?? '');
        self::assertSame(0, $login['code'] ?? null);
        self::assertNotSame('', $token);
        return $token;
    }

    private function packageIds(): array
    {
        TestEnvironment::bootWebman();
        $ids = Db::table('waimao_packages')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderBy('sort')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->all();
        self::assertGreaterThanOrEqual(2, count($ids), '平台生命周期至少需要两个启用套餐');
        return $ids;
    }

    private function createTenant(
        string $token,
        string $code,
        string $username,
        int $packageId,
        string $password = 'Tenant!123456'
    ): int {
        [, $created] = $this->json('POST', '/api/platform/tenants/save', [
            'name' => 'HTTP 生命周期 ' . $code,
            'code' => $code,
            'contactName' => 'HTTP Test',
            'contactMobile' => '13900000000',
            'contactEmail' => $code . '@example.test',
            'status' => 1,
            'packageId' => $packageId,
            'adminUsername' => $username,
            'adminPassword' => $password,
            'adminNickname' => 'HTTP 生命周期管理员',
        ], $token);
        $tenantId = (int)($created['data']['id'] ?? 0);
        self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));
        self::assertGreaterThan(0, $tenantId);
        return $tenantId;
    }

    private function tenantAdminUserIds(int $tenantId): array
    {
        TestEnvironment::bootWebman();
        return Db::table('users')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->all();
    }

    private function packageLogCount(int $tenantId): int
    {
        return Db::table('waimao_tenant_package_logs')->where('tenant_id', $tenantId)->count();
    }

    private function operationActions(int $tenantId): array
    {
        return Db::table('waimao_platform_operation_logs')
            ->where('tenant_id', $tenantId)
            ->orWhere(static function ($query) use ($tenantId): void {
                $query->where('target_type', 'tenant')->where('target_id', $tenantId);
            })
            ->orderBy('id')
            ->pluck('action')
            ->map(static fn ($action): string => (string)$action)
            ->all();
    }

    private function cleanupTenant(string $code, int $tenantId): void
    {
        TestEnvironment::bootWebman();
        $tenantIds = Db::table('waimao_tenants')
            ->where('code', $code)
            ->when($tenantId > 0, static fn ($query) => $query->orWhere('id', $tenantId))
            ->pluck('id')
            ->map(static fn ($id): int => (int)$id)
            ->all();
        if ($tenantIds === []) {
            return;
        }

        $userIds = Db::table('users')->whereIn('tenant_id', $tenantIds)->pluck('id')->all();
        $roleIds = Db::table('roles')->whereIn('tenant_id', $tenantIds)->pluck('id')->all();
        if ($userIds !== []) {
            Db::table('waimao_user_tokens')->whereIn('user_id', $userIds)->delete();
            Db::table('user_roles')->whereIn('user_id', $userIds)->delete();
            Db::table('users')->whereIn('id', $userIds)->delete();
        }
        if ($roleIds !== []) {
            Db::table('role_permissions')->whereIn('role_id', $roleIds)->delete();
            Db::table('roles')->whereIn('id', $roleIds)->delete();
        }
        Db::table('dict_items')->whereIn('tenant_id', $tenantIds)->delete();
        Db::table('dict_types')->whereIn('tenant_id', $tenantIds)->delete();
        Db::table('system_settings')->whereIn('tenant_id', $tenantIds)->delete();
        Db::table('waimao_tenant_package_logs')->whereIn('tenant_id', $tenantIds)->delete();
        Db::table('waimao_platform_operation_logs')
            ->whereIn('tenant_id', $tenantIds)
            ->orWhere(static function ($query) use ($tenantIds): void {
                $query->where('target_type', 'tenant')->whereIn('target_id', $tenantIds);
            })
            ->delete();
        Db::table('waimao_tenants')->whereIn('id', $tenantIds)->delete();
    }
}
