<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\dealer\model\DealerPriceScheme;

use app\model\BaseModel;
use app\exception\BusinessException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use app\merchant\support\TenantScope;

/** 商品主档及其订货数量、价格方案和公开目录可见性。 */
class Product extends BaseModel
{
    /** 隐藏只用于内部账务演练的历史商品标记。 */
    public const string SYSTEM_HIDDEN_PRODUCT_REMARK = 'procurement parity hidden product';

    protected $table = 'products';

    protected $casts = ['dealer_tiers_enabled' => 'boolean', 'dealer_sell_scope' => 'array', 'custom_attributes' => 'array', 'dealer_order_units' => 'array', 'dealer_barcodes' => 'array'];

    /** 规范并去重商品的辅助条码列表（排除主条码）。 */
    public static function normalizeBarcodes(mixed $raw, string $primary = ''): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $items = is_string($raw) ? preg_split('/[\r\n,，;；]+/u', $raw) : (is_array($raw) ? $raw : null);
        if (!is_array($items)) {
            throw new BusinessException('辅助条码格式无效');
        }
        $primaryKey = mb_strtolower(trim($primary));
        $seen = [];
        $barcodes = [];
        foreach ($items as $item) {
            if (!is_scalar($item)) {
                throw new BusinessException('辅助条码格式无效');
            }
            $code = trim((string)$item);
            if ($code === '') {
                continue;
            }
            if (mb_strlen($code) > 64) {
                throw new BusinessException('单个订货条码最多 64 个字符');
            }
            $key = mb_strtolower($code);
            if ($key === $primaryKey || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $barcodes[] = $code;
            if (count($barcodes) > 20) {
                throw new BusinessException('单个规格最多维护 20 个辅助条码');
            }
        }
        return $barcodes;
    }

    /** 校验成交数量是否满足该商品的起订量、限购和订货倍数。 */
    public static function assertDealerQuantity(array $product, int $quantity): void
    {
        $min = (int)$product['dealer_min_quantity'];
        $multiple = (int)($product['dealer_order_multiple'] ?? 1);
        $max = $product['dealer_max_quantity'] ?? null;
        if ($quantity < $min) {
            throw new BusinessException(sprintf('%s 至少订购 %d %s', $product['name_zh'], $min, $product['unit_code']));
        }
        if ($max !== null && $quantity > $max) {
            throw new BusinessException(sprintf('%s 最多订购 %d %s', $product['name_zh'], $max, $product['unit_code']));
        }
        if ($quantity % $multiple !== 0) {
            throw new BusinessException(sprintf('%s 的订货数量须为 %d 的倍数', $product['name_zh'], $multiple));
        }
    }

    /** 关联此商品的订货阶梯价格方案。 */
    public function dealerPriceSchemes(): HasMany
    {
        return $this->hasMany(DealerPriceScheme::class);
    }

    /** 限制公开图册仅返回允许公开且有标准价的启用商品。 */
    public static function forPublicCatalog(Builder $query, string $table): Builder
    {
        return self::applySystemHiddenFilter($query, $table)->where($table . '.status', 1)->where($table . '.dealer_standard_price', '>', 0)
            ->where(static fn (Builder $products) => $products->whereNull($table . '.dealer_sell_scope')
                ->orWhere($table . '.dealer_sell_scope->public_catalog', true));
    }

    /** 使用实际订货数量选价，按交易场景保留原阶梯报价表。 */
    public static function dealerPriceForQuantity(array $product, int $quantity, bool $freezeSchedule = false): array
    {
        $schedule = $product['quantity_price_schedule'] ?? [];
        foreach (array_reverse($schedule) as $tier) {
            if ($tier['min_quantity'] > $quantity) {
                continue;
            }
            unset($product['price_tier_min_quantity'], $tier['min_quantity'], $tier['max_quantity']);
            $product = array_replace($product, $tier);
            break;
        }
        if (!$freezeSchedule) {
            unset($product['quantity_price_schedule']);
        }
        return $product;
    }

