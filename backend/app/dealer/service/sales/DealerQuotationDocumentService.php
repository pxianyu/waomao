<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\database\tables\DealerQuoteMailDraftsDataBase;
use app\merchant\model\Quotation;
use app\merchant\service\auth\CurrentUserContext;
use app\service\Money;
use app\service\PdfService;
use Symfony\Component\Mime\Email;
use Vtiful\Kernel\Excel;
use Vtiful\Kernel\Format;
use support\Db;

/** 以已保存的报价快照制作对外附件和本地邮件草稿。 */
final class DealerQuotationDocumentService
{
    /** 展开快照文案，并从当前客户档案读取收件人。 */
    public function mailFields(Quotation $quote, array $template): array
    {
        $snapshot = $quote->dealer_quote_snapshot;
        $contact = Db::table('customers')->where(['tenant_id' => $quote->tenant_id, 'id' => $quote->customer_id])
            ->whereNull('deleted_at')->first(['contact_name', 'email']);
        $seller = Db::table('users')->where(['tenant_id' => $quote->tenant_id, 'id' => $quote->owner_user_id])
            ->first(['nickname', 'username']);
        $values = [
            'company' => $template['company'], 'customer' => $snapshot['customer'],
            'contact' => $contact?->contact_name ?: '尊敬的客户', 'quote_no' => $quote->quotation_no,
            'total' => $quote->currency_code . ' ' . $quote->final_amount, 'valid' => $quote->valid_until,
            'seller' => $seller?->nickname ?: ($seller?->username ?: $snapshot['manufacturer']),
        ];
        $expand = static fn (string $text): string => preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/u',
            static fn (array $match): string => $values[$match[1]], $text);
        return [
            'to' => (string)$contact?->email, 'cc' => '',
            'subject' => preg_replace('/[\r\n]+/', ' ', $expand($template['subject'])),
            'body' => $expand($template['body']),
            'pdf' => $template['pdf'], 'xlsx' => $template['xlsx'],
        ];
    }

    /** 生成由邮件客户端打开的带附件草稿，交由操作人确认发送。 */
    public function draft(Quotation $quote, array $form, array $template, string $filename): string
    {
        $document = (new DealerQuotationService())->view($quote);
        $document['format'] = array_intersect_key($template, ['id' => true, 'company' => true, 'title' => true]);
        $mail = (new Email())->to($form['to'])->subject($form['subject'])->text($form['body']);
        if (!empty($form['cc'])) {
            $mail->cc($form['cc']);
        }
        if ($form['pdf']) {
            $mail->attach($this->pdf($document), $filename . '.pdf', 'application/pdf');
        }
        if ($form['xlsx']) {
            $mail->attach($this->xlsx($document), $filename . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
        $headers = $mail->getHeaders();
        $headers->addTextHeader('X-Unsent', '1');
        $headers->addTextHeader('MIME-Version', '1.0');
        $headers->addDateHeader('Date', new \DateTimeImmutable());
        // 发件账号由打开草稿的邮箱客户端选定。
        $content = $headers->toString() . $mail->getBody()->toString();
        Db::table(DealerQuoteMailDraftsDataBase::TABLE)->insert([
            'tenant_id' => $quote->tenant_id, 'quotation_id' => $quote->id,
            'quote_version' => $document['version'], 'created_by' => CurrentUserContext::userId(),
            'template' => json_encode($template, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'mail' => json_encode($form, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => Quotation::nowString(),
        ]);
        return $content;
    }

    /** 回读由已授权报价生成的最近草稿。 */
    public function mailHistory(Quotation $quote): array
    {
        return Db::table(DealerQuoteMailDraftsDataBase::TABLE)->where([
            'tenant_id' => $quote->tenant_id, 'quotation_id' => $quote->id,
        ])->orderByDesc('id')->limit(5)->get(['id', 'quote_version', 'template', 'mail', 'created_at'])
            ->map(static function ($row): array {
                $mail = json_decode($row->mail, true, flags: JSON_THROW_ON_ERROR);
                return [
                    'id' => $row->id, 'version' => $row->quote_version, 'at' => $row->created_at,
                    'template' => json_decode($row->template, true, flags: JSON_THROW_ON_ERROR)['name'],
                ] + $mail;
            })->all();
    }

    /** PDF 仅接收已授权报价的对外字段，字体随项目部署。 */
    public function pdf(array $document): string
    {
        $escape = static fn (mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $company = $escape($document['format']['company']);
        $title = $escape($document['format']['title']);
        $seller = $document['format']['company'] === $document['manufacturer'] ? $document['channel']
            : $document['manufacturer'] . ' · ' . $document['channel'];
        $seller = $escape($seller);
        $number = $escape($document['quotation_no']);
        $version = $escape($document['version']);
        $customer = $escape($document['customer']);
        $date = $escape($document['quote_date']);
        $valid = $escape($document['valid_until']);
        $currency = $escape($document['currency_code']);
        $subtotal = Money::format($document['total_amount']);
        $fees = Money::format($document['other_fee_amount']);
        $discount = Money::format($document['discount_amount']);
        $total = Money::format($document['final_amount']);
        $tax = '';
        if (!empty($document['tax'])) {
            $label = $document['tax']['mode'] === 'INCLUSIVE' ? '其中税额' : '另加税额';
            $tax = '<div>' . $label . ' ' . Money::format($document['tax']['amount']) . '</div>';
        }
        $terms = nl2br($escape($document['remark']));
        $rows = '';
        foreach ($document['items'] as $line) {
            $item = $escape($line['name_zh']) . '<br><small>' . $escape(trim($line['sku_no'] . ' ' . $line['spec_zh'])) . '</small>';
            $rows .= '<tr><td>' . $item . '</td><td>' . $escape($line['unit_code']) . '</td><td>' . $escape($line['quantity'])
                . '</td><td>' . $escape($line['price']) . '</td><td>' . $escape($line['suggested_retail_price'] ?? '—')
                . '</td><td>' . $escape($line['amount']) . '</td></tr>';
        }
        return (new PdfService())->render(<<<HTML
            <!doctype html><html lang="zh-CN"><meta charset="UTF-8"><title>{$title}</title><style>
            @font-face{font-family:QuoteSans;src:url('WaimaoQuoteSans-Regular.ttf') format('truetype')}
            @page{margin:36pt}
            body{font:11pt QuoteSans,sans-serif;color:#172a43}
            header{background:#174479;color:white;padding:20pt}
            h1{font-size:24pt;font-weight:normal;margin:8pt 0}.metadata{padding:16pt 0;line-height:1.7}
            table{width:100%;border-collapse:collapse;table-layout:fixed}
            th,td{padding:7pt 5pt;border-bottom:1px solid #dbe4ef;text-align:right;word-wrap:break-word}
            th{background:#eef4fa;font-weight:normal} th:first-child,td:first-child{text-align:left;width:35%}
            small{color:#526579}.totals{text-align:right;margin-top:14pt;line-height:1.7}
            .total{font-size:16pt;color:#174479}.terms{margin-top:20pt;line-height:1.6}
            </style><body><header><div>{$company} · {$seller}</div><h1>{$title}</h1><div>{$number} · V{$version}</div></header>
            <div class="metadata">客户 {$customer}<br>报价日期 {$date}　有效期至 {$valid}　币种 {$currency}</div>
            <table><thead><tr><th>商品 / 规格</th><th>单位</th><th>数量</th><th>单价</th><th>建议零售价</th><th>金额</th></tr></thead>
            <tbody>{$rows}</tbody></table>
            <div class="totals"><div>商品小计 {$subtotal}</div><div>运费及杂费 {$fees}</div>
            <div>折扣 {$discount}</div>{$tax}<div class="total">价税合计 {$currency} {$total}</div></div>
            <div class="terms">交付及付款条款<br>{$terms}</div></body></html>
            HTML);
    }

    /** 导出同一快照的报价明细及可访问的本地商品图。 */
    public function xlsx(array $document): string
    {
        $filename = bin2hex(random_bytes(16)) . '.xlsx';
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR;
        $excel = new Excel(['path' => $directory]);
        $excel->fileName($filename, '报价单');
        $header = (new Format($excel->getHandle()))->bold()->toResource();
        $excel->setColumn('A:A', 14)->setColumn('B:C', 24)->setColumn('D:H', 14);
        $excel->insertText(0, 0, $document['format']['company'], null, $header)
            ->insertText(1, 0, $document['format']['title'], null, $header)
            ->insertText(2, 0, '报价编号')->insertText(2, 1, $document['quotation_no'])
            ->insertText(3, 0, '经销商')->insertText(3, 1, $document['customer'])
            ->insertText(4, 0, '报价日期')->insertText(4, 1, $document['quote_date'])
            ->insertText(4, 2, '有效期至')->insertText(4, 3, $document['valid_until']);
        foreach (['图片', '商品', '货号 / 规格', '单位', '数量', '单价', '建议零售价', '金额'] as $column => $label) {
            $excel->insertText(6, $column, $label, null, $header);
        }
        $root = realpath(public_path()) . DIRECTORY_SEPARATOR;
        $row = 7;
        foreach ($document['items'] as $item) {
            foreach ([$item['name_zh'], trim($item['sku_no'] . ' ' . $item['spec_zh']), $item['unit_code'],
                $item['quantity'], $item['price'], $item['suggested_retail_price'] ?? '', $item['amount']] as $index => $value) {
                $excel->insertText($row, $index + 1, (string)$value);
            }
            $url = $item['image_url'] ?? '';
            if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                $path = realpath($root . ltrim($url, '/'));
                if ($path !== false && str_starts_with($path, $root) && is_file($path)
                    && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true)) {
                    $image = getimagesize($path);
                    if ($image !== false && in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                        $scale = min(1, 55 / max($image[0], $image[1]));
                        $excel->setRow('A' . ($row + 1), 44)->insertImage($row, 0, $path, $scale, $scale);
                    }
                }
            }
            $row++;
        }
        foreach ([
            '商品小计' => $document['total_amount'], '运费及杂费' => $document['other_fee_amount'],
            '折扣' => $document['discount_amount'], '税额' => $document['tax']['amount'] ?? '0.0000',
            '价税合计' => $document['currency_code'] . ' ' . $document['final_amount'], '交付及付款条款' => $document['remark'],
        ] as $label => $value) {
            $excel->insertText($row, 0, $label)->insertText($row, 1, (string)$value);
            $row++;
        }
        try {
            return file_get_contents($excel->output());
        } finally {
            if (is_file($directory . $filename)) {
                unlink($directory . $filename);
            }
        }
    }
}
