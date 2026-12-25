<?php

declare(strict_types=1);

namespace app\dealer\service\auth;

use app\exception\BusinessException;
use app\merchant\model\Customer;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\auth\TenantPackagePermissionService;
use stdClass;
use support\Db;

/** 管理经销商开通、渠道授权、成员和独立会话。 */
final class DealerAccountService
{
    public const string PAGE = 'waimao.page.dealer_accounts';

    /** 可按渠道授予经销商成员的业务能力。 */
    public const array ABILITIES = ['catalog', 'order', 'orders', 'bill', 'payment', 'address', 'receipt', 'quotation', 'after_sales'];
    /** 经销商会话有效期，单位为秒。 */
    private const int SESSION_SECONDS = 7200;

    /** 接收开通资料并写入待审核申请。 */
    public function application(array $input): array
    {
        $code = trim((string)($input['code'] ?? ''));
        $action = $input['action'] ?? '';
        if (!preg_match('/^[0-9a-f]{48}$/D', $code) || !in_array($action, ['status', 'submit'], true)) {
            throw new BusinessException('请输入有效的申请口令');
        }
        $now = Customer::nowString();
        $query = Db::table('dealer_applications')->where('code_hash', hash('sha256', $code));
        if ($action === 'submit') {
            $name = trim((string)($input['name'] ?? ''));
            $username = strtolower(trim((string)($input['username'] ?? '')));
            $phone = trim((string)($input['phone'] ?? ''));
            if ($name === '' || mb_strlen($name) > 80 || !preg_match('/^[a-z0-9][a-z0-9._-]{3,63}$/D', $username)
                || !preg_match('/^\+?[0-9() -]{5,24}$/D', $phone)) {
                throw new BusinessException('请填写有效的姓名、登录名和联系电话');
            }
            $fields = ['name' => $name, 'username' => $username, 'phone' => $phone];
            $changed = (clone $query)->where('status', 'INVITED')->where('expires_at', '>', $now)
                ->update($fields + ['status' => 'PENDING', 'updated_at' => $now]);
            if ($changed !== 1 && !(clone $query)->where('status', 'PENDING')->where($fields)->exists()) {
                throw new BusinessException('申请口令已失效或申请已提交', 409);
            }
        }
        $application = $query->where('status', '<>', 'EXPIRED')
            ->where(static fn ($scope) => $scope->where('status', 'PENDING')->orWhere('expires_at', '>', $now))
            ->first(['status', 'review_reason', 'updated_at']);
        if (!$application) {
            throw new BusinessException('申请口令已失效', 404);
        }
        return (array)$application;
    }

