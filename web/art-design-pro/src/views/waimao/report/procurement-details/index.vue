<template>
  <ReportDetailTable slug="procurement-details" fallback-title="采购明细统计表" />
</template>

<script setup lang="ts">
  import ReportDetailTable from '../components/detail-table.vue'

  defineOptions({ name: 'WaimaoReportProcurementDetails' })
</script>
