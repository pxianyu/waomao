<?php

declare(strict_types=1);

namespace app\merchant\service\shipping;

use app\exception\BusinessException;
use app\merchant\model\DocTemplate;
use app\merchant\model\SalesOrder;
use app\merchant\model\ShippingOrder;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\TenantScope;
use support\Db;

final class ShippingOrderTemplateExportService
{
    /** 单张单据模板在导出列表中的展示顺序。 */
    private const array SINGLE_EXPORT_TEMPLATE_ORDER = [
        '装箱单',
        '简约美观报价单',
        '采购合同(带条款)',
        '自定义PI',
        '报关单（新）',
        '采购订单',
        '销售订单',
        '报价单',
    ];

    /** 合并单据模板在导出列表中的展示顺序。 */
    private const array MERGE_EXPORT_TEMPLATE_ORDER = [
        '销售订单',
        '采购合同(带条款)',
        '报关单（新）',
        '装箱单',
        '简约美观报价单',
        '自定义PI',
        '采购订单',
        '报价单',
    ];

    /** 当前出运流程使用的内置单据模板。 */
    private const array LEGACY_SHIPPING_TEMPLATES = [
        ['template_id' => 1, 'type_label' => '简约美观报价单', 'template_name' => '老外客户喜欢的报价单.xls', 'export_name' => 'QUOTATION'],
        ['template_id' => 2, 'type_label' => '采购合同(带条款)', 'template_name' => '采购合同带条款等.xls', 'export_name' => '采购合同'],
        ['template_id' => 3, 'type_label' => '自定义PI', 'template_name' => '欧美自定义PI.xls', 'export_name' => 'PI'],
        ['template_id' => 4, 'type_label' => '报关单（新）', 'template_name' => '报关单模板（通用）1.xls', 'export_name' => '报关单'],
        ['template_id' => 5, 'type_label' => '装箱单', 'template_name' => '装箱单PackingList(通用).xls', 'export_name' => 'PackingList'],
        ['template_id' => 6, 'type_label' => '采购订单', 'template_name' => '采购订单模板(通用).xls', 'export_name' => '采购订单合同'],
        ['template_id' => 7, 'type_label' => '销售订单', 'template_name' => '销售订单模板PI(通用).xls', 'export_name' => 'PI'],
        ['template_id' => 8, 'type_label' => '报价单', 'template_name' => '报价单模板(官方通用).xls', 'export_name' => 'QUOTATION'],
    ];

    public function pagePayload(int $shippingOrderId): array
    {
        $this->shippingOrder($shippingOrderId);
        return [
            'title' => '一键导出生成 (制作更多模板请去模板管理)',
            'show_summary' => false,
            'sections' => [[
                'title' => '模板列表',
                'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                'rows' => $this->templateRows($shippingOrderId),
            ]],
        ];
    }

    public function mergePagePayload(array $shippingOrderIds = []): array
    {
        return [
            'title' => '一键导出生成 (制作更多模板请去模板管理)',
            'show_summary' => false,
            'sections' => [[
                'title' => '模板列表',
                'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                'rows' => $this->mergeTemplateRows($shippingOrderIds),
            ]],
        ];
    }

    public function downloadPayload(int $shippingOrderId, int $templateId): array
    {
        $order = $this->shippingOrder($shippingOrderId);
        $template = $this->template($templateId);
        return [
            'file_name' => $this->fileName($order, $template),
            'content' => $this->buildDocument($order, $this->detailRows($shippingOrderId), $template),
        ];
    }

    public function mergeDownloadPayload(int $templateId, array $shippingOrderIds = []): array
    {
        $orders = $this->shippingOrders($shippingOrderIds);
        $template = $this->template($templateId);

        return [
            'file_name' => $this->mergeFileName($template),
            'content' => $this->buildMergedDocument($orders, $template),
        ];
    }

