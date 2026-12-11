<?php

declare(strict_types=1);

namespace app\merchant\repository\masterdata;

use app\dto\PaginationDTO;
use app\merchant\model\DocTemplate;
use app\merchant\repository\support\TenantScopeFilter;

class MasterDataRepository
{
    /** 模板列表允许的排序字段与数据库列。 */
    private const array TEMPLATE_SORT_COLUMNS = [
        'template_label' => 'dt.template_label',
        'template_name' => 'dt.template_name',
        'remark' => 'dt.remark',
        'created_by_name' => 'COALESCE(u.nickname, u.username)',
        'created_at' => 'dt.created_at',
    ];

    public function templateList(PaginationDTO $pageQuery, array $filters = []): array
    {
        $query = DocTemplate::query()
            ->from('doc_templates as dt')
            ->leftJoin('users as u', 'u.id', '=', 'dt.uploaded_by')
            ->whereNull('dt.deleted_at')->where('dt.template_type', '<>', DocTemplate::DEALER_QUOTE);
        TenantScopeFilter::apply($query, 'dt.tenant_id');
        $this->applyTemplateFilters($query, $filters);
        $total = (int)$query->count('dt.id');
        $sortBy = self::TEMPLATE_SORT_COLUMNS[$pageQuery->sortBy ?? ''] ?? self::TEMPLATE_SORT_COLUMNS['created_at'];
        $rows = $query->orderBy($sortBy, $pageQuery->sortOrder)
            ->orderBy('dt.id', 'desc')
            ->offset($pageQuery->offset())
            ->limit($pageQuery->limit)
            ->get([
                'dt.id',
                'dt.template_label',
                'dt.template_name',
                'dt.template_type',
                'dt.remark',
                'dt.storage_path',
                'dt.mime_type',
                'dt.file_size',
                'dt.created_at',
                'u.nickname as uploaded_by_name',
                'u.username as uploaded_by_username',
            ])
            ->toArray();

        return [
            'items' => array_map(fn (array $row): array => $this->mapTemplateRow($row), $rows),
            'total' => $total,
        ];
    }

    private function applyTemplateFilters($query, array $filters): void
    {
        $templateName = trim((string)($filters['template_name'] ?? ''));
        if ($templateName !== '') {
            $query->where('dt.template_name', 'like', '%' . $templateName . '%');
        }

        $remark = trim((string)($filters['remark'] ?? ''));
        if ($remark !== '') {
            $query->where('dt.remark', 'like', '%' . $remark . '%');
        }
    }

    private function mapTemplateRow(array $row): array
    {
        $templateLabel = trim((string)($row['template_label'] ?? ''));
        if ($templateLabel === '') {
            $templateLabel = (string)(DocTemplate::legacyTemplateMeta('', (string)($row['template_name'] ?? ''))['type_label'] ?? '');
        }

        $createdBy = trim((string)($row['uploaded_by_name'] ?? ''));
        if ($createdBy === '') {
            $createdBy = trim((string)($row['uploaded_by_username'] ?? ''));
        }

        return [
            'id' => (int)($row['id'] ?? 0),
            'template_label' => $templateLabel,
            'template_name' => (string)($row['template_name'] ?? ''),
            'template_type' => (string)($row['template_type'] ?? ''),
            'remark' => (string)($row['remark'] ?? ''),
            'created_by_name' => $createdBy !== '' ? $createdBy : '管理员',
            'created_at' => (string)($row['created_at'] ?? ''),
            'operation_text' => '浏览 下载 删除',
        ];
    }

}
