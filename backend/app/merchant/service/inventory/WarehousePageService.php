<?php

declare(strict_types=1);

namespace app\merchant\service\inventory;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\model\InventoryAudit;
use app\merchant\model\InventoryInOrder;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\StockLedger;
use app\merchant\model\Warehouse;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class WarehousePageService extends BaseService
{
    /** 删除字典选项之前检查引用关系的模型。 */
    private const array REFERENCE_MODELS = [
        PurchaseOrder::class,
        InventoryInOrder::class,
        InventoryOutOrder::class,
        StockLedger::class,
        InventoryAudit::class,
    ];

    public function page(PaginationDTO $pageQuery, array $filters): array
    {
        $query = Warehouse::queryList();
        Warehouse::applyListFilters($query, $filters);

        $total = (int)(clone $query)->count('w.id');
        $items = $query->orderBy(Warehouse::resolveListSortBy($pageQuery->sortBy), $pageQuery->sortOrder)
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get()
            ->map(static fn ($row) => Warehouse::normalizeListRow($row->toArray()))
            ->values()
            ->toArray();

        return ['items' => $items, 'total' => $total];
    }

    public function save(array $payload, int $currentUserId): void
    {
        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '') {
            throw new BusinessException('仓库名称不能为空');
        }

        $now = Warehouse::nowString();
        $data = [
            'warehouse_no' => trim((string)($payload['bianhao'] ?? '')),
            'name' => $name,
            'contact_name' => trim((string)($payload['lxr'] ?? '')),
            'phone' => trim((string)($payload['tel'] ?? '')),
            'zip_code' => trim((string)($payload['youbian'] ?? '')),
            'address' => trim((string)($payload['address'] ?? '')),
            'remark' => trim((string)($payload['beizhu'] ?? '')),
            'updated_at' => $now,
        ];

        if ($currentUserId > 0) {
            $data['updated_by'] = $currentUserId;
        }

        $id = (int)($payload['id'] ?? 0);
        $this->assertWarehouseNumberAvailable($data['warehouse_no'], $id);
        if ($id > 0) {
            Warehouse::queryNotDeleted()->whereKey($id)->update($data);
            return;
        }

        if ($data['warehouse_no'] === '') {
            $data['warehouse_no'] = 'WH' . date('YmdHis') . (string)random_int(10, 99);
        }
        if ($currentUserId > 0) {
            $data['created_by'] = $currentUserId;
        }
        $data['created_at'] = $now;

        Warehouse::query()->create(TenantScopeFilter::fill($data));
    }

    /** 锁定待删除的仓库，等正在进行的库存写入结束后再检查引用。 */
    public function delete(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        return Db::transaction(function () use ($ids): bool {
            $warehouseIds = Warehouse::queryNotDeleted()->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if ($warehouseIds === []) {
                return false;
            }
            $this->assertNotReferenced($warehouseIds);

            return Warehouse::queryNotDeleted()->whereIn('id', $warehouseIds)
                ->update(['deleted_at' => Warehouse::nowString()]) > 0;
        });
    }

    private function assertWarehouseNumberAvailable(string $warehouseNo, int $excludeId): void
    {
        if ($warehouseNo === '') {
            return;
        }

        $query = Warehouse::query()->where('warehouse_no', $warehouseNo);
        TenantScopeFilter::apply($query);
        if ($excludeId > 0) {
            $query->where('id', '<>', $excludeId);
        }
        if ($query->exists()) {
            throw new BusinessException('仓库编号已存在');
        }
    }

    private function assertNotReferenced(array $ids): void
    {
        foreach (self::REFERENCE_MODELS as $modelClass) {
            $query = $modelClass::query()->whereIn('warehouse_id', $ids);
            TenantScopeFilter::apply($query);
            if ($query->exists()) {
                throw new BusinessException('仓库已有业务或库存记录，不能删除');
            }
        }
    }
}
