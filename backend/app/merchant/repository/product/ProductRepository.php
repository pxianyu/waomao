<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\repository\BaseRepository;
use app\merchant\model\Product;
use app\merchant\model\ProductCategory;
use app\merchant\model\StockLedger;
use app\merchant\repository\support\DataScopeFilter;
use app\merchant\repository\support\LegacySortSql;
use app\merchant\support\PublicImageUrl;
use app\merchant\support\TenantScope;
use support\Db;

/** 维护商品列表、选中商品导出和复制所用的查询。 */
class ProductRepository extends BaseRepository
{
    /** 列表允许使用的排序键及对应数据库列。 */
    private const array SORT_COLUMN_MAP = [
        'id' => 'p.id',
        'product_no' => 'p.product_no',
        'sku_no' => 'p.sku_no',
        'name_zh' => 'p.name_zh',
        'name_en' => 'p.name_en',
        'category_name' => 'pc.name',
        'unit_name' => 'u.unit_name',
        'updated_by_name' => 'updated_user.nickname',
        'updated_at' => 'p.updated_at',
    ];
    /** 当前查询选取的数据库列和输出别名。 */
    private const array LIST_SELECT_COLUMNS = [
        'p.id',
        'p.product_no',
        'p.sku_no',
        'p.name_zh',
        'p.status',
        'p.name_en',
        'p.pic',
        'p.folder_path',
        'p.category_id',
        'pc.name as category_name',
        'pb.name as brand_name',
        'p.unit_code',
        'u.unit_name',
        'p.spec_zh',
        'p.spec_en',
        'p.hs_code',
        'p.purchase_price',
        'p.sales_price',
        'p.dealer_standard_price',
        'p.suggested_retail_price',
        'p.dealer_barcode',
        'p.dealer_min_quantity',
        'p.attr1',
        'p.attr2',
        'p.attr3',
        'p.attr4',
        'p.attr5',
        'p.attr6',
        'p.attr7',
        'p.attr8',
        'p.attr9',
        'p.attr10',
        'p.package_unit',
        'p.inner_qty',
        'p.length_cm',
        'p.width_cm',
        'p.height_cm',
        'p.volume_m3',
        'p.gross_weight',
        'p.net_weight',
        'p.created_by',
        'created_user.nickname as created_nickname',
        'created_user.username as created_username',
        'p.created_at',
        'p.updated_by',
        'updated_user.nickname as updated_nickname',
        'updated_user.username as updated_username',
        'p.updated_at',
    ];
    /** 当前聚合查询使用的业务分组字段。 */
    private const array LIST_GROUP_COLUMNS = [
        'p.id',
        'p.product_no',
        'p.sku_no',
        'p.name_zh',
        'p.status',
        'p.name_en',
        'p.pic',
        'p.folder_path',
        'p.category_id',
        'pc.name',
        'pb.name',
        'p.unit_code',
        'u.unit_name',
        'p.spec_zh',
        'p.spec_en',
        'p.hs_code',
        'p.purchase_price',
        'p.sales_price',
        'p.dealer_standard_price',
        'p.suggested_retail_price',
        'p.dealer_barcode',
        'p.dealer_min_quantity',
        'p.attr1',
        'p.attr2',
        'p.attr3',
        'p.attr4',
        'p.attr5',
        'p.attr6',
        'p.attr7',
        'p.attr8',
        'p.attr9',
        'p.attr10',
        'p.package_unit',
        'p.inner_qty',
        'p.length_cm',
        'p.width_cm',
        'p.height_cm',
        'p.volume_m3',
        'p.gross_weight',
        'p.net_weight',
        'p.created_by',
        'created_user.nickname',
        'created_user.username',
        'p.created_at',
        'p.updated_by',
        'updated_user.nickname',
        'updated_user.username',
        'p.updated_at',
    ];

    protected function modelClass(): string
    {
        return Product::class;
    }

