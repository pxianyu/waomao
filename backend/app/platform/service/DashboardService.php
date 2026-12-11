<?php

declare(strict_types=1);

namespace app\platform\service;

use app\platform\model\Tenant;
use support\Db;

/** 汇总超管平台可跨租户查看的后台经营数据。 */
final class DashboardService
{
    /** 返回全局表计数、启用租户数及最近创建的租户。 */
    public function summary(): array
    {
        return [
            'tenantCount' => Db::table('waimao_tenants')->count(),
            'activeTenantCount' => (int)Tenant::query()->whereNull('deleted_at')->where('status', 1)->count(),
            'userCount' => Db::table('users')->count(),
            'customerCount' => Db::table('customers')->count(),
            'quotationCount' => Db::table('quotations')->count(),
            'salesOrderCount' => Db::table('sales_orders')->count(),
            'purchaseOrderCount' => Db::table('purchase_orders')->count(),
            'shippingOrderCount' => Db::table('shipping_orders')->count(),
            'recentTenants' => Tenant::query()
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->limit(8)
                ->get()
                ->map(static fn (Tenant $tenant): array => [
                    'id' => (int)$tenant->id,
                    'name' => (string)$tenant->name,
                    'status' => (int)$tenant->status,
                    'packageId' => (int)($tenant->package_id ?? 0),
                    'packageExpiredAt' => (string)($tenant->package_expired_at ?? ''),
                    'createdAt' => (string)($tenant->created_at ?? ''),
                ])
                ->toArray(),
        ];
    }
}
