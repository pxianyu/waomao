<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class Receivable extends BaseModel
{
    protected $table = 'receivables';

    public static function queryScoped(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('receivables as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->where($alias . '.source_type', '<>', 'DEALER_SHIPMENT');
        }

        TenantScope::apply($query);
        return $query->where('source_type', '<>', 'DEALER_SHIPMENT');
    }
}