    /** 关联商品主档的分类。 */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** 关联引用此主档的销售明细。 */
    public function salesItems(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class, 'product_id');
    }

    /** 关联引用此主档的采购明细。 */
    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'product_id');
    }

    /** 关联针对该商品配置的员工提成规则。 */
    public function commissionRules(): HasMany
    {
        return $this->hasMany(ProductCommissionRule::class, 'product_id');
    }

    /** 关联供应商可供应该商品的记录。 */
    public function supplierRels(): HasMany
    {
        return $this->hasMany(ProductSupplierRel::class, 'product_id');
    }

    /** 限定当前租户未删除的商品，支持联表别名。 */
    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('products as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    /** 为提成配置列表读取商品及已配置规则数。 */
    public static function queryWithRuleCount(): Builder
    {
        return static::queryNotDeleted()->withCount('commissionRules');
    }

    /** 为商户商品列表装载分类及供应商相关字段。 */
    public static function queryListBase(): Builder
    {
        return static::applySystemHiddenFilter(
            static::applyListJoins(static::queryNotDeleted('p'), true)
                ->leftJoin('product_brands as pb', static function ($join): void {
                    $join->on('pb.id', '=', 'p.brand_id')->on('pb.tenant_id', '=', 'p.tenant_id');
                }),
            'p'
        );
    }

    /** 为回收站查询提供同租户商品及展示关联。 */
    public static function queryRecycleBase(): Builder
    {
        $query = static::query()->from('products as p');
        TenantScope::apply($query, 'p.tenant_id');

        return static::applySystemHiddenFilter(static::applyListJoins($query, false), 'p');
    }

    /** 为列表和回收站追加分类与供应商关联。 */
    private static function applyListJoins(Builder $query, bool $withSuppliers): Builder
    {
        $tenantId = TenantScope::currentTenantId();

        $query
            ->leftJoin('product_categories as pc', static function ($join) use ($tenantId): void {
                $join->on('pc.id', '=', 'p.category_id')
                    ->whereNull('pc.deleted_at');
                if ($tenantId > 0) {
                    $join->where('pc.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', static function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'p.unit_code')
                    ->whereNull('u.deleted_at');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            });

        if ($withSuppliers) {
            $query->leftJoin('product_supplier_rel as psr', static function ($join) use ($tenantId): void {
                $join->on('psr.product_id', '=', 'p.id');
                if ($tenantId > 0) {
                    $join->where('psr.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('suppliers as s', static function ($join) use ($tenantId): void {
                $join->on('s.id', '=', 'psr.supplier_id')
                    ->whereNull('s.deleted_at');
                if ($tenantId > 0) {
                    $join->where('s.tenant_id', '=', $tenantId);
                }
            });
        }

        return $query
            ->leftJoin('users as created_user', static function ($join) use ($tenantId): void {
                $join->on('created_user.id', '=', 'p.created_by');
                if ($tenantId > 0) {
                    $join->where('created_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as updated_user', static function ($join) use ($tenantId): void {
                $join->on('updated_user.id', '=', 'p.updated_by');
                if ($tenantId > 0) {
                    $join->where('updated_user.tenant_id', '=', $tenantId);
                }
            });
    }

    /** 提供仓库盘点可选择的当前租户商品。 */
    public static function queryAuditPickerBase(): Builder
    {
        $tenantId = TenantScope::currentTenantId();

        return static::queryNotDeleted('p')
            ->leftJoin('product_categories as pc', static function ($join) use ($tenantId): void {
                $join->on('pc.id', '=', 'p.category_id')
                    ->whereNull('pc.deleted_at');
                if ($tenantId > 0) {
                    $join->where('pc.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', static function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'p.unit_code')
                    ->whereNull('u.deleted_at');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as updated_user', static function ($join) use ($tenantId): void {
                $join->on('updated_user.id', '=', 'p.updated_by');
                if ($tenantId > 0) {
                    $join->where('updated_user.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as created_user', static function ($join) use ($tenantId): void {
                $join->on('created_user.id', '=', 'p.created_by');
                if ($tenantId > 0) {
                    $join->where('created_user.tenant_id', '=', $tenantId);
                }
            });
    }

    /** 从面向员工或经销商的目录中排除内部商品。 */
    public static function applySystemHiddenFilter(Builder $query, string $alias = ''): Builder
    {
        $column = $alias !== '' ? $alias . '.remark' : 'remark';

        return $query->where(static function (Builder $builder) use ($column): void {
            $builder->whereNull($column)
                ->orWhere($column, '<>', self::SYSTEM_HIDDEN_PRODUCT_REMARK);
        });
    }

    /** 解析商品图片的展示地址。 */
    public function getPicUrlAttribute(): string
    {
        $raw = trim((string)($this->attributes['pic'] ?? ''));
        if ($raw === '') {
            return '';
        }
        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }
        return '/' . ltrim($raw, '/');
    }
}
