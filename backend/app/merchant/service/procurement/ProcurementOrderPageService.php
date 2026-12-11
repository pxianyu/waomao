<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\exception\BusinessException;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\SalesOrder;
use app\merchant\model\DocTemplate;
use app\merchant\model\InventoryInItem;
use app\merchant\model\InventoryInOrder;
use app\merchant\model\PurchaseOrderFollowLog;
use app\merchant\model\Supplier;
use app\merchant\repository\support\TenantScopeFilter;

class ProcurementOrderPageService
{
    public function detailPage(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $products = PurchaseOrderItem::queryLegacyDetailRowsByPurchaseOrderId($purchaseOrderId)->get()->toArray();
        $builder = new ProcurementOrderPageRowBuilder();

        return [
            'title' => '采购订单详情',
            'subject' => (string)$order->purchase_no,
            'stats' => [
                ['label' => '供应商名称', 'value' => (string)($order->supplier_name ?? '')],
                ['label' => '订单状态', 'value' => PurchaseOrder::purchaseStatusText((string)($order->purchase_status_code ?? ''))],
                ['label' => '付款状态', 'value' => PurchaseOrder::paymentStatusText($order->paid_amount ?? '0', $order->total_amount ?? '0')],
                ['label' => '订单金额', 'value' => PurchaseOrder::formatMoney($order->total_amount ?? '0')],
                ['label' => '产品种数', 'value' => (string)count($products)],
            ],
            'sections' => [
                ['title' => '基础信息', 'headers' => ['字段', '内容'], 'rows' => $builder->detailRows($order)],
                ['title' => '产品信息', 'headers' => ['编号', '产品编号', '产品货号', '产品名称(中文)', '产品图片', '单位', '采购指导价(RMB)', '单价', '数量', '总价', '包装单位', '内装数量', '长(cm)', '宽(cm)', '高(cm)', '体积(m3)', '毛重(kg)', '净重(kg)', '件数(箱数)', '总净重(kg)', '总毛重(kg)'], 'rows' => $builder->productDetailRows($products)],
            ],
        ];
    }

    public function productPage(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $products = PurchaseOrderItem::queryLegacyDetailRowsByPurchaseOrderId($purchaseOrderId)->get()->toArray();

        return [
            'title' => '产品信息',
            'subject' => count($products) . '种产品 采购订单编号：' . (string)$order->purchase_no . ' 供应商：' . (string)($order->supplier_name ?? ''),
            'sections' => [[
                'title' => '采购产品',
                'headers' => ['编号', '产品编号', '货号', '供应商货号', '产品名称(中文)', '产品图片', '单位', '单价', '采购数量', '总价', '包装单位', '内装数量', '长(cm)', '宽(cm)', '高(cm)', '体积(m3)', '毛重(kg)', '净重(kg)', '件数(箱数)', '总净重(kg)', '总毛重(kg)'],
                'rows' => (new ProcurementOrderPageRowBuilder())->productListRows($products),
            ]],
        ];
    }

    public function followPage(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $rows = PurchaseOrderFollowLog::queryByPurchaseOrderId($purchaseOrderId)
            ->leftJoin('users as u', 'u.id', '=', 'purchase_order_follow_logs.created_by')
            ->limit(200)
            ->get([
                'purchase_order_follow_logs.follow_at',
                'purchase_order_follow_logs.content',
                'u.nickname as created_nickname',
                'u.username as created_username',
                'purchase_order_follow_logs.created_at',
            ])
            ->toArray();

        return [
            'title' => '采购订单跟踪记录',
            'purchase_no' => (string)$order->purchase_no,
            'supplier_name' => (string)($order->supplier_name ?? ''),
            'headers' => ['实际跟踪日期', '跟踪内容', '创建人', '创建时间'],
            'rows' => (new ProcurementOrderPageRowBuilder())->followRows($rows),
        ];
    }

    public function paymentPage(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $rows = PayablePayment::queryLegacyByPurchaseOrderId($purchaseOrderId)->get()->toArray();
        $builder = new ProcurementOrderPageRowBuilder();
        $sum = $builder->sumColumn($rows, 'amount');

        return [
            'title' => '订单付款信息',
            'subject' => '采购订单：' . (string)$order->purchase_no . ' 订单总金额：' . PurchaseOrder::formatMoney($order->total_amount ?? '0'),
            'stats' => [
                ['label' => '付款状态', 'value' => PurchaseOrder::paymentStatusText($order->paid_amount ?? '0', $order->total_amount ?? '0')],
                ['label' => '已付金额', 'value' => PurchaseOrder::formatMoney($sum)],
            ],
            'sections' => [[
                'title' => '付款记录',
                'headers' => ['账户名', '开户行', '银行账户', '结算账户', '付款金额', '付款类型', '付款日期', '付款图片', '备注', '创建人', '创建时间', '更新人', '更新时间'],
                'rows' => $builder->paymentRows($rows),
                'summary' => [['label' => '合计', 'value' => PurchaseOrder::formatMoney($sum)]],
            ]],
        ];
    }

