<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\exception\BusinessException;
use app\service\PdfService;
use Symfony\Component\Mime\Email;
use app\merchant\repository\product\ProductCatalogRepository;
use app\merchant\model\Customer;
use app\merchant\repository\system\SystemSettingRepository;
use app\merchant\repository\support\TenantScopeFilter;

class ProductCatalogService
{
    public function preview(int $catalogId, bool $export = false): array
    {
        $catalog = $this->catalogOrFail($catalogId, $export);
        $catalog['company_profile'] = $this->companyProfile();
        $catalog['page_title'] = '商品目录预览';
        return $catalog;
    }

    public function savePdf(int $catalogId): array
    {
        $catalog = $this->catalogOrFail($catalogId, true);
        $pdfBinary = (new PdfService())->render($this->buildPdfHtml($catalog));
        $filename = $this->pdfFilename($catalog);
        $this->writePdf($filename, $pdfBinary);
        return [
            'filename' => $filename,
            'catalog_id' => $catalogId,
            'catalog_name' => (string)($catalog['name'] ?? ''),
            'product_count' => count((array)($catalog['products'] ?? [])),
        ];
    }

    public function downloadPdf(int $catalogId): array
    {
        $catalog = $this->catalogOrFail($catalogId, true);
        $pdfBinary = (new PdfService())->render($this->buildPdfHtml($catalog));
        return [
            'content' => $pdfBinary,
            'filename' => $this->pdfFilename($catalog),
        ];
    }

    private function catalogOrFail(int $catalogId, bool $export): array
    {
        if ($catalogId <= 0) {
            throw new BusinessException('目录ID不能为空');
        }

        $catalog = (new ProductCatalogRepository())->catalogForPdf($catalogId);
        if ($catalog === null) {
            throw new BusinessException('目录不存在或已删除');
        }
        if ($export && $catalog['status'] !== 'ACTIVE') {
            throw new BusinessException($catalog['status'] === 'REVOKED' ? '目录已撤销' : '目录已过期', 409);
        }

        return $catalog;
    }

