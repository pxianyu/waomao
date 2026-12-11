<?php

declare(strict_types=1);

namespace app\merchant\repository\crm;

use app\common\TreeBuilder;
use app\dto\PaginationDTO;
use app\merchant\model\Customer;
use app\merchant\model\CustomerCategory;
use app\merchant\support\TenantScope;
use support\Db;

class CustomerCategoryRepository
{
    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $query = CustomerCategory::queryNotDeleted();
        $name = trim((string)($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('name', 'like', '%' . $name . '%');
        }

        $total = (int)$query->count();
        $rows = $query->orderBy('sort')
            ->orderBy('id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(['id', 'parent_id', 'name', 'sort', 'updated_at'])
            ->toArray();

        $parentIds = [];
        foreach ($rows as $row) {
            $parentId = (int)($row['parent_id'] ?? 0);
            if ($parentId > 0) {
                $parentIds[] = $parentId;
            }
        }
        $parentNameMap = [];
        if ($parentIds !== []) {
            $parents = CustomerCategory::queryNotDeleted()
                ->whereIn('id', array_values(array_unique($parentIds)))
                ->get(['id', 'name'])
                ->toArray();
            foreach ($parents as $parent) {
                $parentNameMap[(int)$parent['id']] = (string)($parent['name'] ?? '');
            }
        }

        $items = [];
        foreach ($rows as $row) {
            $row['parent_name'] = $parentNameMap[(int)($row['parent_id'] ?? 0)] ?? '顶级';
            $items[] = $row;
        }

        return ['items' => $items, 'total' => $total];
    }

    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = CustomerCategory::queryNotDeleted()->where('id', $id)->first();
        return $row?->toArray();
    }

    public function save(array $payload): void
    {
        $id = (int)($payload['id'] ?? 0);
        $now = CustomerCategory::nowString();
        $data = [
            'parent_id' => (int)($payload['parent_id'] ?? 0),
            'name' => trim((string)($payload['name'] ?? '')),
            'sort' => (int)($payload['sort'] ?? 0),
            'updated_at' => $now,
        ];

        if ($id > 0) {
            CustomerCategory::queryNotDeleted()->where('id', $id)->update($data);
            return;
        }

        $data['created_at'] = $now;
        CustomerCategory::queryNotDeleted()->create($data);
    }

    public function delete(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        return Db::transaction(static function () use ($ids): bool {
            $categories = CustomerCategory::queryNotDeleted()->whereIn('id', $ids);
            $categories->orderBy('id')->lockForUpdate()->get(['id']);
            if (CustomerCategory::queryNotDeleted()->whereIn('parent_id', $ids)->exists()
                || Customer::queryNotDeleted()->whereIn('category_id', $ids)->exists()
                || Db::table('dealer_price_schemes')->where(['tenant_id' => TenantScope::currentTenantId(), 'scope' => 'TYPE'])
                    ->whereIn('target_id', $ids)->exists()) {
                return false;
            }

            $now = CustomerCategory::nowString();
            return $categories->update(['deleted_at' => $now, 'updated_at' => $now]) > 0;
        });
    }

    public function tree(): array
    {
        $rows = CustomerCategory::queryNotDeleted()
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'sort'])
            ->toArray();

        return TreeBuilder::make($rows);
    }

}