    public function page(
        PaginationDTO $pageQuery,
        array $filters = [],
        ?array $allowedUserIds = null,
        string $view = 'spu'
    ): array
    {
        if ($view === 'spu') {
            $matching = Product::queryListBase();
            DataScopeFilter::apply($matching, $allowedUserIds, 'p.created_by');
            $this->applyFilters($matching, $filters);
            $matching->selectRaw('COALESCE(p.variant_parent_id, p.id)')->distinct();

            $query = Product::queryListBase()->where(static function ($products): void {
                $products->whereNull('p.variant_parent_id')->orWhereColumn('p.variant_parent_id', 'p.id');
            });
            DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
            $query->whereIn('p.id', $matching);
            $total = (int)(clone $query)->distinct('p.id')->count('p.id');

            $tenantId = TenantScope::currentTenantId();
            $stock = Db::table('stock_ledgers as sl')->where('sl.tenant_id', $tenantId)
                ->whereIn('sl.warehouse_id', Db::table('warehouses')->where(['tenant_id' => $tenantId, 'status' => 1])
                    ->whereNull('deleted_at')->select('id'))
                ->groupBy('sl.product_id')->select('sl.product_id')
                ->selectRaw(StockLedger::stockQtyExpression() . ' as quantity');
            $variantStock = Db::table('products as stock_sku')
                ->leftJoinSub($stock, 'sku_stock', static function ($join): void {
                    $join->on('sku_stock.product_id', '=', 'stock_sku.id');
                })
                ->where('stock_sku.tenant_id', $tenantId)
                ->whereNull('stock_sku.deleted_at')
                ->where(static fn ($products) => $products->whereNull('stock_sku.remark')
                    ->orWhere('stock_sku.remark', '<>', Product::SYSTEM_HIDDEN_PRODUCT_REMARK))
                ->when($allowedUserIds !== null, static fn ($products) => $products->whereIn('stock_sku.created_by', $allowedUserIds))
                ->groupByRaw('COALESCE(stock_sku.variant_parent_id, stock_sku.id)')
                ->selectRaw('COALESCE(stock_sku.variant_parent_id, stock_sku.id) as product_id')
                ->selectRaw('COALESCE(SUM(sku_stock.quantity), 0) as quantity');
            $query->leftJoin('products as sku', static function ($join) use ($allowedUserIds): void {
                $join->on('sku.tenant_id', '=', 'p.tenant_id')
                    ->whereNull('sku.deleted_at')
                    ->where(static fn ($products) => $products->whereNull('sku.remark')
                        ->orWhere('sku.remark', '<>', Product::SYSTEM_HIDDEN_PRODUCT_REMARK))
                    ->where(static fn ($products) => $products->whereColumn('sku.id', 'p.id')
                        ->orWhereColumn('sku.variant_parent_id', 'p.id'));
                if ($allowedUserIds !== null) {
                    $join->whereIn('sku.created_by', $allowedUserIds);
                }
            })->leftJoinSub($variantStock, 'variant_stock', static function ($join): void {
                $join->on('variant_stock.product_id', '=', 'p.id');
            });

            $sortKey = trim((string)$pageQuery->sortBy);
            $sortColumn = $sortKey === '' ? $this->defaultSortSql() : (self::SORT_COLUMN_MAP[$sortKey] ?? 'p.id');
            $rows = $query
                ->groupBy(self::LIST_GROUP_COLUMNS)
                ->when(
                    $this->isRawSortExpression($sortColumn),
                    static fn ($builder) => $builder->orderByRaw($sortColumn . ' ' . $pageQuery->sortOrder),
                    static fn ($builder) => $builder->orderBy($sortColumn, $pageQuery->sortOrder)
                )
                ->offset($pageQuery->offset())
                ->limit($pageQuery->limit)
                ->select(self::LIST_SELECT_COLUMNS)
                ->selectRaw('COUNT(DISTINCT psr.supplier_id) as supplier_count')
                ->selectRaw("GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ',') as supplier_names")
                ->selectRaw('COUNT(DISTINCT sku.id) as variant_count')
                ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(sku.spec_zh, '') ORDER BY sku.id SEPARATOR ' / ') as variant_specs")
                ->selectRaw('MIN(sku.dealer_standard_price) as min_dealer_standard_price')
                ->selectRaw('MAX(sku.dealer_standard_price) as max_dealer_standard_price')
                ->selectRaw('MIN(sku.status) as min_variant_status')
                ->selectRaw('MAX(sku.status) as max_variant_status')
                ->selectRaw('COALESCE(MAX(variant_stock.quantity), 0) as factory_stock')
                ->get()
                ->toArray();

            $items = $this->mapRows($rows);
            foreach ($rows as $index => $row) {
                $items[$index]['variant_count'] = (int)$row['variant_count'];
                $items[$index]['variant_specs'] = (string)($row['variant_specs'] ?? '');
                $items[$index]['min_dealer_standard_price'] = (string)$row['min_dealer_standard_price'];
                $items[$index]['max_dealer_standard_price'] = (string)$row['max_dealer_standard_price'];
                $items[$index]['variant_status'] = (int)$row['min_variant_status'] === (int)$row['max_variant_status']
                    ? (int)$row['max_variant_status'] : 2;
                $items[$index]['factory_stock'] = (string)$row['factory_stock'];
            }

            return ['items' => $items, 'total' => $total];
        }

