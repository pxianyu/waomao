<?php

declare(strict_types=1);

namespace app\merchant\service\inventory;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\merchant\model\StockLedger;
use app\merchant\model\InventoryAudit;
use app\merchant\model\InventoryAuditItem;
use app\merchant\model\Product;
use app\merchant\model\Warehouse;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\support\PublicImageUrl;
use support\Db;

final class InventoryAuditFormService
{
    /** 系统为盘点单生成编号时使用的前缀。 */
    private const string AUDIT_NO_PREFIX = 'PD';
    /** 单据编号随机后缀最小值。 */
    private const int RANDOM_SUFFIX_MIN = 0;
    /** 单据编号随机后缀最大值。 */
    private const int RANDOM_SUFFIX_MAX = 999;
    /** 单据编号随机后缀的补零宽度。 */
    private const int RANDOM_SUFFIX_LENGTH = 3;
    /** 当前业务列表的商品展示列。 */
    private const array PRODUCT_COLUMNS = [
        'p.id',
        'p.product_no',
        'p.sku_no',
        'p.name_zh',
        'p.name_en',
        'p.pic',
        'p.spec_en',
        'p.hs_code',
        'p.attr1',
        'p.package_unit',
        'p.inner_qty',
        'p.volume_m3',
        'p.gross_weight',
        'p.net_weight',
        'p.updated_at',
        'p.created_at',
        'pc.name as category_name',
        'u.unit_name',
        'updated_user.nickname as updated_by_name',
        'created_user.nickname as created_by_name',
    ];

    public function pagePayload(int $currentUserId): array
    {
        return [
            'title' => '创建盘点',
            'warehouses' => array_map(
                static fn (array $option): array => [
                    'id' => (int)($option['value'] ?? 0),
                    'name' => (string)($option['label'] ?? ''),
                ],
                Warehouse::enabledOptions()
            ),
        ];
    }

