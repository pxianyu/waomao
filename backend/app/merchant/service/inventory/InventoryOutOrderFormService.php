<?php

declare(strict_types=1);

namespace app\merchant\service\inventory;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use Carbon\Carbon;
use app\merchant\model\InventoryOutItem;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\Product;
use app\merchant\model\StockLedger;
use app\merchant\model\Warehouse;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\system\DocumentNumberService;
use app\merchant\support\PublicImageUrl;
use support\Db;

final class InventoryOutOrderFormService
{
    /** 系统为出库单生成编号时使用的前缀。 */
    private const string NO_PREFIX = 'OUT';
    /** 表单支持读写的自定义字段。 */
    private const array CUSTOM_FIELD_KEYS = [
        'attr1',
        'attr2',
        'attr3',
        'attr4',
        'attr5',
        'attr6',
        'attr7',
        'attr8',
        'attr9',
        'attr10',
    ];
    /** 当前业务列表的商品展示列。 */
    private const array PRODUCT_COLUMNS = [
        'p.id',
        'p.product_no',
        'p.sku_no',
        'p.name_zh',
        'p.pic',
        'p.spec_zh',
        'p.attr1',
        'p.unit_code',
        'pc.name as category_name',
        'u.unit_name',
        'p.updated_at',
    ];

    public function pagePayload(int $currentUserId): array
    {
        $warehouses = array_map(static fn (array $row): array => [
            'id' => (int)$row['value'],
            'name' => (string)$row['label'],
        ], Warehouse::enabledOptions());
        return [
            'title' => '添加出库单【其他出库单】',
            'current_user_id' => $currentUserId,
            'warehouses' => $warehouses,
            'default_warehouse_id' => $this->defaultWarehouseId($warehouses),
            'default_date' => Carbon::now()->format('Y-m-d'),
            'custom_fields' => [],
            'defaults' => [
                'customer_name' => '',
                'attr1' => '',
                'attr2' => '',
                'attr3' => '',
                'attr4' => '',
                'attr5' => '',
                'attr6' => '',
                'attr7' => '',
                'attr8' => '',
                'attr9' => '',
                'attr10' => '',
            ],
        ];
    }

    public function productPage(PaginationDTO $pageQuery, array $filters): array
    {
        $warehouseId = max(0, (int)($filters['warehouse_id'] ?? 0));
        if ($warehouseId <= 0) {
            return ['items' => [], 'total' => 0];
        }

        $stockSubQuery = StockLedger::query()
            ->from('stock_ledgers as sl')
            ->where('sl.warehouse_id', $warehouseId)
            ->selectRaw('sl.product_id, ' . StockLedger::stockQtyExpression('sl') . ' as stock_qty')
            ->groupBy('sl.product_id');
        TenantScopeFilter::apply($stockSubQuery, 'sl.tenant_id');

        $query = Product::queryAuditPickerBase()
            ->leftJoinSub($stockSubQuery, 'stock_summary', function ($join): void {
                $join->on('stock_summary.product_id', '=', 'p.id');
            });

        $this->applyProductFilters($query, $filters);

        $total = (int)(clone $query)->count('p.id');
        $rows = $query->orderByDesc('p.id')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->select(self::PRODUCT_COLUMNS)
            ->selectRaw('COALESCE(stock_summary.stock_qty, 0) as stock_qty')
            ->get()
            ->toArray();

        return [
            'items' => array_map(fn (array $row): array => $this->buildProductRow($row), $rows),
            'total' => $total,
        ];
    }

    public function save(array $payload, int $currentUserId): array
    {
        $warehouseId = max(0, (int)($payload['warehouse_id'] ?? $payload['cangku_id'] ?? 0));
        if ($warehouseId <= 0) {
            throw new BusinessException('请选择出库仓库');
        }

        $warehouse = $this->warehouseRow($warehouseId);
        $outDate = $this->normalizeDate((string)($payload['out_date'] ?? $payload['djdate'] ?? ''));
        $remark = trim((string)($payload['remark'] ?? $payload['beizhu'] ?? ''));
        $customerName = trim((string)($payload['customer_name'] ?? ''));
        $items = $this->normalizeItems($payload['items_json'] ?? $payload['items'] ?? []);
        $ownerUserId = $currentUserId > 0 ? $currentUserId : null;
        $customAttrs = $this->normalizeCustomAttrs($payload);

        StockLedger::readCommittedForNextTransaction();
        return Db::connection()->transaction(function () use ($warehouse, $outDate, $remark, $customerName, $items, $ownerUserId, $customAttrs): array {
            $tenantId = TenantScopeFilter::currentTenantId();
            StockLedger::lockWarehouseProducts($tenantId, (int)$warehouse['id'], array_column($items, 'product_id'));
            $now = InventoryOutOrder::nowString();
            $numbers = new DocumentNumberService();
            $record = InventoryOutOrder::query()->create(TenantScopeFilter::fill([
                'out_no' => $numbers->temporary('chukudan', 'CK'),
                'source_type' => 'OTHER',
                'source_id' => 0,
                'warehouse_id' => (int)$warehouse['id'],
                'out_date' => $outDate,
                'status' => 'CREATED',
                'remark' => $remark,
                'customer_name' => $customerName,
                'owner_user_id' => $ownerUserId,
                'created_at' => $now,
                'updated_at' => $now,
            ] + $customAttrs));
            $numbers->assign($record, 'out_no', 'chukudan', 'CK');

            InventoryOutItem::query()->insert(TenantScopeFilter::fillRows($this->itemRows((int)$record->id, $items, $now)));
            StockLedger::query()->insert(TenantScopeFilter::fillRows($this->ledgerRows((int)$warehouse['id'], (int)$record->id, $items, $now)));
            StockLedger::assertSharedStock($tenantId, (int)$warehouse['id'], array_fill_keys(array_column($items, 'product_id'), null));

            return [
                'id' => (int)$record->id,
                'out_no' => (string)$record->out_no,
                'item_count' => count($items),
            ];
        });
    }