    /** 在商户数据范围内审核开通申请并建立授权。 */
    public function processApplication(int $tenantId, int $customerId, int $actor, array $input): array
    {
        $action = $input['action'] ?? '';
        $reason = trim((string)($input['reason'] ?? ''));
        if (!in_array($action, ['issue', 'approve', 'reject'], true)
            || ($action !== 'issue' && ($reason === '' || mb_strlen($reason) > 500))) {
            throw new BusinessException('请选择有效的申请操作并填写审核说明');
        }
        return Db::transaction(function () use ($tenantId, $customerId, $actor, $input, $action, $reason): array {
            $scope = ['tenant_id' => $tenantId, 'customer_id' => $customerId];
            $customer = Customer::queryNotDeleted()->where('tenant_id', $tenantId)->whereKey($customerId)->lockForUpdate()->first();
            if (!$customer || $customer->is_public_pool || $customer->dealer_status === 'DISABLED'
                || Db::table('dealer_users')->where($scope)->where('is_main', 1)->exists()) {
                throw new BusinessException('当前客户无法申请新经销商主账号', 409);
            }
            $applications = Db::table('dealer_applications')->where($scope);
            $now = Customer::nowString();
            if ($action === 'issue') {
                $open = (clone $applications)->whereIn('status', ['INVITED', 'PENDING'])->lockForUpdate()->pluck('status');
                if ($open->contains('PENDING')) {
                    throw new BusinessException('请先处理已有申请', 409);
                }
                (clone $applications)->where('status', 'INVITED')->update(['status' => 'EXPIRED', 'expires_at' => $now, 'updated_at' => $now]);
                $code = bin2hex(random_bytes(24));
                $applications->insert($scope + [
                    'code_hash' => hash('sha256', $code), 'status' => 'INVITED', 'created_by' => $actor,
                    'expires_at' => date('Y-m-d H:i:s', time() + 7 * 86400), 'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($customer->dealer_status === 'NONE') {
                    $customer->dealer_status = 'PENDING';
                    $customer->save();
                }
                return ['code' => $code];
            }
            $query = $applications->where(['id' => (int)($input['id'] ?? 0), 'status' => 'PENDING']);
            $application = $query->lockForUpdate()->first(['name', 'username']);
            if (!$application) {
                throw new BusinessException('申请不存在或已审核', 409);
            }
            $result = [];
            if ($action === 'approve') {
                $customer->dealer_status = 'ACTIVE';
                $customer->save();
                $result = $this->saveMember($tenantId, $customerId, null, [
                    'action' => 'invite', 'name' => $application->name, 'username' => $application->username,
                ]);
            }
            $query->update([
                'status' => $action === 'approve' ? 'APPROVED' : 'REJECTED', 'review_reason' => $reason,
                'reviewed_by' => $actor, 'updated_at' => $now, 'expires_at' => date('Y-m-d H:i:s', time() + 7 * 86400),
            ]);
            return $result;
        });
    }

    /** 查询经销商可用渠道、账套和各渠道业务权限。 */
    public function channels(int $tenantId, int $customerId): array
    {
        return [
            ['id' => 0, 'name' => '厂家直营', 'mode' => 'SHARED'],
            ...Db::table('sales_store_customers as relation')->join('sales_stores as store', static function ($join): void {
                $join->on('store.id', '=', 'relation.store_id')->on('store.tenant_id', '=', 'relation.tenant_id');
            })->where(['relation.tenant_id' => $tenantId, 'relation.customer_id' => $customerId, 'store.enabled' => 1])
                ->orderBy('store.name')->get(['store.id', 'store.name', 'store.mode'])->map(static fn ($row) => (array)$row)->all(),
        ];
    }

    /** 读取同一经销商下的主账号及成员。 */
    public function members(int $tenantId, int $customerId, bool $mainOnly = false): array
    {
        $query = Db::table('dealer_users')->where(['tenant_id' => $tenantId, 'customer_id' => $customerId]);
        if ($mainOnly) {
            $query->where('is_main', 1);
        }
        return $query->orderByDesc('is_main')->orderBy('id')
            ->get(['id', 'username', 'name', 'is_main', 'enabled', 'grants', 'invitation_expires_at'])
            ->map(static function ($row): array {
                $row->grants = json_decode($row->grants, true, flags: JSON_THROW_ON_ERROR);
                return (array)$row;
            })->all();
    }

    /** 维护成员授权，权限变更时作废受影响的会话。 */
    public function saveMember(int $tenantId, int $customerId, ?int $dealerOperatorId, array $input): array
    {
        $id = (int)($input['id'] ?? 0);
        $action = $input['action'] ?? '';
        if (!in_array($action, $dealerOperatorId === null ? ['invite', 'reset', 'disable', 'enable'] : ['invite', 'reset', 'disable', 'enable', 'grant'], true)
            || ($action === 'invite' ? $id !== 0 : $id <= 0)) {
            throw new BusinessException('账号操作无效');
        }

        return Db::transaction(function () use ($tenantId, $customerId, $dealerOperatorId, $input, $id, $action): array {
            $scope = ['tenant_id' => $tenantId, 'customer_id' => $customerId];
            $customer = Db::table('customers')->where(['tenant_id' => $tenantId, 'id' => $customerId])
                ->whereNull('deleted_at')->lockForUpdate()->first(['dealer_status', 'is_public_pool']);
            if ($customer === null || $customer->dealer_status !== 'ACTIVE' || (int)$customer->is_public_pool === 1) {
                throw new BusinessException('仅已启用的经销商可以管理订货账号', 403);
            }
            $main = $dealerOperatorId === null;
            $members = Db::table('dealer_users')->where($scope)->where('is_main', $main);
            $account = $action === 'invite' ? null : (clone $members)->where('id', $id)->lockForUpdate()->first();
            if ($action !== 'invite' && $account === null) {
                throw new BusinessException('账号不存在或无权管理', 403);
            }
            $now = Customer::nowString();
            $fields = ['updated_at' => $now];
            if ($action === 'invite' || $action === 'grant') {
                $grants = [];
                $channels = array_column($this->channels($tenantId, $customerId), 'id');
                foreach ((array)($input['grants'] ?? []) as $storeId => $abilities) {
                    if (!ctype_digit((string)$storeId) || !in_array((int)$storeId, $channels, true) || !is_array($abilities)
                        || array_diff($abilities, self::ABILITIES) !== []) {
                        throw new BusinessException('请选择有效的业务账户及权限');
                    }
                    $grants[(int)$storeId] = array_values(array_unique($abilities));
                }
                $fields['grants'] = json_encode((object)$grants, JSON_THROW_ON_ERROR);
            }
            if ($action === 'invite') {
                $username = strtolower(trim((string)($input['username'] ?? '')));
                $name = trim((string)($input['name'] ?? ''));
                if (!preg_match('/^[a-z0-9][a-z0-9._-]{3,63}$/D', $username) || $name === '' || mb_strlen($name) > 80) {
                    throw new BusinessException('请填写姓名及 4 至 64 位的字母、数字或账号符号');
                }
                if (($main && $members->exists()) || Db::table('dealer_users')->where('username', $username)->exists()) {
                    throw new BusinessException('该登录名或经销商主账号已存在');
                }
                $fields += $scope + ['username' => $username, 'name' => $name, 'is_main' => $main, 'created_at' => $now];
            }
            $invitation = null;
            if ($action === 'invite' || $action === 'reset') {
                $invitation = bin2hex(random_bytes(24));
                $fields += [
                    'password_hash' => null,
                    'invitation_hash' => hash('sha256', $invitation),
                    'invitation_expires_at' => date('Y-m-d H:i:s', time() + 86400),
                ];
            }
            if ($action === 'enable' || $action === 'disable') {
                $fields['enabled'] = $action === 'enable';
            }
            if ($action === 'invite') {
                $id = (int)Db::table('dealer_users')->insertGetId($fields);
            } else {
                $members->where('id', $id)->update($fields);
                if ($action === 'reset' || $action === 'disable') {
                    Db::table('dealer_sessions')->where(['tenant_id' => $tenantId, 'dealer_user_id' => $id])->delete();
                }
            }
            Db::table('dealer_account_changes')->insert($scope + [
                'dealer_user_id' => $id,
                'operator_type' => $main ? 'EMPLOYEE' : 'DEALER',
                'operator_id' => $dealerOperatorId ?? CurrentUserContext::userId(),
                'action' => $action,
                'details' => $fields['grants'] ?? '{}',
                'created_at' => $now,
            ]);
            return ['id' => $id, 'invitation' => $invitation];
        });
    }

    /** 校验一次性激活码并设置账号密码。 */
    public function activate(string $invitation, string $password): void
    {
        if (!preg_match('/^[0-9a-f]{48}$/D', $invitation) || strlen($password) < 10 || strlen($password) > 72
            || str_contains($password, "\0")) {
            throw new BusinessException('请输入有效邀请口令及 10 至 72 字节的密码');
        }
        $updated = Db::table('dealer_users')->where('invitation_hash', hash('sha256', $invitation))
            ->where('enabled', 1)->where('invitation_expires_at', '>', Customer::nowString())
            ->whereExists(static function ($query): void {
                $query->from('customers')->whereColumn('customers.tenant_id', 'dealer_users.tenant_id')
                    ->whereColumn('customers.id', 'dealer_users.customer_id')->where('customers.dealer_status', 'ACTIVE')
                    ->where('customers.is_public_pool', 0)->whereNull('customers.deleted_at');
            })->update([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'invitation_hash' => null,
                'invitation_expires_at' => null,
                'updated_at' => Customer::nowString(),
            ]);
        if ($updated !== 1) {
            throw new BusinessException('邀请口令已失效');
        }
    }

    /** 验证密码、账号和商户可用性后颁发会话。 */
    public function login(string $username, string $password): array
    {
        return Db::transaction(function () use ($username, $password): array {
            $account = Db::table('dealer_users')->where('username', strtolower(trim($username)))->lockForUpdate()->first();
            if ($account === null || !$account->enabled || $account->password_hash === null
                || strlen($password) > 72 || !password_verify($password, $account->password_hash)) {
                throw new BusinessException('账号或密码错误');
            }
            $customer = Db::table('customers')->where(['tenant_id' => $account->tenant_id, 'id' => $account->customer_id])
                ->whereNull('deleted_at')->first(['dealer_status', 'is_public_pool']);
            if ($customer === null || $customer->dealer_status !== 'ACTIVE' || (int)$customer->is_public_pool === 1) {
                throw new BusinessException('经销商组织未启用', 403);
            }
            (new TenantPackagePermissionService())->assertTenantAccessible($account->tenant_id);
            $token = 'dealer_' . bin2hex(random_bytes(32));
            Db::table('dealer_sessions')->where(['tenant_id' => $account->tenant_id, 'dealer_user_id' => $account->id])
                ->where('expires_at', '<=', Customer::nowString())->delete();
            Db::table('dealer_sessions')->insert([
                'token_hash' => hash('sha256', $token),
                'tenant_id' => $account->tenant_id,
                'dealer_user_id' => $account->id,
                'expires_at' => date('Y-m-d H:i:s', time() + self::SESSION_SECONDS),
            ]);
            return ['token' => $token, 'expiresIn' => self::SESSION_SECONDS];
        });
    }

    /** 从经销商令牌加载有效会话和账号权限。 */
    public function resolve(string $token): ?stdClass
    {
        $account = Db::table('dealer_sessions as session')->join('dealer_users as member', static function ($join): void {
            $join->on('member.id', '=', 'session.dealer_user_id')->on('member.tenant_id', '=', 'session.tenant_id');
        })->join('customers as customer', static function ($join): void {
            $join->on('customer.id', '=', 'member.customer_id')->on('customer.tenant_id', '=', 'member.tenant_id');
        })->where([
            'session.token_hash' => hash('sha256', $token),
            'member.enabled' => 1,
            'customer.dealer_status' => 'ACTIVE',
            'customer.is_public_pool' => 0,
        ])->whereNull('customer.deleted_at')->where('session.expires_at', '>', Customer::nowString())
            ->first(['member.id', 'member.tenant_id', 'member.customer_id', 'member.is_main', 'member.grants', 'member.username', 'member.name', 'customer.name_zh as customer_name', 'session.token_hash']);
        if ($account !== null) {
            (new TenantPackagePermissionService())->assertTenantAccessible($account->tenant_id);
            $account->grants = json_decode($account->grants, true, flags: JSON_THROW_ON_ERROR);
        }
        return $account;
    }
}
