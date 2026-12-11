<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use Carbon\Carbon;
use app\merchant\model\Customer;
use app\merchant\model\User;
use app\merchant\repository\crm\CustomerCategoryRepository;
use app\merchant\repository\crm\DictRepository;
use app\dealer\controller\api\DealerAccountController;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\system\DataScopeService;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\support\TenantScope;
use support\Db;

final class CustomerCrudService
{
    public function formPayload(int $customerId): array
    {
        $sourceOptions = $this->dictOptions('CUSTOMER_SOURCE');
        $progressOptions = $this->dictOptions('FOLLOW_STATUS');

        return [
            'detail' => $customerId > 0 ? $this->detail($customerId) : $this->defaultDetail($sourceOptions, $progressOptions),
            'category_options' => $this->flattenTree((new CustomerCategoryRepository())->tree()),
            'source_options' => $sourceOptions,
            'progress_options' => $progressOptions,
            'country_options' => $this->dictOptions('COUNTRY'),
        ];
    }

    public function detail(int $customerId, int $currentUserId = 0): array
    {
        if ($customerId <= 0) {
            return [];
        }

        $row = Customer::queryNotDeleted()->where('id', $customerId)->first();
        if ($row === null) {
            throw new BusinessException('客户不存在');
        }

        $this->assertAccessible($row, $currentUserId);

        return $row->toArray();
    }

    public function save(array $payload, int $currentUserId): int
    {
        $customerId = (int)($payload['id'] ?? 0);
        $existing = $this->detail($customerId, $currentUserId);
        $data = $this->normalizePayload($payload, $existing);
        if ($data['name_zh'] === '') {
            throw new BusinessException('客户名称不能为空');
        }
        if ($data['website'] !== '' && filter_var($data['website'], FILTER_VALIDATE_URL) === false) {
            throw new BusinessException('客户网站地址必须包含 http 或 https');
        }
        if (!in_array($data['dealer_status'], ['NONE', 'PENDING', 'ACTIVE', 'DISABLED'], true)) {
            throw new BusinessException('经销商状态无效');
        }
        $oldStatus = $existing['dealer_status'] ?? 'NONE';
        $oldLevel = (int)($existing['dealer_price_level_id'] ?? 0);
        $oldRegion = (string)($existing['dealer_sales_region'] ?? '');
        $region = $payload['dealer_sales_region'] ?? $oldRegion;
        if (!is_string($region) || ($region !== '' && !preg_match('/^[A-Z0-9][A-Z0-9_-]{0,23}$/D', $region))) {
            throw new BusinessException('授权销售区域使用 1 至 24 位大写字母、数字、连字符或下划线');
        }
        if (($oldLevel !== (int)$data['dealer_price_level_id']
            || $oldRegion !== $region
            || ($oldStatus !== $data['dealer_status']
                && (in_array($oldStatus, ['ACTIVE', 'DISABLED'], true)
                    || in_array($data['dealer_status'], ['ACTIVE', 'DISABLED'], true))))
            && !CurrentUserContext::canAny([DealerAccountController::PAGE . '.update'])) {
            throw new BusinessException('经销商审核、等级或区域分配需要厂家授权', 403);
        }
        if ($oldRegion !== $region) {
            $data['dealer_sales_region'] = $region;
        }
        if (
            $data['dealer_price_level_id'] !== null
            && $data['dealer_status'] !== 'ACTIVE'
            && (int)($existing['dealer_price_level_id'] ?? 0) !== $data['dealer_price_level_id']
        ) {
            throw new BusinessException('只有已启用的经销商可以分配价格等级');
        }
        if ($data['dealer_price_level_id'] !== null) {
            $levelQuery = Db::table('dealer_price_levels')
                ->where('id', $data['dealer_price_level_id'])
                ->where('store_id', 0)
                ->where('status', 1);
            TenantScope::apply($levelQuery);
            if (!$levelQuery->exists()) {
                throw new BusinessException('经销商等级不存在或已停用');
            }
        }

        $now = Customer::nowString();
        if ($customerId > 0) {
            unset($data['owner_user_id']);
            $data['updated_at'] = $now;
            $data['updated_by'] = $currentUserId > 0 ? $currentUserId : null;
            Customer::queryNotDeleted()->where('id', $customerId)->update($data);
            return $customerId;
        }

        $autoNumber = $data['customer_no'] === '';
        $numbers = new DocumentNumberService();
        $data['customer_no'] = $autoNumber ? $numbers->temporary('custom', 'CN') : $data['customer_no'];
        $data['owner_user_id'] = $data['owner_user_id'] ?? $this->resolveOwnerUserId($currentUserId);
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        $data['created_by'] = $currentUserId > 0 ? $currentUserId : null;
        $data['updated_by'] = $currentUserId > 0 ? $currentUserId : null;
        $customer = Customer::queryNotDeleted()->create($data);
        if ($autoNumber) {
            $numbers->assign($customer, 'customer_no', 'custom', 'CN');
        }
        return (int)$customer->id;
    }

    public function delete(string $ids, int $currentUserId): void
    {
        $idList = $this->parseIds($ids);
        if ($idList === []) {
            throw new BusinessException('请选择要删除的客户');
        }
        $this->assertCustomersAccessible($idList, $currentUserId);

        $count = Customer::queryNotDeleted()->whereIn('id', $idList)->update([
            'deleted_at' => Customer::nowString(),
            'deleted_by' => $currentUserId > 0 ? $currentUserId : null,
        ]);
        if ($count < 1) {
            throw new BusinessException('删除失败');
        }
    }