    public function productPage(PaginationDTO $pageQuery, array $filters): array
    {
        $warehouseId = max(0, (int)($filters['warehouse_id'] ?? 0));
        $query = Product::queryAuditPickerBase();
        $this->applyProductFilters($query, $filters);

        $total = (int)(clone $query)->count('p.id');
        $rows = $query->orderByDesc('p.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get(self::PRODUCT_COLUMNS)
            ->toArray();

        $productIds = array_map(static fn (array $row): int => (int)($row['id'] ?? 0), $rows);
        $stockMap = StockLedger::stockQtyMapByWarehouse($warehouseId, $productIds);

        return [
            'items' => array_map(fn (array $row): array => $this->buildProductRow($row, $stockMap), $rows),
            'total' => $total,
        ];
    }

    public function save(array $payload, int $currentUserId): array
    {
        $warehouseId = max(0, (int)($payload['warehouse_id'] ?? 0));
        if ($warehouseId <= 0) {
            throw new BusinessException('请选择仓库');
        }

        $items = $this->normalizeItems($payload['items_json'] ?? $payload['items'] ?? []);
        $remark = trim((string)($payload['remark'] ?? ''));
        $userId = $currentUserId > 0 ? $currentUserId : null;

        StockLedger::readCommittedForNextTransaction();
        return Db::connection()->transaction(function () use ($warehouseId, $items, $remark, $userId): array {
            $tenantId = TenantScopeFilter::currentTenantId();
            $now = InventoryAudit::nowString();
            $productIds = array_column($items, 'product_id');
            StockLedger::lockWarehouseProducts($tenantId, $warehouseId, $productIds);
            $systemQtyMap = StockLedger::stockQtyMapByWarehouse($warehouseId, $productIds);
            $numbers = new DocumentNumberService();
            $audit = InventoryAudit::query()->create(TenantScopeFilter::fill([
                'audit_no' => $numbers->temporary('pandiandan', 'PD'),
                'warehouse_id' => $warehouseId,
                'audit_date' => date('Y-m-d'),
                'status' => 'DONE',
                'owner_user_id' => $userId,
                'remark' => $remark,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $numbers->assign($audit, 'audit_no', 'pandiandan', 'PD');
            $audit = $audit->toArray();

            $auditRows = [];
            $adjustRows = [];
            foreach ($items as $item) {
                $systemQty = (float)($systemQtyMap[$item['product_id']] ?? 0);
                $diffQty = round($item['actual_qty'] - $systemQty, 4);
                $auditRows[] = $this->buildAuditItemRow((int)$audit['id'], $item, $systemQty, $diffQty, $now);
                if ($diffQty !== 0.0) {
                    $adjustRows[] = $this->buildAdjustLedgerRow($warehouseId, $item['product_id'], (int)$audit['id'], $diffQty, $now);
                }
            }

            InventoryAuditItem::query()->insert(TenantScopeFilter::fillRows($auditRows));
            if ($adjustRows !== []) {
                StockLedger::query()->insert(TenantScopeFilter::fillRows($adjustRows));
                StockLedger::assertSharedStock($tenantId, $warehouseId, array_fill_keys(array_column($adjustRows, 'product_id'), null));
            }

            return ['id' => (int)$audit['id'], 'audit_no' => (string)$audit['audit_no'], 'item_count' => count($auditRows)];
        });
    }

    public function detailPayload(int $auditId): array
    {
        $audit = InventoryAudit::queryList()->where('ia.id', $auditId)->first();
        if ($audit === null) {
            throw new BusinessException('盘点记录不存在');
        }

        $items = InventoryAuditItem::queryDetail($auditId)->orderBy('iai.id')->get()->toArray();
        return [
            'title' => '盘点详情',
            'summary' => $this->detailSummary($audit->toArray(), count($items)),
            'headers' => ['产品编号', '产品货号', '产品名称', '产品类型', '单位', '系统库存', '盘点数量', '差异数量', '备注'],
            'rows' => array_map(fn (array $row): array => $this->detailRow($row), $items),
        ];
    }

    public function delete(array $ids): int
    {
        $idList = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($idList === []) {
            throw new BusinessException('请先选择盘点单');
        }

        StockLedger::readCommittedForNextTransaction();
        return Db::connection()->transaction(function () use ($idList): int {
            $tenantId = TenantScopeFilter::currentTenantId();
            $auditIds = InventoryAudit::query()->where('tenant_id', $tenantId)->whereIn('id', $idList)
                ->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $ledgerDeleteQuery = StockLedger::query()
                ->where('source_type', 'AUDIT')
                ->whereIn('source_id', $auditIds);
            TenantScopeFilter::apply($ledgerDeleteQuery);
            $productsByWarehouse = [];
            foreach ((clone $ledgerDeleteQuery)->get(['warehouse_id', 'product_id']) as $row) {
                $productsByWarehouse[$row->warehouse_id][$row->product_id] = null;
            }
            ksort($productsByWarehouse, SORT_NUMERIC);
            foreach ($productsByWarehouse as $warehouseId => $products) {
                StockLedger::lockWarehouseProducts($tenantId, $warehouseId, array_keys($products), false);
            }
            $ledgerDeleteQuery->delete();
            foreach ($productsByWarehouse as $warehouseId => $products) {
                StockLedger::assertSharedStock($tenantId, $warehouseId, $products);
            }
            $itemDeleteQuery = InventoryAuditItem::query()
                ->whereIn('inventory_audit_id', $auditIds);
            TenantScopeFilter::apply($itemDeleteQuery);
            $itemDeleteQuery->delete();

            $deleteQuery = InventoryAudit::query()
                ->whereIn('id', $auditIds);
            TenantScopeFilter::apply($deleteQuery);
            return $deleteQuery->delete();
        });
    }

    private function applyProductFilters($query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        $name = trim((string)($filters['name_zh'] ?? ''));
        $spec = trim((string)($filters['spec_en'] ?? ''));
        $attr1 = trim((string)($filters['attr1'] ?? ''));
        $batch = trim((string)($filters['batch_keyword'] ?? ''));
        $categoryId = max(0, (int)($filters['category_id'] ?? $filters['type_id'] ?? 0));

        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('p.product_no', 'like', '%' . $keyword . '%')
                    ->orWhere('p.sku_no', 'like', '%' . $keyword . '%');
            });
        }
        if ($name !== '') {
            $query->where('p.name_zh', 'like', '%' . $name . '%');
        }
        if ($spec !== '') {
            $query->where('p.spec_en', 'like', '%' . $spec . '%');
        }
        if ($attr1 !== '') {
            $query->where('p.attr1', 'like', '%' . $attr1 . '%');
        }
        if ($categoryId > 0) {
            $query->where('p.category_id', $categoryId);
        }
        $codes = $this->splitBatchCodes($batch);
        if ($codes !== []) {
            $query->where(function ($builder) use ($codes): void {
                $builder->whereIn('p.product_no', $codes)->orWhereIn('p.sku_no', $codes);
            });
        }
    }

    private function buildProductRow(array $row, array $stockMap): array
    {
        $productId = (int)($row['id'] ?? 0);
        $row['stock_qty'] = (float)($stockMap[$productId] ?? 0);
        $row['pic_url'] = PublicImageUrl::normalize((string)($row['pic'] ?? ''));
        return $row;
    }

    private function normalizeItems(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded) || $decoded === []) {
            throw new BusinessException('盘点明细不能为空');
        }

