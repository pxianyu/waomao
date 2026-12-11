<?php

declare(strict_types=1);

namespace app\merchant\support\shipping;

final class ShippingPageRegistry
{
    public static function scene(string $scene): array
    {
        return self::all()[$scene] ?? [];
    }

    private static function all(): array
    {
        return [
            'yw_daichuyun_list' => [
                'title' => '待出运销售订单',
                'filters' => self::fields([
                    'bianhao' => '订单编号',
                    'djdate' => '单据日期',
                    'custom_key' => '客户编号/名称',
                    'other_key' => '订单其他信息',
                    'shipping_status' => '出运状态',
                ]),
                'columns' => self::fields([
                    'sales_no' => '销售订单编号',
                    'shipping_status_text' => '出运状态',
                    'product_total_qty' => '产品总数量',
                    'shipped_total_qty' => '已出运总数量',
                    'pending_total_qty' => '未出运总数量',
                    'customer_name' => '客户名称',
                    'sales_status_text' => '订单状态',
                    'order_date' => '单据日期',
                    'delivery_date' => '交货日期',
                    'loading_port_code' => '装运港口',
                    'destination_port_code' => '目的港口',
                    'maitou' => '唛头',
                    'created_by_name' => '创建人',
                ]),
            ],
            'yw_chuyun_list' => [
                'title' => '出运单',
                'filters' => self::fields([
                    'keyword' => '销售/出运编号',
                    'consignment_date' => '托运日期',
                    'bill_key' => '提单/报关单号',
                    'ship_key' => '船名/航次/集装箱/封签号',
                    'provider_key' => '服务商/出口公司信息',
                    'consignee_key' => '收货公司信息',
                    'remark_key' => '备注/自定义信息',
                ]),
                'status_query_key' => 'status_view',
                'status_tabs' => [
                    ['value' => 'ALL', 'label' => '全部出运单'],
                    ['value' => 'CREATED', 'label' => '准备运输'],
                    ['value' => 'SHIPPING', 'label' => '运输中'],
                    ['value' => 'COMPLETED', 'label' => '已完成'],
                    ['value' => 'EXCEPTION', 'label' => '运输异常'],
                ],
                'columns' => self::fields([
                    'sales_no' => '订单编号',
                    'shipping_no' => '出运单编号',
                    'product_summary' => '出运数量',
                    'status_text' => '状态',
                    'service_provider' => '服务商',
                    'service_provider_name' => '服务商名称',
                    'service_provider_contact' => '服务商联系人',
                    'service_provider_phone' => '服务商电话',
                    'service_provider_address' => '服务商地址',
                    'export_company' => '出口公司名称',
                    'export_company_contact' => '出口公司联系人',
                    'export_company_phone' => '出口公司电话',
                    'export_company_email' => '出口公司邮箱',
                    'export_company_address' => '出口公司地址',
                    'consignee_company' => '收货公司名称',
                    'consignee_contact' => '收货公司联系人',
                    'consignee_phone' => '收货公司电话',
                    'consignee_email' => '收货公司邮箱',
                    'consignee_address' => '收货公司地址',
                    'ship_name' => '船名',
                    'voyage_no' => '航次',
                    'container_no' => '集装箱号',
                    'seal_no' => '铅封号',
                    'customs_declaration_no' => '报关单号',
                    'bill_of_lading_no' => '提单号',
                    'inspection_date' => '商检日期',
                    'consignment_date' => '托运日期',
                    'container_loaded_at' => '装柜完成日期',
                    'actual_departure_date' => '实际装船日期',
                    'remark' => '备注',
                    'created_by_name' => '创建人',
                    'created_at' => '创建时间',
                    'updated_by_name' => '更新人',
                    'updated_at' => '更新时间',
                ]),
            ],
        ];
    }

    private static function fields(array $labels): array
    {
        $fields = [];
        foreach ($labels as $key => $label) {
            $fields[] = ['key' => (string)$key, 'label' => (string)$label, 'placeholder' => (string)$label];
        }

        return $fields;
    }
}
