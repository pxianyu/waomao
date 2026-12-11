<?php

declare(strict_types=1);

namespace app\merchant\repository\product;

use app\dto\PaginationDTO;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

final class SupplierRelationRepository
{
    /** 当前列表可用的外部排序字段与查询列的映射。 */
    private const array SORT_MAP = [
        'supplier_no' => 's.supplier_no',
        'supplier_name' => 's.name',
        'product_no' => 'p.product_no',
        'purchase_price' => 'rel.purchase_price',
    ];
    /** 列表查询选取的业务字段及别名。 */
    private const array COLUMNS = [
        'rel.id',
        'rel.product_id',
        'rel.supplier_id',
        'rel.supplier_sku',
        'rel.purchase_price',
        'rel.tax_rate',
        'rel.currency_code',
        'rel.min_order_qty',
        'rel.lead_time_days',
        'rel.is_default',
        'rel.remark as rel_remark',
        'rel.updated_at',
        's.supplier_no',
        's.name as supplier_name',
        's.contact_name',
        's.phone',
        'p.product_no',
        'p.sku_no',
        'p.name_zh',
        'p.name_en',
        'p.spec_en',
        'p.hs_code',
        'p.purchase_price as guide_purchase_price',
        'p.sales_price as guide_sales_price',
        'p.attr1',
        'p.package_unit',
        'p.inner_qty',
        'p.volume_m3',
        'p.gross_weight',
        'p.net_weight',
        'p.pic',
        'p.remark',
        'pc.name as category_name',
        'u.unit_name',
    ];

