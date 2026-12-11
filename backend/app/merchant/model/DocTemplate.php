<?php

declare(strict_types=1);

namespace app\merchant\model;

use Illuminate\Database\Eloquent\Builder;
use app\model\BaseModel;
use app\merchant\support\TenantScope;

class DocTemplate extends BaseModel
{
    protected $table = 'doc_templates';

    /** 经销商报价版式存储类型。 */
    public const string DEALER_QUOTE = 'DEALER_QUOTE';

    /** 将报价模板配置作为一组表单字段读写。 */
    protected $casts = ['dealer_quote_format' => 'array', 'dealer_quote_default' => 'boolean'];

    /** 销售单可直接导出的内置单据模板。 */
    private const array LEGACY_SALES_ORDER_EXPORT_TEMPLATES = [
        ['type_label' => '简约美观报价单', 'template_name' => '老外客户喜欢的报价单.xls', 'export_name' => 'QUOTATION', 'template_code' => 'QUOTATION'],
        ['type_label' => '采购合同(带条款)', 'template_name' => '采购合同带条款等.xls', 'export_name' => '采购合同', 'template_code' => 'PURCHASE'],
        ['type_label' => '自定义PI', 'template_name' => '欧美自定义PI.xls', 'export_name' => 'PI', 'template_code' => 'PI'],
        ['type_label' => '报关单（新）', 'template_name' => '报关单模板（通用）1.xls', 'export_name' => '报关单', 'template_code' => 'CUSTOMS'],
        ['type_label' => '装箱单', 'template_name' => '装箱单PackingList(通用).xls', 'export_name' => 'PackingList', 'template_code' => 'PACKING'],
        ['type_label' => '采购订单', 'template_name' => '采购订单模板(通用).xls', 'export_name' => '采购订单合同', 'template_code' => 'PURCHASE'],
        ['type_label' => '销售订单', 'template_name' => '销售订单模板PI(通用).xls', 'export_name' => 'PI', 'template_code' => 'PI'],
        ['type_label' => '报价单', 'template_name' => '报价单模板(官方通用).xls', 'export_name' => 'QUOTATION', 'template_code' => 'QUOTATION'],
    ];

    public static function queryLegacyExportTemplates(): Builder
    {
        $tenantId = TenantScope::currentTenantId();
        $query = static::query()
            ->from('doc_templates as dt')
            ->leftJoin('users as u', function ($join) use ($tenantId): void {
                $join->on('u.id', '=', 'dt.uploaded_by');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->whereNull('dt.deleted_at')
            ->where('dt.template_type', '<>', self::DEALER_QUOTE)
            ->orderByDesc('dt.id')
            ->select([
                'dt.id',
                'dt.template_label',
                'dt.template_name',
                'dt.template_type',
                'dt.storage_path',
                'u.nickname as uploaded_by_name',
                'u.username as uploaded_by_username',
            ]);
        TenantScope::apply($query, 'dt.tenant_id');

        return $query;
    }

    public static function legacySalesOrderExportTemplates(): array
    {
        return self::LEGACY_SALES_ORDER_EXPORT_TEMPLATES;
    }

    public static function legacyTemplateMeta(string $templateLabel = '', string $templateName = '', string $exportName = ''): array
    {
        foreach (self::LEGACY_SALES_ORDER_EXPORT_TEMPLATES as $item) {
            if ($templateLabel !== '' && $templateLabel === (string)$item['type_label']) {
                return $item;
            }
            if ($templateName !== '' && $templateName === (string)$item['template_name']) {
                return $item;
            }
            if ($exportName !== '' && $exportName === (string)$item['export_name']) {
                return $item;
            }
        }

        return [];
    }

    public static function legacyTemplateCode(string $templateLabel = '', string $templateName = '', string $exportName = ''): string
    {
        $meta = self::legacyTemplateMeta($templateLabel, $templateName, $exportName);
        if ($meta !== []) {
            return (string)($meta['template_code'] ?? '');
        }

        return strtoupper(trim($exportName));
    }
}
