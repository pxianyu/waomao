<template>
  <ReportDetailTable slug="sales-details" fallback-title="销售明细统计表" />
</template>

<script setup lang="ts">
  import ReportDetailTable from '../components/detail-table.vue'

  defineOptions({ name: 'WaimaoReportSalesDetails' })
</script>