    public function inboundPage(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $orderRows = InventoryInOrder::queryLegacyByPurchaseOrderId($purchaseOrderId)->get()->toArray();
        $itemRows = InventoryInItem::queryLegacyByPurchaseOrderId($purchaseOrderId)->get()->toArray();
        $purchaseItems = PurchaseOrderItem::queryByPurchaseOrderId($purchaseOrderId);
        $totalQuantity = (float)(clone $purchaseItems)->sum('quantity');
        $receivedQuantity = (float)$purchaseItems->sum('received_qty');
        $inboundStatus = match (true) {
            $receivedQuantity <= 0 => '未入库',
            $totalQuantity > 0 && $receivedQuantity >= $totalQuantity => '全部入库',
            default => '部分入库',
        };
        $builder = new ProcurementOrderPageRowBuilder();

        return [
            'title' => '入库收货信息',
            'subject' => '采购订单：' . (string)$order->purchase_no,
            'purchase_no' => (string)$order->purchase_no,
            'inbound_count' => count($orderRows),
            'inbound_status' => $inboundStatus,
            'stats' => [
                ['label' => '入库记录', 'value' => (string)count($orderRows) . '次入库记录'],
                ['label' => '入库状态', 'value' => $inboundStatus],
            ],
            'sections' => [
                [
                    'title' => '入库单列表',
                    'headers' => ['编号', '入库仓库', '日期', '单据编号', '单据类型', '备注', '创建人', '创建时间'],
                    'rows' => $builder->inboundOrderRows($orderRows),
                ],
                [
                    'title' => '产品信息',
                    'headers' => ['产品编号', '货号', '产品名称', '规格', '单位', '本次入库数量', '备注'],
                    'rows' => $builder->inboundProductRows($itemRows),
                ],
            ],
        ];
    }

    public function supplierDetailPage(int $supplierId): array
    {
        $supplier = Supplier::queryLegacyDetail($supplierId)->first();
        if ($supplier === null) {
            throw new BusinessException('供应商不存在');
        }
        $builder = new ProcurementOrderPageRowBuilder();

        return [
            'title' => '供应商详情',
            'subject' => trim((string)($supplier->supplier_no ?? '') . ' ' . (string)($supplier->name ?? '')),
            'stats' => [
                ['label' => '类型', 'value' => (string)($supplier->type_code ?? '')],
                ['label' => '联系人', 'value' => (string)($supplier->contact_name ?? '')],
                ['label' => '电话', 'value' => (string)($supplier->phone ?? '')],
                ['label' => '地址', 'value' => (string)($supplier->address ?? '')],
                ['label' => '开户银行', 'value' => (string)($supplier->bank_name ?? '')],
                ['label' => '银行账号', 'value' => (string)($supplier->bank_account ?? '')],
                ['label' => '纳税人识别号', 'value' => (string)($supplier->taxpayer_no ?? '')],
                ['label' => '更新人', 'value' => SalesOrder::displayName((string)($supplier->updated_nickname ?? ''), (string)($supplier->updated_username ?? ''), '管理员')],
                ['label' => '更新时间', 'value' => (string)($supplier->updated_at ?? '')],
            ],
            'note' => '备注：' . (string)($supplier->remark ?? ''),
            'sections' => [
                [
                    'title' => '供应产品信息',
                    'headers' => ['No.', '产品编号', '产品图片', '产品货号', '产品名称(中文)', '产品名称(英文)', '规格描述(中文)', '规格描述(英文)', '供应商货号', '采购价', '税率%', '最小起订量', '备注', '更新人', '更新时间'],
                    'rows' => $builder->supplierProductRows(Supplier::queryLegacyProducts($supplierId)->limit(200)->get()->toArray()),
                ],
                [
                    'title' => '采购订单信息',
                    'headers' => ['No.', '采购订单编号', '销售订单', '产品总数量', '订单状态', '单据日期', '付款状态', '总金额', '创建人', '创建时间'],
                    'rows' => $builder->supplierPurchaseRows(Supplier::queryLegacyPurchaseOrders($supplierId)->limit(200)->get()->toArray()),
                ],
            ],
        ];
    }

