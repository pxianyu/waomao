<?php

declare(strict_types=1);

namespace app\merchant\support\inventory;

use app\merchant\model\LegacyFieldConfig;
use app\merchant\service\legacy\LegacyFieldConfigService;

final class InventoryPageRegistry
{
    public static function scene(string $scene): array
    {
        $meta = self::all()[$scene] ?? [];
        if ($meta === []) {
            return [];
        }

        $columns = self::configuredColumns($scene);
        if ($columns !== []) {
            $meta['columns'] = $columns;
        }

        return $meta;
    }

    private static function configuredColumns(string $scene): array
    {
        return match ($scene) {
            'kc_dairuku_list' => self::pendingInboundColumns(),
            'kc_ruku_list' => self::inOrderColumns(),
            'kc_daichuku_list' => self::pendingOutboundColumns(),
            'kc_chuku_list' => self::outOrderColumns(),
            default => [],
        };
    }

    private static function pendingInboundColumns(): array
    {
        return array_merge(
            [
                ['key' => 'purchase_no', 'label' => '采购订单编号'],
                ['key' => 'inbound_status_text', 'label' => '入库状态'],
                ['key' => 'product_total_qty', 'label' => '产品总数量'],
                ['key' => 'received_total_qty', 'label' => '已入库总数量'],
                ['key' => 'pending_total_qty', 'label' => '未入库总数量'],
            ],
            self::legacyColumns('pending_inbound_list')
        );
    }

    private static function inOrderColumns(): array
    {
        return array_merge(
            [['key' => 'in_no', 'label' => '入库编号']],
            self::legacyColumns('inventory_in_order_list')
        );
    }

    private static function pendingOutboundColumns(): array
    {
        return array_merge(
            [
                ['key' => 'sales_no', 'label' => '销售订单编号'],
                ['key' => 'outbound_status_text', 'label' => '出库状态'],
                ['key' => 'product_total_qty', 'label' => '产品总数量'],
                ['key' => 'outbound_total_qty', 'label' => '已出库总数量'],
                ['key' => 'pending_total_qty', 'label' => '未出库总数量'],
            ],
            self::legacyColumns('pending_outbound_list')
        );
    }

    private static function outOrderColumns(): array
    {
        return array_merge(
            [['key' => 'out_no', 'label' => '出库编号']],
            self::legacyColumns('inventory_out_order_list')
        );
    }

    private static function legacyColumns(string $scene): array
    {
        if (LegacyFieldConfig::queryScene($scene)->count() === 0) {
            (new LegacyFieldConfigService())->seedDefaults($scene);
        }

        $rows = LegacyFieldConfig::querySceneVisible($scene)
            ->get(['field_key', 'field_label_zh'])
            ->toArray();

        $columns = [];
        foreach ($rows as $row) {
            $key = trim((string)($row['field_key'] ?? ''));
            $label = trim((string)($row['field_label_zh'] ?? ''));
            if ($key === '' || $label === '') {
                continue;
            }

            $columns[] = ['key' => $key, 'label' => $label];
        }

        return $columns;
    }

