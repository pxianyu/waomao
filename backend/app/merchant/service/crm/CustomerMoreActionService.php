<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\dealer\service\sales\DealerOrderService;
use app\merchant\service\auth\TokenService;
use app\merchant\model\WorkTask;
use app\model\BaseModel;
use app\merchant\model\Customer;
use app\merchant\model\User;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\system\DataScopeService;
use support\Db;

final class CustomerMoreActionService
{
    /** 单据内容区允许编辑的字段。 */
    private const array CONTENT_FIELDS = ['name_zh', 'remark', 'whatsapp'];

    /** 单据内容区可用的展示模式。 */
    private const array CONTENT_MODES = ['prepend', 'append', 'replace'];

    public function batchAddFollow(string $idsRaw, array $payload, int $userId): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        $content = trim((string)($payload['content'] ?? ''));
        $methodCode = trim((string)($payload['follow_method_code'] ?? ''));
        $followAt = trim((string)($payload['follow_at'] ?? ''));
        if ($content === '' || $methodCode === '') {
            throw new BusinessException('请完整填写跟踪方式和跟踪详情');
        }

        $count = 0;
        $service = new CustomerEngagementService();
        foreach ($ids as $id) {
            $service->addFollowLog([
                'customer_id' => $id,
                'follow_method_code' => $methodCode,
                'follow_at' => $followAt,
                'content' => $content,
            ], $userId);
            $count++;
        }
        return $count;
    }

    public function batchUpdateProgress(string $idsRaw, string $progressCode, int $userId): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        $code = trim($progressCode);
        if ($code === '') {
            throw new BusinessException('请选择跟进进度');
        }
        return $this->updateCustomers($ids, ['follow_status_code' => $code], $userId);
    }

    public function batchUpdateType(string $idsRaw, int $categoryId, int $userId): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        if ($categoryId <= 0) {
            throw new BusinessException('请选择客户类型');
        }
        return $this->updateCustomers($ids, ['category_id' => $categoryId], $userId);
    }

    public function batchUpdateSource(string $idsRaw, string $sourceCode, int $userId): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        $code = trim($sourceCode);
        if ($code === '') {
            throw new BusinessException('请选择客户来源');
        }
        return $this->updateCustomers($ids, ['source_code' => $code], $userId);
    }

    public function batchUpdateContent(string $idsRaw, string $field, string $mode, string $content, int $userId): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        if (!in_array($field, self::CONTENT_FIELDS, true)) {
            throw new BusinessException('请选择要修改的内容');
        }
        if (!in_array($mode, self::CONTENT_MODES, true)) {
            throw new BusinessException('请选择内容修改方式');
        }
        if ($content === '') {
            throw new BusinessException('请填写修改内容');
        }

        (new CustomerCrudService())->assertCustomersAccessible($ids, $userId);
        $rows = Customer::queryNotDeleted()->whereIn('id', $ids)->get(['id', $field]);
        $now = BaseModel::nowString();
        $count = 0;
        foreach ($rows as $row) {
            $current = (string)($row->{$field} ?? '');
            $value = match ($mode) {
                'prepend' => $content . $current,
                'append' => $current . $content,
                default => $content,
            };
            $count += Customer::queryNotDeleted()->where('id', (int)$row->id)->update([
                $field => $value,
                'updated_at' => $now,
                'updated_by' => $userId > 0 ? $userId : null,
            ]);
        }

        return $count;
    }

    public function batchAssignOwner(string $idsRaw, int $ownerUserId, string $reason, int $userId, int $previousOwner, bool $followOrders): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        if ($ownerUserId <= 0 || $reason === '' || mb_strlen($reason) > 255) {
            throw new BusinessException('请选择负责人并填写 255 字以内的分配原因');
        }
        $allowedOwners = (new DataScopeService())->resolveAllowedUserIds($userId, 'waimao.page.custom_list');
        return Db::transaction(static function () use ($ids, $ownerUserId, $reason, $userId, $allowedOwners, $previousOwner, $followOrders): int {
            $owner = User::queryNotDeleted()->whereKey($ownerUserId)->where('status', 1)->sharedLock()->first();
            if ($owner === null) {
                throw new BusinessException('负责人须为本厂家启用的员工');
            }
            $query = Customer::queryNotDeleted()->whereIn('id', $ids);
            DataScopeFilter::apply($query, $allowedOwners, 'owner_user_id');
            $customers = $query->orderBy('id')->lockForUpdate()->get(['id', 'owner_user_id', 'is_public_pool']);
            if ($customers->count() !== count($ids)) {
                throw new BusinessException('存在无权分配或已删除的客户', 403);
            }
            $now = Customer::nowString();
            $changes = [];
            foreach ($customers as $customer) {
                if ($previousOwner > 0 && (int)$customer->owner_user_id !== $previousOwner) {
                    throw new BusinessException('负责人已变化，请刷新后重新交接', 409);
                }
                if ((int)$customer->owner_user_id === $ownerUserId && !(int)$customer->is_public_pool) {
                    continue;
                }
                $changes[] = [
                    'tenant_id' => CurrentUserContext::tenantId(),
                    'customer_id' => $customer->id,
                    'previous_owner_id' => $customer->owner_user_id,
                    'owner_id' => $ownerUserId,
                    'operator_id' => $userId,
                    'reason' => $reason,
                    'created_at' => $now,
                ];
            }
            if ($changes === []) {
                return 0;
            }
            Customer::queryNotDeleted()->whereIn('id', array_column($changes, 'customer_id'))->update([
                'owner_user_id' => $ownerUserId, 'is_public_pool' => 0, 'updated_by' => $userId, 'updated_at' => $now,
            ]);
            if ($followOrders) {
                self::scheduleOrderFollowUp($owner, $previousOwner, array_column($changes, 'customer_id'), $now);
            }
            Db::table('customer_owner_transfers')->insert($changes);
            return count($changes);
        });
    }

    private static function scheduleOrderFollowUp(User $owner, int $previousOwner, array $customers, string $now): void
    {
        $required = ['waimao.menu.DmsTasks', 'waimao.page.gongzuorenwu_list.create',
            'waimao.menu.DmsOrders', 'waimao.page.dealer_orders.view', 'waimao.page.dealer_orders.direct'];
        foreach ($required as $mark) {
            if ($previousOwner <= 0 || !CurrentUserContext::canAny([$mark])) {
                throw new BusinessException('请核对原负责人、直营订货及任务创建权限', 403);
            }
        }
        $tenant = CurrentUserContext::tenantId();
        $permissions = (new TokenService())->userPayload($owner, $tenant)['permissions'];
        if (array_diff(['waimao.menu.DmsTasks', 'waimao.page.gongzuorenwu_list.view'], $permissions)) {
            throw new BusinessException('接手员工没有工作任务查看权限', 422);
        }
        $orders = (new DealerOrderService())->merchantOrders()->toBase()->where('dealer_store_id', 0)
            ->where('sales_orders.owner_user_id', $previousOwner)->whereIn('sales_orders.customer_id', $customers)
            ->whereIn('sales_status_code', ['DEALER_PENDING', 'DEALER_CONFIRMED'])
            ->whereIn('shipping_status', ['NOT_SHIPPED', 'PARTIAL'])
            ->groupBy('customer_id')->selectRaw('customer_id, COUNT(*) AS pending')->get();
        foreach ($orders as $row) {
            $content = '客户 #' . $row->customer_id . ' 有 ' . $row->pending
                . ' 笔直营订单待审核或发货，请与订单负责人核对进度。';
            WorkTask::query()->create([
                'tenant_id' => $tenant, 'owner_user_id' => CurrentUserContext::userId(), 'assign_user_id' => $owner->getKey(),
                'title' => '客户交接跟进', 'content' => $content, 'status' => WorkTask::STATUS_TODO,
                'created_at' => $now, 'updated_at' => $now, 'due_at' => $now,
            ]);
        }
    }

    public function moveToPublicPool(string $idsRaw, int $userId): int
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先点击选择客户 !');
        return $this->updateCustomers($ids, ['is_public_pool' => 1], $userId);
    }

    private function updateCustomers(array $ids, array $payload, int $userId): int
    {
        (new CustomerCrudService())->assertCustomersAccessible($ids, $userId);
        $payload['updated_at'] = BaseModel::nowString();
        $payload['updated_by'] = $userId > 0 ? $userId : null;
        return Customer::queryNotDeleted()->whereIn('id', $ids)->update($payload);
    }

}
