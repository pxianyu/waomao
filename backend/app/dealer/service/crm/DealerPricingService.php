<?php

declare(strict_types=1);

namespace app\dealer\service\crm;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\Money;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use app\merchant\model\Customer;
use app\dealer\model\DealerPriceScheme;
use app\merchant\model\Product;
use app\merchant\model\ProductAttribute;
use app\merchant\model\ProductBrand;
use app\merchant\model\ProductCategory;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\support\PublicImageUrl;
use app\merchant\support\TenantScope;
use support\Db;

/** 集中维护经销商价盘、可售范围和订货取价。 */
final class DealerPricingService
{
    /** 查询当前渠道的可售目录并附上适用阶梯。 */
    public function catalog(int $tenantId, int $customerId, array $channel, PaginationDTO $page, string $keyword, int $productId, ?int $categoryId = null, int $brandId = 0, bool $includeOrderUnits = false, array $productIds = []): array
    {
        $query = $this->pricedProducts($tenantId, $customerId, $channel);
        $brands = [];
        if ($productIds !== []) {
            $query->whereIn('p.id', $productIds);
        } elseif ($productId === 0) {
            $brands = ProductBrand::forTenant($tenantId)
                ->whereIn('product_brands.id', (clone $query)->select('p.brand_id'))
                ->orderBy('name')->get(['id', 'name'])->all();
            if ($brandId > 0) {
                $query->whereIn('p.brand_id', ProductBrand::forTenant($tenantId)->whereKey($brandId)->select('id'));
            }
        }
        $categories = [];
        if ($categoryId !== null && $productId <= 0) {
            $rows = ProductCategory::query()->where('tenant_id', $tenantId)->whereNull('deleted_at')
                ->orderBy('sort')->orderBy('id')->get(['id', 'parent_id', 'name'])->keyBy('id');
            $parents = $rows->pluck('parent_id', 'id')->all();
            $visible = [];
            $sellable = (clone $query)->reorder()->select('p.category_id')->distinct()->pluck('p.category_id');
            // 即使父分类没有直接商品，也应能用它筛选可售子分类。
            foreach ($sellable as $id) {
                while (isset($parents[$id]) && !isset($visible[$id])) {
                    $visible[$id] = true;
                    $id = $parents[$id];
                }
            }
            foreach ($rows as $id => $row) {
                if (isset($visible[$id])) {
                    $categories[] = ['id' => $id, 'name' => $row->name];
                }
            }
            if ($categoryId > 0) {
                $query->whereIn('p.category_id', isset($parents[$categoryId]) ? ProductCategory::descendantIds($categoryId, $parents) : []);
            }
        }
        if ($productId > 0) {
            $query->where('p.id', $productId);
        }
        if ($keyword !== '') {
            $like = '%' . $keyword . '%';
            $query->where(static fn ($query) => $query->where('p.name_zh', 'like', $like)
                ->orWhere('p.product_no', 'like', $like)->orWhere('p.sku_no', 'like', $like)
                ->orWhere('p.spec_zh', 'like', $like)->orWhere('p.dealer_barcode', $keyword)
                ->orWhereRaw('JSON_CONTAINS(p.dealer_barcodes, JSON_QUOTE(?))', [$keyword])
                ->orWhereRaw("JSON_SEARCH(p.dealer_order_units, 'one', ?, NULL, '$[*].barcode') IS NOT NULL", [$keyword]));
        }
        $total = (clone $query)->count();
        $definitions = collect();
        if ($productId > 0) {
            $query->addSelect(['p.category_id', 'p.custom_attributes', 'p.detail_html']);
            $definitions = ProductAttribute::forTenant($tenantId)->where(['enabled' => true, 'dealer_visible' => true])->get();
        }
        $records = $query->addSelect('p.pic')->orderBy('p.id')->offset($page->offset())->limit($page->limit)
            ->get()->map(function (Product $row) use ($definitions, $productId, $includeOrderUnits): array {
                $product = $this->priceProduct($row);
                $schedule = $product['quantity_price_schedule'];
                $product = Product::dealerPriceForQuantity($product, (int)$row->dealer_min_quantity);
                unset($product['price_source'], $product['price_rule_version'], $product['price_starts_on'], $product['price_ends_on'], $product['pic'], $product['price_tier_min_quantity']);
                if ($productId > 0 || $includeOrderUnits) {
                    $orderUnits = [];
                    foreach ($row->dealer_order_units ?? [] as $unit) {
                        $option = $this->priceProduct($row, $unit['unit_code']);
                        $orderUnits[] = [
                            'unit_code' => $unit['unit_code'], 'factor' => $unit['factor'],
                            'price' => $option['price'], 'suggested_retail_price' => $option['suggested_retail_price'],
                            'quantity_tiers' => array_map(static fn (array $tier): array => [
                                'min_quantity' => $tier['min_quantity'], 'max_quantity' => $tier['max_quantity'], 'price' => $tier['price'],
                            ], $option['quantity_price_schedule']),
                        ];
                    }
                    if ($orderUnits !== []) {
                        $product['order_units'] = $orderUnits;
                    }
                }
                if ($productId > 0) {
                    $values = $row->custom_attributes ?? [];
                    $product['attributes'] = $definitions
                        ->filter(static fn (ProductAttribute $field): bool =>
                            ($field->category_id === 0 || $field->category_id === (int)$row->category_id)
                            && isset($values[$field->id]))
                        ->map(static fn (ProductAttribute $field): array => [
                            'id' => (int)$field->id, 'name' => $field->name, 'value' => $values[$field->id],
                        ])->values()->all();
                    // 商品表的原始属性值包括内部字段，只返回上面的可见属性。
                    unset($product['custom_attributes']);
                }
                return $product + [
                    'image_url' => PublicImageUrl::normalize((string)$row->pic),
                    'quantity_tiers' => array_map(static fn (array $row): array => [
                        'min_quantity' => $row['min_quantity'], 'max_quantity' => $row['max_quantity'], 'price' => $row['price'],
                    ], $schedule),
                ];
            })->all();
        return ['records' => $records, 'total' => $total, 'current' => $page->page, 'size' => $page->limit, 'brands' => $brands]
            + ($categoryId !== null ? ['categories' => $categories] : []);
    }

