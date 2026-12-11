<?php

declare(strict_types=1);

namespace app\merchant\model;

use Illuminate\Database\Eloquent\Builder;
use app\model\BaseModel;
use app\merchant\support\TenantScope;

class Unit extends BaseModel
{
    protected $table = 'units';

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('units as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

}
