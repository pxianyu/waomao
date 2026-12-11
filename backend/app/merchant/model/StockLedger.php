<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\database\tables\WarehouseStockLocksDataBase;
use app\exception\BusinessException;
use app\merchant\support\TenantScope;
use app\model\BaseModel;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use support\Db;

class StockLedger extends BaseModel
{
    protected $table = 'stock_ledgers';

    /** 仅为下一笔库存写入事务启用读已提交，等待商品锁后仍能读到最新库存。 */
    public static function readCommittedForNextTransaction(): void
    {
        Db::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }

    /** 在写入事务中按商品 ID 顺序锁定本次变更的仓库库存。 */
    public static function lockWarehouseProducts(int $tenantId, int $warehouseId, array $productIds, bool $enabled = true): void
    {
        $warehouse = Db::table('warehouses')->where(['tenant_id' => $tenantId, 'id' => $warehouseId])
            ->when($enabled, static fn ($query) => $query->where('status', 1)->whereNull('deleted_at'))
            ->sharedLock()->first(['id']);
        if (!$warehouse) {
            throw new BusinessException('仓库不存在或已停用');
        }
        $productIds = array_unique($productIds);
        sort($productIds, SORT_NUMERIC);
        $rows = [];
        foreach ($productIds as $productId) {
            $rows[] = ['tenant_id' => $tenantId, 'warehouse_id' => $warehouseId, 'product_id' => $productId];
        }
        // 主键冲突时的原地更新会取得对应商品的写锁，并持有到事务结束。
        Db::table(WarehouseStockLocksDataBase::TABLE)->upsert($rows, ['tenant_id', 'warehouse_id', 'product_id'], ['product_id']);
    }

    /** 检查本单商品的可用库存。null 表示写入后只核对原有预占。 */
    public static function assertSharedStock(int $tenantId, int $warehouseId, array $requested): void
    {
        if ($requested === []) {
            return;
        }
        // 调用方已取得商品锁，普通读可避免预占和流水的范围锁。
        $reserved = Db::table('dealer_stock_reservations')->where([
            'tenant_id' => $tenantId, 'accounting_store_id' => 0, 'warehouse_id' => $warehouseId,
        ])->whereIn('product_id', array_keys($requested))->get(['product_id', 'quantity']);
        foreach ($reserved as $line) {
            $requested[$line->product_id] = Money::add($requested[$line->product_id] ?? '0', $line->quantity);
        }
        $requested = array_filter($requested, static fn ($quantity): bool => $quantity !== null);
        if ($requested === []) {
            return;
        }
        $stock = Db::table('stock_ledgers as sl')->where(['sl.tenant_id' => $tenantId, 'sl.warehouse_id' => $warehouseId])
            ->whereIn('sl.product_id', array_keys($requested))->groupBy('sl.product_id')->select('sl.product_id')
            ->selectRaw(static::stockQtyExpression() . ' as quantity')->pluck('quantity', 'sl.product_id');
        foreach ($requested as $productId => $quantity) {
            if (Money::cmp($stock[$productId] ?? '0', $quantity) < 0) {
                throw new BusinessException('仓库可用库存不足或已有订货预占，商品 ID ' . $productId, 409);
            }
        }
    }

    public static function stockQtyExpression(string $alias = 'sl'): string
    {
        return "SUM(CASE WHEN {$alias}.change_type = 'IN' THEN {$alias}.change_qty WHEN {$alias}.change_type = 'OUT' THEN -{$alias}.change_qty ELSE {$alias}.change_qty END)";
    }

    public static function queryByProducts(array $productIds): Builder
    {
        $query = static::query()
            ->from('stock_ledgers as sl')
            ->whereIn('sl.product_id', $productIds);
        TenantScope::apply($query, 'sl.tenant_id');

        return $query;
    }