    private function defaultWarehouseId(array $warehouses): int
    {
        foreach ($warehouses as $row) {
            if (trim((string)($row['name'] ?? '')) === '北京仓库') {
                return (int)($row['id'] ?? 0);
            }
        }

        return (int)($warehouses[0]['id'] ?? 0);
    }

    private function warehouseRow(int $warehouseId): array
    {
        $warehouse = Warehouse::queryEnabled()
            ->whereNull('deleted_at')
            ->find($warehouseId, ['id', 'name']);
        if ($warehouse === null) {
            throw new BusinessException('出库仓库不存在');
        }

        return ['id' => (int)$warehouse->id, 'name' => (string)$warehouse->name];
    }

    private function applyProductFilters($query, array $filters): void
    {
        $keyword = trim((string)($filters['keyword'] ?? ''));
        $name = trim((string)($filters['name_zh'] ?? ''));
        $spec = trim((string)($filters['spec_zh'] ?? ''));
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
            $query->where('p.spec_zh', 'like', '%' . $spec . '%');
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
                $builder->whereIn('p.product_no', $codes)
                    ->orWhereIn('p.sku_no', $codes);
            });
        }
    }

    private function buildProductRow(array $row): array
    {
        $row['stock_qty'] = (float)($row['stock_qty'] ?? 0);
        $row['pic_url'] = PublicImageUrl::normalize((string)($row['pic'] ?? ''));
        return $row;
    }

    private function normalizeItems(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded) || $decoded === []) {
            throw new BusinessException('出库明细不能为空');
        }

        $normalized = [];
        foreach ($decoded as $row) {
            $productId = (int)($row['product_id'] ?? 0);
            $quantity = round((float)($row['quantity'] ?? 0), 4);
            if ($productId <= 0 || $quantity <= 0) {
                continue;
            }

            $normalized[$productId] = [
                'product_id' => $productId,
                'quantity' => $quantity,
                'remark' => trim((string)($row['remark'] ?? '')),
            ];
        }
        if ($normalized === []) {
            throw new BusinessException('请至少填写一条有效出库明细');
        }

        $productMap = Product::queryNotDeleted('p')
            ->whereIn('p.id', array_keys($normalized))
            ->get(['p.id', 'p.unit_code'])
            ->mapWithKeys(static fn ($row): array => [(int)$row['id'] => ['unit_code' => (string)($row['unit_code'] ?? '')]])
            ->toArray();
        $items = [];
        foreach ($normalized as $productId => $row) {
            if (!isset($productMap[$productId])) {
                continue;
            }

            $items[] = [
                'product_id' => $productId,
                'quantity' => (float)$row['quantity'],
                'remark' => (string)$row['remark'],
                'unit_code' => (string)($productMap[$productId]['unit_code'] ?? ''),
            ];
        }

        if ($items === []) {
            throw new BusinessException('出库产品不存在或已删除');
        }

        return $items;
    }

    private function normalizeCustomAttrs(array $payload): array
    {
        $items = [];
        foreach (self::CUSTOM_FIELD_KEYS as $fieldKey) {
            $items[$fieldKey] = trim((string)($payload[$fieldKey] ?? ''));
        }

        return $items;
    }

    private function itemRows(int $orderId, array $items, string $now): array
    {
        return array_map(static fn (array $item): array => [
            'inventory_out_order_id' => $orderId,
            'product_id' => (int)$item['product_id'],
            'quantity' => (float)$item['quantity'],
            'unit_code' => (string)$item['unit_code'],
            'remark' => (string)$item['remark'],
            'created_at' => $now,
        ], $items);
    }

    private function ledgerRows(int $warehouseId, int $orderId, array $items, string $now): array
    {
        return array_map(static fn (array $item): array => [
            'warehouse_id' => $warehouseId,
            'product_id' => (int)$item['product_id'],
            'change_type' => 'OUT',
            'change_qty' => (float)$item['quantity'],
            'source_type' => 'OUT_ORDER',
            'source_id' => $orderId,
            'occurred_at' => $now,
            'created_at' => $now,
        ], $items);
    }

    private function normalizeDate(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return Carbon::now()->format('Y-m-d');
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            throw new BusinessException('出库日期格式错误');
        }
    }

    private function splitBatchCodes(string $input): array
    {
        if (trim($input) === '') {
            return [];
        }

        $parts = preg_split('/[\s,，;；]+/u', trim($input)) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $parts), static fn (string $code): bool => $code !== '')));
    }
}
