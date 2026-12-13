<?php

declare(strict_types=1);

namespace app\platform\service;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\SystemSetting;
use Carbon\Carbon;
use app\merchant\model\User;
use app\merchant\service\auth\TenantPackagePermissionService;
use app\merchant\service\auth\TokenService;
use app\platform\model\Package;
use app\platform\model\Tenant;
use app\platform\model\TenantPackageLog;
use app\platform\support\PlatformCurrentContext;
use support\Db;
use Webman\Http\Request;

/** 管理 SaaS 租户、套餐与其首位商户管理员的生命周期。 */
final class TenantService
{
    /** 按名称、状态和套餐筛选平台可管理租户。 */
    public function page(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = Tenant::query()->with('package')->whereNull('deleted_at');
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function ($builder) use ($keyword): void {
                $builder->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('code', 'like', '%' . $keyword . '%')
                    ->orWhere('contact_name', 'like', '%' . $keyword . '%')
                    ->orWhere('contact_mobile', 'like', '%' . $keyword . '%');
            });
        }
        if (($filters['status'] ?? '') !== '') {
            $query->where('status', (int)$filters['status']);
        }
        if ((int)($filters['packageId'] ?? $filters['package_id'] ?? 0) > 0) {
            $query->where('package_id', (int)($filters['packageId'] ?? $filters['package_id']));
        }

        $total = (int)(clone $query)->count();
        $items = $query->orderByDesc('id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->map(fn (Tenant $tenant): array => $this->format($tenant))
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    /** 返回平台代运营和租户筛选可使用的选择项。 */
    public function options(): array
    {
        return Tenant::query()
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Tenant $tenant): array => [
                'id' => (int)$tenant->id,
                'name' => (string)$tenant->name,
                'code' => (string)$tenant->code,
                'status' => (int)$tenant->status,
                'packageId' => (int)($tenant->package_id ?? 0),
            ])
            ->toArray();
    }

    /** 查询租户套餐、管理员及近期套餐变更资料。 */
    public function detail(int $id): array
    {
        $tenant = Tenant::query()->with('package')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$tenant instanceof Tenant) {
            throw new BusinessException('租户不存在');
        }

        return $this->format($tenant) + [
            'adminUsers' => User::query()
                ->whereNull('deleted_at')
                ->where('tenant_id', (int)$tenant->id)
                ->limit(20)
                ->get(['id', 'username', 'nickname', 'email', 'status', 'is_super'])
                ->map(static fn (User $user): array => [
                    'id' => (int)$user->id,
                    'username' => (string)$user->username,
                    'nickname' => (string)($user->nickname ?? ''),
                    'email' => (string)($user->email ?? ''),
                    'status' => (int)($user->status ?? 1),
                    'isSuper' => (int)($user->is_super ?? 0),
                ])
                ->toArray(),
            'packageLogs' => TenantPackageLog::query()
                ->where('tenant_id', (int)$tenant->id)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(static fn (TenantPackageLog $log): array => [
                    'id' => (int)$log->id,
                    'oldPackageId' => (int)($log->old_package_id ?? 0),
                    'newPackageId' => (int)($log->new_package_id ?? 0),
                    'oldExpiredAt' => (string)($log->old_expired_at ?? ''),
                    'newExpiredAt' => (string)($log->new_expired_at ?? ''),
                    'operatorType' => (string)($log->operator_type ?? ''),
                    'operatorId' => (int)($log->operator_id ?? 0),
                    'remark' => (string)($log->remark ?? ''),
                    'createdAt' => (string)($log->created_at ?? ''),
                ])
                ->toArray(),
        ];
    }

    /** 保存租户，首次开通同时建立管理员、套餐和默认业务数据。 */
    public function save(array $payload): array
    {
        $id = (int)($payload['id'] ?? 0);
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            throw new BusinessException('请输入租户名称');
        }

        $code = trim((string)($payload['code'] ?? ''));
        if ($code === '') {
            $code = 'tenant-' . ($id > 0 ? $id : strtolower(bin2hex(random_bytes(3))));
        }

        $exists = Tenant::query()
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->when($id > 0, static fn ($query) => $query->where('id', '<>', $id))
            ->exists();
        if ($exists) {
            throw new BusinessException('租户编码已存在');
        }

        $packageId = (int)($payload['packageId'] ?? $payload['package_id'] ?? 0);
        $package = null;
        if ($packageId <= 0 && $id === 0) {
            $package = $this->defaultTrialPackage();
            $packageId = (int)$package->id;
        }

        $now = Tenant::nowString();
        $packageStartedAt = $payload['packageStartedAt'] ?? $payload['package_started_at'] ?? null;
        $packageExpiredAt = $payload['packageExpiredAt'] ?? $payload['package_expired_at'] ?? null;
        $trialEndedAt = $payload['trialEndedAt'] ?? $payload['trial_ended_at'] ?? null;
        if ($id === 0 && $packageId > 0) {
            $package ??= Package::query()->where('id', $packageId)->whereNull('deleted_at')->first();
            if (!$package instanceof Package || (int)$package->getAttribute('status') !== 1) {
                throw new BusinessException('套餐不存在或已停用');
            }
            if ($packageStartedAt === null || trim((string)$packageStartedAt) === '') {
                $packageStartedAt = $now;
            }
            if (($packageExpiredAt === null || trim((string)$packageExpiredAt) === '') && $package instanceof Package) {
                $durationDays = (int)($package->duration_days ?? 0);
                $packageExpiredAt = $durationDays > 0
                    ? Carbon::now()->addDays($durationDays)->format('Y-m-d H:i:s')
                    : null;
            }
            if ((int)$package->getAttribute('is_trial') === 1 && ($trialEndedAt === null || trim((string)$trialEndedAt) === '')) {
                $trialEndedAt = $packageExpiredAt;
            }
        }
        $data = [
            'name' => $name,
            'code' => $code,
            'contact_name' => trim((string)($payload['contactName'] ?? $payload['contact_name'] ?? '')),
            'contact_mobile' => trim((string)($payload['contactMobile'] ?? $payload['contact_mobile'] ?? '')),
            'contact_email' => trim((string)($payload['contactEmail'] ?? $payload['contact_email'] ?? '')),
            'updated_at' => $now,
        ];
        if ($id === 0) {
            $data += [
                'status' => (int)($payload['status'] ?? 1) === 0 ? 0 : 1,
                'package_id' => $packageId,
                'package_started_at' => $packageStartedAt,
                'package_expired_at' => $packageExpiredAt,
                'trial_ended_at' => $trialEndedAt,
            ];
        }

        if ($id > 0) {
            $tenant = Tenant::query()->where('id', $id)->whereNull('deleted_at')->first();
            if (!$tenant instanceof Tenant) {
                throw new BusinessException('租户不存在');
            }
            $tenant->update($data);
            $tenant->refresh();
            $adminUser = $this->tenantAdminUser((int)$tenant->id);
            if ($adminUser instanceof User && (int)($tenant->package_id ?? 0) > 0) {
                (new TenantDefaultRoleService())->syncAdminRole(
                    (int)$tenant->id,
                    (int)$tenant->package_id,
                    (int)$adminUser->id,
                    'platform_update'
                );
            }
            (new TenantDefaultDataService())->seed((int)$tenant->id);
        } else {
            $tenant = Db::connection()->transaction(function () use ($data, $payload, $now): Tenant {
                $createdTenant = Tenant::query()->create($data + [
                    'created_by' => PlatformCurrentContext::adminId(),
                    'created_at' => $now,
                ]);
                Db::table('system_settings')->insert([
                    'tenant_id' => $createdTenant->id,
                    'setting_key' => SystemSetting::DEALER_AFTER_SALES,
                    'setting_value' => '0',
                    'setting_group' => 'system',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $adminUser = $this->ensureTenantAdminUser($createdTenant, $payload, $now);
                if ($adminUser instanceof User) {
                    $persistedTenant = Tenant::query()->where('id', (int)$createdTenant->id)->lockForUpdate()->first();
                    $tenantForRole = $persistedTenant instanceof Tenant ? $persistedTenant : $createdTenant;
                    if ((int)($tenantForRole->package_id ?? 0) <= 0) {
                        $this->repairTenantPackage($tenantForRole, $adminUser);
                    } else {
                        $initialPackageId = (int)($tenantForRole->package_id ?? 0);
                        if ($initialPackageId > 0 && !TenantPackageLog::query()->where('tenant_id', (int)$tenantForRole->id)->exists()) {
                            TenantPackageLog::query()->create([
                                'tenant_id' => (int)$tenantForRole->id,
                                'old_package_id' => 0,
                                'new_package_id' => $initialPackageId,
                                'old_expired_at' => null,
                                'new_expired_at' => $tenantForRole->package_expired_at,
                                'operator_type' => 'platform_admin',
                                'operator_id' => PlatformCurrentContext::adminId(),
                                'remark' => '新增租户自动开通默认体验套餐',
                                'created_at' => $now,
                            ]);
                        }
                        (new TenantDefaultRoleService())->syncAdminRole(
                            (int)$tenantForRole->id,
                            (int)($tenantForRole->package_id ?? 0),
                            (int)$adminUser->id,
                            'platform'
                        );
                    }
                    (new TenantDefaultDataService())->seed((int)$tenantForRole->id);
                }

                return Tenant::query()->where('id', (int)$createdTenant->id)->firstOrFail();
            });
        }

        return $this->detail((int)$tenant->id);
    }

    /** 切换已有租户的启用状态。 */
    public function updateStatus(int $id, int $status): void
    {
        $tenant = Tenant::query()->where('id', $id)->whereNull('deleted_at')->first();
        if (!$tenant instanceof Tenant) {
            throw new BusinessException('租户不存在');
        }
        $tenant->status = $status === 1 ? 1 : 0;
        $tenant->updated_at = Tenant::nowString();
        $tenant->save();
    }

    /** 更新租户套餐期限，登记变更并重新同步管理员授权。 */
    public function changePackage(int $id, int $packageId, ?string $expiredAt = null, string $remark = ''): array
    {
        $tenant = Tenant::query()->where('id', $id)->whereNull('deleted_at')->first();
        if (!$tenant instanceof Tenant) {
            throw new BusinessException('租户不存在');
        }
        $package = Package::query()->where('id', $packageId)->whereNull('deleted_at')->first();
        if (!$package instanceof Package || (int)$package->status !== 1) {
            throw new BusinessException('套餐不存在或已停用');
        }

        $oldPackageId = (int)($tenant->package_id ?? 0);
        $oldExpiredAt = (string)($tenant->package_expired_at ?? '');
        $now = Tenant::nowString();
        $newExpiredAt = $expiredAt;
        if ($newExpiredAt === null || trim($newExpiredAt) === '') {
            $durationDays = (int)($package->duration_days ?? 0);
            $newExpiredAt = $durationDays > 0 ? Carbon::now()->addDays($durationDays)->format('Y-m-d H:i:s') : null;
        }

        Db::transaction(function () use ($tenant, $packageId, $newExpiredAt, $oldPackageId, $oldExpiredAt, $remark, $now): void {
            $tenant->package_id = $packageId;
            $tenant->package_started_at = $now;
            $tenant->package_expired_at = $newExpiredAt;
            $tenant->updated_at = $now;
            $tenant->save();

            $adminUser = $this->tenantAdminUser((int)$tenant->id);
            if ($adminUser instanceof User) {
                (new TenantDefaultRoleService())->syncAdminRole(
                    (int)$tenant->id,
                    $packageId,
                    (int)$adminUser->id,
                    'platform_package'
                );
            }

            (new TenantDefaultDataService())->seed((int)$tenant->id);

            TenantPackageLog::query()->create([
                'tenant_id' => (int)$tenant->id,
                'old_package_id' => $oldPackageId,
                'new_package_id' => $packageId,
                'old_expired_at' => $oldExpiredAt !== '' ? $oldExpiredAt : null,
                'new_expired_at' => $newExpiredAt,
                'operator_type' => 'platform_admin',
                'operator_id' => PlatformCurrentContext::adminId(),
                'remark' => $remark,
                'created_at' => $now,
            ]);
        });

        return $this->detail($id);
    }

    /** 重置租户管理员密码并撤销其既有会话。 */
    public function resetAdminPassword(int $tenantId, string $password): array
    {
        $password = trim($password);
        if ($tenantId <= 0) {
            throw new BusinessException('租户不存在');
        }
        if (mb_strlen($password) < 8) {
            throw new BusinessException('管理员密码至少 8 位');
        }

        $tenant = Tenant::query()->where('id', $tenantId)->whereNull('deleted_at')->first();
        if (!$tenant instanceof Tenant) {
            throw new BusinessException('租户不存在');
        }

        $now = Tenant::nowString();
        $user = $this->tenantAdminUser($tenantId);
        if (!$user instanceof User) {
            throw new BusinessException('租户管理员不存在，请先执行租户初始化修复', 409);
        }
        $user->password = password_hash($password, PASSWORD_BCRYPT);
        $user->status = 1;
        $user->updated_at = $now;
        $user->save();

        Db::table('waimao_user_tokens')
            ->where('user_id', (int)$user->id)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => $now,
                'updated_at' => $now,
            ]);

        return [
            'tenantId' => $tenantId,
            'userId' => (int)$user->id,
            'username' => (string)$user->username,
        ];
    }

    /** 核验租户状态和管理员账号后签发可审计的商户代登录会话。 */
    public function impersonate(int $tenantId, Request $request): array
    {
        $tenant = Tenant::query()->where('id', $tenantId)->whereNull('deleted_at')->first();
        if (!$tenant instanceof Tenant) {
            throw new BusinessException('租户不存在');
        }
        if ((int)$tenant->status !== 1) {
            throw new BusinessException('租户已禁用', 403);
        }

        if ((int)($tenant->package_id ?? 0) <= 0) {
            throw new BusinessException('租户套餐未初始化，请先执行租户初始化修复', 409);
        }
        (new TenantPackagePermissionService())->assertTenantAccessible($tenantId);
        $user = $this->tenantAdminUser($tenantId);
        if (!$user instanceof User) {
            throw new BusinessException('租户管理员不存在，请先执行租户初始化修复', 409);
        }

        $result = (new TokenService())->issuePlatformImpersonationToken(
            $user,
            $tenantId,
            PlatformCurrentContext::adminId(),
            $request->getRealIp(false),
            (string)$request->header('user-agent', '')
        );

        (new OperationLogService())->record(
            'tenant.impersonate',
            'tenant',
            $tenantId,
            ['merchant_user_id' => (int)$user->id],
            $request,
            $tenantId
        );

        return $result + [
            'tenant' => $this->format($tenant),
            'platformReturnPath' => '/platform/selector',
        ];
    }

    /** 为目标租户补齐套餐并同步首位管理员角色。 */
    public function ensureDefaultPackageAndAdminRole(int $tenantId): array
    {
        return Db::transaction(function () use ($tenantId): array {
            $tenant = Tenant::query()->where('id', $tenantId)->whereNull('deleted_at')->lockForUpdate()->first();
            if (!$tenant instanceof Tenant) {
                throw new BusinessException('租户不存在');
            }

            $user = $this->tenantAdminUser($tenantId);
            if (!$user instanceof User) {
                $user = $this->ensureTenantAdminUser($tenant, [], Tenant::nowString());
            }
            if (!$user instanceof User) {
                throw new BusinessException('租户管理员不存在');
            }

            if ((int)($tenant->package_id ?? 0) <= 0) {
                $this->repairTenantPackage($tenant, $user);
                $tenant->refresh();
            } else {
                (new TenantDefaultRoleService())->syncAdminRole(
                    (int)$tenant->id,
                    (int)($tenant->package_id ?? 0),
                    (int)$user->id,
                    'platform_ensure'
                );
            }

            (new TenantDefaultDataService())->seed((int)$tenant->id);

            return $this->detail((int)$tenant->id);
        });
    }

    /** 为当前无有效套餐的租户开通试用并保留调整记录。 */
    private function repairTenantPackage(Tenant $tenant, User $adminUser): void
    {
        $package = $this->defaultTrialPackage();
        $now = Tenant::nowString();
        $expiredAt = null;
        $durationDays = (int)($package->duration_days ?? 0);
        if ($durationDays > 0) {
            $expiredAt = Carbon::now()->addDays($durationDays)->format('Y-m-d H:i:s');
        }

        Db::transaction(function () use ($tenant, $adminUser, $package, $now, $expiredAt): void {
            $tenant->package_id = (int)$package->id;
            $tenant->package_started_at = $tenant->package_started_at ?: $now;
            $tenant->package_expired_at = $tenant->package_expired_at ?: $expiredAt;
            if ((int)($package->is_trial ?? 0) === 1) {
                $tenant->trial_ended_at = $tenant->trial_ended_at ?: $expiredAt;
            }
            $tenant->updated_at = $now;
            $tenant->save();

            TenantPackageLog::query()->create([
                'tenant_id' => (int)$tenant->id,
                'old_package_id' => 0,
                'new_package_id' => (int)$package->id,
                'old_expired_at' => null,
                'new_expired_at' => $tenant->package_expired_at,
                'operator_type' => 'platform_admin',
                'operator_id' => PlatformCurrentContext::adminId(),
                'remark' => '自动补齐默认体验套餐',
                'created_at' => $now,
            ]);

            (new TenantDefaultRoleService())->syncAdminRole(
                (int)$tenant->id,
                (int)$package->id,
                (int)$adminUser->id,
                'platform_repair'
            );
        });
    }

    /** 查询目标租户内可用于管理和平台代登录的账号。 */
    private function tenantAdminUser(int $tenantId): ?User
    {
        if ($tenantId <= 0) {
            return null;
        }

        $user = User::query()
            ->whereNull('deleted_at')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('is_super')
            ->orderBy('id')
            ->first();

        return $user instanceof User ? $user : null;
    }

    /** 整理后台列表消费的租户、套餐和有效期字段。 */
    private function format(Tenant $tenant): array
    {
        $package = $tenant->package;
        return [
            'id' => (int)$tenant->id,
            'name' => (string)$tenant->name,
            'code' => (string)$tenant->code,
            'contactName' => (string)($tenant->contact_name ?? ''),
            'contactMobile' => (string)($tenant->contact_mobile ?? ''),
            'contactEmail' => (string)($tenant->contact_email ?? ''),
            'status' => (int)($tenant->status ?? 1),
            'packageId' => (int)($tenant->package_id ?? 0),
            'packageName' => $package instanceof Package ? (string)$package->name : '',
            'packageStartedAt' => (string)($tenant->package_started_at ?? ''),
            'packageExpiredAt' => (string)($tenant->package_expired_at ?? ''),
            'trialEndedAt' => (string)($tenant->trial_ended_at ?? ''),
            'createdAt' => (string)($tenant->created_at ?? ''),
            'updatedAt' => (string)($tenant->updated_at ?? ''),
        ];
    }

    /** 为新商户创建首个管理员，校验登录名的唯一性。 */
    private function ensureTenantAdminUser(Tenant $tenant, array $payload, string $now): ?User
    {
        $tenantId = (int)$tenant->id;
        if ($tenantId <= 0) {
            return null;
        }

        $existing = User::query()->where('tenant_id', $tenantId)->whereNull('deleted_at')->orderByDesc('is_super')->first();
        if ($existing instanceof User) {
            return $existing;
        }

        $deletedUser = User::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('is_super')
            ->orderBy('id')
            ->first();
        if ($deletedUser instanceof User) {
            $deletedUser->status = 1;
            $deletedUser->is_super = 1;
            $deletedUser->deleted_at = null;
            $deletedUser->updated_at = $now;
            $deletedUser->save();
            return $deletedUser;
        }

        $username = trim((string)($payload['adminUsername'] ?? $payload['admin_username'] ?? ''));
        if ($username === '') {
            $base = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', (string)$tenant->code));
            $base = trim($base, '_');
            if ($base === '') {
                $base = 'tenant';
            }
            $base = mb_substr($base, 0, 24) . '_admin';
            $username = $base;
            $index = 1;
            while (User::query()->where('username', $username)->whereNull('deleted_at')->exists()) {
                $index++;
                $username = $base . $index;
            }
        } elseif (User::query()->where('username', $username)->whereNull('deleted_at')->exists()) {
            throw new BusinessException('管理员账号已存在');
        }

        $password = (string)($payload['adminPassword'] ?? $payload['admin_password'] ?? '');
        if ($password === '') {
            $password = 'Tenant@123456';
        }
        if (mb_strlen($password) < 8) {
            throw new BusinessException('管理员密码至少 8 位');
        }

        $userData = [
            'tenant_id' => $tenantId,
            'username' => $username,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'nickname' => trim((string)($payload['contactName'] ?? $payload['contact_name'] ?? '')) ?: '租户管理员',
            'mobile' => trim((string)($payload['contactMobile'] ?? $payload['contact_mobile'] ?? '')),
            'email' => trim((string)($payload['contactEmail'] ?? $payload['contact_email'] ?? '')),
            'department_id' => null,
            'status' => 1,
            'is_super' => 1,
            'deleted_at' => null,
            'ext' => json_encode([
                'create_user' => 'platform',
                'update_user' => 'platform',
                'initial_password' => $password === 'Tenant@123456' ? 'default' : 'custom',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $createdId = (int)Db::table('users')->insertGetId($userData);
        if ($createdId <= 0) {
            throw new BusinessException('租户管理员创建失败');
        }

        $createdUser = User::query()->where('id', $createdId)->where('tenant_id', $tenantId)->first();
        if (!$createdUser instanceof User) {
            throw new BusinessException('租户管理员创建后读取失败');
        }

        return $createdUser;
    }

    /** 按平台注册设置解析可用试用套餐。 */
    private function defaultTrialPackage(): Package
    {
        $settings = (new SettingService())->all();
        $configuredPackageId = (int)($settings['default_trial_package_id'] ?? 0);
        $query = Package::query()->whereNull('deleted_at')->where('status', 1);
        $package = $configuredPackageId > 0
            ? (clone $query)->where('id', $configuredPackageId)->first()
            : null;
        if (!$package instanceof Package) {
            $package = (clone $query)->where('is_trial', 1)->orderBy('sort')->orderBy('id')->first();
        }
        if (!$package instanceof Package) {
            throw new BusinessException('默认体验套餐不存在或已停用');
        }

        return $package;
    }
}
