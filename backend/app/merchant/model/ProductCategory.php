<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class ProductCategory extends BaseModel
{
    protected $table = 'product_categories';

    /** 从已限定商户的分类关系取出当前节点及全部子节点。 */
    public static function descendantIds(int $categoryId, array $parents): array
    {
        $children = [];
        foreach ($parents as $id => $parentId) {
            $children[$parentId][] = $id;
        }

        $pending = [$categoryId];
        $visited = [];
        while ($pending !== []) {
            $id = array_pop($pending);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            foreach ($children[$id] ?? [] as $childId) {
                $pending[] = $childId;
            }
        }

        return array_keys($visited);
    }

    public static function queryNotDeleted(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null && $alias !== '') {
            $query->from('product_categories as ' . $alias);
            TenantScope::apply($query, $alias . '.tenant_id');
            return $query->whereNull($alias . '.deleted_at');
        }

        TenantScope::apply($query);
        return $query->whereNull('deleted_at');
    }

    public static function enabledOptions(): array
    {
        return static::queryNotDeleted()
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(static fn (self $category): array => [
                'value' => (int)$category->id,
                'label' => (string)$category->name,
            ])
            ->values()
            ->toArray();
    }
}
