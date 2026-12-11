<?php

declare(strict_types=1);

namespace app\merchant\service\legacy;

use app\service\ExcelService;
use app\exception\BusinessException;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\TenantScopeFilter;
use support\Db;

class LegacyPageActionService
{
    public function clonePurchaseOrder(int $purchaseOrderId): array
    {
        if ($purchaseOrderId <= 0) {
            throw new BusinessException('采购单ID不能为空');
        }
        return Db::connection()->transaction(function () use ($purchaseOrderId): array {
            $source = PurchaseOrder::queryNotDeleted()->where('id', $purchaseOrderId)->first();
            if ($source === null) {
                throw new BusinessException('采购单不存在');
            }
            $sourceItemsQuery = PurchaseOrderItem::query()->where('purchase_order_id', $purchaseOrderId)->orderBy('id');
            TenantScopeFilter::apply($sourceItemsQuery);
            $sourceItems = $sourceItemsQuery->get()->toArray();
            $now = PurchaseOrder::nowString();
            $order = PurchaseOrder::query()->create(TenantScopeFilter::fill($this->clonePurchasePayload($source->toArray(), $now)))->toArray();
            $this->clonePurchaseItems((int)$order['id'], $sourceItems, $now);
            return ['order' => $order, 'item_count' => count($sourceItems)];
        });
    }

    public function exportPurchaseOrders(string $idsRaw): array
    {
        $rows = PurchaseOrder::queryNotDeleted()
            ->whereIn('id', $this->parseIds($idsRaw))
            ->orderBy('id')
            ->get(['id', 'purchase_no', 'sales_order_id', 'supplier_id', 'order_date', 'purchase_status_code', 'total_amount', 'paid_amount'])
            ->toArray();
        if ($rows === []) {
            throw new BusinessException('未找到可导出的采购订单');
        }
        return $this->writeCsvExport('purchase_merge', ['ID', '采购单号', '销售单ID', '供应商ID', '下单日期', '状态', '总金额', '已付金额'], $rows, [
            'id', 'purchase_no', 'sales_order_id', 'supplier_id', 'order_date', 'purchase_status_code', 'total_amount', 'paid_amount',
        ]);
    }

    public function exportShippingOrders(string $idsRaw): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        $rows = ShippingOrder::queryNotDeleted('sho')
            ->leftJoin('sales_orders as so', function ($join) use ($tenantId): void {
                $join->on('so.id', '=', 'sho.sales_order_id');
                if ($tenantId > 0) {
                    $join->where('so.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('service_providers as sp', function ($join) use ($tenantId): void {
                $join->on('sp.id', '=', 'sho.service_provider_id');
                if ($tenantId > 0) {
                    $join->where('sp.tenant_id', '=', $tenantId);
                }
            })
            ->whereIn('sho.id', $this->parseIds($idsRaw))
            ->orderBy('sho.id')
            ->get(['sho.id', 'sho.shipping_no', 'so.sales_no', 'sp.name as service_provider_name', 'sho.transport_mode_code', 'sho.consignment_date', 'sho.bill_of_lading_no', 'sho.status'])
            ->toArray();
        if ($rows === []) {
            throw new BusinessException('未找到可导出的出运单');
        }
        return $this->writeCsvExport('shipping_merge', ['ID', '出运单号', '销售订单编号', '服务商名称', '运输方式', '托运日期', '提单号', '状态'], $rows, [
            'id', 'shipping_no', 'sales_no', 'service_provider_name', 'transport_mode_code', 'consignment_date', 'bill_of_lading_no', 'status',
        ]);
    }

    private function clonePurchasePayload(array $source, string $now): array
    {
        unset($source['id']);
        $source['purchase_no'] = 'CGFD' . date('YmdHis') . str_pad((string)random_int(0, 99), 2, '0', STR_PAD_LEFT);
        $source['order_date'] = date('Y-m-d');
        $source['purchase_status_code'] = 'PENDING';
        $source['paid_amount'] = 0;
        $source['created_at'] = $now;
        $source['updated_at'] = $now;
        $source['deleted_at'] = null;
        $source['deleted_by'] = null;
        return $source;
    }

    private function clonePurchaseItems(int $newOrderId, array $sourceItems, string $now): void
    {
        if ($sourceItems === []) {
            return;
        }
        $rows = [];
        foreach ($sourceItems as $item) {
            unset($item['id']);
            $item['purchase_order_id'] = $newOrderId;
            $item['received_qty'] = 0;
            $item['created_at'] = $now;
            $item['updated_at'] = $now;
            $rows[] = $item;
        }
        PurchaseOrderItem::query()->insert(TenantScopeFilter::fillRows($rows));
    }

    private function parseIds(string $idsRaw): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $idsRaw)), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            throw new BusinessException('请先勾选记录');
        }
        return $ids;
    }

    private function writeCsvExport(string $prefix, array $headers, array $rows, array $keys): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        $dir = base_path('public/exports/legacy_actions/tenant_' . $tenantId);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导出目录创建失败');
        }
        $filename = $prefix . '_' . date('YmdHis') . '_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT) . '.csv';
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        ExcelService::csv($headers, array_map(
            static fn (array $row): array => array_map(static fn (string $key): string => (string)($row[$key] ?? ''), $keys),
            $rows
        ), $path);
        return [
            'file_name' => $filename,
            'file_path' => $path,
            'download_url' => '/exports/legacy_actions/tenant_' . $tenantId . '/' . $filename,
        ];
    }

}
