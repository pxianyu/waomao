<?php

declare(strict_types=1);

namespace app\merchant\model;

use Illuminate\Database\Eloquent\Builder;
use app\model\BaseModel;
use app\merchant\support\TenantScope;

class SettlementAccount extends BaseModel
{
    protected $table = 'settlement_accounts';

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('settlement_accounts as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryEnabled(): Builder
    {
        return static::queryNotDeleted()
            ->where('status', 1)
            ->orderBy('id');
    }

    public static function dealerReceiptAccounts(int $tenantId): Builder
    {
        return static::query()->where(['tenant_id' => $tenantId, 'status' => 1, 'currency_code' => 'CNY'])
            ->whereNull('deleted_at')->where('bank_name', '<>', '')->where('account_no', '<>', '');
    }
}
