<?php

declare(strict_types=1);

namespace app\merchant\repository\recycle;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\Customer;
use app\merchant\model\OrderProfitSnapshot;
use app\merchant\model\Product;
use app\merchant\model\RecycleRecord;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\repository\crm\CustomerRowFormatter;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\procurement\PurchaseOrderPayableSyncService;
use app\merchant\service\legacy\LegacyLookupService;
use app\merchant\service\sales\SalesOrderReceivableSyncService;
use support\Db;

class RecycleRepository
{
    /** 系统内部客户的备注标识，用于排除普通业务查询。 */
    private const string SYSTEM_HIDDEN_CUSTOMER_REMARK = 'finance parity hidden customer';

    public function customerPage(PaginationDTO $pageQuery, array $filters = [], ?array $allowedUserIds = null): array
    {
        $deletedUserTenantSql = $this->tenantSql('users');
        $query = Customer::queryRecycleBase()->where(static function ($builder): void {
            $builder->whereNull('c.remark')
                ->orWhere('c.remark', '!=', self::SYSTEM_HIDDEN_CUSTOMER_REMARK);
        });
        DataScopeFilter::apply($query, $allowedUserIds, 'c.owner_user_id');
        $this->applyCustomerFilters($query, $filters);

        $result = $this->pageSoftDeleted(
            $query,
            $pageQuery,
            [
                'c.id',
                'c.customer_no',
                'c.follow_status_code',
                'progress_dict.dict_label as follow_status_name',
                'c.name_zh',
                'c.country_code',
                'country_dict.dict_label as country_name',
                'country_dict.country_time_offset',
                'c.email',
                Db::raw('COALESCE(lfd.follow_at, c.last_follow_at, c.created_at) as latest_follow_at'),
                'c.contact_name',
                'c.source_code',
                'source_dict.dict_label as source_name',
                'c.category_id',
                'cc.name as category_name',
                'c.phone',
                'c.mobile',
                'c.whatsapp',
                'c.owner_user_id',
                'owner_user.nickname as owner_nickname',
                'owner_user.username as owner_username',
                'c.remark',
                'c.created_at',
                'c.updated_by',
                'updated_user.nickname as updated_nickname',
                'updated_user.username as updated_username',
                'c.updated_at',
                Db::raw("(SELECT COALESCE(NULLIF(users.nickname, ''), NULLIF(users.username, ''), '') FROM users WHERE users.id = c.deleted_by{$deletedUserTenantSql} LIMIT 1) as deleted_by_name"),
                'c.deleted_at',
            ],
            [
                'customer_no' => 'c.customer_no',
                'follow_status_code' => 'progress_dict.dict_label',
                'name_zh' => 'c.name_zh',
                'country_code' => 'country_dict.dict_label',
                'current_time_text' => 'country_dict.country_time_offset',
                'email' => 'c.email',
                'latest_follow_at' => 'lfd.follow_at',
                'contact_name' => 'c.contact_name',
                'source_code' => 'source_dict.dict_label',
                'category_id' => 'cc.name',
                'phone' => 'c.phone',
                'whatsapp' => 'c.whatsapp',
                'owner_user_id' => 'owner_user.nickname',
                'remark' => 'c.remark',
                'created_at' => 'c.created_at',
                'updated_by' => 'updated_user.nickname',
                'updated_at' => 'c.updated_at',
            ],
            'c.tenant_id',
            'c.deleted_at'
        );

        $formattedRows = CustomerRowFormatter::mapListRows($result['items']);
        $result['items'] = array_map(function (array $row, array $formatted): array {
            $deletedAt = trim((string)($row['deleted_at'] ?? ''));
            $deletedByName = trim((string)($row['deleted_by_name'] ?? ''));

            $row['follow_status_code'] = $formatted['follow_status_name'];
            $row['country_code'] = $formatted['country_name'];
            $row['current_time_text'] = $formatted['current_time_text'];
            $row['latest_follow_at'] = $formatted['latest_follow_at'];
            $row['contact_name'] = $formatted['contact_name'];
            $row['source_code'] = $formatted['source_name'];
            $row['category_id'] = $formatted['category_name'];
            $row['phone'] = $formatted['phone'];
            $row['whatsapp'] = $formatted['whatsapp'];
            $row['owner_user_id'] = $formatted['owner_name'];
            $row['remark'] = $formatted['remark'];
            $row['updated_by'] = $formatted['updated_by_name'];
            $row['deleted_by_at'] = trim($deletedByName . ' ' . $deletedAt);

            unset(
                $row['country_time_offset'],
                $row['deleted_by_name'],
                $row['deleted_at'],
                $row['follow_status_name'],
                $row['country_name'],
                $row['source_name'],
                $row['category_name'],
                $row['owner_nickname'],
                $row['owner_username'],
                $row['updated_nickname'],
                $row['updated_username']
            );

            return $row;
        }, $result['items'], $formattedRows);

        return $result;
    }

