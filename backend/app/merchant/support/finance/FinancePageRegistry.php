<?php

declare(strict_types=1);

namespace app\merchant\support\finance;

final class FinancePageRegistry
{
    public static function scene(string $scene): array
    {
        return self::all()[$scene] ?? [];
    }

    private static function all(): array
    {
        return [
            'cw_yingfukuan_list' => self::financeScene('采购订单应付款', [
                'source_order_no' => '采购订单编号',
                'total_amount' => '订单金额',
                'paid_amount' => '已付款金额',
                'pending_amount' => '应付款金额',
                'supplier_name' => '供应商名称',
                'status_text' => '订单状态',
                'order_date' => '单据日期',
                'expected_delivery_date' => '预计交货日期',
                'created_by_name' => '创建人',
                'created_at' => '创建时间',
            ], ['source_order_no' => '采购订单编号', 'order_date' => '单据日期', 'supplier_keyword' => '供应商编号/名称', 'owner_name' => '订单创建人', 'keyword' => '订单其他信息']),
            'cw_caigou_yifukuan_list' => self::financeScene('采购订单已付款', [
                'source_order_no' => '采购订单编号',
                'payment_date' => '付款日期',
                'payee_name' => '账户名',
                'bank_name' => '开户行',
                'account_no' => '银行账户',
                'settlement_account_name' => '结算账户',
                'payment_type_text' => '付款类型',
                'amount' => '付款金额',
                'remark' => '备注',
                'supplier_name' => '供应商名称',
                'status_text' => '订单状态',
                'order_date' => '单据日期',
                'expected_delivery_date' => '预计交货日期',
                'created_by_name' => '创建人',
                'created_at' => '创建时间',
                'updated_by_name' => '更新人',
                'updated_at' => '更新时间',
            ], ['source_order_no' => '采购订单编号', 'payment_date' => '付款日期', 'supplier_keyword' => '供应商编号/名称', 'remark' => '备注', 'keyword' => '订单其他信息']),
            'cw_yingshoukuan_list' => self::financeScene('销售订单应收款', [
                'source_order_no' => '销售订单编号',
                'total_amount' => '订单金额',
                'received_amount' => '已收款金额',
                'pending_amount' => '应收款金额',
                'customer_name' => '客户名称',
                'status_text' => '订单状态',
                'trade_term_code' => '价格条款',
                'order_date' => '单据日期',
                'delivery_date' => '交货日期',
                'currency_code' => '币种',
                'receipt_method_code' => '收汇方式',
                'created_by_name' => '创建人',
                'created_at' => '创建时间',
            ], ['source_order_no' => '订单编号', 'order_date' => '单据日期', 'customer_keyword' => '客户编号/名称', 'owner_name' => '订单创建人', 'keyword' => '订单其他信息']),
            'cw_xiaoshou_yishoukuan_list' => self::financeScene('销售订单已收款', [
                'source_order_no' => '销售订单编号',
                'payment_date' => '收款日期',
                'settlement_account_name' => '结算账户',
                'receipt_type_code' => '收款类型',
                'amount' => '收款金额',
                'exchange_rate' => '汇率',
                'amount_cny' => '兑换人民币金额',
                'remark' => '备注',
                'customer_name' => '客户名称',
                'status_text' => '订单状态',
                'trade_term_code' => '价格条款',
                'order_date' => '单据日期',
                'delivery_date' => '交货日期',
                'currency_code' => '币种',
                'receipt_method_code' => '收汇方式',
                'created_by_name' => '创建人',
                'created_at' => '创建时间',
                'updated_by_name' => '更新人',
                'updated_at' => '更新时间',
            ], ['source_order_no' => '销售订单编号', 'payment_date_start' => '收款开始日期', 'payment_date_end' => '收款结束日期', 'customer_keyword' => '客户编号/名称', 'remark' => '备注', 'keyword' => '订单其他信息']),
            'cw_xiaoshou_yingfukuan_list' => self::financeScene('销售订单应付款', [
                'source_order_no' => '销售订单编号',
                'payee_name' => '收款方',
                'account_name' => '账户名',
                'bank_name' => '开户行',
                'account_no' => '银行账户',
                'settlement_account_name' => '结算账户',
                'payment_date' => '付款日期',
                'amount' => '付款金额',
                'payment_type_code' => '付款类型',
                'remark' => '备注',
                'customer_name' => '客户名称',
                'status_text' => '订单状态',
                'trade_term_code' => '价格条款',
                'order_date' => '单据日期',
                'delivery_date' => '交货日期',
                'currency_code' => '币种',
                'receipt_method_code' => '收汇方式',
                'created_by_name' => '创建人',
                'created_at' => '创建时间',
                'updated_by_name' => '更新人',
                'updated_at' => '更新时间',
            ], ['source_order_no' => '订单编号', 'payment_date_start' => '付款开始日期', 'payment_date_end' => '付款结束日期', 'payee_name' => '收款方', 'payment_type_code' => '付款类型', 'remark' => '备注', 'keyword' => '订单其他信息']),
            'cw_xiaoshou_yifukuan_list' => self::financeScene('销售订单已付款', [
                'source_order_no' => '销售订单编号',
                'payee_name' => '收款方',
                'account_name' => '账户名',
                'bank_name' => '开户行',
                'account_no' => '银行账户',
                'settlement_account_name' => '结算账户',
                'payment_date' => '付款日期',
                'amount' => '付款金额',
                'payment_type_code' => '付款类型',
                'remark' => '备注',
                'customer_name' => '客户名称',
                'status_text' => '订单状态',
                'trade_term_code' => '价格条款',
                'order_date' => '单据日期',
                'delivery_date' => '交货日期',
                'currency_code' => '币种',
                'receipt_method_code' => '收汇方式',
                'created_by_name' => '创建人',
                'created_at' => '创建时间',
                'updated_by_name' => '更新人',
                'updated_at' => '更新时间',
            ], ['source_order_no' => '订单编号', 'payment_date_start' => '付款开始日期', 'payment_date_end' => '付款结束日期', 'payee_name' => '收款方', 'payment_type_code' => '付款类型', 'remark' => '备注', 'keyword' => '订单其他信息']),
            'cw_lirun_list' => self::financeScene('订单利润', [
                'sales_no' => '订单编号',
                'order_date' => '单据日期',
                'customer_name' => '客户名称',
                'order_amount' => '订单金额',
                'order_amount_cny' => '订单金额(兑RMB)',
                'purchase_total_amount' => '采购总金额',
                'estimated_profit_amount' => '预计利润',
                'received_total_amount' => '已收款总金额',
                'received_total_amount_cny' => '已收款总金额(兑RMB)',
                'order_paid_amount' => '订单已付金额',
                'actual_purchase_cost_amount' => '实际采购成本金额',
                'realtime_profit_amount' => '实时利润金额',
                'tax_rebate_amount' => '退税金额',
                'profit_with_rebate' => '含退税利润',
                'commission_total_amount' => '提成总金额',
                'commission_action_text' => '提成分配',
                'realtime_profit_after_commission' => '实时利润金额(扣除提成)',
                'profit_with_rebate_after_commission' => '含退税利润(扣除提成)',
                'owner_user_name' => '订单所属人',
            ], ['sales_no' => '订单编号', 'order_date_start' => '订单开始日期', 'order_date_end' => '订单结束日期', 'customer_keyword' => '客户编号/名称', 'owner_name' => '订单所属人']),
        ];
    }

    private static function financeScene(string $title, array $columns, array $filters): array
    {
        return [
            'title' => $title,
            'filters' => self::fields($filters),
            'columns' => self::fields($columns),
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
