<?php

declare(strict_types=1);

namespace app\merchant\support;

use app\exception\BusinessException;
use Illuminate\Database\Eloquent\Model;
use app\merchant\service\auth\CurrentUserContext;

/** 将商户业务查询和新建记录限定在经过认证的租户。 */
final class TenantScope
{
    /** 商户业务表统一的租户隔离列。 */
    private const string TENANT_COLUMN = 'tenant_id';

    /** 使用商户租户隔离约束的业务表清单。 */
    private const array TENANT_TABLES = [
        'users',
        'roles',
        'user_roles',
        'role_permissions',
        'waimao_user_tokens',
        'dict_types',
        'dict_items',
        'customers',
        'customer_categories',
        'customer_contacts',
        'customer_follow_logs',
        'customer_reminders',
        'products',
        'product_categories',
        'units',
        'suppliers',
        'competitors',
        'product_supplier_rel',
        'product_competitor_rel',
        'product_catalogs',
        'product_catalog_items',
        'product_field_configs',
        'quotations',
        'quotation_items',
        'sample_orders',
        'sample_order_items',
        'sales_orders',
        'sales_order_items',
        'sales_order_follow_logs',
        'purchase_orders',
        'purchase_order_items',
        'purchase_order_follow_logs',
        'shipping_orders',
        'shipping_order_items',
        'warehouses',
        'inventory_in_orders',
        'inventory_in_items',
        'inventory_out_orders',
        'inventory_out_items',
        'inventory_audits',
        'inventory_audit_items',
        'stock_ledgers',
        'receivables',
        'receivable_payments',
        'payables',
        'payable_payments',
        'commission_records',
        'order_profit_snapshots',
        'report_export_tasks',
        'recycle_records',
        'doc_templates',
        'service_providers',
        'settlement_accounts',
        'departments',
        'system_settings',
        'legacy_field_configs',
        'notes',
        'work_tasks',
        'product_commission_rules',
        'dealer_price_levels',
        'dealer_level_prices',
        'dealer_customer_prices',
        'sales_stores',
    ];

    /** 判断商户模型是否映射到租户隔离表。 */
    public static function shouldApplyToModel(Model $model): bool
    {
        return str_starts_with($model::class, 'app\\merchant\\model\\')
            && self::isTenantTable((string)$model->getTable());
    }

    /** 以可信上下文为新模型补齐租户编号，缺少可信归属时报错。 */
    public static function fillTenant(Model $model): void
    {
        if (!self::shouldApplyToModel($model)) {
            return;
        }

        $tenantId = self::currentTenantId();
        if ($tenantId > 0) {
            $model->setAttribute(self::TENANT_COLUMN, $tenantId);
            return;
        }

        if ((int)($model->getAttribute(self::TENANT_COLUMN) ?? 0) <= 0) {
            throw new BusinessException('租户上下文缺失');
        }
    }

    /** 为查询追加当前租户约束，缺少租户时报错。 */
    public static function apply($query, string $column = self::TENANT_COLUMN): void
    {
        $tenantId = self::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('租户上下文缺失');
        }

        $query->where($column, $tenantId);
    }

    /** 从商户会话读取当前业务租户。 */
    public static function currentTenantId(): int
    {
        return CurrentUserContext::tenantId();
    }

    /**
     * @return array<int, string>
     */
    public static function tenantTables(): array
    {
        return self::TENANT_TABLES;
    }

    /** 为可复用的查询与表结构定义提供租户隔离列名。 */
    public static function column(): string
    {
        return self::TENANT_COLUMN;
    }

    /** 按应用表名识别是否需要租户约束。 */
    private static function isTenantTable(string $table): bool
    {
        $table = trim($table);
        if ($table === '') {
            return false;
        }

        return in_array($table, self::TENANT_TABLES, true);
    }
}
