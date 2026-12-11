<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use Carbon\Carbon;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\ShippingOrder;
use app\merchant\model\DocTemplate;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\ReceivablePayment;

final class SalesOrderFlowPageService
{
    public function purchasePage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $orderRows = PurchaseOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $productRows = PurchaseOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();
        $salesTotalQty = SalesOrderItem::totalQtyBySalesOrderId($salesOrderId);
        $purchasedTotalQty = $builder->sumColumn($productRows, 'quantity');

        return [
            'layout' => 'sales_order_purchase',
            'title' => '采购信息',
            'subject' => (string)$order->sales_no,
            'record_count_text' => (string)count($orderRows) . '个结果',
            'sales_total_qty_text' => SalesOrder::formatNumber($salesTotalQty),
            'purchased_total_qty_text' => SalesOrder::formatNumber($purchasedTotalQty),
            'status_text' => SalesOrder::procurementStatusText(
                count($orderRows),
                $purchasedTotalQty,
                $salesTotalQty,
                (string)($order->procurement_status_override ?? '')
            ),
            'status_select_options' => [
                ['value' => '未采购', 'label' => '未采购'],
                ['value' => '部分采购', 'label' => '部分采购'],
                ['value' => '全部采购', 'label' => '全部采购'],
            ],
            'sales_order_id' => $salesOrderId,
            'sections' => [
                [
                    'headers' => ['No.', '采购编号', '产品数量', '订单状态', '单据日期', '付款状态', '创建人', '创建时间'],
                    'rows' => $builder->purchaseOrderRowsWithIndex($orderRows, $productRows),
                ],
                [
                    'headers' => ['No.', '閲囪喘缂栧彿', '浜у搧鏁伴噺'],
                    'rows' => $builder->purchaseSummaryRowsWithIndex($orderRows, $productRows),
                ],
                [
                    'title' => '产品信息',
                    'headers' => ['No.', '产品编号', '产品货号', '产品名称(中文)', '产品图片', '单位', '已采购数量'],
                    'rows' => [],
                ],
            ],
        ];
    }

    public function purchaseInfo(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $orderRows = PurchaseOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $productRows = PurchaseOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();
        $salesTotalQty = SalesOrderItem::totalQtyBySalesOrderId($salesOrderId);
        $purchasedTotalQty = $builder->sumColumn($productRows, 'quantity');

        return [
            'sales_order' => [
                'id' => $salesOrderId,
                'sales_no' => (string)$order->sales_no,
            ],
            'summary' => [
                'purchase_order_count' => count($orderRows),
                'sales_total_qty_text' => SalesOrder::formatNumber($salesTotalQty),
                'purchased_total_qty_text' => SalesOrder::formatNumber($purchasedTotalQty),
                'procurement_status_override' => (string)($order->procurement_status_override ?? ''),
                'procurement_status_text' => SalesOrder::procurementStatusText(
                    count($orderRows),
                    $purchasedTotalQty,
                    $salesTotalQty,
                    (string)($order->procurement_status_override ?? '')
                ),
            ],
            'status_options' => [
                ['value' => 'PENDING', 'label' => '未采购'],
                ['value' => 'PARTIAL', 'label' => '部分采购'],
                ['value' => 'DONE', 'label' => '全部采购'],
            ],
            'sections' => [
                [
                    'title' => '采购订单',
                    'headers' => ['No.', '采购编号', '产品数量', '订单状态', '单据日期', '付款状态', '创建人', '创建时间'],
                    'rows' => $builder->purchaseOrderRowsWithIndex($orderRows, $productRows),
                ],
                [
                    'title' => '采购汇总',
                    'headers' => ['No.', '采购编号', '产品数量'],
                    'rows' => $builder->purchaseSummaryRowsWithIndex($orderRows, $productRows),
                ],
                [
                    'title' => '产品信息',
                    'headers' => ['产品编号', '产品货号', '产品名称(中文)', '产品图片', '单位', '已采购数量'],
                    'rows' => $builder->purchaseProductRows($productRows),
                ],
            ],
        ];
    }

    public function updatePurchaseStatus(int $salesOrderId, string $statusText): array
    {
        $statusCode = SalesOrder::normalizeProcurementStatus($statusText);
        if (!in_array($statusCode, ['PENDING', 'PARTIAL', 'DONE'], true)) {
            throw new BusinessException('采购状态不正确');
        }

        $order = $this->salesOrder($salesOrderId);
        $order->fill([
            'procurement_status_override' => $statusCode,
            'updated_at' => SalesOrder::nowString(),
        ])->save();

        $freshOrder = $order->fresh() ?? $order;
        $purchaseCount = PurchaseOrder::queryLegacyBySalesOrderId($salesOrderId)->count();
        $purchasedTotalQty = (new SalesOrderFlowRowBuilder())->sumColumn(
            PurchaseOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray(),
            'quantity'
        );
        $salesTotalQty = SalesOrderItem::totalQtyBySalesOrderId($salesOrderId);

        return [
            'id' => (int)$freshOrder->id,
            'procurement_status_override' => (string)($freshOrder->procurement_status_override ?? ''),
            'procurement_status_text' => SalesOrder::procurementStatusText(
                $purchaseCount,
                $purchasedTotalQty,
                $salesTotalQty,
                (string)($freshOrder->procurement_status_override ?? '')
            ),
        ];
    }

    public function paymentInfo(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $generalRows = PayablePayment::queryLegacySalesBySalesOrderId($salesOrderId)->get()->toArray();
        $purchaseRows = PayablePayment::queryLegacyPurchaseBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();
        $generalAmount = $builder->sumMoneyColumn($generalRows, 'amount');
        $purchaseAmount = $builder->sumMoneyColumn($purchaseRows, 'amount');

        return [
            'sales_order' => [
                'id' => $salesOrderId,
                'sales_no' => (string)$order->sales_no,
            ],
            'summary' => [
                'general_count' => count($generalRows),
                'purchase_count' => count($purchaseRows),
                'general_amount_text' => $builder->formatMoneyFixed2($generalAmount),
                'purchase_amount_text' => $builder->formatMoneyFixed2($purchaseAmount),
                'total_amount_text' => $builder->formatMoneyFixed2(Money::add($generalAmount, $purchaseAmount, 2)),
            ],
            'sections' => [
                [
                    'title' => '一般付款项',
                    'headers' => ['收款方', '账户名', '开户行', '银行账户', '是否已付款', '结算账户', '付款日期', '付款金额', '付款类型', '付款图片', '备注', '创建人', '创建时间', '更新人', '更新时间'],
                    'rows' => $builder->paymentRows($generalRows),
                    'row_ids' => $this->rowIds($generalRows),
                    'editable' => true,
                    'deletable' => true,
                    'summary' => [['label' => '鍚堣', 'value' => $builder->formatMoneyFixed2($generalAmount)]],
                ],
                [
                    'title' => '采购成本项',
                    'headers' => ['采购单号', '收款方', '账户名', '开户行', '银行账户', '结算账户', '付款日期', '付款金额', '付款类型', '付款图片', '备注', '创建人', '创建时间', '更新人', '更新时间'],
                    'rows' => $builder->paymentRows($purchaseRows, true),
                    'row_ids' => $this->rowIds($purchaseRows),
                    'editable' => false,
                    'deletable' => false,
                    'summary' => [['label' => '鍚堣', 'value' => $builder->formatMoneyFixed2($purchaseAmount)]],
                ],
            ],
        ];
    }

    public function paymentPage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $generalRows = PayablePayment::queryLegacySalesBySalesOrderId($salesOrderId)->get()->toArray();
        $purchaseRows = PayablePayment::queryLegacyPurchaseBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();

        return [
            'title' => '付款信息',
            'subject' => (string)$order->sales_no,
            'toolbar' => ['添加', '编辑', '删除'],
            'chips' => [
                ['label' => '一般付款项', 'count' => (string)count($generalRows), 'active' => true],
                ['label' => '采购成本项', 'count' => (string)count($purchaseRows), 'active' => false],
            ],
            'sections' => [
                [
                    'title' => '一般付款项',
                    'headers' => ['收款方', '账户名', '开户行', '银行账户', '是否已付款', '结算账户', '付款日期', '付款金额', '付款类型', '付款图片', '备注', '创建人', '创建时间', '更新人', '更新时间'],
                    'rows' => $builder->paymentRows($generalRows),
                    'summary' => [['label' => '鍚堣', 'value' => $builder->formatMoneyFixed2($builder->sumMoneyColumn($generalRows, 'amount'))]],
                ],
                [
                    'title' => '采购成本项',
                    'headers' => ['采购单号', '收款方', '账户名', '开户行', '银行账户', '结算账户', '付款日期', '付款金额', '付款类型', '付款图片', '备注', '创建人', '创建时间', '更新人', '更新时间'],
                    'rows' => $builder->paymentRows($purchaseRows, true),
                    'summary' => [['label' => '鍚堣', 'value' => $builder->formatMoneyFixed2($builder->sumMoneyColumn($purchaseRows, 'amount'))]],
                ],
            ],
        ];
    }

    public function receiptInfo(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $rows = ReceivablePayment::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();
        $receivedAmount = $builder->sumMoneyColumn($rows, 'amount');

        return [
            'sales_order' => [
                'id' => $salesOrderId,
                'sales_no' => (string)$order->sales_no,
                'customer_name' => (string)($order->customer?->name_zh ?? ''),
            ],
            'summary' => [
                'receipt_count' => count($rows),
                'received_amount_text' => $builder->formatMoneyFixed2($receivedAmount),
                'receipt_status' => (string)($order->receipt_status ?? ''),
                'receipt_status_text' => SalesOrder::receiptStatusText((string)($order->receipt_status ?? '')),
            ],
            'sections' => [[
                'title' => '销售订单已收款',
                'headers' => ['销售订单编号', '收款日期', '结算账户', '收款类型', '收款金额', '汇率', '兑换人民币金额', '备注', '客户名称', '订单状态', '价格条款', '单据日期', '交货日期', '币种'],
                'rows' => $builder->receiptRows($rows, $order),
                'row_ids' => $this->rowIds($rows),
                'editable' => true,
                'deletable' => true,
                'summary' => [['label' => '鍚堣', 'value' => $builder->formatMoneyFixed2($receivedAmount)]],
            ]],
        ];
    }

    public function receiptPage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $rows = ReceivablePayment::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();

        return [
            'title' => '收款信息',
            'subject' => (string)$order->sales_no,
            'sections' => [[
                'title' => '销售订单已收款',
                'headers' => ['销售订单编号', '收款日期', '结算账户', '收款类型', '收款金额', '汇率', '兑换人民币金额', '备注', '客户名称', '订单状态', '价格条款', '单据日期', '交货日期', '币种'],
                'rows' => $builder->receiptRows($rows, $order),
                'summary' => [['label' => '鍚堣', 'value' => $builder->formatMoneyFixed2($builder->sumMoneyColumn($rows, 'amount'))]],
            ]],
        ];
    }

    public function shippingPage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $orderRows = ShippingOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $itemRows = ShippingOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();

        return [
            'layout' => 'sales_order_shipping',
            'title' => '出运信息',
            'subject' => (string)$order->sales_no,
            'record_count_text' => (string)count($orderRows) . '个结果',
            'status_text' => SalesOrder::shippingStatusText((string)($order->shipping_status ?? '')),
            'status_select_options' => [
                ['value' => '未出运', 'label' => '未出运'],
                ['value' => '部分出运', 'label' => '部分出运'],
                ['value' => '全部出运', 'label' => '全部出运'],
            ],
            'sales_order_id' => $salesOrderId,
            'sections' => [
                [
                    'title' => '出运单',
                    'headers' => ['No.', '出运编号', '状态', '服务商', '服务商名称', '服务商联系人', '服务商电话', '服务商地址', '出口公司名称', '出口公司联系人', '出口公司电话', '出口公司邮箱', '出口公司地址', '收货公司名称', '收货公司联系人', '收货公司电话', '收货公司邮箱', '收货公司地址', '船名', '航次', '集装箱号', '铅封号', '报关单号', '提单号', '商检日期', '托运日期', '装柜完成日期', '实际装船日期', '备注', '创建人', '创建时间', '更新人', '更新时间'],
                    'rows' => $builder->shippingOrderRowsWithIndex($orderRows),
                ],
                [
                    'title' => '出运汇总',
                    'headers' => ['No.', '出运编号', '状态'],
                    'rows' => $builder->shippingSummaryRowsWithIndex($orderRows),
                ],
                [
                    'title' => '产品信息',
                    'headers' => ['No.', '产品编号', '产品名称(中文)', '产品图片', '单位', '出运数量', '包装单位', '内装数量', '体积(m3)', '毛重(kg)', '净重(kg)', '件数(箱数)', '总净重(kg)', '总毛重(kg)', '总体积(m3)', '备注'],
                    'rows' => $builder->shippingItemRowsWithIndex($itemRows),
                ],
            ],
        ];
    }

    public function updateShippingStatus(int $salesOrderId, string $statusText): array
    {
        $statusCode = match (trim($statusText)) {
            '未出运' => 'NOT_SHIPPED',
            '部分出运' => 'PARTIAL',
            '全部出运' => 'SHIPPING',
            default => throw new BusinessException('出运状态不正确'),
        };

        $order = $this->salesOrder($salesOrderId);
        $order->fill([
            'shipping_status' => $statusCode,
            'updated_at' => SalesOrder::nowString(),
        ])->save();

        $freshOrder = $order->fresh() ?? $order;

        return [
            'id' => (int)$freshOrder->id,
            'shipping_status' => (string)$freshOrder->shipping_status,
            'shipping_status_text' => SalesOrder::shippingStatusText((string)$freshOrder->shipping_status),
        ];
    }

    public function outboundPage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $orderRows = InventoryOutOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $productRows = InventoryOutOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray();
        $builder = new SalesOrderFlowRowBuilder();

        return [
            'layout' => 'sales_order_outbound',
            'title' => '出库信息',
            'subject' => (string)$order->sales_no,
            'record_count_text' => (string)count($orderRows) . '次出库记录',
            'status_text' => $this->outboundStatusText($salesOrderId, $productRows),
            'sections' => [
                [
                    'title' => '出库记录',
                    'headers' => ['No.', '编号', '出库仓库', '日期', '单据编号', '单据类型', '备注', '创建人', '创建时间'],
                    'rows' => $builder->outboundOrderRows($orderRows),
                ],
                [
                    'title' => '产品信息',
                    'headers' => ['No.', '产品编号', '货号', '产品名称', '规格', '单位', '本次出库数量', '备注'],
                    'rows' => $builder->outboundProductRows($productRows),
                ],
            ],
        ];
    }

    public function exportTemplatePage(int $salesOrderId): array
    {
        $rows = array_map(
            fn (array $template): array => [
                $template['type_label'],
                $template['template_name'],
                $template['export_name'],
                '管理员',
                '一键导出',
            ],
            DocTemplate::legacySalesOrderExportTemplates()
        );

        return [
            'title' => '导出单据信息',
            'subject' => (string)$this->salesOrder($salesOrderId)->sales_no,
            'sections' => [[
                'title' => '模板列表',
                'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                'rows' => $rows,
            ]],
        ];
    }

    private function salesOrder(int $salesOrderId): SalesOrder
    {
        $order = SalesOrder::queryNotDeleted()->find($salesOrderId);
        if ($order === null) {
            throw new BusinessException('销售订单不存在');
        }
        return $order;
    }


    private function rowIds(array $rows): array
    {
        return array_map(static fn (array $row): int => (int)($row['id'] ?? 0), array_values($rows));
    }

    private function outboundStatusText(int $salesOrderId, array $productRows): string
    {
        $outboundQty = (new SalesOrderFlowRowBuilder())->sumColumn($productRows, 'quantity');
        $totalQty = SalesOrderItem::totalQtyBySalesOrderId($salesOrderId);

        if ($outboundQty <= 0) {
            return '未出库';
        }

        if ($totalQty > 0 && $outboundQty >= $totalQty) {
            return '全部出库';
        }

        return '部分出库';
    }
}
