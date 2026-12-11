<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\DocTemplate;
use app\merchant\model\SampleOrder;
use app\merchant\support\TenantScope;
use support\Db;

final class SampleOrderTemplateExportService
{
    public function pagePayload(int $sampleOrderId): array
    {
        return [
            'title' => '一键导出生成 (制作更多模板请去模板管理)',
            'show_summary' => false,
            'sections' => [[
                'title' => '模板列表',
                'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                'rows' => $this->templateRows($sampleOrderId),
            ]],
        ];
    }

    public function downloadPayload(int $sampleOrderId, int $templateId): array
    {
        $order = $this->sampleOrder($sampleOrderId);
        $template = $this->template($templateId);

        return [
            'file_name' => $this->fileName((string)($order['sample_no'] ?? ''), (string)($template['export_name'] ?? 'sample_order')),
            'content' => $this->buildDocument($order, $this->detailRows($sampleOrderId), $template),
        ];
    }

    private function sampleOrder(int $sampleOrderId): array
    {
        $tenantId = TenantScope::currentTenantId();
        $order = SampleOrder::queryNotDeleted('so')
            ->leftJoin('customers as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 'so.customer_id');
                if ($tenantId > 0) {
                    $join->where('c.tenant_id', '=', $tenantId);
                }
            })
            ->leftJoin('service_providers as sp', function ($join) use ($tenantId): void {
                $join->on('sp.id', '=', 'so.service_provider_id');
                if ($tenantId > 0) {
                    $join->where('sp.tenant_id', '=', $tenantId);
                }
            })
            ->where('so.id', $sampleOrderId)
            ->first([
                'so.id',
                'so.sample_no',
                'so.sample_date',
                'so.status',
                'so.receiver_name',
                'so.receiver_country',
                'so.receiver_phone',
                'so.receiver_zip_code',
                'so.receiver_address',
                'so.customer_fee',
                'so.exchange_rate',
                'so.rmb_amount',
                'so.sample_fee_amount',
                'so.self_shipping_fee',
                'so.remark',
                'c.name_zh as customer_name',
                'sp.name as service_provider_name',
                'so.logistics_company',
                'so.logistics_no',
            ]);
        if (!$order instanceof SampleOrder) {
            throw new BusinessException('寄样单不存在');
        }

