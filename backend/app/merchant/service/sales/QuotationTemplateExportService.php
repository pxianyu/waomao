<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\DocTemplate;
use app\merchant\model\Quotation;
use app\merchant\support\TenantScope;
use support\Db;

final class QuotationTemplateExportService
{
    public function pagePayload(int $quotationId): array
    {
        $quotation = $this->quotationSummary($quotationId);

        return [
            'title' => '一键导出生成报价单 (制作更多模板请去模板管理)',
            'summary_label' => '报价单',
            'summary_value' => (string)($quotation['quotation_no'] ?? ''),
            'sections' => [[
                'title' => '模板列表',
                'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                'rows' => $this->templateRows($quotationId),
            ]],
        ];
    }

    public function downloadPayload(int $quotationId, int $templateId): array
    {
        $quotation = $this->quotationSummary($quotationId);
        $template = $this->template($templateId);
        $exportName = trim((string)($template['export_name'] ?? 'QUOTATION'));

        return [
            'file_name' => ($exportName !== '' ? $exportName : 'QUOTATION') . '.xls',
            'content' => $this->buildDocument($quotation, $this->quotationItems($quotationId), $template),
        ];
    }

    private function quotationSummary(int $quotationId): array
    {
        $tenantId = TenantScope::currentTenantId();
        $model = Quotation::queryNotDeleted('q')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'q.customer_id');
                if ($tenantId > 0) {
                    $join->where('c.tenant_id', '=', $tenantId);
                }
            })
            ->where('q.id', $quotationId)
            ->first([
                'q.id',
                'q.quotation_no',
                'q.valid_until',
                'q.currency_code',
                'q.exchange_rate',
                'q.trade_term_code',
                'q.loading_port_code',
                'q.destination_port_code',
                'q.receipt_method_code',
                'q.final_amount',
                'q.remark',
                'c.name_zh as customer_name',
            ]);

        if (!$model instanceof Quotation) {
            throw new BusinessException('报价单不存在');
        }

        return $model->toArray();
    }

    private function quotationItems(int $quotationId): array
    {
        $tenantId = TenantScope::currentTenantId();
        $query = Db::table('quotation_items as qi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'qi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('qi.quotation_id', $quotationId);
        TenantScope::apply($query, 'qi.tenant_id');

        return $query
            ->orderBy('qi.id')
            ->get([
                'qi.product_no',
                'qi.sku_no',
                'qi.name_en',
                'qi.unit_code',
                'qi.unit_name',
                'qi.spec_en',
                'qi.hs_code',
                'qi.unit_price',
                'qi.quantity',
                'qi.amount',
                'qi.package_unit',
                'qi.inner_qty',
                'qi.length_cm',
                'qi.width_cm',
                'qi.height_cm',
                'qi.volume_m3',
                'qi.gross_weight',
                'qi.net_weight',
                'qi.box_count',
                'qi.total_net_weight',
                'qi.total_gross_weight',
                'qi.total_volume_m3',
                'qi.remark',
                'p.product_no as product_product_no',
                'p.sku_no as product_sku_no',
                'p.name_en as product_name_en',
                'p.name_zh as product_name_zh',
            ])
            ->map(static fn (object $row): array => (array)$row)
            ->toArray();
    }

    private function templateRows(int $quotationId): array
    {
        $rows = [];
        foreach (DocTemplate::legacySalesOrderExportTemplates() as $index => $template) {
            if (DocTemplate::legacyTemplateCode(
                (string)($template['type_label'] ?? ''),
                (string)($template['template_name'] ?? ''),
                (string)($template['export_name'] ?? '')
            ) !== 'QUOTATION') {
                continue;
            }

            $rows[] = [
                'template_id' => $index + 1,
                'type_label' => (string)($template['type_label'] ?? ''),
                'template_name' => (string)($template['template_name'] ?? ''),
                'export_name' => (string)($template['export_name'] ?? ''),
                'created_by' => '管理员',
                'action_label' => '一键导出',
            ];
        }

        return $rows;
    }

    private function template(int $templateId): array
    {
        foreach (DocTemplate::legacySalesOrderExportTemplates() as $index => $template) {
            if (($index + 1) !== $templateId) {
                continue;
            }
            if (DocTemplate::legacyTemplateCode(
                (string)($template['type_label'] ?? ''),
                (string)($template['template_name'] ?? ''),
                (string)($template['export_name'] ?? '')
            ) !== 'QUOTATION') {
                break;
            }

            return $template;
        }

        throw new BusinessException('导出模板不存在');
    }

    private function buildDocument(array $quotation, array $items, array $template): string
    {
        $title = $this->esc((string)($template['export_name'] ?? 'QUOTATION'));
        $quotationNo = $this->esc((string)($quotation['quotation_no'] ?? ''));
        $customerName = $this->esc((string)($quotation['customer_name'] ?? ''));
        $validUntil = $this->esc((string)($quotation['valid_until'] ?? ''));
        $currency = $this->esc((string)($quotation['currency_code'] ?? ''));
        $exchangeRate = $this->esc(rtrim(rtrim(Money::format($quotation['exchange_rate'] ?? '0', 6), '0'), '.'));
        $tradeTerm = $this->esc((string)($quotation['trade_term_code'] ?? ''));
        $receiptMethod = $this->esc((string)($quotation['receipt_method_code'] ?? ''));
        $loadingPort = $this->esc((string)($quotation['loading_port_code'] ?? ''));
        $destinationPort = $this->esc((string)($quotation['destination_port_code'] ?? ''));
        $totalAmount = $this->esc(rtrim(rtrim(Money::format($quotation['final_amount'] ?? '0', 6), '0'), '.'));
        $remark = nl2br($this->esc((string)($quotation['remark'] ?? '')));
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
    <tr><td class="label">报价单编号</td><td>{$quotationNo}</td><td class="label">客户名称</td><td>{$customerName}</td></tr>
    <tr><td class="label">有效日期</td><td>{$validUntil}</td><td class="label">币种</td><td>{$currency}</td></tr>
    <tr><td class="label">汇率</td><td>{$exchangeRate}</td><td class="label">价格条款</td><td>{$tradeTerm}</td></tr>
    <tr><td class="label">收汇方式</td><td>{$receiptMethod}</td><td class="label">装运港口</td><td>{$loadingPort}</td></tr>
    <tr><td class="label">目的港口</td><td>{$destinationPort}</td><td class="label">总金额</td><td>{$totalAmount}</td></tr>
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
            $rows .= '<tr><td>'
                . ($index + 1)
                . '</td><td>'
                . $this->esc($this->firstFilled($item, ['product_no', 'product_product_no']))
                . '</td><td>'
                . $this->esc($this->firstFilled($item, ['sku_no', 'product_sku_no']))
                . '</td><td>'
                . $this->esc($this->firstFilled($item, ['name_en', 'product_name_en', 'product_name_zh']))
                . '</td><td>'
                . $this->esc((string)($item['unit_name'] ?? $item['unit_code'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['spec_en'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['hs_code'] ?? ''))
                . '</td><td>'
                . rtrim(rtrim(Money::format($item['unit_price'] ?? '0', 6), '0'), '.')
                . '</td><td>'
                . $this->number((float)($item['quantity'] ?? 0))
                . '</td><td>'
                . rtrim(rtrim(Money::format($item['amount'] ?? '0', 6), '0'), '.')
                . '</td><td>'
                . $this->esc((string)($item['package_unit'] ?? ''))
                . '</td><td>'
                . $this->number((float)($item['inner_qty'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['length_cm'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['width_cm'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['height_cm'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['volume_m3'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['gross_weight'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['net_weight'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['box_count'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['total_net_weight'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['total_gross_weight'] ?? 0))
                . '</td><td>'
                . $this->number((float)($item['total_volume_m3'] ?? 0))
                . '</td><td>'
                . $this->esc((string)($item['remark'] ?? ''))
                . '</td></tr>';
        }

        if ($rows === '') {
            $rows = '<tr><td colspan="23" style="text-align:center;color:#999;">暂无产品明细</td></tr>';
        }

        return <<<HTML
<table class="products">
  <thead>
    <tr>
      <th>No.</th>
      <th>产品编号</th>
      <th>货号</th>
      <th>产品名称</th>
      <th>单位</th>
      <th>规格描述</th>
      <th>海关编码</th>
      <th>单价</th>
      <th>数量</th>
      <th>总价</th>
      <th>包装单位</th>
      <th>内装数量</th>
      <th>长(cm)</th>
      <th>宽(cm)</th>
      <th>高(cm)</th>
      <th>体积(m3)</th>
      <th>毛重(kg)</th>
      <th>净重(kg)</th>
      <th>件数(箱数)</th>
      <th>总净重(kg)</th>
      <th>总毛重(kg)</th>
      <th>总体积(m3)</th>
      <th>备注</th>
    </tr>
  </thead>
  <tbody>{$rows}</tbody>
</table>
HTML;
    }

    private function number(float $value): string
    {
        $formatted = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }

    /**
     * 按源站展示语义优先使用报价明细快照，快照为空时回退产品主档。
     *
     * @param list<string> $keys
     */
    private function firstFilled(array $item, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string)($item[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