    public function productPage(PaginationDTO $pageQuery, array $filters = [], ?array $allowedUserIds = null): array
    {
        $deletedUserTenantSql = $this->tenantSql('users');
        $query = Product::queryRecycleBase();
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
        $this->applyProductFilters($query, $filters);

        $result = $this->pageSoftDeleted(
            $query,
            $pageQuery,
            [
                'p.id',
                'p.product_no',
                'p.pic',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.category_id',
                'pc.name as category_name',
                'p.unit_code',
                'u.unit_name',
                'p.spec_en',
                'p.hs_code',
                'p.purchase_price',
                'p.sales_price',
                'p.attr1',
                'p.package_unit',
                'p.inner_qty',
                'p.volume_m3',
                'p.gross_weight',
                'p.net_weight',
                'p.updated_by',
                'updated_user.nickname as updated_nickname',
                'updated_user.username as updated_username',
                'p.updated_at',
                Db::raw("(SELECT COALESCE(NULLIF(users.nickname, ''), NULLIF(users.username, ''), '') FROM users WHERE users.id = p.deleted_by{$deletedUserTenantSql} LIMIT 1) as deleted_by_name"),
                'p.deleted_at',
            ],
            [
                'product_no' => 'p.product_no',
                'sku_no' => 'p.sku_no',
                'name_zh' => 'p.name_zh',
                'name_en' => 'p.name_en',
                'category_id' => 'pc.name',
                'unit_code' => 'u.unit_name',
                'spec_en' => 'p.spec_en',
                'hs_code' => 'p.hs_code',
                'purchase_price' => 'p.purchase_price',
                'sales_price' => 'p.sales_price',
                'attr1' => 'p.attr1',
                'package_unit' => 'p.package_unit',
                'inner_qty' => 'p.inner_qty',
                'volume_m3' => 'p.volume_m3',
                'gross_weight' => 'p.gross_weight',
                'net_weight' => 'p.net_weight',
                'updated_by' => 'updated_user.nickname',
                'updated_at' => 'p.updated_at',
            ],
            'p.tenant_id',
            'p.deleted_at'
        );

        $result['items'] = array_map(static function (array $row): array {
            $updatedName = trim((string)($row['updated_nickname'] ?? ''))
                ?: trim((string)($row['updated_username'] ?? ''));
            $deletedName = trim((string)($row['deleted_by_name'] ?? ''));
            $deletedAt = trim((string)($row['deleted_at'] ?? ''));

            $row['category_id'] = trim((string)($row['category_name'] ?? ''));
            $row['unit_code'] = trim((string)($row['unit_name'] ?? '')) ?: (string)($row['unit_code'] ?? '');
            $row['updated_by'] = $updatedName !== '' ? $updatedName : '管理员';
            $row['deleted_by_at'] = trim($deletedName . ' ' . $deletedAt);
            unset(
                $row['category_name'],
                $row['unit_name'],
                $row['updated_nickname'],
                $row['updated_username'],
                $row['deleted_by_name'],
                $row['deleted_at']
            );

            return $row;
        }, $result['items']);

        return $result;
    }