    public function exportTemplatePage(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $templates = array_values(DocTemplate::legacySalesOrderExportTemplates());
        $rows = array_map(
            static fn (array $template, int $index): array => [
                'type_label' => (string)$template['type_label'],
                'template_name' => (string)$template['template_name'],
                'export_name' => (string)$template['export_name'],
                'created_by' => '管理员',
                'action_label' => '一键导出',
                'template_id' => $index + 1,
            ],
            $templates,
            array_keys($templates)
        );

        return [
            'title' => '导出单据信息',
            'subject' => (string)$order->purchase_no,
            'purchase_no' => (string)$order->purchase_no,
            'sections' => [[
                'title' => '模板列表',
                'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                'rows' => $rows,
            ]],
        ];
    }

    public function followFormPayload(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        return [
            'purchase_order_id' => $purchaseOrderId,
            'purchase_no' => (string)$order->purchase_no,
            'follow_date' => date('Y-m-d'),
        ];
    }

    public function createFollowLog(int $purchaseOrderId, string $followAt, string $content, int $currentUserId): array
    {
        $this->purchaseOrder($purchaseOrderId);
        $text = trim($content);
        if ($text === '') {
            throw new BusinessException('跟踪内容不能为空');
        }

        $date = trim($followAt) === '' ? date('Y-m-d') : $followAt;
        $now = PurchaseOrderFollowLog::nowString();
        $followLog = PurchaseOrderFollowLog::query()->create(TenantScopeFilter::fill([
            'purchase_order_id' => $purchaseOrderId,
            'follow_at' => $date . ' 00:00:00',
            'content' => $text,
            'created_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        return ['id' => (int)$followLog->id];
    }

    public function boardPayload(int $currentUserId): array
    {
        $stats = (new ProcurementService())->boardStats($currentUserId);
        return [
            'title' => '采购看板',
            'cards' => [
                ['label' => '采购订单总数', 'value' => (string)($stats['total_orders'] ?? 0)],
                ['label' => '待采购订单', 'value' => (string)($stats['pending_orders'] ?? 0)],
                ['label' => '已完成订单', 'value' => (string)($stats['completed_orders'] ?? 0)],
                ['label' => '采购总金额', 'value' => PurchaseOrder::formatMoney($stats['total_amount'] ?? '0')],
            ],
        ];
    }

    public function statusEditPayload(int $purchaseOrderId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        return [
            'id' => (int)$order->id,
            'purchase_no' => (string)$order->purchase_no,
            'current_status' => (string)$order->purchase_status_code,
            'options' => [
                ['value' => 'PENDING', 'label' => '未采购'],
                ['value' => 'ORDERED', 'label' => '已下单'],
                ['value' => 'DONE', 'label' => '已收货'],
                ['value' => 'FINISHED', 'label' => '已结束'],
            ],
        ];
    }

    public function updateStatus(int $purchaseOrderId, string $status): array
    {
        $value = strtoupper(trim($status));
        $map = ['未采购' => 'PENDING', '已下单' => 'ORDERED', '已收货' => 'DONE', '已结束' => 'FINISHED'];
        $value = $map[$value] ?? $value;
        if (!in_array($value, ['PENDING', 'ORDERED', 'DONE', 'FINISHED'], true)) {
            throw new BusinessException('采购状态不正确');
        }

        $order = $this->purchaseOrder($purchaseOrderId);
        PurchaseOrder::query()
            ->where('id', (int)$order->id)
            ->whereNull('deleted_at')
            ->update([
                'purchase_status_code' => $value,
                'updated_at' => PurchaseOrder::nowString(),
            ]);

        return [
            'id' => (int)$order->id,
            'purchase_no' => (string)$order->purchase_no,
            'purchase_status_code' => $value,
            'purchase_status_text' => PurchaseOrder::purchaseStatusText($value),
        ];
    }

    private function purchaseOrder(int $purchaseOrderId): PurchaseOrder
    {
        $order = PurchaseOrder::queryLegacyDetail($purchaseOrderId)->first();
        if ($order === null) {
            throw new BusinessException('采购订单不存在');
        }

        $order->setAttribute('other_fee_amount', 0);
        $order->setAttribute('discount_amount', 0);
        $order->setAttribute('detail_amount', $order->total_amount ?? '0');
        return $order;
    }
}