    private static function all(): array
    {
        return [
            'kc_kucun_list' => [
                'title' => '库存查询',
                'filters' => [
                    ['key' => 'keyword', 'label' => '关键字', 'placeholder' => '编号/货号/名称/规格'],
                    ['key' => 'attr1', 'label' => '属性1', 'placeholder' => '属性1'],
                ],
                'tree_key' => 'category_id',
                'tree_title' => '产品类型',
                'columns' => [
                    ['key' => 'product_no', 'label' => '产品编号'],
                    ['key' => 'detail_text', 'label' => '查看'],
                    ['key' => 'pic', 'label' => '产品图片'],
                    ['key' => 'warehouse_name', 'label' => '仓库'],
                    ['key' => 'stock_qty', 'label' => '库存数量'],
                    ['key' => 'sku_no', 'label' => '产品货号'],
                    ['key' => 'name_zh', 'label' => '产品名称(中文)'],
                    ['key' => 'name_en', 'label' => '产品名称(英文)'],
                    ['key' => 'category_name', 'label' => '产品类型'],
                    ['key' => 'unit_name', 'label' => '单位'],
                    ['key' => 'spec_en', 'label' => '规格描述(英文)'],
                    ['key' => 'hs_code', 'label' => '海关编码'],
                    ['key' => 'purchase_price', 'label' => '采购指导价(RMB)'],
                    ['key' => 'sales_price', 'label' => '销售指导价(USD)'],
                    ['key' => 'attr1', 'label' => '属性1'],
                    ['key' => 'package_unit', 'label' => '包装单位'],
                    ['key' => 'inner_qty', 'label' => '内装数量'],
                    ['key' => 'volume_m3', 'label' => '体积(m3)'],
                    ['key' => 'gross_weight', 'label' => '毛重(kg)'],
                    ['key' => 'net_weight', 'label' => '净重(kg)'],
                ],
            ],
            'kc_pandian_list' => [
                'title' => '库存盘点',
                'filters' => [
                    ['key' => 'warehouse_id', 'label' => '盘点仓库', 'type' => 'select'],
                    ['key' => 'audit_date', 'label' => '盘点提交日期', 'type' => 'date'],
                    ['key' => 'remark', 'label' => '备注'],
                ],
                'search_collapsed' => true,
                'columns' => [
                    ['key' => 'audit_no', 'label' => '编号'],
                    ['key' => 'status_text', 'label' => '盘点状态'],
                    ['key' => 'warehouse_name', 'label' => '盘点仓库'],
                    ['key' => 'audit_date', 'label' => '盘点提交日期'],
                    ['key' => 'remark', 'label' => '备注'],
                    ['key' => 'created_by_name', 'label' => '创建人'],
                    ['key' => 'created_at', 'label' => '创建时间'],
                    ['key' => 'updated_by_name', 'label' => '更新人'],
                    ['key' => 'updated_at', 'label' => '更新时间'],
                    ['key' => 'detail_text', 'label' => '操作'],
                ],
            ],
            'cangku_list' => [
                'title' => '仓库管理',
                'filters' => [
                    ['key' => 'bianhao', 'label' => '仓库编号', 'placeholder' => '仓库编号'],
                    ['key' => 'name', 'label' => '仓库名称', 'placeholder' => '仓库名称'],
                    ['key' => 'lxr', 'label' => '联系人', 'placeholder' => '联系人'],
                    ['key' => 'tel', 'label' => '电话', 'placeholder' => '电话'],
                    ['key' => 'youbian', 'label' => '邮编', 'placeholder' => '邮编'],
                    ['key' => 'address', 'label' => '地址', 'placeholder' => '地址'],
                    ['key' => 'beizhu', 'label' => '备注', 'placeholder' => '备注'],
                ],
                'columns' => [
                    ['key' => 'warehouse_no', 'label' => '仓库编号'],
                    ['key' => 'name', 'label' => '仓库名称'],
                    ['key' => 'contact_name', 'label' => '联系人'],
                    ['key' => 'phone', 'label' => '电话'],
                    ['key' => 'zip_code', 'label' => '邮编'],
                    ['key' => 'address', 'label' => '地址'],
                    ['key' => 'remark', 'label' => '备注'],
                    ['key' => 'created_by_name', 'label' => '创建人'],
                    ['key' => 'created_at', 'label' => '创建时间'],
                    ['key' => 'updated_by_name', 'label' => '更新人'],
                    ['key' => 'updated_at', 'label' => '更新时间'],
                ],
            ],
            'kc_dairuku_list' => [
                'title' => '待入库',
                'filters' => [
                    ['key' => 'bianhao', 'label' => '采购订单编号', 'type' => 'text'],
                    ['key' => 'djdate', 'label' => '单据日期', 'type' => 'date'],
                    ['key' => 'inbound_status', 'label' => '入库状态', 'type' => 'select', 'options' => [
                        ['value' => '未入库', 'label' => '未入库'],
                        ['value' => '部分入库', 'label' => '部分入库'],
                        ['value' => '已入库', 'label' => '已入库'],
                    ]],
                ],
            ],
            'kc_ruku_list' => [
                'title' => '入库单',
                'filters' => [
                    ['key' => 'bianhao', 'label' => '入库/采购单号', 'type' => 'text'],
                    ['key' => 'djdate', 'label' => '单据日期', 'type' => 'date'],
                    ['key' => 'source_type', 'label' => '单据类型', 'type' => 'select', 'options' => [
                        ['value' => '采购入库', 'label' => '采购入库'],
                        ['value' => '其他入库', 'label' => '其他入库'],
                    ]],
                    ['key' => 'warehouse_name', 'label' => '入库仓库', 'type' => 'text'],
                    ['key' => 'beizhu', 'label' => '备注', 'type' => 'text'],
                ],
            ],
            'kc_daichuku_list' => [
                'title' => '待出库',
                'filters' => [
                    ['key' => 'bianhao', 'label' => '销售订单编号', 'type' => 'text'],
                    ['key' => 'djdate', 'label' => '单据日期', 'type' => 'date'],
                    ['key' => 'outbound_status', 'label' => '出库状态', 'type' => 'select', 'options' => [
                        ['value' => '未出库', 'label' => '未出库'],
                        ['value' => '部分出库', 'label' => '部分出库'],
                        ['value' => '已出库', 'label' => '已出库'],
                    ]],
                ],
            ],
            'kc_chuku_list' => [
                'title' => '出库单',
                'filters' => [
                    ['key' => 'bianhao', 'label' => '出库/单据编号', 'type' => 'text'],
                    ['key' => 'djdate', 'label' => '日期', 'type' => 'date'],
                    ['key' => 'source_type', 'label' => '单据类型', 'type' => 'select', 'options' => [
                        ['value' => '销售出库', 'label' => '销售出库'],
                        ['value' => '其他出库', 'label' => '其他出库'],
                    ]],
                    ['key' => 'warehouse_name', 'label' => '出库仓库', 'type' => 'text'],
                    ['key' => 'beizhu', 'label' => '备注', 'type' => 'text'],
                ],
            ],
        ];
    }
}
