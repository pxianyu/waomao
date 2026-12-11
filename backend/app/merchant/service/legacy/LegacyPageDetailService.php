<?php

declare(strict_types=1);

namespace app\merchant\service\legacy;

use app\exception\BusinessException;
use app\merchant\model\Competitor;
use app\merchant\model\InventoryInItem;
use app\merchant\model\InventoryInOrder;
use app\merchant\model\InventoryOutItem;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\ProductCompetitorRel;
use app\merchant\model\ProductSupplierRel;
use app\merchant\model\StockLedger;
use app\merchant\model\Supplier;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\legacy\LegacyTemplateHelpRegistry;

class LegacyPageDetailService
{
    public function supplierProductSummary(int $supplierId): array
    {
        if ($supplierId <= 0) {
            throw new BusinessException('供应商ID不能为空');
        }
        $supplierQuery = Supplier::queryNotDeleted()->whereKey($supplierId);
        $supplier = $supplierQuery->first();
        if ($supplier === null) {
            throw new BusinessException('供应商不存在');
        }
        $rows = ProductSupplierRel::query()
            ->from('product_supplier_rel as rel')
            ->join('products as p', 'p.id', '=', 'rel.product_id')
            ->where('rel.supplier_id', $supplierId)
            ->whereNull('p.deleted_at')
            ->orderByDesc('rel.id')
            ->limit(500);
        TenantScopeFilter::apply($rows, 'rel.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        $rows = $rows->get(['p.product_no', 'p.name_zh', 'rel.purchase_price', 'rel.currency_code', 'rel.min_order_qty', 'rel.lead_time_days'])
            ->toArray();
        return [
            'title' => '供应商产品汇总',
            'subject' => (string)$supplier->name,
            'headers' => ['产品编号', '产品名称', '采购价', '币种', '起订量', '交期天数'],
            'rows' => $this->flattenRows($rows, ['product_no', 'name_zh', 'purchase_price', 'currency_code', 'min_order_qty', 'lead_time_days']),
            'note' => '仅展示已建立供应商关联关系的产品',
        ];
    }

    public function competitorProductSummary(int $competitorId): array
    {
        $competitor = $competitorId > 0 ? Competitor::queryNotDeleted()->whereKey($competitorId)->first() : null;
        if ($competitorId > 0 && $competitor === null) {
            throw new BusinessException('同行公司不存在');
        }
        $rows = ProductCompetitorRel::query()
            ->from('product_competitor_rel as rel')
            ->join('products as p', 'p.id', '=', 'rel.product_id')
            ->whereNull('p.deleted_at')
            ->orderByDesc('rel.id')
            ->limit(500);
        if ($competitorId > 0) {
            $rows->where('rel.competitor_id', $competitorId);
        }
        TenantScopeFilter::apply($rows, 'rel.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        $rows = $rows->get(['p.product_no', 'p.name_zh', 'p.reference_price', 'p.currency_code'])
            ->toArray();

        return [
            'title' => '同行产品汇总',
            'subject' => $competitor ? (string)$competitor->name : '全部同行',
            'headers' => ['产品编号', '产品名称', '参考价', '币种'],
            'rows' => $this->flattenRows($rows, ['product_no', 'name_zh', 'reference_price', 'currency_code']),
            'note' => '仅展示已建立同行关联关系的产品',
        ];
    }

    public function inOrderDetail(int $inOrderId): array
    {
        if ($inOrderId <= 0) {
            throw new BusinessException('入库单ID不能为空');
        }
        $order = InventoryInOrder::queryList()->where('iio.id', $inOrderId)->first();
        if ($order === null) {
            throw new BusinessException('入库单不存在');
        }
        $rows = InventoryInItem::query()
            ->from('inventory_in_items as ii')
            ->leftJoin('products as p', 'p.id', '=', 'ii.product_id')
            ->leftJoin('units as u', 'u.unit_code', '=', 'ii.unit_code')
            ->where('ii.inventory_in_order_id', $inOrderId)
            ->orderBy('ii.id');
        TenantScopeFilter::apply($rows, 'ii.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        TenantScopeFilter::apply($rows, 'u.tenant_id');
        $rows = $rows->get([
            'p.product_no',
            'p.sku_no',
            'p.name_zh',
            'p.pic',
            'u.unit_name',
            'ii.quantity',
            'ii.remark',
        ])
            ->toArray();
        $detailRows = [];
        foreach ($rows as $index => $row) {
            $detailRows[] = [
                $index + 1,
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                (string)($row['pic'] ?? ''),
                (string)($row['unit_name'] ?? ''),
                (string)($row['quantity'] ?? ''),
                (string)($row['remark'] ?? ''),
            ];
        }
        return [
            'title' => '入库明细',
            'subject' => (string)($order->in_no ?? ''),
            'meta' => [
                'warehouse_name' => (string)($order->warehouse_name ?? ''),
                'in_date' => (string)($order->in_date ?? ''),
                'remark' => (string)($order->remark ?? ''),
                'created_by_name' => (string)($order->created_by_name ?? ''),
                'created_at' => (string)($order->created_at ?? ''),
                'updated_by_name' => (string)($order->updated_by_name ?? ''),
                'updated_at' => (string)($order->updated_at ?? ''),
            ],
            'headers' => ['编号', '产品编号', '产品货号', '产品名称', '产品图片', '单位', '入库数量', '备注'],
            'rows' => $detailRows,
            'note' => '',
        ];
    }

    public function outOrderDetail(int $outOrderId): array
    {
        if ($outOrderId <= 0) {
            throw new BusinessException('出库单ID不能为空');
        }
        $order = InventoryOutOrder::queryList()->where('ioo.id', $outOrderId)->first();
        if ($order === null) {
            throw new BusinessException('出库单不存在');
        }
        $rows = InventoryOutItem::query()
            ->from('inventory_out_items as oi')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('units as u', 'u.unit_code', '=', 'oi.unit_code')
            ->where('oi.inventory_out_order_id', $outOrderId)
            ->orderBy('oi.id');
        TenantScopeFilter::apply($rows, 'oi.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        TenantScopeFilter::apply($rows, 'u.tenant_id');
        $rows = $rows->get([
            'p.product_no',
            'p.sku_no',
            'p.name_zh',
            'p.pic',
            'u.unit_name',
            'p.spec_zh',
            'oi.quantity',
            'oi.remark',
        ])
            ->toArray();
        $detailRows = [];
        foreach ($rows as $index => $row) {
            $detailRows[] = [
                $index + 1,
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_zh'] ?? ''),
                (string)($row['pic'] ?? ''),
                (string)($row['unit_name'] ?? ''),
                (string)($row['spec_zh'] ?? ''),
                (string)($row['quantity'] ?? ''),
                (string)($row['remark'] ?? ''),
            ];
        }
        return [
            'title' => '出库明细',
            'subject' => (string)($order->out_no ?? ''),
            'meta' => [
                'warehouse_name' => (string)($order->warehouse_name ?? ''),
                'out_date' => (string)($order->out_date ?? ''),
                'remark' => (string)($order->remark ?? ''),
                'created_by_name' => (string)($order->created_by_name ?? ''),
                'created_at' => (string)($order->created_at ?? ''),
                'updated_by_name' => (string)($order->updated_by_name ?? ''),
                'updated_at' => (string)($order->updated_at ?? ''),
            ],
            'headers' => ['编号', '产品编号', '产品货号', '产品名称', '产品图片', '单位', '规格描述(中文)', '数量', '备注'],
            'rows' => $detailRows,
            'note' => '',
        ];
    }

    public function templateDictionary(): array
    {
        return [
            'title' => '模板字典参考',
            'sections' => LegacyTemplateHelpRegistry::dictionarySections(),
        ];
    }

    public function templateGuide(): array
    {
        return LegacyTemplateHelpRegistry::guidePayload();
    }

    public function stockDetail(string $stockKey): array
    {
        [$warehouseId, $productId] = $this->parseStockKey($stockKey);
        $rows = StockLedger::query()
            ->from('stock_ledgers as sl')
            ->leftJoin('products as p', 'p.id', '=', 'sl.product_id')
            ->where('sl.warehouse_id', $warehouseId)
            ->where('sl.product_id', $productId)
            ->orderByDesc('sl.id')
            ->limit(200);
        TenantScopeFilter::apply($rows, 'sl.tenant_id');
        TenantScopeFilter::apply($rows, 'p.tenant_id');
        $rows = $rows->get(['sl.change_type', 'sl.change_qty', 'sl.source_type', 'sl.source_id', 'sl.occurred_at', 'p.product_no', 'p.name_zh'])
            ->toArray();
        return [
            'title' => '库存明细',
            'subject' => '仓库ID: ' . $warehouseId . ' | 产品ID: ' . $productId,
            'headers' => ['产品编号', '产品名称', '变动类型', '变动数量', '来源类型', '来源ID', '发生时间'],
            'rows' => $this->flattenRows($rows, ['product_no', 'name_zh', 'change_type', 'change_qty', 'source_type', 'source_id', 'occurred_at']),
            'note' => '',
        ];
    }

    public function moreActions(string $scene): array
    {
        $map = [
            'custom_list' => ['三天跟进视图', '一周跟进视图', '一月跟进视图'],
            'product_list' => ['批量导出', '批量标签打印'],
            'gongyingshang_list' => ['供应商对账汇总', '供应商标签导出'],
            'tonghang_list' => ['同行跟踪备注', '同行价格快照导出'],
            'yw_baojiadan_list' => ['批量打印报价单', '批量导出报价单'],
            'yw_xiaoshoudingdan_list' => ['批量打印销售单', '批量导出销售单'],
            'yw_caigoudingdan_list' => ['批量打印采购单', '批量更新状态'],
            'yw_chuyun_list' => ['批量打印出运单', '运输异常批注'],
            'cw_lirun_list' => ['利润汇总导出', '提成汇总导出'],
            'cw_yingfukuan_list' => ['批量核销建议', '应付账龄导出'],
            'cw_caigou_yifukuan_list' => ['付款流水导出', '付款凭证汇总'],
            'cw_yingshoukuan_list' => ['批量催收提醒', '应收账龄导出'],
            'cw_xiaoshou_yishoukuan_list' => ['收款流水导出', '收款凭证汇总'],
            'cw_xiaoshou_yingfukuan_list' => ['销售应付账龄导出', '核销建议'],
            'cw_xiaoshou_yifukuan_list' => ['销售付款流水导出', '付款凭证汇总'],
            'kc_kucun_list' => ['库存导出', '导出盘点', '入库明细', '出库明细'],
        ];
        $items = $map[$scene] ?? ['暂无扩展动作'];
        return [
            'title' => '更多动作',
            'subject' => '场景: ' . $scene,
            'headers' => ['动作项'],
            'rows' => array_map(static fn (string $name): array => [$name], $items),
            'note' => '当前优先补齐核心主流程动作，更多菜单可继续按原版逐项接入',
        ];
    }

    private function flattenRows(array $rows, array $keys): array
    {
        return array_map(static function (array $row) use ($keys): array {
            $result = [];
            foreach ($keys as $key) {
                $result[] = (string)($row[$key] ?? '');
            }
            return $result;
        }, $rows);
    }

    private function parseStockKey(string $stockKey): array
    {
        $parts = array_map('intval', explode('-', $stockKey));
        $warehouseId = $parts[0] ?? 0;
        $productId = $parts[1] ?? 0;
        if ($warehouseId <= 0 || $productId <= 0) {
            throw new BusinessException('库存记录ID无效');
        }
        return [$warehouseId, $productId];
    }
}