    public static function queryStockList(): Builder
    {
        $stockQty = static::stockQtyExpression('sl');
        $tenantId = TenantScope::currentTenantId();

        $query = static::query()
            ->from('stock_ledgers as sl')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'sl.product_id')
                    ->where('p.tenant_id', '=', $tenantId);
            })
            ->leftJoin('product_categories as pc', function ($join) use ($tenantId): void {
                $join->on('pc.id', '=', 'p.category_id')
                    ->where('pc.tenant_id', '=', $tenantId);
            })
            ->leftJoin('units as u', function ($join) use ($tenantId): void {
                $join->on('u.unit_code', '=', 'p.unit_code')
                    ->where('u.tenant_id', '=', $tenantId)
                    ->whereNull('u.deleted_at');
            })
            ->leftJoin('warehouses as w', function ($join) use ($tenantId): void {
                $join->on('w.id', '=', 'sl.warehouse_id')
                    ->where('w.tenant_id', '=', $tenantId);
            })
            ->whereNull('p.deleted_at')
            ->selectRaw("CONCAT(sl.warehouse_id, '-', sl.product_id) as id")
            ->selectRaw('sl.warehouse_id, sl.product_id')
            ->selectRaw('MIN(sl.id) as stock_row_id')
            ->selectRaw('MAX(p.product_no) as product_no')
            ->selectRaw('MAX(p.sku_no) as sku_no')
            ->selectRaw('MAX(p.name_zh) as name_zh')
            ->selectRaw('MAX(p.name_en) as name_en')
            ->selectRaw('MAX(p.pic) as pic')
            ->selectRaw('MAX(pc.name) as category_name')
            ->selectRaw('MAX(u.unit_name) as unit_name')
            ->selectRaw('MAX(u.unit_code) as unit_code')
            ->selectRaw('MAX(p.spec_en) as spec_en')
            ->selectRaw('MAX(p.hs_code) as hs_code')
            ->selectRaw('MAX(p.purchase_price) as purchase_price')
            ->selectRaw('MAX(p.sales_price) as sales_price')
            ->selectRaw('MAX(p.attr1) as attr1')
            ->selectRaw('MAX(p.package_unit) as package_unit')
            ->selectRaw(
                "MAX(COALESCE((SELECT pu.unit_code FROM units as pu WHERE pu.tenant_id = ? AND pu.deleted_at IS NULL AND pu.unit_name = p.package_unit ORDER BY pu.id LIMIT 1), p.package_unit, '')) as package_unit_code",
                [$tenantId]
            )
            ->selectRaw('MAX(p.inner_qty) as inner_qty')
            ->selectRaw('MAX(p.volume_m3) as volume_m3')
            ->selectRaw('MAX(p.gross_weight) as gross_weight')
            ->selectRaw('MAX(p.net_weight) as net_weight')
            ->selectRaw('MAX(w.name) as warehouse_name')
            ->selectRaw("{$stockQty} as stock_qty")
            ->groupBy('sl.warehouse_id', 'sl.product_id');
        TenantScope::apply($query, 'sl.tenant_id');

        return $query;
    }

    public static function stockQtyMapByProductIds(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $rows = static::queryByProducts($ids)
            ->selectRaw('sl.product_id, ' . static::stockQtyExpression('sl') . ' as stock_qty')
            ->groupBy('sl.product_id')
            ->get()
            ->toArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['product_id'] ?? 0)] = (float)($row['stock_qty'] ?? 0);
        }
        return $map;
    }

    /** 查询指定仓库中各商品的实际结存。 */
    public static function stockQtyMapByWarehouse(int $warehouseId, array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));
        if ($warehouseId <= 0 || $ids === []) {
            return [];
        }

        $rows = static::queryByProducts($ids)
            ->where('sl.warehouse_id', $warehouseId)
            ->selectRaw('sl.product_id, ' . static::stockQtyExpression('sl') . ' as stock_qty')
            ->groupBy('sl.product_id')
            ->get()
            ->toArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['product_id'] ?? 0)] = (float)($row['stock_qty'] ?? 0);
        }
        return $map;
    }
}
