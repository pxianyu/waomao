<template>
  <RecycleTable :config="config" />
</template>

<script setup lang="ts">
  import type { RecycleTableConfig } from '@/api/waimao/recycle'
  import RecycleTable from '../components/recycle-table.vue'

  defineOptions({ name: 'WaimaoRecycleProcurementOrders' })

  const config: RecycleTableConfig = {
    title: '采购订单恢复管理',
    entityType: 'purchase',
    endpoint: 'procurement-orders',
    labelKeys: ['purchase_no', 'supplier_name'],
    selectionRestore: true,
    showRefresh: false,
    showIndex: true,
    columns: [
      { key: 'purchase_no', label: '编号', minWidth: 150 },
      { key: 'supplier_name', label: '供应商名称', minWidth: 180, sortable: true },
      { key: 'purchase_status_text', label: '订单状态', minWidth: 120, sortable: true },
      { key: 'order_date', label: '单据日期', minWidth: 130, sortable: true },
      { key: 'payment_status_text', label: '付款状态', minWidth: 120, sortable: true },
      { key: 'other_fee_amount', label: '其他费用', minWidth: 120, sortable: true },
      { key: 'discount_amount', label: '优惠金额', minWidth: 120, sortable: true },
      { key: 'detail_amount', label: '明细总金额', minWidth: 130, sortable: true },
      { key: 'total_amount', label: '总金额', minWidth: 120, sortable: true },
      { key: 'remark', label: '备注', minWidth: 220, sortable: true },
      { key: 'created_by_name', label: '创建人', minWidth: 120, sortable: true },
      { key: 'created_at', label: '创建时间', minWidth: 160, sortable: true },
      { key: 'deleted_by_at', label: '删除人-时间', minWidth: 200 }
    ]
  }
</script>
