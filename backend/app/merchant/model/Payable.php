<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class Payable extends BaseModel
{
    protected $table = 'payables';

    public static function queryScoped(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('payables as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query;
        }

        TenantScope::apply($query);
        return $query;
    }

    public static function queryPurchaseBySourceId(int $purchaseOrderId): Builder
    {
        $query = static::query()
            ->where('source_type', 'PURCHASE')
            ->where('source_id', $purchaseOrderId);
        TenantScope::apply($query);

        return $query;
    }

    public static function querySalesChargeBySalesOrderId(int $salesOrderId): Builder
    {
        $query = static::query()
            ->from('payables as p')
            ->where('p.source_type', 'SALES')
            ->where('p.source_id', $salesOrderId)
            ->orderByDesc('p.id')
            ->select([
                'p.id',
                'p.payable_no',
                'p.status',
                'p.currency_code',
                'p.total_amount',
                'p.paid_amount',
                'p.updated_at',
            ]);
        TenantScope::apply($query, 'p.tenant_id');

        return $query;
    }

    public static function queryPurchaseChargeBySalesOrderId(int $salesOrderId): Builder
    {
        $query = static::query()
            ->from('payables as p')
            ->join('purchase_orders as po', 'po.id', '=', 'p.source_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->where('p.source_type', 'PURCHASE')
            ->where('po.sales_order_id', $salesOrderId)
            ->whereNull('po.deleted_at')
            ->orderByDesc('p.id')
            ->select([
                'p.id',
                'p.payable_no',
                'p.status',
                'p.currency_code',
                'p.total_amount',
                'p.paid_amount',
                'p.updated_at',
                'po.purchase_no as source_no',
                's.name as supplier_name',
            ]);
        TenantScope::apply($query, 'p.tenant_id');

        return $query;
    }
}
