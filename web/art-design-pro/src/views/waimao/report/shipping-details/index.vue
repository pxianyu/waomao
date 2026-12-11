<template>
  <ReportDetailTable slug="shipping-details" fallback-title="出运明细统计表" />
</template>

<script setup lang="ts">
  import ReportDetailTable from '../components/detail-table.vue'

  defineOptions({ name: 'WaimaoReportShippingDetails' })
</script>
