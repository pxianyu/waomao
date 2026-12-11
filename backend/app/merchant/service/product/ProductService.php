<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\exception\BusinessException;
use app\merchant\model\DocTemplate;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\repository\support\DataScopeFilter;
use support\Db;

/** 商品中心的快捷报价模板与下载。 */
class ProductService
{
    /** 快捷报价候选模板的展示优先级。 */
    private const array QUICK_QUOTE_TEMPLATE_RANK_MAP = [
        '简约美观报价单' => 10,
        '采购合同(带条款)' => 20,
        '自定义PI' => 30,
        '报关单（新）' => 40,
        '装箱单' => 50,
        '采购订单' => 60,
        '销售订单' => 70,
        '报价单' => 80,
    ];

    /** 使用销售单模板目录，并保持快捷报价的展示顺序。 */
    public function quickQuoteTemplates(): array
    {
        $templates = array_values(DocTemplate::legacySalesOrderExportTemplates());
        usort(
            $templates,
            static fn (array $left, array $right): int => (self::QUICK_QUOTE_TEMPLATE_RANK_MAP[(string)($left['type_label'] ?? '')] ?? 999)
                <=> (self::QUICK_QUOTE_TEMPLATE_RANK_MAP[(string)($right['type_label'] ?? '')] ?? 999)
        );

        return array_map(
            static fn (array $template, int $index): array => [
                'template_id' => $index + 1,
                'type_label' => (string)($template['type_label'] ?? ''),
                'template_name' => (string)($template['template_name'] ?? ''),
                'export_name' => (string)($template['export_name'] ?? ''),
                'created_by_name' => '管理员',
            ],
            $templates,
            array_keys($templates)
        );
    }

    /** 读取当前商户的所选商品并生成对应模板文件。 */
    public function quickQuoteDownloadPayload(string $ids, int $templateId, ?array $allowedUserIds = null): array
    {
        $productIds = $this->parseIds($ids);
        if ($productIds === []) {
            throw new BusinessException('请先选择产品');
        }

        $template = $this->quickQuoteTemplate($templateId);
        if ($template === null) {
            throw new BusinessException('模板不存在');
        }

        $products = $this->quickQuoteProducts($productIds, $allowedUserIds);
        if ($products === []) {
            throw new BusinessException('产品不存在');
        }

        $exportName = trim((string)($template['export_name'] ?? 'quick_quote'));
        return [
            'filename' => ($exportName !== '' ? $exportName : 'quick_quote') . '_' . date('Ymd_His') . '.xls',
            'content' => $this->quickQuoteDocumentContent($products, $template),
        ];
    }

    private function parseIds(string $ids): array
    {
        $result = [];
        foreach (preg_split('/[,\s]+/', $ids) ?: [] as $value) {
            $id = (int)$value;
            if ($id > 0) {
                $result[$id] = $id;
            }
        }

        return array_values($result);
    }

    private function quickQuoteProducts(array $productIds, ?array $allowedUserIds): array
    {
        $query = Db::table('products as p')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.unit_code', '=', 'p.unit_code')
            ->whereNull('p.deleted_at')
            ->whereIn('p.id', $productIds)
            ->orderBy('p.id');
        TenantScopeFilter::apply($query, 'p.tenant_id');
        DataScopeFilter::apply($query, $allowedUserIds, 'p.created_by');
        $rows = $query
            ->get([
                'p.id',
                'p.product_no',
                'p.sku_no',
                'p.name_zh',
                'p.name_en',
                'p.spec_en',
                'p.sales_price',
                'p.currency_code',
                'pc.name as category_name',
                'u.unit_name',
                'p.unit_code',
            ])
            ->toArray();

        $mapped = [];
        foreach ($rows as $row) {
            $mapped[(int)$row->id] = [
                'product_no' => (string)($row->product_no ?? ''),
                'sku_no' => (string)($row->sku_no ?? ''),
                'name_zh' => (string)($row->name_zh ?? ''),
                'name_en' => (string)($row->name_en ?? ''),
                'spec_en' => (string)($row->spec_en ?? ''),
                'sales_price' => (string)($row->sales_price ?? '0'),
                'currency_code' => (string)($row->currency_code ?? ''),
                'category_name' => (string)($row->category_name ?? ''),
                'unit_name' => trim((string)($row->unit_name ?? '')) ?: (string)($row->unit_code ?? ''),
            ];
        }

        $products = [];
        foreach ($productIds as $productId) {
            if (isset($mapped[$productId])) {
                $products[] = $mapped[$productId];
            }
        }

        return $products;
    }

    private function quickQuoteTemplate(int $templateId): ?array
    {
        foreach ($this->quickQuoteTemplates() as $template) {
            if ((int)($template['template_id'] ?? 0) === $templateId) {
                return $template;
            }
        }

        return null;
    }

    private function quickQuoteDocumentContent(array $products, array $template): string
    {
        $title = $this->escapeHtml((string)($template['export_name'] ?? 'QUOTATION'));
        $typeLabel = $this->escapeHtml((string)($template['type_label'] ?? '报价单'));
        $templateName = $this->escapeHtml((string)($template['template_name'] ?? ''));
        $productCount = (string)count($products);
        $generatedAt = $this->escapeHtml(date('Y-m-d H:i:s'));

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
</style>
</head>
<body>
  <div class="title">{$title}</div>
  <table class="meta">
    <tr><td class="label">模板类型</td><td>{$typeLabel}</td><td class="label">模板名称</td><td>{$templateName}</td></tr>
    <tr><td class="label">导出文件命名</td><td>{$title}</td><td class="label">选中产品数量</td><td>{$productCount}</td></tr>
    <tr><td class="label">导出时间</td><td colspan="3">{$generatedAt}</td></tr>
  </table>
  {$this->quickQuoteProductTable($products)}
</body>
</html>
HTML;
    }

    private function quickQuoteProductTable(array $products): string
    {
        $rows = '';
        foreach (array_values($products) as $index => $product) {
            $rows .= '<tr>'
                . '<td>' . ($index + 1) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['product_no'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['sku_no'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['name_zh'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['name_en'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['category_name'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['unit_name'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['spec_en'] ?? '')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['sales_price'] ?? '0')) . '</td>'
                . '<td>' . $this->escapeHtml((string)($product['currency_code'] ?? '')) . '</td>'
                . '</tr>';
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
      <th>产品货号</th>
      <th>产品名称(中文)</th>
      <th>产品名称(英文)</th>
      <th>产品类型</th>
      <th>单位</th>
      <th>规格描述(英文)</th>
      <th>销售指导价</th>
      <th>币种</th>
    </tr>
  </thead>
  <tbody>{$rows}</tbody>
</table>
HTML;
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