    /** 用已冻结的模板文案生成可下载的目录邮件。 */
    public function draftMail(int $catalogId, string $recipient): array
    {
        $catalog = $this->catalogOrFail($catalogId, true);
        $template = $catalog['template_snapshot'] ?? (new ProductCatalogTemplateService())->builtIns()[-1];
        $variables = [
            'company' => $template['company'],
            'catalog' => $catalog['name'],
            'customer' => $catalog['customer_id'] === null ? '' : (string)Customer::queryNotDeleted()->whereKey($catalog['customer_id'])->value('name_zh'),
            'valid' => $catalog['valid_until'] ?? '长期有效',
        ];
        $expand = static fn (string $value): string => preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/u',
            static fn (array $match): string => $variables[$match[1]], $value);
        $mail = (new Email())->to($recipient)
            ->subject(preg_replace('/[\r\n]+/', ' ', $expand($template['subject'])))
            ->text($expand($template['body']))
            ->attach((new PdfService())->render($this->buildPdfHtml($catalog)), $this->pdfFilename($catalog), 'application/pdf');
        $headers = $mail->getHeaders();
        $headers->addTextHeader('X-Unsent', '1');
        $headers->addTextHeader('MIME-Version', '1.0');
        $headers->addDateHeader('Date', new \DateTimeImmutable());
        return ['content' => $headers->toString() . $mail->getBody()->toString(), 'filename' => $catalog['catalog_no'] . '.eml'];
    }

    /** 按目录保存时选择的卡片、列表或图册版式排版。 */
    private function buildPdfHtml(array $catalog): string
    {
        $template = $catalog['template_snapshot'] ?? (new ProductCatalogTemplateService())->builtIns()[-1];
        $title = $this->escape($catalog['name']);
        $companyBlock = (int)$catalog['show_company_info'] === 1
            ? '<div class="meta">' . $this->escape($template['company']) . '</div>'
            : '';
        $layout = $template['layout'];
        $showPrice = (bool)$catalog['show_price'];
        $products = $catalog['products'];
        $html = $products === [] ? '<p>暂无商品</p>' : '';
        if ($layout === 'LIST' && $products !== []) {
            $html .= '<table><thead><tr><th>商品 / 规格</th><th>单位</th>'
                . ($showPrice ? '<th>标准价与阶梯</th>' : '') . '</tr></thead><tbody>';
        }
        foreach ($products as $row) {
            $label = $this->escape($row['name_zh']);
            $spec = $this->escape(trim($row['product_no'] . ' ' . $row['sku_no'] . ' ' . $row['spec_zh']));
            $unit = $this->escape($row['unit_name'] ?? $row['unit_code']);
            $price = $showPrice ? $this->escape($row['currency_code'] . ' ' . $row['dealer_standard_price']) : '';
            foreach ($row['quantity_tiers'] as $tier) {
                $range = $tier['max_quantity'] === null ? $tier['min_quantity'] . '+' : $tier['min_quantity'] . '–' . $tier['max_quantity'];
                $price .= '<br>' . $this->escape($range . ' · ' . $tier['price']);
            }
            $image = $template['show_image'] ? $this->imageForPdf($row['pic_url']) : '';
            if ($layout === 'LIST') {
                $html .= '<tr><td>' . $image . '<strong>' . $label . '</strong><br>' . $spec . '</td><td>' . $unit . '</td>'
                    . ($showPrice ? '<td>' . $price . '</td>' : '') . '</tr>';
            } else {
                $html .= '<section class="' . strtolower($layout) . '">' . $image . '<strong>' . $label
                    . '</strong><div class="spec">' . $spec . '</div><div>' . $unit
                    . ($showPrice ? ' · ' . $price : '') . '</div></section>';
            }
        }
        if ($layout === 'LIST' && $products !== []) {
            $html .= '</tbody></table>';
        }

        return '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . "@font-face{font-family:QuoteSans;src:url('WaimaoQuoteSans-Regular.ttf') format('truetype')}@page{margin:36pt}"
            . 'body{font:11pt QuoteSans,sans-serif;color:#172a43;}header{background:#174479;color:#fff;padding:20px;margin-bottom:16px;}'
            . 'h1{font-size:24px;margin:0 0 8px;}.spec{color:#41546b;margin:4px 0 8px;}'
            . 'table{width:100%;border-collapse:collapse;}'
            . 'th,td{border-bottom:1px solid #dce3ed;padding:8px;text-align:left;vertical-align:top;}th{background:#edf4fa;}'
            . 'section{page-break-inside:avoid;border:1px solid #dce3ed;margin:0 0 14px;padding:15px;}'
            . 'img{display:block;margin:0 0 6px;max-height:44px;max-width:64px;}'
            . '.card img{max-height:82px;max-width:124px;float:left;margin-right:18px;}'
            . '.card{min-height:85px;}.album{text-align:center;padding:22px;}.album img{max-height:270px;max-width:430px;margin:0 auto 14px;}'
            . '</style></head><body><header><h1>' . $title . '</h1>' . $companyBlock . '</header>' . $html . '</body></html>';
    }

    /** PDF 嵌入公开目录下的本地图片，避免导出时请求远程资源。 */
    private function imageForPdf(string $url): string
    {
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return '';
        }
        $root = realpath(public_path()) . DIRECTORY_SEPARATOR;
        $path = realpath($root . ltrim($url, '/'));
        if ($path === false || !str_starts_with($path, $root) || !is_file($path)) {
            return '';
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true)) {
            return '';
        }
        return '<img alt="" src="data:' . $mime . ';base64,' . base64_encode(file_get_contents($path)) . '">';
    }

    private function writePdf(string $filename, string $binary): string
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        $directory = runtime_path() . '/exports/catalog_pdf/tenant_' . $tenantId;
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('创建目录PDF导出目录失败');
        }

        $file = $directory . '/' . $filename;
        if (file_put_contents($file, $binary) === false) {
            throw new BusinessException('写入目录PDF文件失败');
        }

        return $file;
    }

    private function pdfFilename(array $catalog): string
    {
        $catalogNo = trim((string)($catalog['catalog_no'] ?? ''));
        $name = trim((string)($catalog['name'] ?? ''));
        $base = $catalogNo !== '' ? $catalogNo : ($name !== '' ? $name : 'catalog');
        $base = preg_replace('/[\\\\\/:*?"<>|\s]+/u', '_', $base) ?: 'catalog';
        return $base . '_' . date('YmdHis') . '.pdf';
    }

    /** 读取商品目录对外显示的商户联系资料。 */
    public function companyProfile(): array
    {
        $settings = (new SystemSettingRepository())->load();
        return [
            'company_name' => $this->firstSetting($settings, ['system.company_name', 'ename', 'company_name']),
            'address' => $this->firstSetting($settings, ['system.eaddress', 'system.address', 'eaddress', 'address']),
            'email' => $this->firstSetting($settings, ['system.email', 'email']),
            'tel' => $this->firstSetting($settings, ['system.tel', 'tel']),
            'website' => $this->firstSetting($settings, ['system.website', 'website']),
            'fax' => $this->firstSetting($settings, ['system.fax', 'fax']),
        ];
    }

    private function firstSetting(array $settings, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string)($settings[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
