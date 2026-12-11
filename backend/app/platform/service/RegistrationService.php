<?php

declare(strict_types=1);

namespace app\platform\service;

use app\exception\BusinessException;
use Carbon\Carbon;
use app\merchant\model\User;
use app\platform\model\Package;
use app\platform\model\Tenant;
use support\Db;

/** 处理公开注册与新租户试用开通。 */
final class RegistrationService
{
    /** 核验平台注册开关和账号资料，以试用套餐开通租户及首位管理员。 */
    public function register(array $payload): array
    {
        $settings = (new SettingService())->all();
        if ((string)($settings['register_enabled'] ?? '1') !== '1') {
            throw new BusinessException('平台注册暂未开放', 403);
        }

        $tenantName = trim((string)($payload['tenantName'] ?? $payload['tenant_name'] ?? ''));
        $username = trim((string)($payload['username'] ?? ''));
        $password = (string)($payload['password'] ?? '');
        $contactName = trim((string)($payload['contactName'] ?? $payload['contact_name'] ?? ''));
        $contactMobile = trim((string)($payload['contactMobile'] ?? $payload['contact_mobile'] ?? ''));
        $contactEmail = trim((string)($payload['contactEmail'] ?? $payload['contact_email'] ?? ''));

        if ($tenantName === '') {
            throw new BusinessException('请输入企业名称');
        }
        if ($username === '' || $password === '') {
            throw new BusinessException('请输入账号和密码');
        }
        if (!preg_match('/^[A-Za-z0-9_]{4,32}$/', $username)) {
            throw new BusinessException('账号只能包含 4-32 位字母、数字或下划线');
        }
        if (mb_strlen($password) < 8) {
            throw new BusinessException('密码至少 8 位');
        }
        if (User::query()->where('username', $username)->whereNull('deleted_at')->exists()) {
            throw new BusinessException('账号已存在');
        }

        $packageQuery = Package::query()->whereNull('deleted_at')->where('status', 1);
        $configuredPackageId = (int)($settings['default_trial_package_id'] ?? 0);
        $package = $configuredPackageId > 0
            ? (clone $packageQuery)->where('id', $configuredPackageId)->first()
            : null;
        if (!$package instanceof Package) {
            $package = (clone $packageQuery)->where('is_trial', 1)->orderBy('sort')->orderBy('id')->first();
        }
        if (!$package instanceof Package) {
            throw new BusinessException('默认体验套餐不存在或已停用', 500);
        }

        $trialDays = max(1, (int)($settings['default_trial_days'] ?? 14));
        $now = Tenant::nowString();
        $expiredAt = Carbon::now()->addDays($trialDays)->format('Y-m-d H:i:s');

        return Db::connection()->transaction(function () use (
            $tenantName,
            $username,
            $password,
            $contactName,
            $contactMobile,
            $contactEmail,
            $package,
            $expiredAt,
            $now
        ): array {
            $tenantCode = 'tenant-' . strtolower(bin2hex(random_bytes(3)));
            $baseTenantCode = $tenantCode;
            $tenantCodeIndex = 1;
            while (Tenant::query()->where('code', $tenantCode)->whereNull('deleted_at')->exists()) {
                $tenantCodeIndex++;
                $tenantCode = $baseTenantCode . '-' . $tenantCodeIndex;
            }

            $tenant = Tenant::query()->create([
                'name' => $tenantName,
                'code' => $tenantCode,
                'contact_name' => $contactName,
                'contact_mobile' => $contactMobile,
                'contact_email' => $contactEmail,
                'status' => 1,
                'package_id' => (int)$package->id,
                'package_started_at' => $now,
                'package_expired_at' => $expiredAt,
                'trial_ended_at' => $expiredAt,
                'created_by' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $user = User::query()->create([
                'tenant_id' => (int)$tenant->id,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_BCRYPT),
                'nickname' => $contactName !== '' ? $contactName : $username,
                'mobile' => $contactMobile,
                'email' => $contactEmail,
                'department_id' => null,
                'status' => 1,
                'is_super' => 1,
                'ext' => json_encode([
                    'create_user' => 'self_register',
                    'update_user' => 'self_register',
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            (new TenantDefaultRoleService())->syncAdminRole(
                (int)$tenant->id,
                (int)$package->id,
                (int)$user->id,
                'self_register'
            );

            return [
                'tenant' => [
                    'id' => (int)$tenant->id,
                    'name' => (string)$tenant->name,
                    'code' => (string)$tenant->code,
                    'packageId' => (int)$package->id,
                    'packageName' => (string)$package->name,
                    'packageExpiredAt' => $expiredAt,
                ],
                'user' => [
                    'id' => (int)$user->id,
                    'username' => (string)$user->username,
                ],
            ];
        });
    }
}
