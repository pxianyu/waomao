<?php

declare(strict_types=1);

namespace app\merchant\model;

use Illuminate\Database\Eloquent\Builder;
use app\model\BaseModel;
use app\merchant\support\TenantScope;

class ProductCompetitorRel extends BaseModel
{
    protected $table = 'product_competitor_rel';

    public static function queryByCompetitorIds(array $competitorIds): Builder
    {
        $query = static::query()->whereIn('competitor_id', $competitorIds);
        TenantScope::apply($query);

        return $query;
    }
}
