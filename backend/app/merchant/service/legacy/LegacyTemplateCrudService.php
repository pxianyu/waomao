<?php

declare(strict_types=1);

namespace app\merchant\service\legacy;

use app\exception\BusinessException;
use app\merchant\model\DocTemplate;
use app\merchant\repository\support\TenantScopeFilter;
use Webman\Http\UploadFile;

final class LegacyTemplateCrudService
{
    /** 允许上传的文件扩展名。 */
    private const array ALLOWED_EXTENSIONS = ['xls', 'xlsx'];

    public function formData(int $id): array
    {
        if ($id <= 0) {
            return $this->normalizeRecord([]);
        }

        return $this->normalizeRecord($this->findRecord($id));
    }

    public function typeOptions(string $currentLabel = ''): array
    {
        $labels = [];
        foreach (DocTemplate::legacySalesOrderExportTemplates() as $item) {
            $label = trim((string)($item['type_label'] ?? ''));
            if ($label !== '') {
                $labels[$label] = $label;
            }
        }
        if ($currentLabel !== '') {
            $labels[$currentLabel] = $currentLabel;
        }

        return array_map(
            static fn (string $label): array => ['value' => $label, 'label' => $label],
            array_values($labels)
        );
    }

    public function save(array $payload, int $currentUserId): int
    {
        $normalized = $this->normalizePayload($payload);
        $this->assertPayload($normalized);

        $id = (int)($payload['id'] ?? 0);
        $existing = $id > 0 ? $this->findRecord($id) : [];
        $this->assertStoragePathForTenant($normalized['storage_path'], (string)($existing['storage_path'] ?? ''));
        $now = DocTemplate::nowString();
        $userId = $currentUserId > 0 ? $currentUserId : 1;
        $dbPayload = $this->buildSavePayload($normalized, $existing, $userId, $now);

        if ($id > 0) {
            $query = DocTemplate::query()->where('id', $id)->where('template_type', '<>', DocTemplate::DEALER_QUOTE);
            TenantScopeFilter::apply($query);
            $query->update($dbPayload);
            return $id;
        }

        $dbPayload['created_at'] = $now;
        return (int)DocTemplate::query()->insertGetId(TenantScopeFilter::fill($dbPayload));
    }

    public function storeUpload(UploadFile $file): array
    {
        if (!$file->isValid()) {
            throw new BusinessException('请上传有效模板文件');
        }

        $extension = strtolower((string)$file->getUploadExtension());
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new BusinessException('仅支持 xls/xlsx 模板文件');
        }

