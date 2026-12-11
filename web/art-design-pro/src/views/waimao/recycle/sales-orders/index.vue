<template>
  <RecycleTable :config="config" />
</template>

<script setup lang="ts">
  import type { RecycleTableConfig } from '@/api/waimao/recycle'
  import RecycleTable from '../components/recycle-table.vue'

  defineOptions({ name: 'WaimaoRecycleSalesOrders' })

  const config: RecycleTableConfig = {
    title: '销售订单恢复管理',
    entityType: 'sales',
    endpoint: 'sales-orders',
    labelKeys: ['sales_no', 'customer_name'],
    selectionRestore: true,
    showRefresh: false,
    showIndex: true,
    columns: [
      { key: 'sales_no', label: '编号', minWidth: 150 },
      { key: 'customer_name', label: '客户名称', minWidth: 180, sortable: true },
      { key: 'sales_status_text', label: '订单状态', minWidth: 120, sortable: true },
      { key: 'receipt_status_text', label: '收款状态', minWidth: 120, sortable: true },
      { key: 'trade_term_text', label: '价格条款', minWidth: 120, sortable: true },
      { key: 'order_date', label: '单据日期', minWidth: 130, sortable: true },
      { key: 'delivery_date', label: '交货日期', minWidth: 130, sortable: true },
      { key: 'currency_text', label: '币种', minWidth: 100, sortable: true },
      { key: 'receipt_method_text', label: '收汇方式', minWidth: 120, sortable: true },
      { key: 'loading_port_text', label: '装运港口', minWidth: 130, sortable: true },
      { key: 'destination_port_text', label: '目的港口', minWidth: 130, sortable: true },
      { key: 'transport_method_text', label: '运输方式', minWidth: 120, sortable: true },
      { key: 'other_fee_amount', label: '其他费用', minWidth: 120, sortable: true },
      { key: 'discount_amount', label: '优惠金额', minWidth: 120, sortable: true },
      { key: 'detail_amount', label: '明细总金额', minWidth: 130, sortable: true },
      { key: 'total_amount', label: '总金额', minWidth: 120, sortable: true },
      { key: 'maitou', label: '唛头', minWidth: 160, sortable: true },
      { key: 'remark', label: '备注', minWidth: 220, sortable: true },
      { key: 'created_by_name', label: '创建人', minWidth: 120, sortable: true },
      { key: 'updated_by_name', label: '更新人', minWidth: 120, sortable: true },
      { key: 'updated_at', label: '更新时间', minWidth: 160, sortable: true },
      { key: 'deleted_by_at', label: '删除人-时间', minWidth: 200 }
    ]
  }
</script>
