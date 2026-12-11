<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\repository\BaseRepository;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Competitor;
use app\merchant\model\Product;
use app\merchant\model\ProductCompetitorRel;
use app\merchant\repository\support\TenantScopeFilter;

class CompetitorRepository extends BaseRepository
{
    /** 列表未指定排序时使用的数据库列。 */
    private const string DEFAULT_SORT = 'c.competitor_no';
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'competitor_no' => 'c.competitor_no',
        'name' => 'c.name',
        'company_type' => 'c.company_type',
        'main_products' => 'c.main_products',
        'company_address' => 'c.company_address',
        'strength_scale' => 'c.strength_scale',
        'business_platform' => 'c.business_platform',
        'website' => 'c.website',
        'remark' => 'c.remark',
        'created_at_display' => 'c.created_at',
        'updated_by_name' => 'c.updated_at',
        'updated_at' => 'c.updated_at',
        'updated_at_display' => 'c.updated_at',
    ];
    /** 列表或详情查询选取的字段和别名。 */
    private const array SELECT_COLUMNS = [
        'c.id',
        'c.competitor_no',
        'c.name',
        'c.company_type',
        'c.main_products',
        'c.company_address',
        'c.strength_scale',
        'c.business_platform',
        'c.website',
        'c.attr1',
        'c.attr2',
        'c.attr3',
        'c.attr4',
        'c.attr5',
        'c.attr6',
        'c.attr7',
        'c.attr8',
        'c.attr9',
        'c.attr10',
        'c.remark',
        'c.created_at',
        'c.updated_at',
    ];

    protected function modelClass(): string
    {
        return Competitor::class;
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name', 'label' => '同行公司名称', 'required' => true],
            ['key' => 'company_type', 'label' => '公司类型', 'type' => 'select', 'default' => '贸易公司', 'options' => [
                ['value' => '贸易公司', 'label' => '贸易公司'],
                ['value' => '工贸一体', 'label' => '工贸一体'],
                ['value' => '工厂', 'label' => '工厂'],
                ['value' => '其他', 'label' => '其他'],
            ]],
            ['key' => 'main_products', 'label' => '主要产品'],
            ['key' => 'company_address', 'label' => '公司地址'],
            ['key' => 'strength_scale', 'label' => '实力规模'],
            ['key' => 'business_platform', 'label' => '经营平台'],
            ['key' => 'website', 'label' => '网址'],
            ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
        ];
    }

    public function find(int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        return Competitor::queryNotDeleted()->whereKey($id)->first()?->toArray() ?? [];
    }

    public function save(array $payload): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            throw new BusinessException('请输入同行公司名称');
        }

        $data = [
            'name' => $name,
            'company_type' => trim((string)($payload['company_type'] ?? '')) ?: '贸易公司',
            'main_products' => trim((string)($payload['main_products'] ?? '')),
            'company_address' => trim((string)($payload['company_address'] ?? '')),
            'strength_scale' => trim((string)($payload['strength_scale'] ?? '')),
            'business_platform' => trim((string)($payload['business_platform'] ?? '')),
            'website' => trim((string)($payload['website'] ?? '')),
            'remark' => trim((string)($payload['remark'] ?? '')),
        ];
        for ($index = 1; $index <= 10; $index++) {
            $data['attr' . $index] = trim((string)($payload['attr' . $index] ?? ''));
        }

        $id = (int)($payload['id'] ?? 0);
        $now = Competitor::nowString();
        if ($id > 0) {
            $data['updated_at'] = $now;
            Competitor::queryNotDeleted()->whereKey($id)->update($data);
            return;
        }

        $data['competitor_no'] = 'TH' . date('YmdHis') . random_int(10, 99);
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        Competitor::query()->create(TenantScopeFilter::fill($data));
    }

    public function delete(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        return Competitor::queryNotDeleted()
            ->whereIn('id', $ids)
            ->update(['deleted_at' => Competitor::nowString()]) > 0;
    }

    public function page(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = $this->baseQuery($filters);
        $total = (int)$query->count();
        $items = $this->fetchRows($query, $pageQuery);

        return ['items' => $this->appendDisplayFields($items), 'total' => $total];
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

        return $this->appendDisplayFields($this->fetchRows(
            Competitor::queryNotDeleted('c')->whereIn('c.id', $ids)
        ));
    }

    private function baseQuery(array $filters): Builder
    {
        $query = Competitor::queryNotDeleted('c');
        $this->applyFilters($query, $filters);
        return $query;
    }

    private function fetchRows(Builder $query, ?PaginationDTO $pageQuery = null): array
    {
        $sortColumn = self::SORT_MAP[$pageQuery?->sortBy ?? ''] ?? self::DEFAULT_SORT;
        $builder = $query->orderBy($sortColumn, $pageQuery?->sortOrder ?: 'desc');
        if ($pageQuery !== null) {
            $builder->offset($pageQuery->offset())->limit($pageQuery->limit);
        }

        return $builder->get(self::SELECT_COLUMNS)->toArray();
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $competitorNo = trim((string)($filters['competitor_no'] ?? $filters['bianhao'] ?? ''));
        if ($competitorNo !== '') {
            $query->where('c.competitor_no', 'like', '%' . $competitorNo . '%');
        }

        $name = trim((string)($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('c.name', 'like', '%' . $name . '%');
        }

        $companyType = trim((string)($filters['company_type'] ?? $filters['lianxiren'] ?? ''));
        if ($companyType !== '') {
            $query->where('c.company_type', 'like', '%' . $companyType . '%');
        }

        $mainProducts = trim((string)($filters['main_products'] ?? $filters['tel'] ?? ''));
        if ($mainProducts !== '') {
            $query->where('c.main_products', 'like', '%' . $mainProducts . '%');
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword === '' || $competitorNo !== '' || $name !== '' || $companyType !== '' || $mainProducts !== '') {
            return;
        }

        $query->where(static function (Builder $builder) use ($keyword): void {
            $builder->where('c.competitor_no', 'like', '%' . $keyword . '%')
                ->orWhere('c.name', 'like', '%' . $keyword . '%')
                ->orWhere('c.company_type', 'like', '%' . $keyword . '%')
                ->orWhere('c.main_products', 'like', '%' . $keyword . '%')
                ->orWhere('c.website', 'like', '%' . $keyword . '%');
        });
    }

    private function appendDisplayFields(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $ids = array_map(static fn (array $item): int => (int)($item['id'] ?? 0), $items);
        $rows = ProductCompetitorRel::query()
            ->join('products as p', 'p.id', '=', 'product_competitor_rel.product_id')
            ->whereIn('competitor_id', $ids)
            ->whereNull('p.deleted_at')
            ->selectRaw('competitor_id, COUNT(DISTINCT product_id) as product_count')
            ->groupBy('competitor_id');
        TenantScopeFilter::apply($rows, 'product_competitor_rel.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        Product::applySystemHiddenFilter($rows, 'p');
        $rows = $rows->get()->toArray();
        $countMap = [];
        foreach ($rows as $row) {
            $countMap[(int)($row['competitor_id'] ?? 0)] = (int)($row['product_count'] ?? 0);
        }

        foreach ($items as &$item) {
            $count = $countMap[(int)($item['id'] ?? 0)] ?? 0;
            $item['product_info'] = $count . ' 产品';
            $item['created_by_name'] = '管理员';
            $item['created_at_display'] = (string)($item['created_at'] ?? '');
            $item['updated_by_name'] = '管理员';
            $item['updated_at_display'] = (string)($item['updated_at'] ?? '');
        }
        unset($item);

        return $items;
    }
}
