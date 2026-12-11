<?php

declare(strict_types=1);

namespace app\service;

use RuntimeException;
use Vtiful\Kernel\Excel;
use Vtiful\Kernel\Format;
use Webman\Http\Response;

/** 写入 CSV 和 XLSX，业务调用方负责表头、数据权限与行顺序。 */
final class ExcelService
{
    /** 生成带 UTF-8 BOM 的 CSV，返回指定文件路径或下载内容。 */
    public static function csv(array $header, iterable $rows, ?string $path = null): string
    {
        $stream = fopen($path ?? 'php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('无法创建 CSV 文件');
        }

        try {
            if (fwrite($stream, "\xEF\xBB\xBF") !== 3 || ($header !== [] && fputcsv($stream, $header, escape: '') === false)) {
                throw new RuntimeException('无法写入 CSV 表头');
            }
            foreach ($rows as $row) {
                $row = array_map(static function (mixed $value): mixed {
                    // 帐号、货号和备注等文本不能被表格软件当成公式执行。
                    if (is_string($value) && !is_numeric($value) && preg_match('/^\s*[=+\-@\t\r]/u', $value)) {
                        return "'" . $value;
                    }
                    return $value;
                }, $row);
                if (fputcsv($stream, $row, escape: '') === false) {
                    throw new RuntimeException('无法写入 CSV 数据');
                }
            }
            if (!fflush($stream)) {
                throw new RuntimeException('无法保存 CSV 文件');
            }
            if ($path !== null) {
                return $path;
            }

            rewind($stream);
            $content = stream_get_contents($stream);
            if ($content === false) {
                throw new RuntimeException('无法读取 CSV 导出内容');
            }
            return $content;
        } finally {
            fclose($stream);
        }
    }

    /** 按表头、数据行的顺序写入工作簿，并返回 XLSWriter 生成的文件路径。 */
    public static function export(string $path, string $sheet, array $header, iterable $rows): string
    {
        $excel = new Excel(['path' => dirname($path) . DIRECTORY_SEPARATOR]);
        $excel->constMemory(basename($path), $sheet);
        $format = (new Format($excel->getHandle()))->bold()->align(Format::FORMAT_ALIGN_CENTER)->toResource();
        $excel->header($header, $format)->freezePanes(1, 0);
        foreach ($rows as $row) {
            $excel->data([$row]);
        }
        return $excel->output();
    }

    /** 将一次性导出发给浏览器，XLSX 文件读入响应后删除。 */
    public static function download(string $filename, array $header, iterable $rows): Response
    {
        if (str_ends_with($filename, '.xlsx')) {
            $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . '.xlsx';
            try {
                $content = file_get_contents(self::export($path, pathinfo($filename, PATHINFO_FILENAME), $header, $rows));
                if ($content === false) {
                    throw new RuntimeException('无法读取 Excel 导出内容');
                }
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $content = self::csv($header, $rows);
            $type = 'text/csv; charset=UTF-8';
        }
        $name = rawurlencode($filename);
        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => "attachment; filename=\"{$name}\"; filename*=UTF-8''{$name}",
        ]);
    }
}
