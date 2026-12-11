<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

/** 商品导入读取的租户表头配置。 */
class ProductFieldConfig extends BaseModel
{
    protected $table = 'product_field_configs';

    /** 按租户配置顺序读取导入表头。 */
    public static function queryOrdered(): Builder
    {
        $query = static::query();
        TenantScope::apply($query);
        return $query->orderBy('sort')
            ->orderBy('id');
    }
}
