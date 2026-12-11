<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class PayablePayment extends BaseModel
{
    protected $table = 'payable_payments';

    public static function queryByIds(array $ids): Builder
    {
        $query = static::query()->whereIn('id', $ids);
        TenantScope::apply($query);

        return $query;
    }

    public static function queryByPayableId(int $payableId): Builder
    {
        $query = static::query()
            ->where('payable_id', $payableId)
            ->orderBy('payment_date')
            ->orderBy('id');
        TenantScope::apply($query);

        return $query;
    }

    public static function queryPurchaseByOrderId(int $purchaseOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('payable_payments as pp')
            ->join('payables as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'pp.payable_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('p.source_type', 'PURCHASE')
            ->where('p.source_id', $purchaseOrderId)
            ->select('pp.*');
        TenantScope::apply($query, 'pp.tenant_id');

        return $query;
    }

    public static function queryLegacySalesBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('payable_payments as pp')
            ->join('payables as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'pp.payable_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('settlement_accounts as sa', function ($join) use ($tenantId): void {
                $join->on('sa.id', '=', 'pp.settlement_account_id');
                if ($tenantId > 0) {
                    $join->where('sa.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as cu', function ($join) use ($tenantId): void {
                $join->on('cu.id', '=', 'pp.created_by');
                if ($tenantId > 0) {
                    $join->where('cu.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as uu', function ($join) use ($tenantId): void {
                $join->on('uu.id', '=', 'pp.updated_by');
                if ($tenantId > 0) {
                    $join->where('uu.tenant_id', '=', $tenantId);
                }
            })
            ->where('p.source_type', 'SALES')
            ->where('p.source_id', $salesOrderId)
            ->orderByDesc('pp.payment_date')
            ->orderByDesc('pp.created_at')
            ->orderByDesc('pp.id')
            ->select([
                'pp.id',
                'pp.payee_name',
                'pp.payee_account_name',
                'pp.payee_bank_name',
                'pp.payee_account_no',
                'pp.is_paid',
                'sa.account_name as settlement_account_fallback',
                'sa.bank_name as settlement_bank_name',
                'sa.account_no as settlement_account_no',
                'sa.account_name as settlement_account_name',
                'sa.ext as settlement_ext',
                'pp.payment_date',
                'pp.amount',
                'pp.payment_type_code',
                'pp.remark',
                'pp.voucher_image',
                'cu.nickname as created_nickname',
                'cu.username as created_username',
                'pp.created_at',
                'uu.nickname as updated_nickname',
                'uu.username as updated_username',
                'pp.updated_at',
            ]);
        TenantScope::apply($query, 'pp.tenant_id');

        return $query;
    }

    public static function queryLegacyPurchaseBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('payable_payments as pp')
            ->join('payables as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'pp.payable_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->join('purchase_orders as po', function ($join) use ($tenantId): void {
                $join->on('po.id', '=', 'p.source_id');
                if ($tenantId > 0) {
                    $join->where('po.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('settlement_accounts as sa', function ($join) use ($tenantId): void {
                $join->on('sa.id', '=', 'pp.settlement_account_id');
                if ($tenantId > 0) {
                    $join->where('sa.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as cu', function ($join) use ($tenantId): void {
                $join->on('cu.id', '=', 'pp.created_by');
                if ($tenantId > 0) {
                    $join->where('cu.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as uu', function ($join) use ($tenantId): void {
                $join->on('uu.id', '=', 'pp.updated_by');
                if ($tenantId > 0) {
                    $join->where('uu.tenant_id', '=', $tenantId);
                }
            })
            ->where('p.source_type', 'PURCHASE')
            ->where('po.sales_order_id', $salesOrderId)
            ->orderByDesc('pp.payment_date')
            ->orderByDesc('pp.created_at')
            ->orderByDesc('pp.id')
            ->select([
                'pp.id',
                's.name as payee_name',
                'sa.account_name',
                'sa.bank_name',
                'sa.account_no',
                'sa.account_name as settlement_account_name',
                'sa.ext as settlement_ext',
                'pp.payment_date',
                'pp.amount',
                'pp.payment_type_code',
                'pp.remark',
                'pp.voucher_image',
                'cu.nickname as created_nickname',
                'cu.username as created_username',
                'pp.created_at',
                'uu.nickname as updated_nickname',
                'uu.username as updated_username',
                'pp.updated_at',
                'po.purchase_no',
            ]);
        TenantScope::apply($query, 'pp.tenant_id');

        return $query;
    }

    public static function querySalesByOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('payable_payments as pp')
            ->join('payables as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'pp.payable_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('p.source_type', 'SALES')
            ->where('p.source_id', $salesOrderId)
            ->select('pp.*');
        TenantScope::apply($query, 'pp.tenant_id');

        return $query;
    }

    public static function queryLegacyByPurchaseOrderId(int $purchaseOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('payable_payments as pp')
            ->join('payables as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'pp.payable_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->join('purchase_orders as po', function ($join) use ($tenantId): void {
                $join->on('po.id', '=', 'p.source_id');
                if ($tenantId > 0) {
                    $join->where('po.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('suppliers as s', function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'po.supplier_id');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('settlement_accounts as sa', function ($join) use ($tenantId): void {
                $join->on('sa.id', '=', 'pp.settlement_account_id');
                if ($tenantId > 0) {
                    $join->where('sa.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as cu', function ($join) use ($tenantId): void {
                $join->on('cu.id', '=', 'pp.created_by');
                if ($tenantId > 0) {
                    $join->where('cu.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as uu', function ($join) use ($tenantId): void {
                $join->on('uu.id', '=', 'pp.updated_by');
                if ($tenantId > 0) {
                    $join->where('uu.tenant_id', '=', $tenantId);
                }
            })
            ->where('p.source_type', 'PURCHASE')
            ->where('p.source_id', $purchaseOrderId)
            ->orderBy('pp.payment_date')
            ->orderBy('pp.id')
            ->select([
                'pp.id',
                'sa.account_name as settlement_account_name',
                'sa.bank_name',
                'sa.account_no',
                'pp.payment_date',
                'pp.amount',
                'pp.payment_type_code',
                'pp.remark',
                'pp.voucher_image',
                'cu.nickname as created_nickname',
                'cu.username as created_username',
                'pp.created_at',
                'uu.nickname as updated_nickname',
                'uu.username as updated_username',
                'pp.updated_at',
            ])
            ->selectRaw('COALESCE(NULLIF(pp.payee_account_name, ""), NULLIF(pp.payee_name, ""), s.name, "") as payee_name')
            ->selectRaw('COALESCE(NULLIF(pp.payee_bank_name, ""), s.bank_name, "") as payee_bank_name')
            ->selectRaw('COALESCE(NULLIF(pp.payee_account_no, ""), s.bank_account, "") as payee_account_no')
            ->selectRaw('COALESCE(pp.updated_at, pp.created_at) as updated_at');
        TenantScope::apply($query, 'pp.tenant_id');

        return $query;
    }
}
