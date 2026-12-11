<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class CustomerContact extends BaseModel
{
    protected $table = 'customer_contacts';

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('customer_contacts as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function queryByCustomer(int $customerId, ?string $alias = null): Builder
    {
        $field = $alias !== null && $alias !== '' ? $alias . '.customer_id' : 'customer_id';
        return static::queryNotDeleted($alias)->where($field, $customerId);
    }
}
