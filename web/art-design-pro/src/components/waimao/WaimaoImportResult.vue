<template>
  <div v-if="result" class="waimao-import-result">
    <div class="result-summary">
      <span>
        总行数
        <strong>{{ totalRows }}</strong>
      </span>
      <span>
        成功
        <strong>{{ successRows }}</strong>
      </span>
      <span :class="{ danger: failedRows > 0 }">
        失败
        <strong>{{ failedRows }}</strong>
      </span>
    </div>

    <div v-if="summaryItems.length > 0" class="result-metrics">
      <ElTag v-for="item in summaryItems" :key="item.label" effect="plain">
        {{ item.label }}：{{ item.value }}
      </ElTag>
    </div>

    <ElTable
      v-if="failureRows.length > 0"
      class="failure-table"
      :data="failureRows"
      max-height="180"
      size="small"
      border
    >
      <ElTableColumn prop="line" label="行号" width="80">
        <template #default="{ row }">{{ row.line || '-' }}</template>
      </ElTableColumn>
      <ElTableColumn prop="field" label="字段" width="140">
        <template #default="{ row }">{{ row.field || '-' }}</template>
      </ElTableColumn>
      <ElTableColumn prop="message" label="失败原因" min-width="220" show-overflow-tooltip />
    </ElTable>
  </div>
</template>

<script setup lang="ts">
  import type { WaimaoImportFailure, WaimaoImportResult } from '@/api/waimao/import'

  defineOptions({ name: 'WaimaoImportResult' })

  const props = defineProps<{
    result?: WaimaoImportResult | null
  }>()

  const totalRows = computed(() => Number(props.result?.total_rows || 0))
  const successRows = computed(() => Number(props.result?.success_rows || 0))
  const failedRows = computed(() => Number(props.result?.failed_rows || 0))
  const summaryItems = computed(() =>
    Object.entries(props.result?.summary || {}).map(([label, value]) => ({ label, value }))
  )
  const failureRows = computed(() =>
    (props.result?.failures || []).map((item: WaimaoImportFailure, index: number) => ({
      line: Number(item.line || 0),
      field: String(item.field || ''),
      message: String(item.message || `第 ${index + 1} 条失败`)
    }))
  )
</script>

<style lang="scss" scoped>
  .waimao-import-result {
    padding: 12px;
    margin-top: 12px;
    background: var(--art-gray-100);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .result-summary,
  .result-metrics {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 14px;
    align-items: center;
  }

  .result-summary {
    font-size: 13px;
    color: var(--art-gray-600);
  }

  .result-summary strong {
    margin-left: 4px;
    color: var(--art-text-gray-900);
  }

  .result-summary .danger strong {
    color: var(--el-color-danger);
  }

  .result-metrics {
    margin-top: 10px;
  }

  .failure-table {
    margin-top: 10px;
  }
</style>