        $templateName = trim((string)$file->getUploadName());
        $mimeType = trim((string)$file->getUploadMimeType());
        $fileSize = (int)$file->getSize();
        $directory = $this->tenantUploadRoot() . DIRECTORY_SEPARATOR . date('Ymd');
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new BusinessException('创建模板上传目录失败');
        }
        $storagePath = $directory . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . '.' . $extension;
        $file->move($storagePath);

        return [
            'storage_path' => $storagePath,
            'template_name' => $templateName,
            'mime_type' => $mimeType,
            'file_size' => $fileSize > 0 ? $fileSize : (int)(filesize($storagePath) ?: 0),
        ];
    }

    public function previewData(int $id): array
    {
        return $this->normalizeRecord($this->findRecord($id));
    }

    private function findRecord(int $id): array
    {
        if ($id <= 0) {
            throw new BusinessException('模板ID不能为空');
        }

        $record = DocTemplate::query()
            ->whereNull('deleted_at')
            ->where('template_type', '<>', DocTemplate::DEALER_QUOTE)
            ->where('id', $id);
        TenantScopeFilter::apply($record);
        $record = $record->first();
        if ($record === null) {
            throw new BusinessException('模板不存在');
        }

        return $record->toArray();
    }

    private function normalizeRecord(array $record): array
    {
        $templateName = trim((string)($record['template_name'] ?? ''));
        $templateType = trim((string)($record['template_type'] ?? ''));
        $templateLabel = trim((string)($record['template_label'] ?? ''));
        $meta = DocTemplate::legacyTemplateMeta($templateLabel, $templateName, $templateType);
        if ($templateLabel === '') {
            $templateLabel = trim((string)($meta['type_label'] ?? ''));
        }

        return [
            'id' => (int)($record['id'] ?? 0),
            'template_label' => $templateLabel,
            'template_name' => $templateName,
            'template_type' => $templateType !== '' ? $templateType : trim((string)($meta['export_name'] ?? '')),
            'remark' => trim((string)($record['remark'] ?? '')),
            'storage_path' => trim((string)($record['storage_path'] ?? '')),
            'mime_type' => trim((string)($record['mime_type'] ?? '')),
            'file_size' => (int)($record['file_size'] ?? 0),
            'file_exists' => is_file((string)($record['storage_path'] ?? '')),
        ];
    }

    private function normalizePayload(array $payload): array
    {
        return [
            'template_label' => trim((string)($payload['template_label'] ?? '')),
            'template_name' => trim((string)($payload['template_name'] ?? '')),
            'template_type' => trim((string)($payload['template_type'] ?? '')),
            'remark' => trim((string)($payload['remark'] ?? '')),
            'storage_path' => trim((string)($payload['storage_path'] ?? '')),
            'mime_type' => trim((string)($payload['mime_type'] ?? '')),
            'file_size' => max(0, (int)($payload['file_size'] ?? 0)),
        ];
    }

    private function assertPayload(array $payload): void
    {
        if ($payload['storage_path'] === '' || $payload['template_name'] === '') {
            throw new BusinessException('请先上传模板文档');
        }
        if ($payload['template_label'] === '') {
            throw new BusinessException('请选择模板类型');
        }
        if ($payload['template_type'] === '' || strtoupper($payload['template_type']) === DocTemplate::DEALER_QUOTE) {
            throw new BusinessException('请填写导出文件命名');
        }
    }

    private function buildSavePayload(array $payload, array $existing, int $userId, string $now): array
    {
        $dbPayload = [
            'template_label' => $payload['template_label'],
            'template_name' => $payload['template_name'],
            'template_type' => $payload['template_type'],
            'remark' => $payload['remark'],
            'storage_path' => $payload['storage_path'],
            'mime_type' => $payload['mime_type'],
            'file_size' => $payload['file_size'],
            'uploaded_by' => (int)($existing['uploaded_by'] ?? 0) > 0 ? (int)$existing['uploaded_by'] : $userId,
            'updated_at' => $now,
        ];
        if (array_key_exists('deleted_at', $existing) || array_key_exists('deleted_at', DocTemplate::query()->getModel()->getAttributes())) {
            $dbPayload['deleted_at'] = null;
        }

        return $dbPayload;
    }

    private function tenantUploadRoot(): string
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('模板文件租户上下文缺失');
        }

        return runtime_path()
            . DIRECTORY_SEPARATOR . 'templates'
            . DIRECTORY_SEPARATOR . 'legacy_upload'
            . DIRECTORY_SEPARATOR . 'tenant_' . $tenantId;
    }

    private function assertStoragePathForTenant(string $storagePath, string $existingPath): void
    {
        if ($storagePath === '' || ($existingPath !== '' && $this->samePath($storagePath, $existingPath))) {
            return;
        }

        if (!$this->pathStartsWith($storagePath, $this->tenantUploadRoot())) {
            throw new BusinessException('模板文件不属于当前租户');
        }
    }

    private function samePath(string $left, string $right): bool
    {
        return $this->normalizePath($left) === $this->normalizePath($right);
    }

    private function pathStartsWith(string $path, string $directory): bool
    {
        $path = $this->normalizePath($path);
        $directory = rtrim($this->normalizePath($directory), '/');

        return $path === $directory || str_starts_with($path, $directory . '/');
    }

    private function normalizePath(string $path): string
    {
        return strtolower(str_replace('\\', '/', $path));
    }
}
