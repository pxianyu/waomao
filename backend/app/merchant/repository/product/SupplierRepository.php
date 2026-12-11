<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\common\TreeBuilder;
use app\dto\PaginationDTO;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\DictItem;
use app\merchant\model\Product;
use app\merchant\model\ProductSupplierRel;
use app\merchant\model\Supplier;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\TenantScope;

final class SupplierRepository
{
    /** 列表未指定排序时使用的数据库列。 */
    private const string DEFAULT_SORT = 's.supplier_no';
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'supplier_no' => 's.supplier_no',
        'name' => 's.name',
        'type_name' => 's.type_code',
        'contact_name' => 's.contact_name',
        'phone' => 's.phone',
        'address' => 's.address',
        'bank_name' => 's.bank_name',
        'bank_account' => 's.bank_account',
        'taxpayer_no' => 's.taxpayer_no',
        'remark' => 's.remark',
        'updated_at_display' => 's.updated_at',
    ];
    /** 列表或详情查询选取的字段和别名。 */
    private const array SELECT_COLUMNS = [
        's.id',
        's.supplier_no',
        's.name',
        's.type_code',
        's.country_code',
        's.contact_name',
        's.phone',
        's.address',
        's.bank_name',
        's.bank_account',
        's.taxpayer_no',
        's.folder_path',
        's.remark',
        's.attr1',
        's.attr2',
        's.attr3',
        's.attr4',
        's.attr5',
        's.attr6',
        's.attr7',
        's.attr8',
        's.attr9',
        's.attr10',
        's.created_at',
        's.updated_at',
    ];
    /** 业务记录类型在列表中的排序优先级。 */
    private const array TYPE_ORDER = ['公司供应商', '墙面砖供应商', '瓷砖砖供应商', '汽配供应商', '化妆品供应商'];
    /** 业务类型字典缺少条目时使用的显示名称。 */
    private const array TYPE_LABEL_FALLBACK = [
        'COSMETIC' => '化妆品供应商',
        'FACTORY' => '工厂',
        'TRADER' => '贸易商',
    ];

    public function page(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = $this->baseQuery($filters);
        $total = (int) (clone $query)->distinct('s.id')->count('s.id');
        $items = $this->fetchRows($query, $pageQuery);

        return ['items' => $this->appendDisplayFields($items), 'total' => $total];
    }

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $query = Supplier::queryNotDeleted()->whereKey($id);

        return $query->first()?->toArray();
    }

    public function exportRows(array $filters = [], ?PaginationDTO $pageQuery = null): array
    {
        return $this->appendDisplayFields($this->fetchRows($this->baseQuery($filters), $pageQuery));
    }

    public function byIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->baseQuery([])->whereIn('s.id', $ids);
        return $this->appendDisplayFields($this->fetchRows($query));
    }

    public function typeTree(): array
    {
        $rows = [];
        $rootId = 0;
        foreach ($this->supplierTypeCodes() as $label) {
            $id = count($rows) + 1;
            $rows[] = [
                'id' => $id,
                'parent_id' => $label === '公司供应商' ? 0 : $rootId,
                'name' => $label,
                'value' => $label,
                'sort' => $id,
            ];
            if ($label === '公司供应商') {
                $rootId = $id;
            }
        }

        return TreeBuilder::make($rows);
    }

    public function typeOptions(): array
    {
        return array_map(
            static fn (string $item): array => ['value' => $item, 'label' => $item],
            $this->supplierTypeCodes()
        );
    }

    private function baseQuery(array $filters): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = Supplier::queryNotDeleted('s')
            ->leftJoin('product_supplier_rel as psr', function ($join) use ($tenantId): void {
                $join->on('psr.supplier_id', '=', 's.id');
                if ($tenantId > 0) {
                    $join->where('psr.tenant_id', '=', $tenantId);
                }
            });
        $this->applyFilters($query, $filters);
        return $query;
    }

    private function fetchRows(Builder $query, ?PaginationDTO $pageQuery = null): array
    {
        $sortColumn = self::SORT_MAP[$pageQuery?->sortBy ?? ''] ?? self::DEFAULT_SORT;
        $sortOrder = $pageQuery?->sortOrder ?? 'desc';
        $builder = $query->groupBy('s.id')->orderBy($sortColumn, $sortOrder);

        if ($pageQuery !== null) {
            $builder->offset($pageQuery->offset())->limit($pageQuery->limit);
        }

        return $builder->get(self::SELECT_COLUMNS)->toArray();
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $typeCode = strtoupper(trim((string)($filters['type_code'] ?? '')));
        if ($typeCode !== '') {
            $query->where('s.type_code', $typeCode);
        }

        $supplierNo = $this->filterValue($filters, ['supplier_no', 'bianhao']);
        if ($supplierNo !== '') {
            $query->where('s.supplier_no', 'like', '%' . $supplierNo . '%');
        }

        $name = $this->filterValue($filters, ['name']);
        if ($name !== '') {
            $query->where('s.name', 'like', '%' . $name . '%');
        }

        $phone = $this->filterValue($filters, ['phone', 'tel']);
        if ($phone !== '') {
            $query->where('s.phone', 'like', '%' . $phone . '%');
        }

        foreach (['contact_name', 'address', 'bank_name', 'bank_account', 'taxpayer_no', 'remark'] as $key) {
            $value = $this->filterValue($filters, [$key]);
            if ($value !== '') {
                $query->where('s.' . $key, 'like', '%' . $value . '%');
            }
        }

        $keyword = $this->filterValue($filters, ['keyword']);
        if ($keyword === '' || $supplierNo !== '' || $name !== '' || $phone !== '') {
            return;
        }

        $query->where(static function (Builder $builder) use ($keyword): void {
            $builder->where('s.supplier_no', 'like', '%' . $keyword . '%')
                ->orWhere('s.name', 'like', '%' . $keyword . '%')
                ->orWhere('s.contact_name', 'like', '%' . $keyword . '%')
                ->orWhere('s.phone', 'like', '%' . $keyword . '%')
                ->orWhere('s.address', 'like', '%' . $keyword . '%');
        });
    }

    private function appendDisplayFields(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $ids = array_map(static fn (array $item): int => (int) ($item['id'] ?? 0), $items);
        $rows = ProductSupplierRel::query()
            ->join('products as p', 'p.id', '=', 'product_supplier_rel.product_id')
            ->whereIn('supplier_id', $ids)
            ->whereNull('p.deleted_at')
            ->selectRaw('supplier_id, COUNT(DISTINCT product_id) as product_count')
            ->groupBy('supplier_id');
        TenantScopeFilter::apply($rows, 'product_supplier_rel.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        Product::applySystemHiddenFilter($rows, 'p');
        $rows = $rows->get()->toArray();
        $typeMap = $this->typeLabelMap($items);
        $countMap = [];

        foreach ($rows as $row) {
            $countMap[(int) ($row['supplier_id'] ?? 0)] = (int) ($row['product_count'] ?? 0);
        }

        foreach ($items as &$item) {
            $typeCode = trim((string) ($item['type_code'] ?? ''));
            $item['type_name'] = $typeMap[$typeCode] ?? $typeCode;
            $item['product_info'] = ($countMap[(int) ($item['id'] ?? 0)] ?? 0) . ' 产品';
            $item['created_by_name'] = '';
            $item['created_at_display'] = (string) ($item['created_at'] ?? '');
            $item['updated_by_name'] = '管理员';
            $item['updated_at_display'] = (string) ($item['updated_at'] ?? '');
        }
        unset($item);

        return $items;
    }

    private function typeLabelMap(array $items): array
    {
        $codes = [];
        foreach ($items as $item) {
            $code = trim((string) ($item['type_code'] ?? ''));
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        if ($codes === []) {
            return self::TYPE_LABEL_FALLBACK;
        }

        $rows = DictItem::query()
            ->from('dict_items as di')
            ->join('dict_types as dt', 'dt.id', '=', 'di.dict_type_id')
            ->where('dt.dict_code', 'SUPPLIER_TYPE')
            ->whereIn('di.item_value', array_values(array_unique($codes)));
        TenantScopeFilter::apply($rows, 'di.tenant_id');
        TenantScopeFilter::apply($rows, 'dt.tenant_id');
        $rows = $rows->get(['di.item_value', 'di.item_label'])
            ->toArray();
        $map = [];

        foreach ($rows as $row) {
            $map[(string) ($row['item_value'] ?? '')] = (string) ($row['item_label'] ?? '');
        }

        foreach (self::TYPE_LABEL_FALLBACK as $code => $label) {
            $map[$code] = $map[$code] ?? $label;
        }

        return $map;
    }

    private function supplierTypeCodes(): array
    {
        $codes = Supplier::queryNotDeleted('s')
            ->whereNotNull('s.type_code')
            ->where('s.type_code', '<>', '')
            ->distinct()
            ->pluck('s.type_code')
            ->map(static fn ($value): string => trim((string) $value))
            ->filter(static fn (string $value): bool => $value !== '')
            ->values()
            ->toArray();
        $codes = array_values(array_unique(array_merge(self::TYPE_ORDER, $codes)));

        usort($codes, function (string $left, string $right): int {
            $leftIndex = array_search($left, self::TYPE_ORDER, true);
            $rightIndex = array_search($right, self::TYPE_ORDER, true);
            $leftSort = $leftIndex === false ? PHP_INT_MAX : $leftIndex;
            $rightSort = $rightIndex === false ? PHP_INT_MAX : $rightIndex;
            if ($leftSort !== $rightSort) {
                return $leftSort < $rightSort ? -1 : 1;
            }

            if ($left === $right) {
                return 0;
            }

            return $left < $right ? -1 : 1;
        });

        return $codes;
    }

    private function filterValue(array $filters, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}
