<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\model\SalesStore;
use app\merchant\model\User;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\service\system\DataScopeService;
use support\Db;

/** 处理渠道配置和经销商关系，维护渠道级数据权限。 */
final class SalesStoreService
{
    /** 依据接单渠道及员工数据范围生成经销商查询。 */
    public function dealerCustomers(int $storeId = 0, bool $applications = false): Builder
    {
        $query = Customer::queryNotDeleted()->whereIn('dealer_status', $applications ? ['NONE', 'PENDING'] : ['ACTIVE'])->where('is_public_pool', 0);
        if ($storeId === 0) {
            DataScopeFilter::apply(
                $query,
                (new DataScopeService())->resolveAllowedUserIds(CurrentUserContext::userId(), 'waimao.page.custom_list'),
                'customers.owner_user_id'
            );
        } else {
            $query->whereIn('customers.id', Db::table('sales_store_customers')->where([
                'tenant_id' => CurrentUserContext::tenantId(),
                'store_id' => $storeId,
            ])->select('customer_id'));
        }
        return $query;
    }

    /** 代客订货可选经销商：直营沿用客户数据范围，门店允许对租户内任意启用经销商发起临时调货。 */
    public function assistedDealerCustomers(int $storeId = 0): Builder
    {
        if ($storeId === 0) {
            return $this->dealerCustomers(0);
        }

        return Customer::queryNotDeleted()->where('dealer_status', 'ACTIVE')->where('is_public_pool', 0);
    }

    /** 判断指定门店为该经销商代客下单是否属于跨渠道临时调货。 */
    public function isTemporaryTransfer(int $tenantId, int $storeId, int $customerId): bool
    {
        if ($storeId <= 0) {
            return false;
        }

        return !Db::table('sales_store_customers')->where([
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'customer_id' => $customerId,
        ])->exists();
    }

    /** 在同一事务保存门店和它的员工、商品授权。 */
    public function save(int $id, array $fields, array $memberIds, array $productIds): int
    {
        $tenantId = CurrentUserContext::tenantId();
        $memberIds = array_values(array_unique([...$memberIds, $fields['manager_id']]));
        if (User::queryNotDeleted()->where('status', 1)->whereIn('id', $memberIds)->count() !== count($memberIds)) {
            throw new BusinessException('请选择本厂家的在职员工');
        }
        if (Product::applySystemHiddenFilter(Product::queryNotDeleted())
            ->where('status', 1)->whereIn('id', $productIds)->count() !== count($productIds)) {
            throw new BusinessException('请选择本厂家的有效商品');
        }

        return Db::transaction(static function () use ($id, $tenantId, $fields, $memberIds, $productIds): int {
            $stores = SalesStore::query()->where('tenant_id', $tenantId);
            $store = $id > 0 ? (clone $stores)->whereKey($id)->lockForUpdate()->first() : new SalesStore();
            if ($store === null) {
                throw new BusinessException('门店不存在', 404);
            }
            if ((clone $stores)->where('name', $fields['name'])->where('id', '<>', $id)->exists()) {
                throw new BusinessException('门店名称已存在');
            }
            if ($store->exists && $store->enabled && $store->mode !== $fields['mode']) {
                throw new BusinessException('请先停用门店，再调整经营模式');
            }
            if ($store->exists && $store->mode !== $fields['mode']) {
                $scope = ['tenant_id' => $tenantId, 'store_id' => $id];
                if (Db::table('sales_orders')->where(['tenant_id' => $tenantId, 'dealer_store_id' => $id])->exists()
                    || Db::table('dealer_payment_vouchers')->where($scope)->exists()
                    || Db::table('dealer_store_replenishments')->where($scope)->exists()) {
                    throw new BusinessException('已有订货、补货或付款记录的门店须完成账套迁移审批后调整模式');
                }
            }

            $store->fill($fields + ['tenant_id' => $tenantId])->save();
            $scope = ['tenant_id' => $tenantId, 'store_id' => (int)$store->id];
            foreach ([
                'sales_store_users' => ['user_id', $memberIds],
                'sales_store_products' => ['product_id', $productIds],
            ] as $table => [$column, $ids]) {
                Db::table($table)->where($scope)->whereNotIn($column, $ids)->delete();
                if ($ids !== []) {
                    Db::table($table)->insertOrIgnore(array_map(
                        static fn (int $linkedId): array => $scope + [$column => $linkedId],
                        $ids
                    ));
                }
            }
            return (int)$store->id;
        });
    }

    /** 保存客户与门店关系并记录有意义的归属或设定变更。 */
    public function saveCustomer(SalesStore $store, int $customerId, ?array $settings, string $reason, bool $attachOnly = false): void
    {
        $tenantId = (int)$store->tenant_id;
        $storeId = (int)$store->id;
        $operator = CurrentUserContext::userId();
        $key = ['tenant_id' => $tenantId, 'store_id' => $storeId, 'customer_id' => $customerId];
        Db::transaction(static function () use ($store, $tenantId, $storeId, $operator, $key, $customerId, $settings, $reason, $attachOnly): void {
            $store = $store->newQuery()->where('tenant_id', $tenantId)->whereKey($storeId)->lockForUpdate()->first();
            if (!$store->enabled) {
                throw new BusinessException('门店已停用');
            }
            $query = Db::table('sales_store_customers')->where($key);
            $previous = $query->first(['level_id', 'commission_enabled']);
            if (($settings === null && $previous === null) || ($attachOnly && $previous !== null)) {
                return;
            }
            if ($settings !== null) {
                $customer = Customer::queryNotDeleted()->whereKey($customerId)->first(['owner_user_id', 'dealer_status']);
                if ($customer === null || $customer->dealer_status !== 'ACTIVE') {
                    throw new BusinessException('经销商不存在或未启用');
                }
                if ($previous === null) {
                    (new CustomerCrudService())->assertCustomerAccessible($customerId, $operator);
                }
                if (!CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
                    $settings['commission_enabled'] = $previous === null ? 1 : (int)$previous->commission_enabled;
                }
                if ($settings['level_id'] !== null && ($store->mode !== SalesStore::INDEPENDENT
                    || !Db::table('dealer_price_levels')->where([
                        'tenant_id' => $tenantId, 'store_id' => $storeId, 'id' => $settings['level_id'], 'status' => 1,
                    ])->exists())) {
                    throw new BusinessException('请选择本门店有效的价格等级');
                }
                Db::table('sales_store_customers')->upsert(
                    [$key + $settings],
                    array_keys($key),
                    ['level_id', 'commission_enabled']
                );
            } else {
                $query->delete();
            }

            Db::table('sales_store_customer_changes')->insert($key + [
                'user_id' => $operator,
                'before' => json_encode($previous, JSON_THROW_ON_ERROR),
                'after' => json_encode($settings, JSON_THROW_ON_ERROR),
                'reason' => $reason,
                'created_at' => Customer::nowString(),
            ]);
        });
    }
}
