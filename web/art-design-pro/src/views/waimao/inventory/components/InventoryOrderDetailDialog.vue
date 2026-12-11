<template>
  <ElDialog
    :model-value="modelValue"
    :title="detail?.title || '单据明细'"
    width="900px"
    destroy-on-close
    @update:model-value="emit('update:modelValue', $event)"
  >
    <div v-loading="loading">
      <div v-if="detail" class="detail-toolbar">
        <div class="detail-subject">
          <span>单号</span>
          <strong>{{ detail.subject || '-' }}</strong>
        </div>
        <ElButton :icon="Download" @click="downloadExcel">生成单据Excel</ElButton>
      </div>
      <ElDescriptions v-if="detail?.meta" :column="2" border class="detail-meta">
        <ElDescriptionsItem :label="`${directionLabel}仓库`">
          {{ formatValue(detail.meta.warehouse_name) }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="日期">
          {{ formatValue(detail.meta.in_date || detail.meta.out_date) }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="备注">{{ formatValue(detail.meta.remark) }}</ElDescriptionsItem>
        <ElDescriptionsItem label="创建人">
          {{ formatValue(detail.meta.created_by_name) }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="创建时间">
          {{ formatValue(detail.meta.created_at) }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="更新人">
          {{ formatValue(detail.meta.updated_by_name) }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="更新时间">
          {{ formatValue(detail.meta.updated_at) }}
        </ElDescriptionsItem>
      </ElDescriptions>
      <ElTable :data="detail?.rows || []" max-height="460">
        <ElTableColumn
          v-for="(header, index) in detail?.headers || []"
          :key="`${header}-${index}`"
          :label="header"
          :min-width="140"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElImage
              v-if="header === '产品图片' && row[index]"
              class="detail-image"
              :src="String(row[index])"
              :preview-src-list="[String(row[index])]"
              preview-teleported
            />
            <span v-else>{{ formatValue(row[index]) }}</span>
          </template>
        </ElTableColumn>
      </ElTable>
      <p v-if="detail?.note" class="detail-note">{{ detail.note }}</p>
    </div>
  </ElDialog>
</template>

<script setup lang="ts">
  import { Download } from '@element-plus/icons-vue'
  import { saveBlobFile } from '@/utils/download'

  interface DetailPayload {
    title: string
    subject: string
    meta?: {
      warehouse_name?: string
      in_date?: string
      out_date?: string
      remark?: string
      created_by_name?: string
      created_at?: string
      updated_by_name?: string
      updated_at?: string
    }
    headers: string[]
    rows: Array<Array<string | number | null>>
    note?: string
  }

  const props = defineProps<{
    modelValue: boolean
    loading: boolean
    detail: DetailPayload | null
    directionLabel: '入库' | '出库'
  }>()
  const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()

  const formatValue = (value: unknown) =>
    value === undefined || value === null || value === '' ? '-' : String(value)

  const escapeHtml = (value: unknown) =>
    formatValue(value)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')

  const downloadExcel = () => {
    if (!props.detail) return
    const detail = props.detail
    const meta = detail.meta || {}
    const metaRows = [
      [`${props.directionLabel}单`, detail.subject],
      [`${props.directionLabel}仓库`, meta.warehouse_name],
      ['日期', meta.in_date || meta.out_date],
      ['备注', meta.remark],
      ['创建人', meta.created_by_name],
      ['创建时间', meta.created_at],
      ['更新人', meta.updated_by_name],
      ['更新时间', meta.updated_at]
    ]
    const html = [
      '<table border="1">',
      ...metaRows.map(
        (row) => `<tr><th>${escapeHtml(row[0])}</th><td>${escapeHtml(row[1])}</td></tr>`
      ),
      '</table><br><table border="1"><thead><tr>',
      ...detail.headers.map((header) => `<th>${escapeHtml(header)}</th>`),
      '</tr></thead><tbody>',
      ...detail.rows.map(
        (row) => `<tr>${row.map((value) => `<td>${escapeHtml(value)}</td>`).join('')}</tr>`
      ),
      '</tbody></table>'
    ].join('')
    saveBlobFile(
      new Blob(['\ufeff', html], { type: 'application/vnd.ms-excel;charset=utf-8' }),
      `${detail.subject || `${props.directionLabel}单`}.xls`
    )
  }
</script>

<style scoped lang="scss">
  .detail-toolbar,
  .detail-subject {
    display: flex;
    align-items: center;
  }

  .detail-toolbar {
    justify-content: space-between;
    margin-bottom: 12px;
  }

  .detail-subject {
    gap: 8px;

    span {
      color: var(--art-text-gray-600);
    }

    strong {
      color: var(--el-text-color-primary);
    }
  }

  .detail-meta {
    margin-bottom: 14px;
  }

  .detail-image {
    width: 42px;
    height: 42px;
    border-radius: 4px;
  }

  .detail-note {
    margin: 12px 0 0;
    color: var(--art-text-gray-600);
  }
</style>
