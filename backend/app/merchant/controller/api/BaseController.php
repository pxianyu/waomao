<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\common\ApiResponse;
use app\dto\PaginationDTO;
use Webman\Http\Response;

abstract class BaseController
{
    protected function success(array $data = [], string $msg = 'ok'): Response
    {
        return ApiResponse::success($data, $msg);
    }

    protected function error(string $msg, int $code = 1, array $data = []): Response
    {
        return ApiResponse::fail($msg, $code, $data);
    }

    protected function created(array $data = [], string $msg = '创建成功'): Response
    {
        return $this->success($data, $msg);
    }

    protected function saved(array $data = [], string $msg = '保存成功'): Response
    {
        return $this->success($data, $msg);
    }

    protected function deleted(array $data = [], string $msg = '删除成功'): Response
    {
        return $this->success($data, $msg);
    }

    protected function paginated(array $items, int $total, PaginationDTO $pageQuery, string $msg = 'ok'): Response
    {
        return $this->success([
            'records' => $items,
            'current' => $pageQuery->page,
            'size' => $pageQuery->limit,
            'total' => $total,
        ], $msg);
    }

    protected function exportTaskFileResponse(array $task): Response
    {
        if (($task['status'] ?? '') !== 'SUCCESS') {
            return response('任务尚未完成', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return $this->csvFileResponse($task);
    }

    protected function csvFileResponse(array $file): Response
    {
        $filePath = trim((string)($file['file_path'] ?? ''));
        $realPath = $filePath === '' ? false : realpath($filePath);
        if ($realPath === false || !is_file($realPath)) {
            return response('导出文件不存在', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!$this->isAllowedExportFile($realPath)) {
            return response('导出文件无权访问', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $fileName = trim((string)($file['file_name'] ?? ''));
        if ($fileName === '') {
            $fileName = basename($realPath);
        }
        $contentType = $this->exportContentType($realPath);
        if ($contentType === '') {
            return response('不支持的导出文件类型', 415, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $content = file_get_contents($realPath);
        if ($content === false) {
            return response('读取导出文件失败', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . rawurlencode($fileName) . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
        ]);
    }

    protected function isAllowedExportFile(string $realPath): bool
    {
        $normalizedPath = $this->normalizeLocalPath($realPath);
        foreach ([public_path('exports'), runtime_path('exports')] as $root) {
            $realRoot = realpath($root);
            if ($realRoot === false) {
                continue;
            }
            $normalizedRoot = $this->normalizeLocalPath($realRoot);
            if ($normalizedPath === $normalizedRoot || str_starts_with($normalizedPath, $normalizedRoot . '/')) {
                return true;
            }
        }

        return false;
    }

    protected function exportContentType(string $realPath): string
    {
        return match (strtolower(pathinfo($realPath, PATHINFO_EXTENSION))) {
            'csv' => 'text/csv; charset=UTF-8',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pdf' => 'application/pdf',
            default => '',
        };
    }

    protected function normalizeLocalPath(string $path): string
    {
        return rtrim(str_replace('\\', '/', strtolower($path)), '/');
    }

    protected function pageSearchFields(array $fields, bool $inferDateType = false): array
    {
        return array_values(array_filter(array_map(static function (array $field) use ($inferDateType): array {
            $key = trim((string)($field['key'] ?? ''));
            $label = trim((string)($field['label'] ?? ''));
            if ($key === '' || $label === '') {
                return [];
            }

            $item = [
                'key' => $key,
                'label' => $label,
                'type' => $inferDateType && str_contains($key, 'date') ? 'date' : (string)($field['type'] ?? 'text'),
            ];
            $placeholder = trim((string)($field['placeholder'] ?? ''));
            if ($placeholder !== '') {
                $item['placeholder'] = $placeholder;
            }
            if (isset($field['options']) && is_array($field['options'])) {
                $item['options'] = array_values(array_map(static fn (array $option): array => [
                    'value' => (string)($option['value'] ?? ''),
                    'label' => (string)($option['label'] ?? ''),
                ], $field['options']));
            }

            return $item;
        }, $fields)));
    }

    protected function pageColumns(array $columns, array $excludedKeys = ['operation_text']): array
    {
        $excluded = array_fill_keys($excludedKeys, true);

        return array_values(array_filter(array_map(static function (array $column) use ($excluded): array {
            $key = trim((string)($column['key'] ?? ''));
            $label = trim((string)($column['label'] ?? ''));
            if ($key === '' || isset($excluded[$key]) || $label === '') {
                return [];
            }

            return ['key' => $key, 'label' => $label];
        }, $columns)));
    }

    protected function parseIds(mixed $ids): array
    {
        $values = is_array($ids) ? $ids : explode(',', (string)$ids);

        return array_values(array_unique(array_filter(
            array_map('intval', $values),
            static fn (int $id): bool => $id > 0
        )));
    }

}
