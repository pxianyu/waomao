<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\merchant\model\Customer;
use app\merchant\model\CustomerFollowLog;
use app\merchant\model\CustomerReminder;
use app\merchant\model\User;
use app\merchant\repository\crm\DictRepository;
use app\merchant\repository\support\TenantScopeFilter;

class CustomerEngagementService
{
    /** 原型定义的常用跟进方式，新商户开户后即可登记跟进。 */
    public const array STANDARD_FOLLOW_METHODS = ['微信', '电话', '拜访', '邮件'];

    /** 自定义跟进方式与常用方式共用选项。 */
    public function followMethodOptions(): array
    {
        $options = [];
        foreach ((new DictRepository())->itemsByCode('FOLLOW_METHOD') as $item) {
            $options[$item['item_label']] = ['value' => $item['item_value'], 'label' => $item['item_label']];
        }
        foreach (self::STANDARD_FOLLOW_METHODS as $method) {
            $options[$method] ??= ['value' => $method, 'label' => $method];
        }
        return array_values($options);
    }

    public function ownerOptions(): array
    {
        return User::queryNotDeleted('u')
            ->where('u.status', 1)
            ->orderBy('u.id')
            ->get(['u.id', 'u.nickname', 'u.username'])
            ->map(static function (User $user): array {
                $label = trim((string)$user->nickname);
                if ($label === '') {
                    $label = trim((string)$user->username);
                }
                return ['value' => (string)$user->id, 'label' => $label !== '' ? $label : (string)$user->id];
            })
            ->toArray();
    }

    public function followLogRows(int $customerId, int $currentUserId): array
    {
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);
        $methodMap = array_column($this->followMethodOptions(), 'label', 'value');
        $userMap = User::queryNotDeleted('u')->get(['u.id', 'u.nickname', 'u.username'])
            ->mapWithKeys(static function (User $user): array {
                $label = trim((string)$user->nickname);
                if ($label === '') {
                    $label = trim((string)$user->username);
                }
                return [(int)$user->id => $label !== '' ? $label : (string)$user->id];
            })
            ->toArray();

        return CustomerFollowLog::queryByCustomer($customerId)
            ->limit(100)
            ->get(['id', 'follow_method_code', 'follow_at', 'content', 'created_by', 'created_at'])
            ->map(static function (CustomerFollowLog $log) use ($methodMap, $userMap): array {
                $data = $log->toArray();
                $methodCode = (string)($data['follow_method_code'] ?? '');
                $createdBy = (int)($data['created_by'] ?? 0);
                $data['follow_method_name'] = $methodMap[$methodCode] ?? $methodCode;
                $data['created_by_name'] = $userMap[$createdBy] ?? ($createdBy > 0 ? (string)$createdBy : '');
                return $data;
            })
            ->toArray();
    }

    public function addFollowLog(array $payload, int $currentUserId): void
    {
        $customerId = (int)($payload['customer_id'] ?? 0);
        $content = trim((string)($payload['content'] ?? ''));
        $methodCode = trim((string)($payload['follow_method_code'] ?? ''));
        $followAt = trim((string)($payload['follow_at'] ?? ''));
        if ($customerId <= 0 || $content === '' || $methodCode === '') {
            throw new BusinessException('跟踪记录参数不完整');
        }
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);
        $now = CustomerFollowLog::nowString();
        $followAtFinal = $followAt !== '' ? $followAt : $now;
        CustomerFollowLog::query()->create(TenantScopeFilter::fill([
            'customer_id' => $customerId,
            'follow_method_code' => $methodCode,
            'content' => $content,
            'follow_at' => $followAtFinal,
            'created_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        Customer::queryNotDeletedAlias('c')->where('c.id', $customerId)->update([
            'last_follow_at' => $followAtFinal,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_at' => $now,
        ]);
    }

    public function addReminder(array $payload, int $currentUserId): void
    {
        $customerId = (int)($payload['customer_id'] ?? 0);
        $remindAt = trim((string)($payload['remind_at'] ?? ''));
        $content = trim((string)($payload['content'] ?? ''));
        if ($customerId <= 0 || $remindAt === '' || $content === '') {
            throw new BusinessException('提醒参数不完整');
        }
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);
        $now = CustomerReminder::nowString();
        CustomerReminder::query()->create(TenantScopeFilter::fill([
            'customer_id' => $customerId,
            'remind_at' => $remindAt,
            'content' => $content,
            'status' => 0,
            'created_by' => $currentUserId > 0 ? $currentUserId : null,
            'created_at' => $now,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_at' => $now,
        ]));
    }

}
