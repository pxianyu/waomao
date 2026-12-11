<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\repository\BaseRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use app\dealer\model\DealerPriceScheme;
use app\dealer\service\crm\DealerPricingService;
use app\dealer\service\sales\DealerQuotationService;
use app\merchant\model\ProductCatalog;
use app\merchant\model\ProductCatalogItem;
use app\merchant\model\Product;
use app\merchant\model\ProductCategory;
use app\merchant\model\Customer;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\product\ProductCatalogTemplateService;
use app\merchant\service\auth\CurrentUserContext;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\support\PublicImageUrl;
use support\Db;

class ProductCatalogRepository extends BaseRepository
{
    /** 列表未指定排序时使用的数据库列。 */
    private const string DEFAULT_SORT = 'pc.id';
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'name' => 'pc.name',
        'product_count' => 'product_count',
        'show_company_info_text' => 'pc.show_company_info',
        'remark' => 'pc.remark',
        'created_by_name' => 'pc.created_at',
        'created_at' => 'pc.created_at',
        'updated_by_name' => 'pc.updated_at',
        'updated_at' => 'pc.updated_at',
    ];

    protected function modelClass(): string
    {
        return ProductCatalog::class;
    }

    public function page(PaginationDTO $pageQuery, array $filters = []): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $channels = (new DealerQuotationService())->merchantChannels();
        $query = $this->merchantCatalogs('pc', $channels)->select([
            'pc.id', 'pc.catalog_no', 'pc.name', 'pc.valid_until', 'pc.revoked_at', 'pc.customer_id', 'pc.store_id',
        ]);
        $this->applyFilters($query, $filters);
        $status = $filters['status'] ?? '';
        $counts = $this->catalogStatusCounts($query, $tenantId, $channels);
        $this->filterCatalogStatus($query, $tenantId, $channels, $status);
        $total = $counts[$status] ?? $counts['ALL'];
        $count = Db::table('product_catalog_items')->whereColumn('catalog_id', 'pc.id')
            ->where('tenant_id', $tenantId)->selectRaw('COUNT(*)');
        $items = $query
            ->selectSub($count, 'product_count')
            ->orderBy(self::SORT_MAP[$pageQuery->sortBy ?: ''] ?? self::DEFAULT_SORT, $pageQuery->sortOrder ?: 'desc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()->each(static function (ProductCatalog $catalog): void {
                $catalog->setAttribute('status', $catalog->displayStatus());
            })
            ->toArray();

        $customers = Customer::queryNotDeleted()->whereIn('id', array_filter(array_column($items, 'customer_id')))
            ->pluck('name_zh', 'id');
        foreach ($items as &$item) {
            $item['customer_name'] = $item['customer_id'] === null ? null : $customers->get($item['customer_id']);
        }
        unset($item);
        return ['items' => $items, 'total' => $total, 'status_counts' => $counts];
    }

    public function detail(int $id): array
    {
        $catalog = $this->merchantCatalogs()->find($id);
        if ($catalog === null) {
            return [];
        }

        $productIds = ProductCatalogItem::queryByCatalog($id)->orderBy('sort')->pluck('product_id')->map(static fn ($value): int => (int)$value)->all();
        $channel = $catalog->customer_id === null ? null : $this->merchantChannel((int)$catalog->store_id, (int)$catalog->customer_id);
        $available = $this->eligibleProducts((int)$catalog->tenant_id, (int)$catalog->customer_id, $channel)
            ->whereIn('p.id', $productIds)->pluck('p.id')->all();
        return array_merge($catalog->toArray(), [
            'template_id' => $catalog->template_snapshot['id'] ?? null,
            'template_name' => $catalog->template_snapshot['name'] ?? null,
            'product_ids' => array_values(array_intersect($productIds, $available)),
            'unavailable_count' => count(array_diff($productIds, $available)),
        ]);
    }

    /** 保存预览使用同一份校验与取价，正式保存时再按当前授权生成快照。 */
    public function draft(array $payload, bool $saving = false): array
    {
        $catalog = new ProductCatalog();
        if ($payload['id'] > 0) {
            $existing = $this->merchantCatalogs()->whereKey($payload['id']);
            $catalog = ($saving ? $existing->lockForUpdate() : $existing)->first();
            if ($catalog === null) {
                throw new BusinessException('目录不存在或已删除', 404);
            }
            if ($catalog->revoked_at !== null) {
                throw new BusinessException('目录已撤销，请新建目录', 409);
            }
        }
        $channel = $payload['customer_id'] === null ? null : $this->merchantChannel($payload['store_id'], $payload['customer_id']);
        $tenantId = CurrentUserContext::tenantId();
        if ($payload['product_scope'] === 'MANUAL') {
            $productIds = $this->normalizeProductIds($payload['product_ids']);
        } else {
            $eligible = $this->eligibleProducts($tenantId, (int)$payload['customer_id'], $channel);
            if ($payload['product_scope'] === 'CATEGORY') {
                $eligible->whereIn('p.category_id', ProductCategory::descendantIds($payload['category_id'],
                    ProductCategory::queryNotDeleted()->pluck('parent_id', 'id')->all()));
            } elseif ($payload['product_scope'] === 'BRAND') {
                $eligible->where('p.brand_id', $payload['brand_id']);
            }
            $productIds = $eligible->orderByDesc('p.id')->pluck('p.id')->all();
        }
        if ($productIds === []) {
            throw new BusinessException('请选入至少一个可用于该目录的商品', 422);
        }
        $products = $this->productSnapshots($tenantId, $productIds, $payload['customer_id'], $channel);
        if (count($products) !== count($productIds)) {
            throw new BusinessException('部分商品已不可用于该目录，请重新选择', 422);
        }
        $templateId = $payload['template_id'];
        $catalog->fill([
            'name' => $payload['name'],
            'customer_id' => $payload['customer_id'],
            'store_id' => $payload['store_id'],
            'template_snapshot' => $templateId === null && $catalog->template_snapshot !== null
                ? $catalog->template_snapshot
                : (new ProductCatalogTemplateService())->select($templateId, $catalog->template_snapshot),
            'show_company_info' => $payload['show_company_info'],
            'show_price' => $payload['show_price'] ?? $catalog->show_price ?? true,
            'valid_until' => $payload['valid_until'],
            'remark' => $payload['remark'],
        ]);
        return [$catalog, array_replace(array_fill_keys($productIds, null), $products)];
    }

    /** 在一笔事务里更新目录与商品快照。 */
    public function save(array $payload, int $currentUserId): void
    {
        Db::transaction(function () use ($payload, $currentUserId): void {
            [$catalog, $products] = $this->draft($payload, true);
            $now = ProductCatalog::nowString();
            if (!$catalog->exists) {
                $catalog->fill(TenantScopeFilter::fill([
                    'catalog_no' => 'pc' . date('ymd') . random_int(10, 99),
                    'created_at' => $now,
                    'created_by' => $currentUserId,
                ]));
            }
            if ($catalog->customer_id !== null) {
                $catalog->public_share_hash = null;
            }
            $catalog->fill(['updated_by' => $currentUserId, 'updated_at' => $now])->save();
            ProductCatalogItem::queryByCatalog((int)$catalog->id)->delete();
            $rows = [];
            $sort = 0;
            foreach ($products as $productId => $product) {
                $sort += 10;
                $rows[] = [
                    'tenant_id' => $catalog->tenant_id, 'catalog_id' => $catalog->id, 'product_id' => $productId,
                    'sort' => $sort, 'product_snapshot' => json_encode($product, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
            // 大范围目录分段写入，避免一条 SQL 超出占位符限制。
            foreach (array_chunk($rows, 500) as $batch) {
                ProductCatalogItem::query()->insert($batch);
            }
        });
    }

    public function deleteByIds(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        $affected = $this->merchantCatalogs()
            ->whereIn('id', $ids)
            ->update(['deleted_at' => ProductCatalog::nowString()]);

        return $affected > 0;
    }

    /** 撤销一个目录，保留原单据以及历史预览。 */
    public function revoke(int $id): void
    {
        $catalog = $this->merchantCatalogs()->whereKey($id);
        if ((clone $catalog)->whereNull('revoked_at')->update(['revoked_at' => ProductCatalog::nowString()]) === 0
            && !$catalog->exists()) {
            throw new BusinessException('目录不存在或已删除', 404);
        }
    }

    /** 刷新普通目录的外部链接，旧链接立即失效。 */
    public function share(int $id): string
    {
        $share = bin2hex(random_bytes(32));
        $changed = ProductCatalog::queryNotDeleted()->whereKey($id)->whereNull('customer_id')->whereNull('revoked_at')
            ->where(static fn (Builder $validity) => $validity->whereNull('valid_until')->orWhere('valid_until', '>=', date('Y-m-d')))
            ->update(['public_share_hash' => hash('sha256', $share)]);
        if ($changed !== 1) {
            throw new BusinessException('只有有效的普通目录可以公开分享', 409);
        }
        return $share;
    }

    /** 选品分页使用与保存相同的可售条件。 */
    public function productPicker(PaginationDTO $page, array $filters): array
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        $name = trim((string)($filters['name'] ?? ''));
        $spec = trim((string)($filters['spec'] ?? ''));
        $attr1 = trim((string)($filters['attr1'] ?? ''));
        $categoryId = (int)($filters['category_id'] ?? 0);
        $ids = $this->normalizePickerIds($filters['ids'] ?? []);
        $codes = $this->normalizeCodes($filters['codes'] ?? '');
        $customerId = (int)($filters['customer_id'] ?? 0);
        $channel = $customerId === 0 ? null : $this->merchantChannel((int)$filters['store_id'], $customerId);
        $query = $this->eligibleProducts(CurrentUserContext::tenantId(), $customerId, $channel);
        $query->select([])
            ->leftJoin('units as u', static fn ($join) => $join->on('u.unit_code', '=', 'p.unit_code')
                ->on('u.tenant_id', '=', 'p.tenant_id')->whereNull('u.deleted_at'));
        if ($ids !== []) {
            $query->whereIn('p.id', $ids);
        }
        if ($keyword !== '') {
            $query->where(static function (Builder $builder) use ($keyword): void {
                $builder->where('p.product_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_en', 'like', '%' . $keyword . '%')
                    ->orWhere('p.name_zh', 'like', '%' . $keyword . '%');
            });
        }
        if ($name !== '') {
            $query->where(static function (Builder $builder) use ($name): void {
                $builder->where('p.name_en', 'like', '%' . $name . '%')
                    ->orWhere('p.name_zh', 'like', '%' . $name . '%');
            });
        }
        if ($spec !== '') {
            $query->where(static function (Builder $builder) use ($spec): void {
                $builder->where('p.spec_en', 'like', '%' . $spec . '%')
                    ->orWhere('p.spec_zh', 'like', '%' . $spec . '%');
            });
        }
        if ($attr1 !== '') {
            $query->where('p.attr1', 'like', '%' . $attr1 . '%');
        }
        if ($categoryId > 0) {
            $query->where('p.category_id', $categoryId);
        }
        if ($codes !== []) {
            $query->where(static function (Builder $builder) use ($codes): void {
                $builder->whereIn('p.product_no', $codes)
                    ->orWhereIn('p.sku_no', $codes);
            });
        }

        $total = (clone $query)->count();
        $items = $query
            ->orderByDesc('p.id')
            ->offset($page->offset())
            ->limit($page->limit)
            ->select([
                'p.id',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.pic',
                'u.unit_name',
                'p.spec_en',
                'p.hs_code',
                'p.attr1',
                Db::raw('0 as inventory_qty'),
            ])->get()
            ->toArray();
        return ['items' => $items, 'total' => $total];
    }

    public function catalogForPdf(int $catalogId): ?array
    {
        $catalog = $this->merchantCatalogs()->find($catalogId);
        if ($catalog === null) {
            return null;
        }
        $channel = $catalog->customer_id === null ? null : $this->merchantChannel((int)$catalog->store_id, (int)$catalog->customer_id);
        return $this->catalogDetails($catalog, $channel);
    }

    /** 当前员工只能读普通目录及自己负责的渠道、客户下的专属目录。 */
    public function merchantCatalogs(?string $alias = null, ?array $channels = null): Builder
    {
        $table = $alias ?? 'product_catalogs';
        $channels ??= (new DealerQuotationService())->merchantChannels();
        return ProductCatalog::queryNotDeleted($alias)->where(function (Builder $catalogs) use ($table, $channels): void {
            $catalogs->whereNull($table . '.customer_id');
            foreach ($channels as $channel) {
                $catalogs->orWhere(function (Builder $matching) use ($table, $channel): void {
                    $matching->where($table . '.store_id', $channel['id'])->whereIn($table . '.customer_id',
                        (new SalesStoreService())->dealerCustomers($channel['id'])->select('customers.id'));
                });
            }
        });
    }

    /** 专属目录选品和保存共用当前员工的渠道、客户约束。 */
    public function merchantChannel(int $storeId, int $customerId): array
    {
        $channel = array_column((new DealerQuotationService())->merchantChannels(), null, 'id')[$storeId] ?? null;
        if ($channel === null || !(new SalesStoreService())->dealerCustomers($storeId)->whereKey($customerId)->exists()) {
            throw new BusinessException('无权查看该渠道的经销商', 403);
        }
        return $channel;
    }

    /** 按原始类型重新检查资格，再返回保存过的展示快照。 */
    public function catalogDetails(ProductCatalog $catalog, ?array $channel): array
    {
        $tenantId = (int)$catalog->tenant_id;
        $entries = ProductCatalogItem::query()->where(['tenant_id' => $tenantId, 'catalog_id' => $catalog->id]);
        $available = $this->eligibleProducts($tenantId, (int)$catalog->customer_id, $channel)->select('p.id');
        // 专属目录有任何商品失去授权，就不再交付这份旧快照。
        if ($channel !== null && (clone $entries)->whereNotIn('product_id', clone $available)->exists()) {
            throw new BusinessException('目录商品的可售范围已变化，请重新生成目录', 409);
        }
        $items = $entries->whereIn('product_id', $available)->orderBy('sort')->orderBy('id')->get(['product_id', 'product_snapshot']);
        $missingIds = $items->whereNull('product_snapshot')->pluck('product_id')->all();
        $currentRows = $missingIds === [] || $channel !== null ? [] : $this->productSnapshots($tenantId, $missingIds);
        $products = [];
        foreach ($items as $item) {
            $product = $item->product_snapshot ?? $currentRows[$item->product_id] ?? null;
            if ($product === null) {
                continue;
            }
            if (!$catalog->show_price) {
                $product['dealer_standard_price'] = null;
                $product['quantity_tiers'] = [];
            }
            $products[] = $product;
        }
        return array_merge($catalog->toArray(), ['products' => $products, 'status' => $catalog->displayStatus()]);
    }

    /** 普通目录走公共商品规则，专属目录走客户当前可售范围。 */
    public function eligibleProducts(int $tenantId, int $customerId, ?array $channel): Builder
    {
        if ($channel === null) {
            return Product::forPublicCatalog(Product::query()->from('products as p')->where('p.tenant_id', $tenantId)
                ->whereNull('p.deleted_at'), 'p');
        }
        return (new DealerPricingService())->pricedProducts($tenantId, $customerId, $channel)->without('dealerPriceSchemes');
    }

    /** 在分页前按当前授权给专属目录计算状态，普通目录仍按单个商品过滤。 */
    public function filterCatalogStatus(Builder $catalogs, int $tenantId, array $channels, string $status): void
    {
        $today = date('Y-m-d');
        if ($status === 'REVOKED') {
            $catalogs->whereNotNull('pc.revoked_at');
            return;
        }
        if ($status === 'EXPIRED') {
            $catalogs->whereNull('pc.revoked_at')->where('pc.valid_until', '<', $today);
            return;
        }
        $pricing = new DealerPricingService();
        $lost = Db::table('product_catalog_items as entry')->where('entry.tenant_id', $tenantId)
            ->whereColumn('entry.catalog_id', 'pc.id')->whereNotNull('pc.customer_id')
            ->whereIn('pc.store_id', array_column($channels, 'id'))
            ->where(static function (QueryBuilder $query) use ($pricing, $tenantId, $channels): void {
                foreach ($channels as $channel) {
                    $eligible = $pricing->pricedProducts($tenantId, Db::raw('pc.customer_id'), $channel)
                        ->whereColumn('p.id', 'entry.product_id')->select('p.id')->toBase();
                    $query->orWhere(static fn (QueryBuilder $match) => $match->where('pc.store_id', $channel['id'])
                        ->whereNotExists($eligible));
                }
            })->selectRaw('1')->limit(1);
        if ($status === 'ACTIVE' || $status === 'ACCESS_CHANGED') {
            $catalogs->whereNull('pc.revoked_at')->where(static fn (Builder $validity) => $validity
                ->whereNull('pc.valid_until')->orWhere('pc.valid_until', '>=', $today));
            if ($status === 'ACTIVE') {
                $catalogs->whereNotExists($lost);
            } else {
                $catalogs->whereExists($lost)->selectRaw('1 as access_changed');
            }
            return;
        }
        $catalogs->selectSub($lost, 'access_changed');
    }

    /** 汇总当前搜索与权限范围内的全部状态，不受所选状态和页码影响。 */
    public function catalogStatusCounts(Builder $catalogs, int $tenantId, array $channels): array
    {
        $source = (clone $catalogs)->select(['pc.valid_until', 'pc.revoked_at']);
        $this->filterCatalogStatus($source, $tenantId, $channels, '');
        $groups = Db::query()->fromSub($source->toBase(), 'catalogs')->selectRaw(
            "CASE WHEN revoked_at IS NOT NULL THEN 'REVOKED'
                WHEN valid_until < ? THEN 'EXPIRED'
                WHEN access_changed = 1 THEN 'ACCESS_CHANGED'
                ELSE 'ACTIVE' END AS status, COUNT(*) AS total", [date('Y-m-d')]
        )->groupBy('status')->pluck('total', 'status');
        $counts = [
            'ACTIVE' => (int)$groups->get('ACTIVE'),
            'EXPIRED' => (int)$groups->get('EXPIRED'),
            'REVOKED' => (int)$groups->get('REVOKED'),
            'ACCESS_CHANGED' => (int)$groups->get('ACCESS_CHANGED'),
        ];
        return ['ALL' => array_sum($counts)] + $counts;
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        $catalogNo = trim((string)($filters['catalog_no'] ?? ''));
        $name = trim((string)($filters['name'] ?? ''));
        $remark = trim((string)($filters['remark'] ?? ''));
        if (($filters['kind'] ?? '') === 'PUBLIC') {
            $query->whereNull('pc.customer_id');
        }
        if (($filters['kind'] ?? '') === 'DEALER') {
            $query->whereNotNull('pc.customer_id');
        }
        if ($keyword !== '') {
            $query->where(static function (Builder $builder) use ($keyword): void {
                $builder->where('pc.catalog_no', 'like', '%' . $keyword . '%')
                    ->orWhere('pc.name', 'like', '%' . $keyword . '%')
                    ->orWhere('pc.remark', 'like', '%' . $keyword . '%');
            });
        }
        if ($catalogNo !== '') {
            $query->where('pc.catalog_no', 'like', '%' . $catalogNo . '%');
        }
        if ($name !== '') {
            $query->where('pc.name', 'like', '%' . $name . '%');
        }
        if ($remark !== '') {
            $query->where('pc.remark', 'like', '%' . $remark . '%');
        }
    }

    private function normalizeProductIds(mixed $raw): array
    {
        $values = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($values)) {
            return [];
        }

        $ids = array_map('intval', $values);
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
        return array_values(array_unique($ids));
    }

    private function normalizePickerIds(mixed $raw): array
    {
        if (is_array($raw)) {
            return $this->normalizeProductIds($raw);
        }
        $text = trim((string)$raw);
        if ($text === '') {
            return [];
        }
        return $this->normalizeProductIds(explode(',', $text));
    }

    private function normalizeCodes(mixed $raw): array
    {
        $text = trim((string)$raw);
        if ($text === '') {
            return [];
        }
        $parts = preg_split('/[\s,，]+/u', $text) ?: [];
        $codes = array_map(static fn (string $value): string => trim($value), $parts);
        $codes = array_values(array_filter($codes, static fn (string $value): bool => $value !== ''));
        return array_values(array_unique($codes));
    }

    /** 固定目录使用的商品资料和当日公共订货价，以商品编号索引。 */
    public function productSnapshots(int $tenantId, array $productIds, ?int $customerId = null, ?array $channel = null): array
    {
        $pricing = new DealerPricingService();
        $query = $channel === null
            ? $this->eligibleProducts($tenantId, 0, null)->select([])
            : $pricing->pricedProducts($tenantId, $customerId, $channel);
        $products = $query->whereIn('p.id', $productIds)
            ->leftJoin('product_categories as pc', static function ($join): void {
                $join->on('pc.id', '=', 'p.category_id')
                    ->on('pc.tenant_id', '=', 'p.tenant_id')
                    ->whereNull('pc.deleted_at');
            })
            ->leftJoin('units as u', static function ($join): void {
                $join->on('u.unit_code', '=', 'p.unit_code')
                    ->on('u.tenant_id', '=', 'p.tenant_id')
                    ->whereNull('u.deleted_at');
            })
            ->addSelect([
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.pic',
                'p.model',
                'p.spec_zh',
                'p.spec_en',
                'p.hs_code',
                'pc.name as category_name',
                'p.id as product_id',
                'p.unit_code',
                'p.dealer_standard_price',
                'p.dealer_tiers_enabled',
                'p.currency_code',
                'u.unit_name',
            ])->get();
        $rows = [];
        foreach ($products as $product) {
            $row = $product->getAttributes();
            if ($channel !== null) {
                $priced = $pricing->priceProduct($product);
                $row['dealer_standard_price'] = $priced['price'];
                $row['quantity_tiers'] = array_map(static fn (array $tier): array => [
                    'min_quantity' => $tier['min_quantity'], 'max_quantity' => $tier['max_quantity'], 'price' => $tier['price'],
                ], $priced['quantity_price_schedule']);
            }
            $rows[] = $row;
        }
        $enabledIds = array_column(array_filter($rows, static fn (array $row): bool => (bool)$row['dealer_tiers_enabled']), 'product_id');
        $day = date('Y-m-d');
        $rules = DealerPriceScheme::query()->where(['tenant_id' => $tenantId, 'scope' => 'STANDARD', 'target_id' => 0])
            ->whereIn('product_id', $enabledIds)->whereIn('store_id', [-1, 0])
            ->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->get()->groupBy('product_id');
        $snapshots = [];
        foreach ($rows as $row) {
            $productId = $row['product_id'];
            $schemes = $rules->get($productId)?->where('unit_code', $row['unit_code'])->toArray() ?? [];
            $fixed = ['price' => $row['dealer_standard_price'], 'price_source' => 'STANDARD'];
            $row['quantity_tiers'] ??= $schemes === [] ? [] : array_map(
                static fn (array $segment): array => array_intersect_key($segment, ['min_quantity' => true, 'max_quantity' => true, 'price' => true]),
                DealerPriceScheme::priceSchedule($fixed, $schemes)
            );
            $row['pic_url'] = PublicImageUrl::normalize((string)($row['pic'] ?? ''));
            $snapshots[$productId] = array_intersect_key($row, array_flip([
                'product_no', 'sku_no', 'name_zh', 'name_en', 'model', 'spec_zh', 'spec_en',
                'hs_code', 'category_name', 'unit_code', 'unit_name', 'currency_code',
                'dealer_standard_price', 'quantity_tiers', 'pic_url',
            ]));
        }
        return $snapshots;
    }
}
