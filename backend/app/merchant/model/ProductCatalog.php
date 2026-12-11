<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\support\TenantScope;

class ProductCatalog extends BaseModel
{
    protected $table = 'product_catalogs';
    /** 还原目录生成时冻结的版式数据。 */
    protected $casts = ['template_snapshot' => 'array', 'access_changed' => 'boolean'];
    /** 分享摘要只参与授权查询。 */
    protected $hidden = ['public_share_hash'];

    /** 撤销、到期优先于实时检查出的授权变更。 */
    public function displayStatus(): string
    {
        if ($this->revoked_at !== null) {
            return 'REVOKED';
        }
        if ($this->valid_until !== null && $this->valid_until < date('Y-m-d')) {
            return 'EXPIRED';
        }
        return $this->access_changed ? 'ACCESS_CHANGED' : 'ACTIVE';
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductCatalogItem::class, 'catalog_id');
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('product_catalogs as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

}