    public function assertCustomerAccessible(int $customerId, int $currentUserId): void
    {
        $this->assertCustomersAccessible([$customerId], $currentUserId);
    }

    public function assertCustomersAccessible(array $customerIds, int $currentUserId): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $customerIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            throw new BusinessException('客户不存在');
        }

        $rows = Customer::queryNotDeleted()
            ->whereIn('id', $ids)
            ->get(['id', 'owner_user_id']);
        if ($rows->count() !== count($ids)) {
            throw new BusinessException('客户不存在');
        }
        foreach ($rows as $row) {
            $this->assertAccessible($row, $currentUserId);
        }
    }

    private function flattenTree(array $rows, int $depth = 0): array
    {
        $items = [];
        foreach ($rows as $row) {
            $id = (string)($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $items[] = [
                'value' => $id,
                'label' => str_repeat('--', $depth) . (string)($row['name'] ?? $id),
            ];
            $children = is_array($row['children'] ?? null) ? $row['children'] : [];
            if ($children !== []) {
                $items = array_merge($items, $this->flattenTree($children, $depth + 1));
            }
        }

        return $items;
    }

    private function dictOptions(string $dictCode): array
    {
        $rows = (new DictRepository())->itemsByCode($dictCode);
        $items = [];
        foreach ($rows as $row) {
            $value = trim((string)($row['item_value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $items[] = [
                'value' => $value,
                'label' => trim((string)($row['item_label'] ?? $value)),
            ];
        }

        return $items;
    }

    private function defaultDetail(array $sourceOptions, array $progressOptions): array
    {
        return [
            'source_code' => $this->optionValueByLabel($sourceOptions, '阿里巴巴平台'),
            'follow_status_code' => $this->optionValueByLabel($progressOptions, '已报价'),
            'dealer_status' => 'NONE',
        ];
    }

    private function optionValueByLabel(array $options, string $label): string
    {
        foreach ($options as $option) {
            $optionLabel = trim((string)($option['label'] ?? ''));
            if ($optionLabel === $label) {
                return trim((string)($option['value'] ?? ''));
            }
        }

        return trim((string)($options[0]['value'] ?? ''));
    }

    private function normalizePayload(array $payload, array $existing): array
    {
        $phone = $this->payloadText($payload, 'phone', $existing);
        $mobile = $this->payloadText($payload, 'mobile', $existing);

        return [
            'customer_no' => $this->payloadText($payload, 'customer_no', $existing),
            'category_id' => $this->payloadIntNullable($payload, 'category_id', $existing),
            'name_zh' => $this->payloadText($payload, 'name_zh', $existing),
            'name_en' => $this->payloadText($payload, 'name_en', $existing),
            'contact_name' => $this->payloadText($payload, 'contact_name', $existing),
            'country_code' => $this->payloadText($payload, 'country_code', $existing),
            'source_code' => $this->payloadText($payload, 'source_code', $existing),
            'follow_status_code' => $this->payloadText($payload, 'follow_status_code', $existing),
            'dealer_status' => $this->payloadText($payload, 'dealer_status', $existing) ?: 'NONE',
            'owner_user_id' => $this->payloadIntNullable($payload, 'owner_user_id', $existing),
            'dealer_price_level_id' => $this->payloadIntNullable($payload, 'dealer_price_level_id', $existing),
            'phone' => $phone,
            'mobile' => $mobile !== '' ? $mobile : $phone,
            'whatsapp' => $this->payloadText($payload, 'whatsapp', $existing),
            'email' => $this->payloadText($payload, 'email', $existing),
            'website' => $this->payloadText($payload, 'website', $existing),
            'folder_path' => $this->payloadText($payload, 'folder_path', $existing),
            'address' => $this->payloadText($payload, 'address', $existing),
            'is_public_pool' => $this->payloadBoolInt($payload, 'is_public_pool', $existing),
            'remark' => $this->payloadText($payload, 'remark', $existing),
        ];
    }

    private function payloadText(array $payload, string $key, array $existing): string
    {
        if (array_key_exists($key, $payload)) {
            return trim((string)$payload[$key]);
        }

        return trim((string)($existing[$key] ?? ''));
    }

    private function payloadIntNullable(array $payload, string $key, array $existing): ?int
    {
        if (array_key_exists($key, $payload)) {
            $value = (int)$payload[$key];
            return $value > 0 ? $value : null;
        }

        $value = (int)($existing[$key] ?? 0);
        return $value > 0 ? $value : null;
    }

    private function payloadBoolInt(array $payload, string $key, array $existing): int
    {
        if (array_key_exists($key, $payload)) {
            return (int)$payload[$key] > 0 ? 1 : 0;
        }

        return (int)($existing[$key] ?? 0) > 0 ? 1 : 0;
    }

    private function resolveOwnerUserId(int $currentUserId): ?int
    {
        if ($currentUserId > 0) {
            return $currentUserId;
        }

        $firstUser = User::queryNotDeleted('u')->where('u.status', 1)->orderBy('u.id')->first(['u.id']);
        if ($firstUser === null) {
            return null;
        }

        return (int)$firstUser->id;
    }

    private function assertAccessible(Customer $customer, int $currentUserId): void
    {
        if ($currentUserId <= 0) {
            return;
        }

        $allowedUserIds = (new DataScopeService())->resolveAllowedUserIds(
            $currentUserId,
            'waimao.page.custom_list'
        );
        if ($allowedUserIds !== null && !in_array((int)$customer->owner_user_id, $allowedUserIds, true)) {
            throw new BusinessException('无权操作');
        }
    }

    private function parseIds(string $ids): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $ids)), static fn (int $id): bool => $id > 0));
    }
}
