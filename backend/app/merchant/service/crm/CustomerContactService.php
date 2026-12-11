<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\merchant\model\Customer;
use app\merchant\model\CustomerContact;
use app\merchant\repository\support\TenantScopeFilter;

final class CustomerContactService
{
    public function list(int $customerId, int $currentUserId): array
    {
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);

        return [
            'customer' => $this->customerSummary($customerId),
            'items' => $this->pageRows($customerId),
        ];
    }

    private function customerSummary(int $customerId): array
    {
        $customer = Customer::queryNotDeletedAlias('c')
            ->where('c.id', $customerId)
            ->first(['c.id', 'c.customer_no', 'c.name_zh', 'c.contact_name', 'c.phone', 'c.mobile', 'c.email']);
        if ($customer === null) {
            throw new BusinessException('客户不存在');
        }

        $data = $customer->toArray();
        $phone = trim((string)($data['phone'] ?? ''));
        $mobile = trim((string)($data['mobile'] ?? ''));
        $data['phone'] = $phone !== '' ? $phone : $mobile;
        $data['contact_name'] = trim((string)($data['contact_name'] ?? '')) ?: '未填写';
        return $data;
    }

    private function pageRows(int $customerId): array
    {
        return CustomerContact::queryByCustomer($customerId, 'cc')
            ->leftJoin('users as created_user', 'created_user.id', '=', 'cc.created_by')
            ->leftJoin('users as updated_user', 'updated_user.id', '=', 'cc.updated_by')
            ->orderByDesc('cc.id')
            ->get([
                'cc.id',
                'cc.name',
                'cc.position',
                'cc.email',
                'cc.phone',
                'cc.remark',
                'cc.created_at',
                'cc.updated_at',
                'created_user.nickname as created_by_name',
                'created_user.username as created_by_username',
                'updated_user.nickname as updated_by_name',
                'updated_user.username as updated_by_username',
            ])
            ->map(static function (CustomerContact $contact): array {
                $row = $contact->toArray();
                $row['created_by_name'] = trim((string)($row['created_by_name'] ?? ''))
                    ?: (trim((string)($row['created_by_username'] ?? '')) ?: '无');
                $row['updated_by_name'] = trim((string)($row['updated_by_name'] ?? ''))
                    ?: (trim((string)($row['updated_by_username'] ?? '')) ?: '无');
                return $row;
            })
            ->toArray();
    }

    public function detail(int $customerId, int $contactId, int $currentUserId): array
    {
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);
        if ($contactId <= 0) {
            return ['id' => 0];
        }

        $contact = CustomerContact::queryByCustomer($customerId)->where('id', $contactId)->first();
        if ($contact === null) {
            throw new BusinessException('联系人不存在');
        }
        return $contact->toArray();
    }

    public function save(int $customerId, int $contactId, array $payload, int $currentUserId): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($customerId <= 0 || $name === '') {
            throw new BusinessException('联系人姓名不能为空');
        }
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);

        $data = [
            'customer_id' => $customerId,
            'name' => $name,
            'position' => trim((string)($payload['position'] ?? $payload['zhiwei'] ?? '')),
            'email' => trim((string)($payload['email'] ?? '')),
            'phone' => trim((string)($payload['phone'] ?? $payload['tel'] ?? '')),
            'remark' => trim((string)($payload['remark'] ?? $payload['beizhu'] ?? '')),
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_at' => Customer::nowString(),
        ];

        if ($contactId > 0) {
            CustomerContact::queryByCustomer($customerId)->where('id', $contactId)->update($data);
            return;
        }

        $data['created_by'] = $currentUserId > 0 ? $currentUserId : null;
        $data['created_at'] = Customer::nowString();
        CustomerContact::query()->create(TenantScopeFilter::fill($data));
    }

    public function delete(int $customerId, array $ids, int $currentUserId): int
    {
        $validIds = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($customerId <= 0 || $validIds === []) {
            throw new BusinessException('请选择要删除的联系人');
        }
        (new CustomerCrudService())->assertCustomerAccessible($customerId, $currentUserId);

        return CustomerContact::queryByCustomer($customerId)
            ->whereIn('id', $validIds)
            ->update([
                'deleted_at' => Customer::nowString(),
                'updated_by' => $currentUserId > 0 ? $currentUserId : null,
                'updated_at' => Customer::nowString(),
            ]);
    }

}