        $items = [];
        foreach ($decoded as $row) {
            $productId = (int)($row['product_id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $items[$productId] = [
                'product_id' => $productId,
                'actual_qty' => round((float)($row['actual_qty'] ?? 0), 4),
                'remark' => trim((string)($row['remark'] ?? '')),
            ];
        }

        if ($items === []) {
            throw new BusinessException('盘点明细不能为空');
        }
        return array_values($items);
    }

    private function buildAuditItemRow(int $auditId, array $item, float $systemQty, float $diffQty, string $now): array
    {
        return [
            'inventory_audit_id' => $auditId,
            'product_id' => $item['product_id'],
            'system_qty' => $systemQty,
            'actual_qty' => $item['actual_qty'],
            'diff_qty' => $diffQty,
            'remark' => $item['remark'],
            'created_at' => $now,
        ];
    }

    private function buildAdjustLedgerRow(int $warehouseId, int $productId, int $auditId, float $diffQty, string $now): array
    {
        return [
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'change_type' => 'ADJUST',
            'change_qty' => $diffQty,
            'source_type' => 'AUDIT',
            'source_id' => $auditId,
            'occurred_at' => $now,
            'created_at' => $now,
        ];
    }

    private function detailSummary(array $audit, int $itemCount): array
    {
        return [
            ['label' => '盘点编号', 'value' => (string)($audit['audit_no'] ?? '')],
            ['label' => '盘点状态', 'value' => $this->statusText((string)($audit['status'] ?? ''))],
            ['label' => '盘点仓库', 'value' => (string)($audit['warehouse_name'] ?? '-')],
            ['label' => '盘点日期', 'value' => (string)($audit['audit_date'] ?? '-')],
            ['label' => '备注', 'value' => (string)($audit['remark'] ?? '-') ?: '-'],
            ['label' => '创建人', 'value' => (string)($audit['created_by_name'] ?? '-') ?: '-'],
            ['label' => '更新时间', 'value' => (string)($audit['updated_at'] ?? '-') ?: '-'],
            ['label' => '产品数量', 'value' => (string)$itemCount],
        ];
    }

    private function detailRow(array $row): array
    {
        return [
            (string)($row['product_no'] ?? ''),
            (string)($row['sku_no'] ?? ''),
            (string)($row['name_zh'] ?? ''),
            (string)($row['category_name'] ?? ''),
            (string)($row['unit_name'] ?? ''),
            $this->formatNumber((float)($row['system_qty'] ?? 0)),
            $this->formatNumber((float)($row['actual_qty'] ?? 0)),
            $this->formatNumber((float)($row['diff_qty'] ?? 0)),
            (string)($row['remark'] ?? ''),
        ];
    }

    private function splitBatchCodes(string $batch): array
    {
        if ($batch === '') {
            return [];
        }
        return array_values(array_unique(array_filter(preg_split('/[\s,，]+/', $batch) ?: [])));
    }
    private function statusText(string $status): string
    {
        return match (strtoupper($status)) {
            'COUNTING' => '盘点中',
            'DONE' => '已完成',
            'CLOSED' => '已关闭',
            default => '新建',
        };
    }

    private function formatNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