        return $order->toArray();
    }

    private function templateRows(int $sampleOrderId): array
    {
        $rows = [];
        foreach (DocTemplate::legacySalesOrderExportTemplates() as $index => $template) {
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
        foreach (DocTemplate::legacySalesOrderExportTemplates() as $index => $template) {
            if (($index + 1) === $templateId) {
                return $template;
            }
        }

        throw new BusinessException('导出模板不存在');
    }

    private function detailRows(int $sampleOrderId): array
    {
        $tenantId = TenantScope::currentTenantId();
        $query = Db::table('sample_order_items as soi')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'soi.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('soi.sample_order_id', $sampleOrderId);
        TenantScope::apply($query, 'soi.tenant_id');

        return $query
            ->orderBy('soi.id')
            ->get([
                Db::raw("COALESCE(soi.product_no, p.product_no, '') as product_no"),
                Db::raw("COALESCE(soi.sku_no, p.sku_no, '') as sku_no"),
                Db::raw("COALESCE(soi.name_zh, p.name_zh, '') as name_zh"),
                Db::raw("COALESCE(soi.spec_zh, p.spec_zh, '') as spec_zh"),
                Db::raw("COALESCE(soi.unit_name, soi.unit_code, p.unit_code, '') as unit_name"),
                'soi.quantity',
                'soi.box_count',
                'soi.total_gross_weight',
                'soi.total_volume_m3',
                'soi.remark',
            ])
            ->map(static fn (object $row): array => [
                'product_no' => (string)($row->product_no ?? ''),
                'sku_no' => (string)($row->sku_no ?? ''),
                'name_zh' => (string)($row->name_zh ?? ''),
                'spec_zh' => (string)($row->spec_zh ?? ''),
                'unit_name' => (string)($row->unit_name ?? ''),
                'quantity' => (float)($row->quantity ?? 0),
                'box_count' => (float)($row->box_count ?? 0),
                'total_gross_weight' => (float)($row->total_gross_weight ?? 0),
                'total_volume_m3' => (float)($row->total_volume_m3 ?? 0),
                'remark' => (string)($row->remark ?? ''),
            ])
            ->toArray();
    }

    private function buildDocument(array $order, array $items, array $template): string
    {
        $title = $this->esc((string)($template['export_name'] ?? 'SAMPLE'));
        $sampleNo = $this->esc((string)($order['sample_no'] ?? ''));
        $customerName = $this->esc((string)($order['customer_name'] ?? ''));
        $sampleDate = $this->esc((string)($order['sample_date'] ?? ''));
        $status = $this->esc(SampleOrder::statusText((string)($order['status'] ?? '')));
        $serviceProvider = $this->esc((string)($order['service_provider_name'] ?? $order['logistics_company'] ?? ''));
        $receiver = $this->esc((string)($order['receiver_name'] ?? ''));
        $receiverCountry = $this->esc((string)($order['receiver_country'] ?? ''));
        $receiverPhone = $this->esc((string)($order['receiver_phone'] ?? ''));
        $receiverZipCode = $this->esc((string)($order['receiver_zip_code'] ?? ''));
        $receiverAddress = $this->esc((string)($order['receiver_address'] ?? ''));
        $logisticsNo = $this->esc((string)($order['logistics_no'] ?? ''));
        $customerFee = $this->esc(rtrim(rtrim(Money::format($order['customer_fee'] ?? '0', 6), '0'), '.'));
        $exchangeRate = $this->esc(rtrim(rtrim(Money::format($order['exchange_rate'] ?? '0', 6), '0'), '.'));
        $rmbAmount = $this->esc(rtrim(rtrim(Money::format($order['rmb_amount'] ?? '0', 6), '0'), '.'));
        $sampleFeeAmount = $this->esc(rtrim(rtrim(Money::format($order['sample_fee_amount'] ?? '0', 6), '0'), '.'));
        $selfShippingFee = $this->esc(rtrim(rtrim(Money::format($order['self_shipping_fee'] ?? '0', 6), '0'), '.'));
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
    <tr><td class="label">寄样单编号</td><td>{$sampleNo}</td><td class="label">客户</td><td>{$customerName}</td></tr>
    <tr><td class="label">寄样日期</td><td>{$sampleDate}</td><td class="label">状态</td><td>{$status}</td></tr>
    <tr><td class="label">服务商</td><td>{$serviceProvider}</td><td class="label">快递单号</td><td>{$logisticsNo}</td></tr>
    <tr><td class="label">收件人</td><td>{$receiver}</td><td class="label">国家</td><td>{$receiverCountry}</td></tr>
    <tr><td class="label">电话</td><td>{$receiverPhone}</td><td class="label">邮编</td><td>{$receiverZipCode}</td></tr>
    <tr><td class="label">详细地址</td><td colspan="3">{$receiverAddress}</td></tr>
    <tr><td class="label">收客户样品费运费</td><td>{$customerFee}</td><td class="label">汇率</td><td>{$exchangeRate}</td></tr>
    <tr><td class="label">兑人民币金额</td><td>{$rmbAmount}</td><td class="label">我方付样品费</td><td>{$sampleFeeAmount}</td></tr>
    <tr><td class="label">我方付运费</td><td>{$selfShippingFee}</td><td class="label"></td><td></td></tr>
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
                . $this->esc((string)($item['unit_name'] ?? ''))
                . '</td><td>'
                . $this->esc($this->number((float)($item['quantity'] ?? 0)))
                . '</td><td>'
                . $this->esc($this->number((float)($item['box_count'] ?? 0)))
                . '</td><td>'
                . $this->esc($this->number((float)($item['total_gross_weight'] ?? 0)))
                . '</td><td>'
                . $this->esc($this->number((float)($item['total_volume_m3'] ?? 0)))
                . '</td><td>'
                . $this->esc((string)($item['remark'] ?? ''))
                . '</td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="11" style="text-align:center;color:#666">暂无产品明细</td></tr>';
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
      <th>寄样数量</th>
      <th>件数(箱数)</th>
      <th>总毛重(kg)</th>
      <th>总体积(m3)</th>
      <th>备注</th>
    </tr>
  </thead>
  <tbody>{$rows}</tbody>
</table>
HTML;
    }

    private function fileName(string $sampleNo, string $exportName): string
    {
        $base = trim($sampleNo) !== '' ? $sampleNo . '_' . $exportName : $exportName;
        $name = preg_replace('/[\\\\\\/:*?"<>|]+/u', '_', trim($base));

        return trim((string)$name, " ._\t\n\r\0\x0B") . '.xls';
    }

    private function number(float $value): string
    {
        $formatted = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
