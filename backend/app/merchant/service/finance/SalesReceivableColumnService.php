<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\merchant\model\LegacyFieldConfig;
use app\merchant\service\legacy\LegacyFieldConfigService;

final class SalesReceivableColumnService
{
    /** 当前接口读取字段定义和展示配置时使用的场景。 */
    private const string SCENE = 'sales_receivable_list';

    /** 应收列表必须展示且顺序固定的列。 */
    private const array LIST_FIXED_COLUMNS = [
        ['key' => 'source_order_no', 'label' => '销售订单编号'],
        ['key' => 'total_amount', 'label' => '订单金额'],
        ['key' => 'received_amount', 'label' => '已收款金额'],
        ['key' => 'pending_amount', 'label' => '应收款金额'],
    ];

    /** 应收导出固定输出的列。 */
    private const array EXPORT_FIXED_COLUMNS = [
        ['key' => 'row_no', 'label' => 'No.'],
        ['key' => 'source_order_no', 'label' => '编号'],
        ['key' => 'total_amount', 'label' => '订单金额'],
        ['key' => 'received_amount', 'label' => '已收款金额'],
        ['key' => 'pending_amount', 'label' => '应收款金额'],
    ];

    /** 应收列表中追加在动态字段后的列。 */
    private const array TRAILING_COLUMNS = [
        ['key' => 'operation_text', 'label' => '操作'],
    ];

    /** 无需在应收列表中重复展示的配置字段。 */
    private const array EXCLUDED_KEYS = [
        'source_order_no',
        'total_amount',
        'received_amount',
        'pending_amount',
        'row_no',
    ];

    public function listColumns(): array
    {
        return array_merge(
            self::LIST_FIXED_COLUMNS,
            $this->visibleConfigColumns(),
            self::TRAILING_COLUMNS
        );
    }

    public function exportColumns(): array
    {
        return array_merge(
            self::EXPORT_FIXED_COLUMNS,
            $this->visibleConfigColumns()
        );
    }

    private function visibleConfigColumns(): array
    {
        if (LegacyFieldConfig::queryScene(self::SCENE)->count() === 0) {
            (new LegacyFieldConfigService())->seedDefaults(self::SCENE);
        }

        $rows = LegacyFieldConfig::querySceneVisible(self::SCENE)
            ->get(['field_key', 'field_label_zh'])
            ->toArray();

        $columns = [];
        $seen = array_fill_keys(self::EXCLUDED_KEYS, true);
        foreach ($rows as $row) {
            $key = trim((string)($row['field_key'] ?? ''));
            $label = trim((string)($row['field_label_zh'] ?? ''));
            if ($key === '' || $label === '' || isset($seen[$key])) {
                continue;
            }
            $columns[] = ['key' => $key, 'label' => $label];
            $seen[$key] = true;
        }

        return $columns;
    }
}