    /** 同时限制租户、渠道和经销商可售范围，并选择适用价格规则。 */
    public function pricedProducts(int $tenantId, int|Expression $customerId, array $channel): Builder
    {
        $storeId = (int)$channel['id'];
        $temporaryTransfer = !empty($channel['temporary_transfer']);
        $independent = $channel['mode'] === SalesStore::INDEPENDENT;
        $levelStoreId = ($independent && !$temporaryTransfer) ? $storeId : 0;
        $query = Product::applySystemHiddenFilter(Product::query()->from('products as p'), 'p')
            ->join('customers as c', 'c.tenant_id', '=', 'p.tenant_id')
            // MySQL 的关联子查询只能在 WHERE 中解析外层客户列。
            ->where('c.id', $customerId)
            ->where(['p.tenant_id' => $tenantId, 'p.status' => 1, 'c.dealer_status' => 'ACTIVE', 'c.is_public_pool' => 0])
            ->whereNull('p.deleted_at')->whereNull('c.deleted_at');
        if ($storeId > 0) {
            if ($temporaryTransfer) {
                $query->join('sales_stores as store', static function ($join) use ($storeId, $channel): void {
                    $join->on('store.tenant_id', '=', 'p.tenant_id')->where('store.id', $storeId)
                        ->where('store.enabled', 1)->where('store.mode', $channel['mode']);
                })->join('sales_store_products as assortment', static function ($join): void {
                    $join->on('assortment.tenant_id', '=', 'p.tenant_id')->on('assortment.store_id', '=', 'store.id')
                        ->on('assortment.product_id', '=', 'p.id');
                });
            } else {
                $query->join('sales_store_customers as relation', static function ($join) use ($storeId): void {
                    $join->on('relation.tenant_id', '=', 'c.tenant_id')->on('relation.customer_id', '=', 'c.id')
                        ->where('relation.store_id', $storeId);
                })->join('sales_stores as store', static function ($join) use ($channel): void {
                    $join->on('store.tenant_id', '=', 'relation.tenant_id')->on('store.id', '=', 'relation.store_id')
                        ->where('store.enabled', 1)->where('store.mode', $channel['mode']);
                })->join('sales_store_products as assortment', static function ($join): void {
                    $join->on('assortment.tenant_id', '=', 'p.tenant_id')->on('assortment.store_id', '=', 'store.id')
                        ->on('assortment.product_id', '=', 'p.id');
                });
            }
        }
        $effective = 'coalesce(cp.price, lp.price, p.dealer_standard_price)';
        $day = date('Y-m-d');
        $query->leftJoin('dealer_price_levels as level', static function ($join) use ($independent, $temporaryTransfer, $levelStoreId): void {
            $join->on('level.tenant_id', '=', 'p.tenant_id')
                ->on('level.id', '=', ($independent && !$temporaryTransfer) ? 'relation.level_id' : 'c.dealer_price_level_id')
                ->where('level.store_id', $levelStoreId)->where('level.status', 1);
        })->leftJoin('dealer_level_prices as lp', static function ($join) use ($day): void {
            $join->on('lp.tenant_id', '=', 'level.tenant_id')->on('lp.store_id', '=', 'level.store_id')
                ->on('lp.level_id', '=', 'level.id')->on('lp.product_id', '=', 'p.id')
                ->where('lp.starts_on', '<=', $day)->where('lp.ends_on', '>=', $day);
        })->leftJoin('dealer_customer_prices as cp', static function ($join) use ($storeId, $day): void {
            $join->on('cp.tenant_id', '=', 'c.tenant_id')->on('cp.customer_id', '=', 'c.id')
                ->on('cp.product_id', '=', 'p.id')->where('cp.store_id', $storeId)
                ->where('cp.starts_on', '<=', $day)->where('cp.ends_on', '>=', $day);
        })->whereRaw($effective . ' > 0')->whereRaw(<<<'SQL'
            (p.dealer_sell_scope is null or (
                case json_unquote(json_extract(p.dealer_sell_scope, '$.customer_scope'))
                    when 'ALL' then true
                    when 'LEVEL' then json_contains(json_extract(p.dealer_sell_scope, '$.target_ids'), json_array(level.id))
                    when 'CUSTOMER' then json_contains(json_extract(p.dealer_sell_scope, '$.target_ids'), json_array(c.id))
                end
                and (json_length(p.dealer_sell_scope, '$.regions') = 0
                    or json_contains(json_extract(p.dealer_sell_scope, '$.regions'), json_array(c.dealer_sales_region)))
                and (json_length(p.dealer_sell_scope, '$.store_ids') = 0
                    or json_contains(json_extract(p.dealer_sell_scope, '$.store_ids'), json_array(cast(? as unsigned))))
            ))
            SQL, [$storeId]);
        return $query->select(['p.id', 'p.product_no', 'p.sku_no', 'p.name_zh', 'p.spec_zh', 'p.unit_code', 'p.dealer_barcode', 'p.dealer_barcodes',
            'p.dealer_min_quantity', 'p.dealer_order_multiple', 'p.dealer_max_quantity', 'p.dealer_order_units'])
            ->addSelect(['p.dealer_tiers_enabled', 'c.id as dealer_customer_id', 'c.category_id as dealer_type_id', 'level.id as dealer_level_id'])
            ->selectRaw($effective . ' as price, nullif(p.suggested_retail_price, 0) as suggested_retail_price')
            ->selectRaw("case when cp.price is not null then 'CUSTOMER' when lp.price is not null then 'LEVEL' else 'STANDARD' end as price_source")
            ->selectRaw('coalesce(cp.updated_at, lp.updated_at, p.updated_at) as price_rule_version')
            ->selectRaw('coalesce(cp.starts_on, lp.starts_on) as price_starts_on, coalesce(cp.ends_on, lp.ends_on) as price_ends_on')
            ->with(['dealerPriceSchemes' => static fn ($schemes) => $schemes->where('tenant_id', $tenantId)
                ->whereIn('store_id', [-1, $storeId])->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)]);
    }

    /** 将已匹配的固定价与阶梯方案合并为订单可用价表。 */
    public function priceProduct(Product $row, ?string $unitCode = null): array
    {
        $product = $row->getAttributes();
        unset($product['dealer_tiers_enabled'], $product['dealer_customer_id'], $product['dealer_type_id'], $product['dealer_level_id'], $product['dealer_order_units'], $product['dealer_barcodes']);
        $unitCode ??= $row->unit_code;
        if ($unitCode !== $row->unit_code) {
            $units = array_column($row->dealer_order_units ?? [], null, 'unit_code');
            if (!isset($units[$unitCode])) {
                throw new BusinessException('商品的订货单位已变更，请重新选择', 409);
            }
            $unit = $units[$unitCode];
            $product['price'] = $row->price_source === 'STANDARD' ? $unit['price'] : Money::mul($row->price, $unit['factor']);
            $product['suggested_retail_price'] = $unit['suggested_retail_price'];
            $product['order_unit'] = $unitCode;
            $product['unit_factor'] = $unit['factor'];
        }
        $targets = ['STANDARD' => 0, 'TYPE' => (int)$row->dealer_type_id, 'LEVEL' => (int)$row->dealer_level_id, 'CUSTOMER' => (int)$row->dealer_customer_id];
        $schemes = $row->dealer_tiers_enabled ? $row->dealerPriceSchemes
            ->filter(static fn (DealerPriceScheme $scheme): bool => $scheme->unit_code === $unitCode
                && $targets[$scheme->scope] === (int)$scheme->target_id)->toArray() : [];
        $fixed = array_intersect_key($product, array_flip(['price', 'price_source', 'price_rule_version', 'price_starts_on', 'price_ends_on']));
        $schedule = DealerPriceScheme::priceSchedule($fixed, $schemes);
        $product['quantity_price_schedule'] = count($schedule) > 1 || isset($schedule[0]['price_tier_min_quantity']) ? $schedule : [];
        return $product;
    }

    /** 返回当前账套可选的启用等级。 */
    public function levelOptions(int $storeId = 0): array
    {
        $query = Db::table('dealer_price_levels')->where('store_id', $storeId)->where('status', 1)->orderBy('sort')->orderBy('id');
        TenantScope::apply($query);

        return $query->get(['id as value', 'name as label'])->map(static fn ($row): array => [
            'value' => (string)$row->value,
            'label' => (string)$row->label,
        ])->toArray();
    }

    /** 按账套读取等级及其状态和排序。 */
    public function levels(int $storeId = 0): array
    {
        $query = Db::table('dealer_price_levels')->where('store_id', $storeId)->orderBy('sort')->orderBy('id');
        TenantScope::apply($query);

        return $query->get(['id', 'name', 'sort', 'status'])->map(static fn ($row): array => [
            'id' => (int)$row->id,
            'name' => (string)$row->name,
            'sort' => (int)$row->sort,
            'status' => (int)$row->status,
        ])->toArray();
    }

    /** 保存厂家或独立门店的等级。 */
    public function saveLevel(int $id, int $storeId, string $name, int $sort, int $status, int $userId): int
    {
        if ($storeId < 0) {
            throw new BusinessException('门店不存在');
        }
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80 || $sort < 0) {
            throw new BusinessException('请输入有效的价格等级名称和排序');
        }

        $now = date('Y-m-d H:i:s');
        $data = ['name' => $name, 'sort' => $sort, 'status' => $status > 0 ? 1 : 0, 'updated_by' => $userId ?: null, 'updated_at' => $now];
        $duplicate = Db::table('dealer_price_levels')->where('store_id', $storeId)->where('name', $name);
        TenantScope::apply($duplicate);
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
            $query = Db::table('dealer_price_levels')->where('id', $id)->where('store_id', $storeId);
            TenantScope::apply($query);
            return Db::transaction(function () use ($query, $duplicate, $data, $id, $storeId): int {
                if (!$query->lockForUpdate()->first(['id'])) {
                    throw new BusinessException('经销商等级不存在');
                }
                if ($duplicate->exists()) {
                    throw new BusinessException('该等级名称已存在');
                }
                if ($data['status'] === 0 && $this->levelInUse($id, $storeId)) {
                    throw new BusinessException('该等级仍被经销商或阶梯价方案使用，不能停用');
                }
                $query->update($data);
                return $id;
            });
        }
        if ($duplicate->exists()) {
            throw new BusinessException('该等级名称已存在');
        }

        $data['tenant_id'] = TenantScope::currentTenantId();
        $data['store_id'] = $storeId;
        $data['created_by'] = $userId ?: null;
        $data['created_at'] = $now;
        return (int)Db::table('dealer_price_levels')->insertGetId($data);
    }

    /** 校验等级引用后删除指定账套的等级。 */
    public function deleteLevel(int $id, int $storeId): void
    {
        $prices = Db::table('dealer_level_prices')->where('level_id', $id)->where('store_id', $storeId);
        TenantScope::apply($prices);
        $query = Db::table('dealer_price_levels')->where('id', $id)->where('store_id', $storeId);
        TenantScope::apply($query);
        Db::transaction(function () use ($query, $prices, $id, $storeId): void {
            if (!$query->lockForUpdate()->first(['id'])) {
                throw new BusinessException('经销商等级不存在');
            }
            if ($this->levelInUse($id, $storeId) || $prices->exists()) {
                throw new BusinessException('该等级仍被经销商或价格使用，不能删除');
            }
            $query->delete();
        });
    }

    /** 分页查询客户专属价或等级价的生效版本。 */
    public function priceRows(PaginationDTO $page, ?SalesStore $store, int $levelId, int $customerId, string $keyword, string $day): array
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if (!$date || $date->format('Y-m-d') !== $day) {
            throw new BusinessException('请选择有效的价盘查询日期');
        }
        $storeId = (int)($store?->id ?? 0);
        $levelStoreId = $store?->accountingStoreId() ?? 0;
        if ($levelId < 0 || $customerId < 0 || (($levelId > 0) === ($customerId > 0))) {
            throw new BusinessException('请选择一个经销商等级或经销商');
        }

        $customer = null;
        if ($customerId > 0) {
            $customer = (new SalesStoreService())->dealerCustomers($storeId)->whereKey($customerId)->first(['dealer_price_level_id']);
            if ($customer === null) {
                throw new BusinessException('经销商不存在、未启用或不在服务范围', 403);
            }
        }
        if ($levelId > 0) {
            $level = Db::table('dealer_price_levels')->where('id', $levelId)->where('store_id', $levelStoreId);
            TenantScope::apply($level);
            if (!$level->exists()) {
                throw new BusinessException('经销商等级不存在');
            }
        }

        $query = Product::applySystemHiddenFilter(Product::queryNotDeleted('p')->where('p.status', 1), 'p');
        if ($store) {
            $query->join('sales_store_products as assortment', static function ($join) use ($storeId): void {
                $join->on('assortment.tenant_id', '=', 'p.tenant_id')->on('assortment.product_id', '=', 'p.id')
                    ->where('assortment.store_id', $storeId);
            });
        }
        if (trim($keyword) !== '') {
            $like = '%' . trim($keyword) . '%';
            $query->where(static function ($builder) use ($like): void {
                $builder->where('p.product_no', 'like', $like)
                    ->orWhere('p.sku_no', 'like', $like)
                    ->orWhere('p.name_zh', 'like', $like)
                    ->orWhere('p.name_en', 'like', $like);
            });
        }
        $total = (int)(clone $query)->count('p.id');
        $rows = $query->orderBy('p.product_no')->offset($page->offset())->limit($page->limit)
            ->get(['p.id', 'p.product_no', 'p.sku_no', 'p.name_zh', 'p.spec_zh', 'p.unit_code', 'p.dealer_standard_price', 'p.suggested_retail_price']);
        $prices = Db::table($customerId > 0 ? 'dealer_customer_prices' : 'dealer_level_prices')
            ->where('store_id', $customerId > 0 ? $storeId : $levelStoreId)
            ->whereIn('product_id', $rows->pluck('id')->map(static fn ($id): int => (int)$id)->all());
        TenantScope::apply($prices);
        $prices->where($customerId > 0 ? 'customer_id' : 'level_id', $customerId > 0 ? $customerId : $levelId);
        $priceMap = $prices->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)
            ->get(['id', 'product_id', 'price', 'starts_on', 'ends_on'])->keyBy('product_id');
        $levelPriceMap = [];
        $customerLevelId = $levelStoreId === 0 ? $customer?->dealer_price_level_id : Db::table('sales_store_customers')
            ->where(['tenant_id' => $store->tenant_id, 'store_id' => $storeId, 'customer_id' => $customerId])->value('level_id');
        if ($customer !== null && $customerLevelId !== null) {
            $levelPrices = Db::table('dealer_level_prices')->where('store_id', $levelStoreId)
                ->where('level_id', $customerLevelId)
                ->whereIn('product_id', $rows->pluck('id')->map(static fn ($id): int => (int)$id)->all());
            TenantScope::apply($levelPrices);
            $levelPriceMap = $levelPrices->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->pluck('price', 'product_id')->all();
        }

        return [
            'items' => $rows->map(static function ($row) use ($priceMap, $levelPriceMap, $customerId): array {
                $rule = $priceMap[$row->id] ?? null;
                $price = $rule?->price;
                $effective = self::effectivePrice(
                    (string)$row->dealer_standard_price,
                    $customerId > 0 ? ($levelPriceMap[$row->id] ?? null) : $price,
                    $customerId > 0 ? $price : null
                );
                $fallback = self::effectivePrice(
                    (string)$row->dealer_standard_price,
                    $customerId > 0 ? ($levelPriceMap[$row->id] ?? null) : null,
                    null
                );
                return [
                    'product_id' => (int)$row->id,
                    'product_no' => (string)$row->product_no,
                    'sku_no' => (string)$row->sku_no,
                    'name_zh' => (string)$row->name_zh,
                    'spec_zh' => (string)$row->spec_zh,
                    'unit_code' => (string)$row->unit_code,
                    'dealer_standard_price' => Money::format($row->dealer_standard_price),
                    'suggested_retail_price' => Money::format($row->suggested_retail_price),
                    'price' => $price === null ? '' : Money::format($price),
                    'version_id' => $rule?->id,
                    'starts_on' => $rule?->starts_on,
                    'ends_on' => $rule?->ends_on,
                    'effective_price' => $effective['price'],
                    'price_source' => $effective['source'],
                    'fallback_price' => $fallback['price'],
                    'fallback_price_source' => $fallback['source'],
                ];
            })->all(),
            'total' => $total,
        ];
    }

    /** 写入有效期价盘，符合低价审核条件时形成申请。 */
    public function savePrices(?SalesStore $store, int $levelId, int $customerId, array $items, int $userId): array
    {
        $storeId = (int)($store?->id ?? 0);
        if (($levelId > 0) === ($customerId > 0)) {
            throw new BusinessException('请选择一个经销商等级或经销商');
        }
        if ($customerId > 0) {
            if (!(new SalesStoreService())->dealerCustomers($storeId)->whereKey($customerId)->exists()) {
                throw new BusinessException('经销商不存在、未启用或不在服务范围', 403);
            }
        } else {
            $level = Db::table('dealer_price_levels')->where('id', $levelId)->where('store_id', $storeId);
            TenantScope::apply($level);
            if (!$level->exists()) {
                throw new BusinessException('经销商等级不存在');
            }
        }

        if ($items === [] || count($items) > 200) {
            throw new BusinessException('每次请提交1至200条价格');
        }
        $normalizedItems = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new BusinessException('价格明细格式错误');
            }
            $productId = (int)($item['product_id'] ?? 0);
            if ($productId <= 0 || array_key_exists($productId, $normalizedItems)) {
                throw new BusinessException('请选择有效商品，同一商品只能提交一次');
            }
            $rawPrice = $item['price'] ?? null;
            if (!is_string($rawPrice) || ($rawPrice !== '' && (
                !preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $rawPrice) || !Money::gt($rawPrice, '0')
            ))) {
                throw new BusinessException('覆盖价格必须大于零，留空表示使用上一级价格');
            }
            $key = (int)($item['version_id'] ?? 0);
            $starts = (string)($item['starts_on'] ?? '');
            $ends = (string)($item['ends_on'] ?? '');
            foreach ([$starts, $ends] as $date) {
                if ($date === '') {
                    continue;
                }
                $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$day || $day->format('Y-m-d') !== $date) {
                    throw new BusinessException('请选择有效的价格起止日期');
                }
            }
            $normalizedItems[$productId] = ['price' => $rawPrice === '' ? null : Money::format($rawPrice),
                'id' => $key, 'starts_on' => $starts, 'ends_on' => $ends];
        }
        $products = Product::applySystemHiddenFilter(Product::queryNotDeleted())
            ->whereIn('id', array_keys($normalizedItems))->where('status', 1);
        $tenantId = TenantScope::currentTenantId();
        if ($store) {
            $products->whereIn('id', Db::table('sales_store_products')->where([
                'tenant_id' => $tenantId, 'store_id' => $storeId,
            ])->select('product_id'));
        }
        $productPrices = $products->pluck('dealer_standard_price', 'id');
        if ($productPrices->count() !== count($normalizedItems)) {
            throw new BusinessException('商品不存在、已停用或不在门店商品范围');
        }
        $needsApproval = false;
        if ($store && $customerId > 0 && !CurrentUserContext::canAny([SalesStore::PAGE . '.manage_all'])) {
            foreach ($normalizedItems as $productId => $item) {
                $price = $item['price'];
                if ($price !== null && Money::cmp($price, $productPrices[$productId]) < 0) {
                    $needsApproval = true;
                    break;
                }
            }
        }

        $table = $customerId > 0 ? 'dealer_customer_prices' : 'dealer_level_prices';
        $ownerColumn = $customerId > 0 ? 'customer_id' : 'level_id';
        $scope = ['tenant_id' => $tenantId, 'store_id' => $storeId, $ownerColumn => $customerId > 0 ? $customerId : $levelId];
        $now = date('Y-m-d H:i:s');
        ksort($normalizedItems);
        return Db::transaction(static function () use ($table, $scope, $store, $storeId, $tenantId, $customerId, $levelId, $normalizedItems, $needsApproval, $userId, $now): array {
            Db::table('waimao_tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
            if ($store) {
                $latest = SalesStore::accessible()->whereKey($storeId)->where('enabled', 1)->lockForUpdate()->first();
                if (!$latest || ($customerId > 0 ? !$latest->customer_pricing_enabled : $latest->mode !== SalesStore::INDEPENDENT)) {
                    throw new BusinessException('门店价格权限已变更', 403);
                }
                $permitted = Db::table('sales_store_products')->where(['tenant_id' => $tenantId, 'store_id' => $storeId])
                    ->whereIn('product_id', array_keys($normalizedItems))->count();
                if ($permitted !== count($normalizedItems)) {
                    throw new BusinessException('门店可售商品已变更', 409);
                }
            }
            if ($customerId > 0) {
                if (!(new SalesStoreService())->dealerCustomers($storeId)->whereKey($customerId)->exists()) {
                    throw new BusinessException('经销商已退出渠道或不在授权范围', 403);
                }
            } elseif (!Db::table('dealer_price_levels')->where(['tenant_id' => $tenantId, 'store_id' => $storeId, 'id' => $levelId])
                ->lockForUpdate()->first(['id'])) {
                throw new BusinessException('经销商等级不存在', 409);
            }
            if ($needsApproval) {
                $pending = Db::table('dealer_price_approvals')->where($scope + ['status' => 'PENDING']);
                if ($pending->exists()) {
                    throw new BusinessException('该门店经销商已有待审核价盘，请先完成原申请', 409);
                }
                $proposed = [];
                foreach ($normalizedItems as $productId => $item) {
                    $proposed[] = ['product_id' => $productId, 'price' => $item['price'] ?? '',
                        'version_id' => $item['id'], 'starts_on' => $item['starts_on'], 'ends_on' => $item['ends_on']];
                }
                $approvalId = Db::table('dealer_price_approvals')->insertGetId($scope + [
                    'status' => 'PENDING', 'requested_by' => $userId, 'items' => json_encode($proposed, JSON_THROW_ON_ERROR),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                return ['saved_count' => 0, 'approval_id' => $approvalId];
            }
            $today = substr($now, 0, 10);
            $count = 0;
            foreach ($normalizedItems as $productId => $item) {
                $itemScope = $scope + ['product_id' => $productId];
                $versions = Db::table($table)->where($itemScope);
                $selected = clone $versions;
                if ($item['id'] > 0) {
                    $selected->where('id', $item['id']);
                } elseif ($item['starts_on'] !== '') {
                    $selected->where('starts_on', $item['starts_on']);
                } else {
                    $selected->where('starts_on', '<=', $today)->where('ends_on', '>=', $today);
                }
                $current = $selected->lockForUpdate()->first();
                if ($item['id'] > 0 && !$current) {
                    throw new BusinessException('价格版本已变化，请刷新价盘', 409);
                }
                if ($item['price'] === null) {
                    $count += $current ? $selected->delete() : 0;
                    continue;
                }
                $from = $item['starts_on'] !== '' ? $item['starts_on'] : ($current->starts_on ?? $today);
                $to = $item['ends_on'] !== '' ? $item['ends_on'] : ($current->ends_on ?? '9999-12-31');
                if ($from > $to || (!$current && $from < $today)) {
                    throw new BusinessException('请填写有效日期，新增规则不能追溯生效');
                }
                $overlap = (clone $versions)->where('starts_on', '<=', $to)->where('ends_on', '>=', $from);
                if ($current) {
                    $overlap->where('id', '<>', $current->id);
                }
                if ($overlap->exists()) {
                    throw new BusinessException('同一商品存在有效期重叠的价格，请先调整原版本截止日', 409);
                }
                $values = ['starts_on' => $from, 'ends_on' => $to, 'price' => $item['price'], 'updated_by' => $userId, 'updated_at' => $now];
                if ($current) {
                    $versions->where('id', $current->id)->update($values);
                } else {
                    Db::table($table)->insert($itemScope + $values + ['created_by' => $userId]);
                }
                $count++;
            }
            return ['saved_count' => $count];
        });
    }

    /** 检查是否仍有客户或商品价盘引用指定等级。 */
    private function levelInUse(int $levelId, int $storeId): bool
    {
        if (Db::table('dealer_price_schemes')->where([
            'tenant_id' => TenantScope::currentTenantId(), 'scope' => 'LEVEL', 'target_id' => $levelId,
        ])->exists() || Product::queryNotDeleted()->where('dealer_sell_scope->customer_scope', 'LEVEL')
            ->whereJsonContains('dealer_sell_scope->target_ids', $levelId)->exists()) {
            return true;
        }
        return $storeId === 0
            ? Customer::queryNotDeleted()->where('dealer_price_level_id', $levelId)->exists()
            : Db::table('sales_store_customers')->where([
                'tenant_id' => TenantScope::currentTenantId(), 'store_id' => $storeId, 'level_id' => $levelId,
            ])->exists();
    }

    /** 按经销商专属价、等级价、标准价的顺序选择固定价。 */
    public static function effectivePrice(string $standardPrice, ?string $levelPrice, ?string $customerPrice): array
    {
        if ($customerPrice !== null) {
            return ['price' => Money::format($customerPrice), 'source' => '经销商专属价'];
        }
        if ($levelPrice !== null) {
            return ['price' => Money::format($levelPrice), 'source' => '经销商等级价'];
        }

        return ['price' => Money::format($standardPrice), 'source' => '商品标准价'];
    }
}