    public function purchasePage(PaginationDTO $pageQuery, ?array $allowedUserIds = null): array
    {
        $itemTenantSql = $this->tenantSql('purchase_order_items');
        $query = PurchaseOrder::queryRecycleBase();
        DataScopeFilter::apply($query, $allowedUserIds, 'po.owner_user_id');

        $result = $this->pageSoftDeleted(
            $query,
            $pageQuery,
            [
                'po.id',
                'po.purchase_no',
                Db::raw('COALESCE(s.name, "") as supplier_name'),
                Db::raw('CASE
                    WHEN po.purchase_status_code IN ("PENDING") THEN "未采购"
                    WHEN po.purchase_status_code IN ("ORDERED", "已下单") THEN "已下单"
                    WHEN po.purchase_status_code IN ("DONE", "RECEIVED", "已收货", "已完成") THEN "已收货"
                    WHEN po.purchase_status_code IN ("FINISHED", "CLOSED", "已结束") THEN "已结束"
                    ELSE COALESCE(po.purchase_status_code, "")
                END as purchase_status_text'),
                'po.order_date',
                Db::raw('CASE
                    WHEN COALESCE(po.paid_amount, 0) <= 0 THEN "无"
                    WHEN COALESCE(po.total_amount, 0) > 0 AND COALESCE(po.paid_amount, 0) >= COALESCE(po.total_amount, 0) THEN "已付尾款"
                    ELSE "付预付款"
                END as payment_status_text'),
                Db::raw('COALESCE(po.other_fee_amount, 0) as other_fee_amount'),
                Db::raw('COALESCE(po.discount_amount, 0) as discount_amount'),
                Db::raw("(SELECT COALESCE(SUM(purchase_order_items.amount), 0) FROM purchase_order_items WHERE purchase_order_items.purchase_order_id = po.id{$itemTenantSql}) as detail_amount"),
                Db::raw('COALESCE(po.total_amount, 0) as total_amount'),
                Db::raw('COALESCE(po.remark, "") as remark'),
                Db::raw('COALESCE(NULLIF(owner_user.nickname, ""), NULLIF(owner_user.username, ""), "") as created_by_name'),
                'po.created_at',
                Db::raw('COALESCE(NULLIF(deleted_user.nickname, ""), NULLIF(deleted_user.username, ""), "") as deleted_by_name'),
                'po.deleted_at',
            ],
            [
                'supplier_name' => 's.name',
                'purchase_status_text' => 'po.purchase_status_code',
                'order_date' => 'po.order_date',
                'payment_status_text' => 'po.paid_amount',
                'other_fee_amount' => 'po.other_fee_amount',
                'discount_amount' => 'po.discount_amount',
                'detail_amount' => 'detail_amount',
                'total_amount' => 'po.total_amount',
                'remark' => 'po.remark',
                'created_by_name' => 'owner_user.nickname',
                'created_at' => 'po.created_at',
            ],
            'po.tenant_id',
            'po.deleted_at'
        );

        $result['items'] = array_map(static function (array $row): array {
            if (trim((string)($row['created_by_name'] ?? '')) === '') {
                $row['created_by_name'] = '管理员';
            }
            $row['deleted_by_at'] = trim(
                trim((string)($row['deleted_by_name'] ?? '')) . ' ' . trim((string)($row['deleted_at'] ?? ''))
            );
            unset($row['deleted_by_name'], $row['deleted_at']);
            return $row;
        }, $result['items']);

        return $result;
    }

    public function salesPage(PaginationDTO $pageQuery, ?array $allowedUserIds = null): array
    {
        $itemTenantSql = $this->tenantSql('sales_order_items');
        $query = SalesOrder::queryRecycleBase();
        DataScopeFilter::apply($query, $allowedUserIds, 'so.owner_user_id');

        $result = $this->pageSoftDeleted(
            $query,
            $pageQuery,
            [
                'so.id',
                'so.sales_no',
                Db::raw('COALESCE(c.name_zh, "") as customer_name'),
                Db::raw('COALESCE(so.sales_status_code, "") as sales_status_text'),
                Db::raw('COALESCE(so.receipt_status, "") as receipt_status_text'),
                Db::raw('COALESCE(so.trade_term_code, "") as trade_term_text'),
                'so.order_date',
                'so.delivery_date',
                Db::raw('COALESCE(so.currency_code, "") as currency_text'),
                Db::raw('COALESCE(so.receipt_method_code, "") as receipt_method_text'),
                Db::raw('COALESCE(so.loading_port_code, "") as loading_port_text'),
                Db::raw('COALESCE(so.destination_port_code, "") as destination_port_text'),
                Db::raw('COALESCE(so.transport_method_code, "") as transport_method_text'),
                Db::raw('COALESCE(so.other_fee_amount, 0) as other_fee_amount'),
                Db::raw('COALESCE(so.discount_amount, 0) as discount_amount'),
                Db::raw("(SELECT COALESCE(SUM(sales_order_items.amount), 0) FROM sales_order_items WHERE sales_order_items.sales_order_id = so.id{$itemTenantSql}) as detail_amount"),
                Db::raw('COALESCE(so.final_amount, so.total_amount, 0) as total_amount'),
                Db::raw('COALESCE(so.maitou, "") as maitou'),
                Db::raw('COALESCE(so.remark, "") as remark'),
                Db::raw('COALESCE(NULLIF(owner_user.nickname, ""), NULLIF(owner_user.username, ""), "") as created_by_name'),
                Db::raw('COALESCE(NULLIF(owner_user.nickname, ""), NULLIF(owner_user.username, ""), "") as updated_by_name'),
                'so.updated_at',
                Db::raw('COALESCE(NULLIF(deleted_user.nickname, ""), NULLIF(deleted_user.username, ""), "") as deleted_by_name'),
                'so.deleted_at',
            ],
            [
                'customer_name' => 'c.name_zh',
                'sales_status_text' => 'so.sales_status_code',
                'receipt_status_text' => 'so.receipt_status',
                'trade_term_text' => 'so.trade_term_code',
                'order_date' => 'so.order_date',
                'delivery_date' => 'so.delivery_date',
                'currency_text' => 'so.currency_code',
                'receipt_method_text' => 'so.receipt_method_code',
                'loading_port_text' => 'so.loading_port_code',
                'destination_port_text' => 'so.destination_port_code',
                'transport_method_text' => 'so.transport_method_code',
                'other_fee_amount' => 'so.other_fee_amount',
                'discount_amount' => 'so.discount_amount',
                'detail_amount' => 'detail_amount',
                'total_amount' => 'so.final_amount',
                'maitou' => 'so.maitou',
                'remark' => 'so.remark',
                'created_by_name' => 'owner_user.nickname',
                'updated_by_name' => 'owner_user.nickname',
                'updated_at' => 'so.updated_at',
            ],
            'so.tenant_id',
            'so.deleted_at'
        );

        $result['items'] = $this->mapSalesRecycleRows($result['items']);
        return $result;
    }

    public function restore(string $entityType, int $id, int $userId, ?array $allowedOwnerUserIds = null): bool
    {
        $query = $this->entityQuery($entityType, $allowedOwnerUserIds);

        if ($query === null) {
            return false;
        }

        $deletedRow = $query->where('id', $id)
            ->whereNotNull('deleted_at')
            ->first(['deleted_by', 'deleted_at']);

        if ($deletedRow === null) {
            return false;
        }

        return (bool)Db::transaction(function () use ($entityType, $id, $userId, $deletedRow, $allowedOwnerUserIds): bool {
            $now = RecycleRecord::nowString();
            $updated = $this->entityQuery($entityType, $allowedOwnerUserIds)
                ->where('id', $id)
                ->whereNotNull('deleted_at')
                ->update([
                    'deleted_at' => null,
                    'deleted_by' => null,
                    'updated_at' => $now,
                ]);

            if ($updated <= 0) {
                return false;
            }

            if ($entityType === 'purchase') {
                $order = PurchaseOrder::queryNotDeleted()->whereKey($id)->first();
                if ($order instanceof PurchaseOrder) {
                    (new PurchaseOrderPayableSyncService())->sync($order);
                }
            } elseif ($entityType === 'sales') {
                $order = SalesOrder::queryNotDeleted()->whereKey($id)->first();
                if ($order instanceof SalesOrder) {
                    (new SalesOrderReceivableSyncService())->ensureForOrder($order);
                }
            }

            RecycleRecord::query()->create(TenantScopeFilter::fill([
                'entity_type' => $entityType,
                'entity_id' => $id,
                'deleted_by' => (int)($deletedRow->deleted_by ?? 0) ?: null,
                'deleted_at' => $this->formatDateTime($deletedRow->deleted_at),
                'restored_by' => $userId > 0 ? $userId : null,
                'restored_at' => $now,
                'status' => 'RESTORED',
                'created_at' => $now,
                'updated_at' => $now,
            ]));

            return true;
        });
    }

    public function hardDelete(string $entityType, int $id, ?array $allowedOwnerUserIds = null): bool
    {
        return (bool)Db::transaction(function () use ($entityType, $id, $allowedOwnerUserIds): bool {
            $query = $this->entityQuery($entityType, $allowedOwnerUserIds);
            if ($query === null || !$query->where('id', $id)->whereNotNull('deleted_at')->exists()) {
                return false;
            }

            if ($entityType === 'customer') {
                $this->assertNoReferences($id, '客户', [
                    'quotations' => 'customer_id',
                    'sales_orders' => 'customer_id',
                    'sample_orders' => 'customer_id',
                    'customer_contacts' => 'customer_id',
                    'customer_follow_logs' => 'customer_id',
                    'customer_reminders' => 'customer_id',
                ]);
            } elseif ($entityType === 'product') {
                $this->assertNoReferences($id, '产品', [
                    'quotation_items' => 'product_id',
                    'sales_order_items' => 'product_id',
                    'purchase_order_items' => 'product_id',
                    'sample_order_items' => 'product_id',
                    'product_supplier_rel' => 'product_id',
                    'inventory_in_items' => 'product_id',
                    'inventory_out_items' => 'product_id',
                    'inventory_audit_items' => 'product_id',
                    'stock_ledgers' => 'product_id',
                    'product_catalog_items' => 'product_id',
                    'product_competitor_rel' => 'product_id',
                    'product_commission_rules' => 'product_id',
                ]);
            } elseif ($entityType === 'purchase') {
                PurchaseOrderItem::queryByPurchaseOrderId($id)->delete();
            } elseif ($entityType === 'sales') {
                SalesOrderItem::queryBySalesOrderId($id)->delete();
                $profitQuery = OrderProfitSnapshot::query()->where('sales_order_id', $id);
                TenantScopeFilter::apply($profitQuery);
                $profitQuery->delete();
            }

            $deleted = $this->entityQuery($entityType, $allowedOwnerUserIds)
                ->where('id', $id)
                ->whereNotNull('deleted_at')
                ->delete();
            if ($deleted <= 0) {
                return false;
            }

            $recordQuery = RecycleRecord::query()
                ->where('entity_type', $entityType)
                ->where('entity_id', $id);
            TenantScopeFilter::apply($recordQuery);
            $recordQuery->delete();

            return true;
        });
    }

    private function assertNoReferences(int $id, string $entityLabel, array $references): void
    {
        foreach ($references as $table => $column) {
            $query = Db::table($table)->where($column, $id);
            TenantScopeFilter::apply($query);
            if ($query->exists()) {
                throw new BusinessException($entityLabel . '仍有业务记录引用，不能彻底删除');
            }
        }
    }

    private function pageSoftDeleted(
        $query,
        PaginationDTO $pageQuery,
        array $columns,
        array $sortMap = [],
        string $tenantColumn = 'tenant_id',
        string $deletedAtColumn = 'deleted_at'
    ): array
    {
        TenantScopeFilter::apply($query, $tenantColumn);
        $query = $query->whereNotNull($deletedAtColumn);
        $total = (int)$query->count();
        $sortColumn = $this->resolveSortColumn($pageQuery, $sortMap);
        $items = $query->orderBy($sortColumn, $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get($columns)
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    private function applyCustomerFilters($query, array $filters): void
    {
        $this->applyLikeFilter($query, 'c.customer_no', $filters['customer_no'] ?? '');
        $this->applyCustomerNameFilter($query, $filters['name_zh'] ?? '');
        $this->applyCountryFilter($query, $filters['country_keyword'] ?? '');
        $this->applyExactFilter($query, 'c.source_code', $filters['source_code'] ?? '');
        $this->applyLikeFilter($query, 'c.contact_name', $filters['contact_name'] ?? '');
        $this->applyLikeFilter($query, 'c.email', $filters['email'] ?? '');
        $this->applyPhoneFilter($query, $filters['phone'] ?? '');
        $this->applyExactFilter($query, 'c.follow_status_code', $filters['follow_status_code'] ?? '');
        $this->applyExactFilter($query, 'c.owner_user_id', $filters['owner_user_id'] ?? '');
        $this->applyLikeFilter($query, 'c.whatsapp', $filters['whatsapp'] ?? '');
        $this->applyLikeFilter($query, 'c.remark', $filters['remark'] ?? '');
    }

    private function applyProductFilters($query, array $filters): void
    {
        $this->applyLikeFilter($query, 'p.product_no', $filters['product_no'] ?? '');
        $this->applyLikeFilter($query, 'p.sku_no', $filters['sku_no'] ?? '');
        $this->applyLikeFilter($query, 'p.name_zh', $filters['name_zh'] ?? '');
        $this->applyLikeFilter($query, 'p.name_en', $filters['name_en'] ?? '');
        $this->applyLikeFilter($query, 'p.spec_en', $filters['spec_en'] ?? '');
        $this->applyLikeFilter($query, 'p.hs_code', $filters['hs_code'] ?? '');
        $this->applyLikeFilter($query, 'p.attr1', $filters['attr1'] ?? '');
    }

    private function applyCustomerNameFilter($query, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $query->where(static function ($builder) use ($text): void {
            $like = '%' . $text . '%';
            $builder->where('c.name_zh', 'like', $like)
                ->orWhere('c.name_en', 'like', $like);
        });
    }

    private function applyCountryFilter($query, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $like = '%' . $text . '%';
        $query->where(static function ($builder) use ($like): void {
            $builder->where('c.country_code', 'like', $like)
                ->orWhere('country_dict.dict_label', 'like', $like);
        });
    }

    private function applyPhoneFilter($query, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $like = '%' . $text . '%';
        $query->where(static function ($builder) use ($like): void {
            $builder->where('c.phone', 'like', $like)
                ->orWhere('c.mobile', 'like', $like);
        });
    }

    private function applyExactFilter($query, string $column, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $query->where($column, $text);
    }

    private function applyLikeFilter($query, string $column, mixed $value): void
    {
        $text = trim((string)$value);
        if ($text === '') {
            return;
        }

        $query->where($column, 'like', '%' . $text . '%');
    }

    private function entityQuery(string $entityType, ?array $allowedOwnerUserIds = null)
    {
        $query = match ($entityType) {
            'customer' => Customer::query(),
            'product' => Product::query(),
            'purchase' => PurchaseOrder::query(),
            'sales' => SalesOrder::query(),
            default => null,
        };
        if ($query !== null) {
            TenantScopeFilter::apply($query);
            if ($entityType === 'customer') {
                DataScopeFilter::apply($query, $allowedOwnerUserIds, 'owner_user_id');
            } elseif ($entityType === 'product') {
                DataScopeFilter::apply($query, $allowedOwnerUserIds, 'created_by');
            } elseif ($entityType === 'purchase') {
                DataScopeFilter::apply($query, $allowedOwnerUserIds, 'owner_user_id');
            } elseif ($entityType === 'sales') {
                DataScopeFilter::apply($query, $allowedOwnerUserIds, 'owner_user_id');
            }
        }

        return $query;
    }

    private function tenantSql(string $alias): string
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            return '';
        }

        return sprintf(' AND %s.tenant_id = %d', $alias, $tenantId);
    }

    private function formatDateTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return trim((string)$value) !== '' ? (string)$value : RecycleRecord::nowString();
    }

    private function mapSalesRecycleRows(array $rows): array
    {
        $lookupService = new LegacyLookupService();
        $dictFields = [
            'trade_term_text' => 'TRADE_TERM',
            'currency_text' => 'CURRENCY',
            'receipt_method_text' => 'RECEIPT_METHOD',
            'loading_port_text' => 'LOADING_PORT',
            'destination_port_text' => 'DESTINATION_PORT',
            'transport_method_text' => 'TRANSPORT_MODE',
        ];
        $lookups = [];
        foreach ($dictFields as $field => $dictCode) {
            $lookups[$field] = $lookupService->resolve(
                'dict',
                array_column($rows, $field),
                ['dict_code' => $dictCode]
            );
        }

        return array_map(static function (array $row) use ($dictFields, $lookups): array {
            $row['sales_status_text'] = SalesOrder::salesStatusText((string)($row['sales_status_text'] ?? ''));
            $row['receipt_status_text'] = SalesOrder::receiptStatusText((string)($row['receipt_status_text'] ?? ''));
            foreach ($dictFields as $field => $_dictCode) {
                $value = trim((string)($row[$field] ?? ''));
                $row[$field] = $lookups[$field][$value] ?? $value;
            }

            $createdName = trim((string)($row['created_by_name'] ?? '')) ?: '管理员';
            $row['created_by_name'] = $createdName === '系统管理员' ? '管理员' : $createdName;
            $row['updated_by_name'] = $row['created_by_name'];
            $deletedName = trim((string)($row['deleted_by_name'] ?? ''));
            $deletedAt = trim((string)($row['deleted_at'] ?? ''));
            $row['deleted_by_at'] = trim($deletedName . ' ' . $deletedAt);
            unset($row['deleted_by_name'], $row['deleted_at']);
            return $row;
        }, $rows);
    }

    private function resolveSortColumn(PaginationDTO $pageQuery, array $sortMap): string
    {
        $sortBy = trim((string)($pageQuery->sortBy ?? ''));
        if ($sortBy === '') {
            return 'deleted_at';
        }

        return $sortMap[$sortBy] ?? 'deleted_at';
    }
}
