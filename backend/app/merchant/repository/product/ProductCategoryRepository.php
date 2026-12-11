<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\common\TreeBuilder;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\repository\BaseRepository;
use app\merchant\model\ProductCategory;
use app\merchant\model\Product;

class ProductCategoryRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return ProductCategory::class;
    }

    public function tree(): array
    {
        $rows = $this->query()
            ->whereNull('deleted_at')
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'sort'])
            ->toArray();

        return TreeBuilder::make($rows);
    }

    /** 分类树按根节点分页，搜索命中子分类时保留它的上级。 */
    public function page(PaginationDTO $pageQuery, string $name): array
    {
        $productCounts = Product::queryNotDeleted()->select('category_id')
            ->selectRaw('COUNT(*) AS product_count')->groupBy('category_id')->pluck('product_count', 'category_id');
        $rows = ProductCategory::queryNotDeleted()->orderBy('sort')->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'sort', 'remark'])->keyBy('id')->toArray();

        $visible = [];
        foreach ($rows as $id => &$row) {
            $row['parent_name'] = $rows[$row['parent_id']]['name'] ?? '根分类';
            $row['product_count'] = (int)($productCounts[$id] ?? 0);
            if ($name !== '' && mb_stripos($row['name'], $name) !== false) {
                for ($ancestor = $id; isset($rows[$ancestor]) && !isset($visible[$ancestor]); $ancestor = $rows[$ancestor]['parent_id']) {
                    $visible[$ancestor] = true;
                }
            }
        }
        unset($row);
        if ($name !== '') {
            $rows = array_intersect_key($rows, $visible);
        }
        $tree = TreeBuilder::make($rows);

        return ['items' => array_slice($tree, $pageQuery->offset(), $pageQuery->limit), 'total' => count($tree)];
    }

    /** 只能挂到本商户的分类下，避免形成无法从根节点访问的环。 */
    public function save(array $payload): void
    {
        $id = (int)($payload['id'] ?? 0);
        $parentId = (int)($payload['parent_id'] ?? 0);
        if ($parentId > 0 && !ProductCategory::queryNotDeleted()->whereKey($parentId)->exists()) {
            throw new BusinessException('上级分类不存在', 422);
        }
        if ($id > 0 && in_array($parentId, ProductCategory::descendantIds(
            $id,
            ProductCategory::queryNotDeleted()->pluck('parent_id', 'id')->all()
        ), true)) {
            throw new BusinessException('上级分类不能是自身或下级分类', 422);
        }
        $now = ProductCategory::nowString();
        $data = [
            'parent_id' => $parentId,
            'name' => $payload['name'],
            'sort' => (int)($payload['sort'] ?? 0),
            'remark' => trim((string)($payload['remark'] ?? '')),
            'updated_at' => $now,
        ];

        if ($id > 0) {
            $category = ProductCategory::queryNotDeleted()->find($id);
            if ($category === null) {
                throw new BusinessException('商品分类不存在', 404);
            }
            $category->fill($data)->save();
            return;
        }

        $data['created_at'] = $now;
        $this->query()->create($data);
    }

    public function delete(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        $hasChildren = $this->query()
            ->whereIn('parent_id', $ids)
            ->whereNull('deleted_at')
            ->exists();
        if ($hasChildren) {
            return false;
        }

        $hasProducts = Product::queryNotDeleted()
            ->whereIn('category_id', $ids)
            ->exists();
        if ($hasProducts) {
            return false;
        }

        $now = ProductCategory::nowString();
        $updated = $this->query()
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => $now, 'updated_at' => $now]);
        return $updated > 0;
    }

}