    private function shippingOrder(int $shippingOrderId): ShippingOrder
    {
        $order = ShippingOrder::queryNotDeleted('sho')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'sho.sales_order_id')
            ->where('sho.id', $shippingOrderId)
            ->select([
                'sho.id',
                'sho.sales_order_id',
                'sho.shipping_no',
                'sho.consignee_company',
                'sho.consignment_date',
                'sho.remark',
                'sho.export_company',
                'sho.status',
                'so.sales_no',
            ])
            ->first();
        if (!$order instanceof ShippingOrder) {
            throw new BusinessException('出运单不存在');
        }
        return $order;
    }

    private function templateRows(int $shippingOrderId): array
    {
        $updateIds = $this->legacyTemplateUpdateIds();

        return array_map(
            fn (array $template): array => $this->templateRow($template, $shippingOrderId, $updateIds),
            $this->orderedSingleTemplates()
        );
    }

    private function mergeTemplateRows(array $shippingOrderIds = []): array
    {
        $updateIds = $this->legacyTemplateUpdateIds();

        return array_map(function (array $template) use ($updateIds): array {
            $templateId = (int)($template['template_id'] ?? 0);
            $updateId = (int)($updateIds[(string)($template['template_name'] ?? '')] ?? $templateId);

            return [
                'type_label' => trim((string)($template['type_label'] ?? '')),
                'template_name' => trim((string)($template['template_name'] ?? '')),
                'export_name' => trim((string)($template['export_name'] ?? '')),
                'created_by' => '管理员',
                'action_label' => '一键导出',
                'template_id' => $updateId,
                'update_id' => $updateId,
            ];
        }, $this->orderedMergeTemplates());
    }

    private function templateRow(array $template, int $shippingOrderId, array $updateIds): array
    {
        $templateId = (int)($template['template_id'] ?? 0);
        $updateId = (int)($updateIds[(string)($template['template_name'] ?? '')] ?? $templateId);

        return [
            'type_label' => trim((string)($template['type_label'] ?? '')),
            'template_name' => trim((string)($template['template_name'] ?? '')),
            'export_name' => trim((string)($template['export_name'] ?? '')),
            'created_by' => '管理员',
            'action_label' => '一键导出',
            'template_id' => $updateId,
            'update_id' => $updateId,
        ];
    }

    private function template(int $templateId): array
    {
        foreach (self::LEGACY_SHIPPING_TEMPLATES as $template) {
            if ((int)($template['template_id'] ?? 0) === $templateId) {
                return $template;
            }
        }

        $templateQuery = DocTemplate::query()->whereKey($templateId)->where('template_type', '<>', DocTemplate::DEALER_QUOTE);
        TenantScopeFilter::apply($templateQuery);
        $template = $templateQuery->first(['template_label', 'template_name']);
        if ($template instanceof DocTemplate) {
            $resolved = DocTemplate::legacyTemplateMeta(
                trim((string)($template->template_label ?? '')),
                trim((string)($template->template_name ?? ''))
            );
            if ($resolved !== []) {
                return $resolved;
            }
        }

        throw new BusinessException('导出模板不存在');
    }

    private function legacyTemplateUpdateIds(): array
    {
        return DocTemplate::queryLegacyExportTemplates()
            ->get()
            ->mapWithKeys(static function (object $row): array {
                $templateName = trim((string)($row->template_name ?? ''));
                if ($templateName === '') {
                    return [];
                }

                return [$templateName => (int)($row->id ?? 0)];
            })
            ->all();
    }

    private function orderedSingleTemplates(): array
    {
        $templates = self::LEGACY_SHIPPING_TEMPLATES;
        usort($templates, function (array $left, array $right): int {
            $leftOrder = array_search((string)($left['type_label'] ?? ''), self::SINGLE_EXPORT_TEMPLATE_ORDER, true);
            $rightOrder = array_search((string)($right['type_label'] ?? ''), self::SINGLE_EXPORT_TEMPLATE_ORDER, true);

            $leftOrder = $leftOrder === false ? PHP_INT_MAX : $leftOrder;
            $rightOrder = $rightOrder === false ? PHP_INT_MAX : $rightOrder;

            return $leftOrder <=> $rightOrder;
        });

        return array_values($templates);
    }

    private function orderedMergeTemplates(): array
    {
        $templates = self::LEGACY_SHIPPING_TEMPLATES;
        usort($templates, function (array $left, array $right): int {
            $leftOrder = array_search((string)($left['type_label'] ?? ''), self::MERGE_EXPORT_TEMPLATE_ORDER, true);
            $rightOrder = array_search((string)($right['type_label'] ?? ''), self::MERGE_EXPORT_TEMPLATE_ORDER, true);

            $leftOrder = $leftOrder === false ? PHP_INT_MAX : $leftOrder;
            $rightOrder = $rightOrder === false ? PHP_INT_MAX : $rightOrder;

            return $leftOrder <=> $rightOrder;
        });

        return array_values($templates);
    }

    private function detailRows(int $shippingOrderId): array
    {
        $tenantId = TenantScope::currentTenantId();
        $query = Db::table('shipping_order_items as soi')
            ->join('sales_order_items as so_item', 'so_item.id', '=', 'soi.sales_order_item_id')
            ->leftJoin('products as p', function ($join) use ($tenantId): void {
                $join->on('p.id', '=', 'so_item.product_id');
                if ($tenantId > 0) {
                    $join->where('p.tenant_id', '=', $tenantId);
                }
            })
            ->where('soi.shipping_order_id', $shippingOrderId);
        TenantScope::apply($query, 'soi.tenant_id');
        TenantScope::apply($query, 'so_item.tenant_id');

        return $query
            ->orderBy('soi.id')
            ->get([
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.spec_zh',
                'so_item.unit_code',
                'soi.quantity',
            ])
            ->map(static fn (object $item): array => [
                'product_no' => (string)($item->product_no ?? ''),
                'sku_no' => (string)($item->sku_no ?? ''),
                'name_zh' => (string)($item->name_zh ?? ''),
                'spec_zh' => (string)($item->spec_zh ?? ''),
                'unit_code' => (string)($item->unit_code ?? ''),
                'quantity' => (string)($item->quantity ?? ''),
            ])
            ->toArray();
    }

    private function shippingOrders(array $shippingOrderIds = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $shippingOrderIds), static fn (int $id): bool => $id > 0)));

        $query = ShippingOrder::queryNotDeleted('sho')
            ->leftJoin('sales_orders as so', 'so.id', '=', 'sho.sales_order_id')
            ->when($ids !== [], static function ($builder) use ($ids) {
                $builder->whereIn('sho.id', $ids);
            })
            ->orderBy('sho.id')
            ->select([
                'sho.id',
                'sho.sales_order_id',
                'sho.shipping_no',
                'sho.consignee_company',
                'sho.consignment_date',
                'sho.remark',
                'sho.export_company',
                'sho.status',
                'so.sales_no',
            ]);

        $orders = $query->get();
        if ($orders->isEmpty()) {
            throw new BusinessException('未找到可导出的出运单');
        }

        return $orders->map(function (ShippingOrder $order): array {
            return [
                'order' => $order,
                'items' => $this->detailRows((int)$order->id),
            ];
        })->all();
    }

    private function buildDocument(ShippingOrder $order, array $items, array $template): string
    {
        $title = $this->esc(trim((string)($template['type_label'] ?? $template['export_name'] ?? '出运单据')));
        $shippingNo = $this->esc((string)($order->shipping_no ?? ''));
        $salesNo = $this->esc((string)($order->sales_no ?? ''));
        $company = $this->esc((string)($order->consignee_company ?? ''));
        $exportCompany = $this->esc((string)($order->export_company ?? ''));
        $date = $this->esc((string)($order->consignment_date ?? ''));
        $status = $this->esc(ShippingOrder::shippingOrderStatusText((string)($order->status ?? '')));
        $remark = nl2br($this->esc((string)($order->remark ?? '')));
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
    <tr><td class="label">出运单编号</td><td>{$shippingNo}</td><td class="label">销售订单</td><td>{$salesNo}</td></tr>
    <tr><td class="label">收货公司</td><td>{$company}</td><td class="label">出口公司</td><td>{$exportCompany}</td></tr>
    <tr><td class="label">托运日期</td><td>{$date}</td><td class="label">状态</td><td>{$status}</td></tr>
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
                . $this->esc((string)($item['unit_code'] ?? ''))
                . '</td><td>'
                . $this->esc((string)($item['quantity'] ?? ''))
                . '</td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="7" style="text-align:center;color:#666">暂无产品明细</td></tr>';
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
      <th>出运数量</th>
    </tr>
  </thead>
  <tbody>{$rows}</tbody>
</table>
HTML;
    }

    private function fileName(ShippingOrder $order, array $template): string
    {
        $label = trim((string)($template['type_label'] ?? '出运单据'));
        $company = trim((string)($order->consignee_company ?? ''));
        $date = trim((string)($order->consignment_date ?? ''));
        $suffix = $date !== '' ? str_replace('-', ' ', $date) : date('Y m d');
        $name = $this->sanitizeFileNameToken($label . $company . $suffix);
        return ($name !== '' ? $name : 'shipping_document') . '.xls';
    }

    private function mergeFileName(array $template): string
    {
        $label = trim((string)($template['export_name'] ?? $template['type_label'] ?? '出运单据'));
        $name = $this->sanitizeFileNameToken($label);
        return ($name !== '' ? $name : 'shipping_merge_document') . '.xls';
    }

    private function buildMergedDocument(array $orders, array $template): string
    {
        $title = $this->esc(trim((string)($template['type_label'] ?? $template['export_name'] ?? '出运单据合并导出')));
        $sections = '';
        foreach ($orders as $payload) {
            $order = $payload['order'];
            if (!$order instanceof ShippingOrder) {
                continue;
            }
            $shippingNo = $this->esc((string)($order->shipping_no ?? ''));
            $salesNo = $this->esc((string)($order->sales_no ?? ''));
            $company = $this->esc((string)($order->consignee_company ?? ''));
            $exportCompany = $this->esc((string)($order->export_company ?? ''));
            $date = $this->esc((string)($order->consignment_date ?? ''));
            $status = $this->esc(ShippingOrder::shippingOrderStatusText((string)($order->status ?? '')));
            $remark = nl2br($this->esc((string)($order->remark ?? '')));
            $table = $this->itemsTable((array)($payload['items'] ?? []));

            $sections .= <<<HTML
<div class="order-block">
  <table class="meta">
    <tr><td class="label">出运单编号</td><td>{$shippingNo}</td><td class="label">销售订单</td><td>{$salesNo}</td></tr>
    <tr><td class="label">收货公司</td><td>{$company}</td><td class="label">出口公司</td><td>{$exportCompany}</td></tr>
    <tr><td class="label">托运日期</td><td>{$date}</td><td class="label">状态</td><td>{$status}</td></tr>
  </table>
  {$table}
  <div class="remark"><strong>备注：</strong>{$remark}</div>
</div>
HTML;
        }

        return <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<style>
body{font-family:Arial,sans-serif;color:#111}
.title{font-size:24px;font-weight:700;text-align:center;margin:0 0 16px}
.summary{font-size:13px;text-align:center;color:#555;margin-bottom:16px}
.order-block{margin-bottom:28px;page-break-inside:avoid}
.meta,.products{width:100%;border-collapse:collapse;margin-bottom:14px}
.meta td,.products th,.products td{border:1px solid #333;padding:8px 10px;font-size:12px}
.meta td.label{width:120px;background:#f6f6f6;font-weight:700}
.products th{background:#f0f0f0;font-weight:700}
.remark{border:1px solid #333;padding:10px;font-size:12px;min-height:60px}
</style>
</head>
<body>
  <div class="title">{$title}</div>
  <div class="summary">共 {$this->esc((string)count($orders))} 个出运单</div>
  {$sections}
</body>
</html>
HTML;
    }

    private function sanitizeFileNameToken(string $value): string
    {
        $clean = preg_replace('/[\\\\\\/:*?"<>|]+/u', '_', trim($value));
        return trim((string)$clean, " ._\t\n\r\0\x0B");
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
