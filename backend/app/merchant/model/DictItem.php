<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class DictItem extends BaseModel
{
    protected $table = 'dict_items';

    public static function queryScoped(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('dict_items as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query;
        }

        TenantScope::apply($query);
        return $query;
    }

    public static function queryActive(?string $alias = null): Builder
    {
        $statusColumn = $alias !== null && $alias !== '' ? $alias . '.status' : 'status';
        return static::queryScoped($alias)->where($statusColumn, 1);
    }
}
