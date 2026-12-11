<?php

declare(strict_types=1);

namespace app\service;

use Dompdf\Dompdf;
use Dompdf\Options;

/** 使用随项目部署的字体生成 A4 业务单据。 */
final class PdfService
{
    /** 只加载内置字体和文档自身的资源，渲染后释放 PDF 对象图。 */
    public function render(string $html): string
    {
        $fontRoot = base_path('resource/fonts');
        $fontCache = runtime_path('fonts');
        if (!is_dir($fontCache)) {
            mkdir($fontCache, 0775, true);
        }
        $pdf = new Dompdf(new Options([
            'chroot' => [$fontRoot], 'fontDir' => $fontCache, 'fontCache' => $fontCache,
            'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true,
        ]));
        try {
            $pdf->setBasePath($fontRoot . DIRECTORY_SEPARATOR);
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();
            return $pdf->output();
        } finally {
            // Dompdf 的字体和页面对象有循环引用，须在常驻 Worker 中及时回收。
            unset($pdf);
            gc_collect_cycles();
        }
    }
}
