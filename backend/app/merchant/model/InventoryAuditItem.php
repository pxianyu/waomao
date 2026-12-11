<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class InventoryAuditItem extends BaseModel
{
    protected $table = 'inventory_audit_items';

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public static function queryDetail(int $auditId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('inventory_audit_items as iai')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'iai.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('product_categories as pc', function ($join) use ($tenantId): void {
                $join->on('pc.id', '=', 'p.category_id');
                if ($tenantId > 0) {
                    $join->where('pc.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'p.unit_code');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->where('iai.inventory_audit_id', $auditId);
        TenantScope::apply($query, 'iai.tenant_id');

        return $query
            ->select([
                'iai.id',
                'iai.inventory_audit_id',
                'iai.product_id',
                'iai.system_qty',
                'iai.actual_qty',
                'iai.diff_qty',
                'iai.remark',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.pic',
                'pc.name as category_name',
                'u.unit_name',
            ]);
    }
}
