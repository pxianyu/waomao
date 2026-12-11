<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class ReceivablePayment extends BaseModel
{
    protected $table = 'receivable_payments';

    public static function queryByReceivableId(int $receivableId): Builder
    {
        $query = static::query()
            ->where('receivable_id', $receivableId)
            ->orderBy('payment_date')
            ->orderBy('id');
        TenantScope::apply($query);

        return $query;
    }

    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class, 'receivable_id');
    }

    public static function queryByPaymentDateRange(string $startDate, string $endDate): Builder
    {
        $query = static::query()->whereBetween('payment_date', [$startDate, $endDate]);
        TenantScope::apply($query, 'receivable_payments.tenant_id');

        return $query;
    }

    public static function queryLegacyBySalesOrderId(int $salesOrderId): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('receivable_payments as rp')
            ->join('receivables as r', function ($join) use ($tenantId): void {
                $join->on('r.id', '=', 'rp.receivable_id');
                if ($tenantId > 0) {
                    $join->where('r.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('settlement_accounts as sa', function ($join) use ($tenantId): void {
                $join->on('sa.id', '=', 'rp.settlement_account_id');
                if ($tenantId > 0) {
                    $join->where('sa.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as cu', function ($join) use ($tenantId): void {
                $join->on('cu.id', '=', 'rp.created_by');
                if ($tenantId > 0) {
                    $join->where('cu.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as uu', function ($join) use ($tenantId): void {
                $join->on('uu.id', '=', 'rp.updated_by');
                if ($tenantId > 0) {
                    $join->where('uu.tenant_id', '=', $tenantId);
                }
            })
            ->where('r.source_type', 'SALES')
            ->where('r.source_id', $salesOrderId)
            ->orderBy('rp.payment_date')
            ->orderBy('rp.id')
            ->select([
                'rp.id',
                'rp.settlement_account_id',
                'sa.account_name as settlement_account_name',
                'sa.ext as settlement_ext',
                'rp.payment_date',
                'rp.amount',
                'rp.exchange_rate',
                'rp.receipt_type_code',
                'rp.remark',
                'rp.voucher_image',
                'cu.nickname as created_nickname',
                'cu.username as created_username',
                'rp.created_at',
                'uu.nickname as updated_nickname',
                'uu.username as updated_username',
                'rp.updated_at',
            ])
            ->selectRaw('COALESCE(rp.updated_at, rp.created_at) as updated_at');
        TenantScope::apply($query, 'rp.tenant_id');

        return $query;
    }
}
