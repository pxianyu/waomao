<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\Customer;
use app\merchant\model\DocTemplate;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;

final class SalesOrderTemplateExportService
{
    /** 单据模板在选择界面中的展示顺序。 */
    private const array TEMPLATE_ORDER = [
        '自定义PI',
        '装箱单',
        '简约美观报价单',
        '采购合同(带条款)',
        '报关单（新）',
        '采购订单',
        '销售订单',
        '报价单',
    ];

    /** 销售订单模板导出页。 */
    public function pagePayload(int $salesOrderId): array
    {
        $order = $this->salesOrderSummary($salesOrderId);

        return [
            'layout' => 'sales_order_export_legacy',
            'title' => '一键导出生成 (制作更多模板请去模板管理)',
            'subject' => (string)($order['sales_no'] ?? ''),
            'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
            'rows' => $this->templateRows($salesOrderId),
        ];
    }

    /** 销售订单模板导出文件。 */
    public function downloadPayload(int $salesOrderId, int $templateId): array
    {
        $order = $this->salesOrderSummary($salesOrderId);
        $items = SalesOrderItem::queryLegacyProductsBySalesOrderId($salesOrderId)->get()->toArray();
        $template = $this->template($templateId);
        $exportName = trim((string)($template['export_name'] ?? 'PI'));

        return [
            'file_name' => ($exportName !== '' ? $exportName : 'PI') . '.xls',
            'content' => $this->buildDocument($order, $items, $template),
        ];
    }

    private function templateRows(int $salesOrderId): array
    {
        $rows = [];

        foreach ($this->orderedTemplates() as $index => $template) {
            $rows[] = [
                'type_label' => (string)($template['type_label'] ?? ''),
                'template_name' => (string)($template['template_name'] ?? ''),
                'export_name' => (string)($template['export_name'] ?? ''),
                'created_by' => '管理员',
                'action_label' => '一键导出',
                'template_id' => $index + 1,
            ];
        }

        return $rows;
    }

    private function template(int $templateId): array
    {
        $templates = $this->orderedTemplates();
        $index = $templateId - 1;

        if (!isset($templates[$index])) {
            throw new BusinessException('导出模板不存在');
        }

        return $templates[$index];
    }

    private function orderedTemplates(): array
    {
        $templates = DocTemplate::legacySalesOrderExportTemplates();
        usort($templates, function (array $left, array $right): int {
            $leftOrder = array_search((string)($left['type_label'] ?? ''), self::TEMPLATE_ORDER, true);
            $rightOrder = array_search((string)($right['type_label'] ?? ''), self::TEMPLATE_ORDER, true);

            $leftOrder = $leftOrder === false ? PHP_INT_MAX : $leftOrder;
            $rightOrder = $rightOrder === false ? PHP_INT_MAX : $rightOrder;

            return $leftOrder <=> $rightOrder;
        });

        return array_values($templates);
    }

    private function salesOrderSummary(int $salesOrderId): array
    {
        $order = SalesOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
            ->where('so.id', $salesOrderId)
            ->first([
                'so.id',
                'so.sales_no',
                'so.order_date',
                'so.delivery_date',
                'so.currency_code',
                'so.trade_term_code',
                'so.receipt_method_code',
                'so.loading_port_code',
                'so.destination_port_code',
                'so.transport_method_code',
                'so.final_amount',
                'so.remark',
                'c.name_zh as customer_name',
            ]);

        if (!$order instanceof SalesOrder) {
            throw new BusinessException('销售订单不存在');
        }

        return $order->toArray();
    }

    private function buildDocument(array $order, array $items, array $template): string
    {
        $title = $this->esc((string)($template['export_name'] ?? 'PI'));
        $salesNo = $this->esc((string)($order['sales_no'] ?? ''));
        $customerName = $this->esc((string)($order['customer_name'] ?? ''));
        $orderDate = $this->esc((string)($order['order_date'] ?? ''));
        $deliveryDate = $this->esc((string)($order['delivery_date'] ?? ''));
        $currency = $this->esc((string)($order['currency_code'] ?? ''));
        $tradeTerm = $this->esc((string)($order['trade_term_code'] ?? ''));
        $receiptMethod = $this->esc((string)($order['receipt_method_code'] ?? ''));
        $loadingPort = $this->esc((string)($order['loading_port_code'] ?? ''));
        $destinationPort = $this->esc((string)($order['destination_port_code'] ?? ''));
        $transportMethod = $this->esc((string)($order['transport_method_code'] ?? ''));
        $finalAmount = $this->esc(rtrim(rtrim(Money::format($order['final_amount'] ?? '0', 2), '0'), '.'));
        $remark = nl2br($this->esc((string)($order['remark'] ?? '')));
        $table = $this->itemsTable($items);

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
    <tr><td class="label">销售订单编号</td><td>{$salesNo}</td><td class="label">客户名称</td><td>{$customerName}</td></tr>
    <tr><td class="label">单据日期</td><td>{$orderDate}</td><td class="label">交货日期</td><td>{$deliveryDate}</td></tr>
    <tr><td class="label">价格条款</td><td>{$tradeTerm}</td><td class="label">币种</td><td>{$currency}</td></tr>
    <tr><td class="label">收汇方式</td><td>{$receiptMethod}</td><td class="label">总金额</td><td>{$finalAmount}</td></tr>
    <tr><td class="label">装运港口</td><td>{$loadingPort}</td><td class="label">目的港口</td><td>{$destinationPort}</td></tr>
    <tr><td class="label">运输方式</td><td colspan="3">{$transportMethod}</td></tr>
  </table>
  {$table}
  <div class="remark"><strong>备注：</strong>{$remark}</div>
</body>
</html>
HTML;
    }

    private function itemsTable(array $items): string
    {
        $rows = '';

        foreach (array_values($items) as $index => $item) {
            $rows .= '<tr><td>'
                . ($index + 1)
                . '</td><td>'
                . $this->esc((string)($item['product_no'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['sku_no'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['name_zh'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['spec_zh'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['unit_name'] ?? $item['unit_code'] ?? ''))
                . '</td><td>'
                . $this->esc($this->number((float)($item['quantity'] ?? 0)))
                . '</td><td>'
                . $this->esc(rtrim(rtrim(Money::format($item['unit_price'] ?? '0', 2), '0'), '.'))
                . '</td><td>'
                . $this->esc(rtrim(rtrim(Money::format($item['amount'] ?? '0', 2), '0'), '.'))
                . '</td><td>'
                . $this->esc((string)($item['remark'] ?? ''))
                . '</td></tr>';
        }

        if ($rows === '') {
            $rows = '<tr><td colspan="10" style="text-align:center;color:#999;">暂无数据</td></tr>';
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
      <th>数量</th>
      <th>单价</th>
      <th>金额</th>
      <th>备注</th>
    </tr>
  </thead>
  <tbody>{$rows}</tbody>
</table>
HTML;
    }

    private function number(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        return rtrim(rtrim($formatted, '0'), '.');
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