        $query = Product::queryListBase();
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
        $this->applyFilters($query, $filters);

        $total = (int)(clone $query)->distinct('p.id')->count('p.id');
        $sortKey = trim((string)$pageQuery->sortBy);
        $sortColumn = $sortKey === '' ? $this->defaultSortSql() : (self::SORT_COLUMN_MAP[$sortKey] ?? 'p.id');
        $items = $query
            ->groupBy(self::LIST_GROUP_COLUMNS)
            ->when(
                $this->isRawSortExpression($sortColumn),
                static fn ($builder) => $builder->orderByRaw($sortColumn . ' ' . $pageQuery->sortOrder),
                static fn ($builder) => $builder->orderBy($sortColumn, $pageQuery->sortOrder)
            )
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->select(self::LIST_SELECT_COLUMNS)
            ->selectRaw('COUNT(DISTINCT psr.supplier_id) as supplier_count')
            ->selectRaw("GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ',') as supplier_names")
            ->get()
            ->toArray();

        return ['items' => $this->mapRows($items), 'total' => $total];
    }

    /** 返回当前岗位可见的商品及 SKU 数量统计。 */
    public function summary(?array $allowedUserIds): array
    {
        $query = Product::applySystemHiddenFilter(Product::queryNotDeleted());
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');

        return [
            'spu_count' => (int)(clone $query)->where(static function ($products): void {
                $products->whereNull('variant_parent_id')->orWhereColumn('variant_parent_id', 'id');
            })->count(),
            'sku_count' => (int)(clone $query)->count(),
            'on_sale_count' => (int)(clone $query)->where('status', 1)->count(),
            'tier_price_count' => (int)(clone $query)->where('dealer_tiers_enabled', true)->count(),
        ];
    }

    public function exportRows(array $filters = [], ?PaginationDTO $pageQuery = null, ?array $allowedUserIds = null): array
    {
        $query = Product::queryListBase();
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
        $this->applyFilters($query, $filters);

        if ($pageQuery !== null) {
            $query->offset($pageQuery->offset())->limit($pageQuery->limit);
        }

        $items = $query
            ->groupBy(self::LIST_GROUP_COLUMNS)
            ->orderBy('p.id')
            ->select(self::LIST_SELECT_COLUMNS)
            ->selectRaw('COUNT(DISTINCT psr.supplier_id) as supplier_count')
            ->selectRaw("GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ',') as supplier_names")
            ->get()
            ->toArray();

        return $this->mapRows($items);
    }

    public function byIds(array $ids, ?array $allowedUserIds = null): array
    {
        $query = Product::queryListBase();
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');

        $items = $query
            ->whereIn('p.id', $ids)
            ->groupBy(self::LIST_GROUP_COLUMNS)
            ->orderBy('p.id')
            ->select(self::LIST_SELECT_COLUMNS)
            ->selectRaw('COUNT(DISTINCT psr.supplier_id) as supplier_count')
            ->selectRaw("GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ',') as supplier_names")
            ->get()
            ->toArray();

        return $this->mapRows($items);
    }

    /** 复制商品主档，使用独立商品编号。 */
    public function copyById(int $id, int $currentUserId = 0, ?array $allowedUserIds = null): Product
    {
        $query = $this->query();
        DataScopeFilter::apply($query, $allowedUserIds, 'created_by');
        $source = $query->find($id);
        if (!$source instanceof Product) {
            throw new BusinessException('产品不存在');
        }
        $payload = $source->toArray();
        unset($payload['id'], $payload['variant_parent_id']);
        $payload['sku_no'] = null;
        $payload['dealer_barcode'] = '';
        $payload['product_no'] = $payload['product_no'] . '_COPY_' . date('His');
        $payload['name_zh'] = trim((string)($payload['name_zh'] ?? '')) . '（复制）';
        $now = Product::nowString();
        $payload['created_at'] = $now;
        $payload['updated_at'] = $now;
        if ($currentUserId > 0) {
            $payload['created_by'] = $currentUserId;
            $payload['updated_by'] = $currentUserId;
        }
        return $this->create($payload);
    }

    private function applyFilters($query, array $filters): void
    {
        if (in_array($filters['status'] ?? '', ['0', '1'], true)) {
            $query->where('p.status', (int)$filters['status']);
        }
        $keyword = trim((string)($filters['keyword'] ?? $filters['bianhao'] ?? ''));
        if ($keyword !== '') {
            $this->applyKeywordFilter($query, $keyword);
        }
        $productNo = trim((string)($filters['product_no'] ?? ''));
        if ($productNo !== '') {
            $query->where('p.product_no', 'like', '%' . $productNo . '%');
        }
        $sku = trim((string)($filters['sku_no'] ?? $filters['bh'] ?? $filters['huohao'] ?? ''));
        if ($sku !== '') {
            $query->where('p.sku_no', 'like', '%' . $sku . '%');
        }
        $name = trim((string)($filters['name_zh'] ?? $filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('p.name_zh', 'like', '%' . $name . '%');
        }
        $nameEn = trim((string)($filters['name_en'] ?? ''));
        if ($nameEn !== '') {
            $query->where('p.name_en', 'like', '%' . $nameEn . '%');
        }
        $specZh = trim((string)($filters['spec_zh'] ?? ''));
        if ($specZh !== '') {
            $query->where('p.spec_zh', 'like', '%' . $specZh . '%');
        }
        $specEn = trim((string)($filters['spec_en'] ?? $filters['guige'] ?? ''));
        if ($specEn !== '') {
            $query->where('p.spec_en', 'like', '%' . $specEn . '%');
        }
        $hsCode = trim((string)($filters['hs_code'] ?? ''));
        if ($hsCode !== '') {
            $query->where('p.hs_code', 'like', '%' . $hsCode . '%');
        }
        foreach (range(1, 10) as $index) {
            $fieldKey = 'attr' . $index;
            $value = trim((string)($filters[$fieldKey] ?? ''));
            if ($value === '') {
                continue;
            }
            $query->where('p.' . $fieldKey, 'like', '%' . $value . '%');
        }
        $categoryId = (int)($filters['type_id'] ?? 0) ?: (int)($filters['category_id'] ?? 0);
        if ($categoryId > 0) {
            $parents = ProductCategory::queryNotDeleted()->pluck('parent_id', 'id')->all();
            $query->whereIn('p.category_id', ProductCategory::descendantIds($categoryId, $parents));
        }
        $brandId = (int)($filters['brand_id'] ?? 0);
        if ($brandId > 0) {
            $query->where('pb.id', $brandId);
        }
    }

    private function applyKeywordFilter($query, string $keyword): void
    {
        $query->where(static function ($builder) use ($keyword): void {
            $like = '%' . $keyword . '%';
            $builder->where('p.product_no', 'like', $like)
                ->orWhere('p.sku_no', 'like', $like)
                ->orWhere('p.name_zh', 'like', $like)
                ->orWhere('p.name_en', 'like', $like)
                ->orWhere('p.spec_zh', 'like', $like)
                ->orWhere('p.spec_en', 'like', $like);
        });
    }

    private function defaultSortSql(): string
    {
        return "CASE WHEN p.product_no LIKE 'BL-%' THEN 0 WHEN p.product_no LIKE 'PN%' THEN 1 ELSE 2 END, "
            . LegacySortSql::numericCode('p.product_no');
    }

    private function isRawSortExpression(string $column): bool
    {
        return str_contains($column, '(') || str_contains($column, ' ');
    }

    private function mapRows(array $rows): array
    {
        return array_map(function (array $row): array {
            $createdBy = $this->normalizeOperatorName(
                trim((string)($row['created_nickname'] ?? '')),
                trim((string)($row['created_username'] ?? ''))
            );
            $updatedBy = $this->normalizeOperatorName(
                trim((string)($row['updated_nickname'] ?? '')),
                trim((string)($row['updated_username'] ?? ''))
            );
            $pic = trim((string)($row['pic'] ?? ''));
            $supplierCount = (int)($row['supplier_count'] ?? 0);
            $supplierNames = trim((string)($row['supplier_names'] ?? ''));
            $supplierSummary = $supplierCount . ' 供应商';
            return [
                'id' => (int)($row['id'] ?? 0),
                'folder_path' => (string)($row['folder_path'] ?? ''),
                'product_no' => (string)($row['product_no'] ?? ''),
                'product_info' => $supplierSummary,
                'supplier_names' => $supplierNames,
                'supplier_count' => $supplierCount,
                'pic' => $pic,
                'pic_url' => PublicImageUrl::normalize($pic),
                'sku_no' => (string)($row['sku_no'] ?? ''),
                'name_zh' => (string)($row['name_zh'] ?? ''),
                'status' => (int)$row['status'],
                'name_en' => (string)($row['name_en'] ?? ''),
                'category_name' => (string)($row['category_name'] ?? ''),
                'brand_name' => (string)($row['brand_name'] ?? ''),
                'unit_name' => trim((string)($row['unit_name'] ?? '')) ?: (string)($row['unit_code'] ?? ''),
                'spec_zh' => (string)($row['spec_zh'] ?? ''),
                'spec_en' => (string)($row['spec_en'] ?? ''),
                'hs_code' => (string)($row['hs_code'] ?? ''),
                'purchase_price' => (string)($row['purchase_price'] ?? '0'),
                'sales_price' => (string)($row['sales_price'] ?? '0'),
                'dealer_standard_price' => (string)($row['dealer_standard_price'] ?? '0'),
                'suggested_retail_price' => (string)($row['suggested_retail_price'] ?? '0'),
                'dealer_barcode' => (string)($row['dealer_barcode'] ?? ''),
                'dealer_min_quantity' => (int)$row['dealer_min_quantity'],
                'attr1' => (string)($row['attr1'] ?? ''),
                'attr2' => (string)($row['attr2'] ?? ''),
                'attr3' => (string)($row['attr3'] ?? ''),
                'attr4' => (string)($row['attr4'] ?? ''),
                'attr5' => (string)($row['attr5'] ?? ''),
                'attr6' => (string)($row['attr6'] ?? ''),
                'attr7' => (string)($row['attr7'] ?? ''),
                'attr8' => (string)($row['attr8'] ?? ''),
                'attr9' => (string)($row['attr9'] ?? ''),
                'attr10' => (string)($row['attr10'] ?? ''),
                'package_unit' => (string)($row['package_unit'] ?? ''),
                'inner_qty' => (string)($row['inner_qty'] ?? '0'),
                'length_cm' => (string)($row['length_cm'] ?? '0'),
                'width_cm' => (string)($row['width_cm'] ?? '0'),
                'height_cm' => (string)($row['height_cm'] ?? '0'),
                'volume_m3' => (string)($row['volume_m3'] ?? '0'),
                'gross_weight' => (string)($row['gross_weight'] ?? '0'),
                'net_weight' => (string)($row['net_weight'] ?? '0'),
                'created_by_name' => $createdBy,
                'created_at' => (string)($row['created_at'] ?? ''),
                'updated_by_name' => $updatedBy,
                'updated_at' => (string)($row['updated_at'] ?? ''),
            ];
        }, $rows);
    }

    private function normalizeOperatorName(string $nickname, string $username): string
    {
        $name = $nickname !== '' ? $nickname : $username;
        if ($name === '' || $name === '系统管理员') {
            return '管理员';
        }
        return $name;
    }
}
