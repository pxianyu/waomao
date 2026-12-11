<template>
  <ReportDetailTable slug="quotation-details" fallback-title="报价明细统计表" />
</template>

<script setup lang="ts">
  import ReportDetailTable from '../components/detail-table.vue'

  defineOptions({ name: 'WaimaoReportQuotationDetails' })
</script>