    public function page(PaginationDTO $pageQuery, array $filters, int $supplierId): array
    {
        $query = $this->baseQuery($filters, $supplierId);
        $total = (int)(clone $query)->count('rel.id');
        $sortBy = self::SORT_MAP[$pageQuery->sortBy ?? ''] ?? 'rel.id';
        $items = $query
            ->orderBy($sortBy, $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(array_merge(self::COLUMNS, [Db::raw("COALESCE(uu.nickname, '管理员') as updated_by_name")]))
            ->map(fn ($row) => $this->normalize((array)$row))
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function exportRows(array $filters, int $supplierId): array
    {
        return $this->baseQuery($filters, $supplierId)
            ->orderByDesc('rel.id')
            ->get(array_merge(self::COLUMNS, [Db::raw("COALESCE(uu.nickname, '管理员') as updated_by_name")]))
            ->map(fn ($row) => $this->normalize((array)$row))
            ->toArray();
    }

    public function findSupplierId(string $supplierNo, string $supplierName): int
    {
        $query = Db::table('suppliers')->whereNull('deleted_at');
        TenantScopeFilter::apply($query);
        if ($supplierNo !== '') {
            return (int)($query->where('supplier_no', $supplierNo)->value('id') ?? 0);
        }
        if ($supplierName === '') {
            return 0;
        }
        return (int)($query->where('name', $supplierName)->value('id') ?? 0);
    }

    public function findProductId(string $productNo, string $skuNo): int
    {
        $query = Db::table('products')->whereNull('deleted_at');
        TenantScopeFilter::apply($query);
        if ($productNo !== '') {
            return (int)($query->where('product_no', $productNo)->value('id') ?? 0);
        }
        if ($skuNo === '') {
            return 0;
        }
        return (int)($query->where('sku_no', $skuNo)->value('id') ?? 0);
    }

    public function upsert(array $payload): string
    {
        $existsId = $this->existingRelationId($payload);
        if ($existsId > 0) {
            $updatePayload = TenantScopeFilter::fill($payload);
            unset($updatePayload['created_at']);
            $query = Db::table('product_supplier_rel')->where('id', $existsId);
            TenantScopeFilter::apply($query);
            $query->update($updatePayload);
            return 'updated';
        }

        Db::table('product_supplier_rel')->insert(TenantScopeFilter::fill($payload));
        return 'inserted';
    }

    public function upsertAction(array $payload): string
    {
        return $this->existingRelationId($payload) > 0 ? 'updated' : 'inserted';
    }

    public function delete(int $id, int $supplierId): bool
    {
        if ($id <= 0 || $supplierId <= 0) {
            return false;
        }

        $query = Db::table('product_supplier_rel')
            ->where('id', $id)
            ->where('supplier_id', $supplierId);
        TenantScopeFilter::apply($query);

        return $query->delete() > 0;
    }

    private function baseQuery(array $filters, int $supplierId)
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $query = Db::table('product_supplier_rel as rel')
            ->join('suppliers as s', 's.id', '=', 'rel.supplier_id')
            ->join('products as p', 'p.id', '=', 'rel.product_id')
            ->leftJoin('product_categories as pc', function ($join) use ($tenantId): void {
                $join->on('pc.id', '=', 'p.category_id');
                if ($tenantId > 0) {
                    $join->where('pc.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'p.unit_code');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('users as uu', function ($join) use ($tenantId): void {
                $join->on('uu.id', '=', 'rel.updated_by');
                if ($tenantId > 0) {
                    $join->where('uu.tenant_id', '=', $tenantId);
                }
            })
            ->whereNull('s.deleted_at')
            ->whereNull('p.deleted_at');
        TenantScopeFilter::apply($query, 'rel.tenant_id');
        TenantScopeFilter::apply($query, 's.tenant_id');
        TenantScopeFilter::apply($query, 'p.tenant_id');

        if ($supplierId > 0) {
            $query->where('rel.supplier_id', $supplierId);
        }

        $productId = (int)($filters['product_id'] ?? 0);
        if ($productId > 0) {
            $query->where('rel.product_id', $productId);
        }

        $supplierInfo = trim((string)($filters['supplier_info'] ?? ''));
        if ($supplierInfo !== '') {
            $query->where(function ($builder) use ($supplierInfo): void {
                $builder->where('s.supplier_no', 'like', '%' . $supplierInfo . '%')
                    ->orWhere('s.name', 'like', '%' . $supplierInfo . '%')
                    ->orWhere('s.contact_name', 'like', '%' . $supplierInfo . '%')
                    ->orWhere('s.phone', 'like', '%' . $supplierInfo . '%');
            });
        }

        $productInfo = trim((string)($filters['product_info'] ?? ''));
        if ($productInfo !== '') {
            $query->where(function ($builder) use ($productInfo): void {
                $builder->where('p.product_no', 'like', '%' . $productInfo . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $productInfo . '%')
                    ->orWhere('p.name_zh', 'like', '%' . $productInfo . '%')
                    ->orWhere('p.name_en', 'like', '%' . $productInfo . '%');
            });
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('p.remark', 'like', '%' . $remark . '%');
        }

        return $query;
    }

    private function existingRelationId(array $payload): int
    {
        $query = Db::table('product_supplier_rel')
            ->where('product_id', (int)$payload['product_id'])
            ->where('supplier_id', (int)$payload['supplier_id']);
        TenantScopeFilter::apply($query);

        return (int)($query->value('id') ?? 0);
    }

    public function clearProductDefault(int $productId, int $supplierId): void
    {
        $query = Db::table('product_supplier_rel')
            ->where('product_id', $productId)
            ->where('supplier_id', '<>', $supplierId);
        TenantScopeFilter::apply($query);
        $query->update(['is_default' => 0]);
    }

    private function normalize(array $row): array
    {
        $row['supplier_sku'] = (string)($row['supplier_sku'] ?? '');
        $row['tax_rate'] = (string)($row['tax_rate'] ?? '0');
        $row['is_default_text'] = (int)($row['is_default'] ?? 0) === 1 ? '是' : '否';
        $row['rel_remark'] = (string)($row['rel_remark'] ?? '');
        $row['updated_at_display'] = (string)($row['updated_at'] ?? '');
        return $row;
    }
}
