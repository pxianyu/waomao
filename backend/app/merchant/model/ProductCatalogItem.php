<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use app\merchant\support\TenantScope;

class ProductCatalogItem extends BaseModel
{
    protected $table = 'product_catalog_items';
    /** 还原目录选品时冻结的对外数据。 */
    protected $casts = ['product_snapshot' => 'array'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public static function queryByCatalog(int $catalogId): Builder
    {
        $query = static::query();
        TenantScope::apply($query);

        return $query->where('catalog_id', $catalogId)
            ->orderBy('sort')
            ->orderBy('id');
    }
}
