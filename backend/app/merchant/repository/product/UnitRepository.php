<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\repository\BaseRepository;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Product;
use app\merchant\model\Unit;
use app\merchant\repository\support\TenantScopeFilter;

class UnitRepository extends BaseRepository
{
    /** 列表未指定排序时使用的数据库列。 */
    private const string DEFAULT_SORT = 'u.sort';
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'unit_name' => 'u.unit_name',
        'unit_code' => 'u.unit_code',
        'remark' => 'u.remark',
        'created_by_name' => 'u.created_at',
        'created_at_display' => 'u.created_at',
        'updated_by_name' => 'u.updated_at',
        'updated_at_display' => 'u.updated_at',
    ];

    protected function modelClass(): string
    {
        return Unit::class;
    }

    public function list(): array
    {
        return Unit::queryNotDeleted()
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'unit_name', 'unit_code', 'remark'])
            ->toArray();
    }

    public function formFields(): array
    {
        return [
            ['key' => 'unit_name', 'label' => '中文名称', 'required' => true],
            ['key' => 'unit_code', 'label' => '英文名称', 'required' => true],
            ['key' => 'remark', 'label' => '备注', 'type' => 'textarea'],
        ];
    }

    public function page(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = Unit::queryNotDeleted('u');
        $this->applyFilters($query, $filters);
        $total = (int)$query->count();
        $sortBy = self::SORT_MAP[$pageQuery->sortBy ?: ''] ?? self::DEFAULT_SORT;
        $sortOrder = $pageQuery->sortBy ? $pageQuery->sortOrder : 'asc';
        $items = $query
            ->orderBy($sortBy, $sortOrder)
            ->orderBy('u.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['u.id', 'u.unit_name', 'u.unit_code', 'u.remark', 'u.created_at', 'u.updated_at'])
            ->toArray();
        foreach ($items as &$item) {
            $item['created_by_name'] = '管理员';
            $item['updated_by_name'] = '管理员';
            $item['created_at_display'] = (string)($item['created_at'] ?? '');
            $item['updated_at_display'] = (string)($item['updated_at'] ?? '');
        }
        unset($item);

        return ['items' => $items, 'total' => $total];
    }

    public function find(int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        $unit = Unit::queryNotDeleted()
            ->whereKey($id)
            ->first(['id', 'unit_name', 'unit_code', 'remark']);

        return $unit instanceof Unit ? $unit->toArray() : [];
    }

    public function save(array $payload): void
    {
        $unitName = trim((string)($payload['unit_name'] ?? ''));
        if ($unitName === '') {
            throw new BusinessException('请输入中文名称');
        }

        $unitCode = trim((string)($payload['unit_code'] ?? ''));
        if ($unitCode === '') {
            throw new BusinessException('请输入英文名称');
        }

        $id = (int)($payload['id'] ?? 0);
        $duplicateQuery = Unit::queryNotDeleted()->where('unit_code', $unitCode);
        if ($id > 0) {
            $duplicateQuery->where('id', '<>', $id);
        }
        if ($duplicateQuery->exists()) {
            throw new BusinessException('英文名称已存在');
        }

        $now = Unit::nowString();
        $data = [
            'unit_name' => $unitName,
            'unit_code' => $unitCode,
            'remark' => trim((string)($payload['remark'] ?? '')),
            'updated_at' => $now,
        ];

        if ($id > 0) {
            $unit = Unit::queryNotDeleted()->whereKey($id);
            $previousCode = $unit->value('unit_code');
            if ($previousCode !== null && $previousCode !== $unitCode && $this->hasProductReferences([$previousCode])) {
                throw new BusinessException('单位仍被产品使用，不能修改编码');
            }
            $unit->update($data);
            return;
        }

        $data['created_at'] = $now;
        Unit::query()->create(TenantScopeFilter::fill($data));
    }

    public function delete(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        $unitCodes = Unit::queryNotDeleted()
            ->whereIn('id', $ids)
            ->pluck('unit_code')
            ->map(static fn ($code): string => trim((string)$code))
            ->filter(static fn (string $code): bool => $code !== '')
            ->unique()
            ->values()
            ->all();
        if ($unitCodes !== [] && $this->hasProductReferences($unitCodes)) {
            throw new BusinessException('单位仍被产品使用，不能删除');
        }

        return Unit::queryNotDeleted()
            ->whereIn('id', $ids)
            ->update(['deleted_at' => Unit::nowString()]) > 0;
    }

    /** 基础单位和辅助单位都以编码关联商品。 */
    public function hasProductReferences(array $unitCodes): bool
    {
        return Product::queryNotDeleted()->where(static function (Builder $query) use ($unitCodes): void {
            $query->whereIn('unit_code', $unitCodes);
            foreach ($unitCodes as $code) {
                $query->orWhereJsonContains('dealer_order_units', ['unit_code' => $code]);
            }
        })->exists();
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        $unitName = trim((string)($filters['unit_name'] ?? ''));
        $unitCode = trim((string)($filters['unit_code'] ?? ''));
        $remark = trim((string)($filters['remark'] ?? ''));

        if ($unitName !== '') {
            $query->where('u.unit_name', 'like', '%' . $unitName . '%');
        }
        if ($unitCode !== '') {
            $query->where('u.unit_code', 'like', '%' . $unitCode . '%');
        }
        if ($remark !== '') {
            $query->where('u.remark', 'like', '%' . $remark . '%');
        }

        if ($keyword === '' || $unitName !== '' || $unitCode !== '' || $remark !== '') {
            return;
        }

        $query->where(static function (Builder $builder) use ($keyword): void {
            $builder->where('u.unit_name', 'like', '%' . $keyword . '%')
                ->orWhere('u.unit_code', 'like', '%' . $keyword . '%')
                ->orWhere('u.remark', 'like', '%' . $keyword . '%');
        });
    }
}
