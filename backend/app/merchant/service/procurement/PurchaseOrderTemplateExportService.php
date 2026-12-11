<?php

declare(strict_types=1);

namespace app\merchant\service\procurement;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\PurchaseOrderItem;
use app\merchant\model\DocTemplate;

final class PurchaseOrderTemplateExportService
{
    public function downloadPayload(int $purchaseOrderId, int $templateId): array
    {
        $order = $this->purchaseOrder($purchaseOrderId);
        $template = $this->template($templateId);
        $items = PurchaseOrderItem::queryLegacyDetailRowsByPurchaseOrderId($purchaseOrderId)->get()->toArray();

        return [
            'file_name' => $this->fileName((string)$template['export_name']),
            'content' => $this->buildDocument($order, $items, $template),
        ];
    }

    private function purchaseOrder(int $purchaseOrderId): PurchaseOrder
    {
        $order = PurchaseOrder::queryLegacyDetail($purchaseOrderId)->first();
        if ($order === null) {
            throw new BusinessException('采购订单不存在');
        }
        return $order;
    }

    private function template(int $templateId): array
    {
        $templates = array_values(DocTemplate::legacySalesOrderExportTemplates());
        $template = $templates[$templateId - 1] ?? null;
        if ($template === null) {
            throw new BusinessException('导出模板不存在');
        }
        return $template;
    }

    private function fileName(string $exportName): string
    {
        $name = trim($exportName);
        return ($name === '' ? 'purchase_order' : $name) . '.xls';
    }

    private function buildDocument(PurchaseOrder $order, array $items, array $template): string
    {
        $title = $this->esc((string)($template['export_name'] ?? '采购订单'));
        $purchaseNo = $this->esc((string)($order->purchase_no ?? ''));
        $supplierName = $this->esc((string)($order->supplier_name ?? ''));
        $salesNo = $this->esc((string)($order->sales_no ?? '无'));
        $orderDate = $this->esc((string)($order->order_date ?? ''));
        $deliveryDate = $this->esc((string)($order->expected_delivery_date ?? ''));
        $status = $this->esc(PurchaseOrder::purchaseStatusText((string)($order->purchase_status_code ?? '')));
        $payment = $this->esc(PurchaseOrder::paymentStatusText($order->paid_amount ?? '0', $order->total_amount ?? '0'));
        $otherFee = $this->esc(rtrim(rtrim(Money::format($order->other_fee_amount ?? '0'), '0'), '.'));
        $discount = $this->esc(rtrim(rtrim(Money::format($order->discount_amount ?? '0'), '0'), '.'));
        $totalAmount = $this->esc(rtrim(rtrim(Money::format($order->total_amount ?? '0'), '0'), '.'));
        $remark = nl2br($this->esc((string)($order->remark ?? '')));
        $productTable = $this->productTable($items);

        return <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<style>
body{font-family:Arial,sans-serif;color:#111}
.title{font-size:24px;font-weight:700;text-align:center;margin:0 0 16px}
.meta,.products{width:100%;border-collapse:collapse;margin-bottom:14px}
.meta td,.products th,.products td{border:1px solid #333;padding:8px 10px;font-size:12px}
.meta td.label{width:120px;background:#f6f6f6;font-weight:700}
.products th{background:#f0f0f0;font-weight:700}
.remark{border:1px solid #333;padding:10px;font-size:12px;min-height:60px}
</style>
</head>
<body>
  <div class="title">{$title}</div>
  <table class="meta">
    <tr><td class="label">采购订单编号</td><td>{$purchaseNo}</td><td class="label">销售订单</td><td>{$salesNo}</td></tr>
    <tr><td class="label">供应商名称</td><td>{$supplierName}</td><td class="label">单据日期</td><td>{$orderDate}</td></tr>
    <tr><td class="label">预计交货日期</td><td>{$deliveryDate}</td><td class="label">订单状态</td><td>{$status}</td></tr>
    <tr><td class="label">付款状态</td><td>{$payment}</td><td class="label">总金额</td><td>{$totalAmount}</td></tr>
    <tr><td class="label">其他费用</td><td>{$otherFee}</td><td class="label">优惠金额</td><td>{$discount}</td></tr>
  </table>
  {$productTable}
  <div class="remark"><strong>备注：</strong>{$remark}</div>
</body>
</html>
HTML;
    }

    private function productTable(array $items): string
    {
        $rows = '';
        foreach (array_values($items) as $index => $item) {
            $productNo = $this->esc((string)($item['product_no'] ?? ''));
            $skuNo = $this->esc((string)($item['sku_no'] ?? ''));
            $nameZh = $this->esc((string)($item['name_zh'] ?? ''));
            $specZh = $this->esc((string)($item['spec_zh'] ?? ''));
            $unitName = $this->esc((string)($item['unit_name'] ?? $item['unit_code'] ?? ''));
            $price = $this->esc(rtrim(rtrim(Money::format($item['unit_price'] ?? '0'), '0'), '.'));
            $qty = $this->esc(PurchaseOrder::formatNumber((float)($item['quantity'] ?? 0)));
            $received = $this->esc(PurchaseOrder::formatNumber((float)($item['received_qty'] ?? 0)));
            $amount = $this->esc(rtrim(rtrim(Money::format($item['amount'] ?? '0'), '0'), '.'));
            $rows .= '<tr><td>' . ($index + 1) . '</td><td>' . $productNo . '</td><td>' . $skuNo . '</td><td>' . $nameZh . '</td><td>' . $specZh . '</td><td>' . $unitName . '</td><td>' . $price . '</td><td>' . $qty . '</td><td>' . $received . '</td><td>' . $amount . '</td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="10" style="text-align:center;color:#666">暂无产品明细</td></tr>';
        }

        return <<<HTML
<table class="products">
  <thead>
    <tr>
      <th>No.</th>
      <th>产品编号</th>
      <th>货号</th>
      <th>产品名称</th>
      <th>规格</th>
      <th>单位</th>
      <th>单价</th>
      <th>数量</th>
      <th>已入库数量</th>
      <th>总价</th>
    </tr>
  </thead>
  <tbody>{$rows}</tbody>
</table>
HTML;
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
