<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use app\exception\BusinessException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use support\Db;

/** 商品品牌及关联的商品资料。 */
final class ProductBrand extends BaseModel
{
    protected $table = 'product_brands';

    public $timestamps = false;

    /** 品牌查询总是限定所属商户。 */
    public static function forTenant(int $tenantId): Builder
    {
        return self::query()->where('product_brands.tenant_id', $tenantId);
    }

    /** 回收站商品仍引用品牌，恢复商品时沿用原品牌。 */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'brand_id');
    }

    /** 与商品设置品牌的操作互斥，避免在引用写入过程中删除品牌。 */
    public static function deleteUnused(int $tenantId, int $id): void
    {
        Db::transaction(static function () use ($tenantId, $id): void {
            $brand = self::forTenant($tenantId)->whereKey($id)->lockForUpdate()->first();
            if ($brand === null) {
                throw new BusinessException('商品品牌不存在', 404);
            }
            if ($brand->products()->exists()) {
                throw new BusinessException('该品牌仍有关联商品，不能删除', 409);
            }
            $brand->delete();
        });
    }
}
