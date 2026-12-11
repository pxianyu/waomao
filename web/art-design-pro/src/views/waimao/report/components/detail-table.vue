<template>
  <section class="waimao-report-detail-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ summaryText }}</p>
        </div>
        <div v-if="canExport" class="page-actions">
          <ElButton :icon="Download" :loading="exportAllLoading" @click="exportAllRows">
            全部导出
          </ElButton>
          <ElButton
            :icon="Download"
            :disabled="selectedRows.length === 0"
            :loading="exportSelectedLoading"
            @click="exportSelectedRows"
          >
            选中导出
          </ElButton>
          <ElButton :icon="Refresh" @click="openTaskDrawer">导出任务</ElButton>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            :name="filterInputName(field.key)"
            :placeholder="`选择${field.label}`"
            style="width: 180px"
          >
            <ElOption
              v-for="option in field.options || []"
              :key="option"
              :label="option"
              :value="option"
            />
          </ElSelect>
          <ElDatePicker
            v-else-if="field.type === 'date'"
            v-model="filters[field.key]"
            type="date"
            value-format="YYYY-MM-DD"
            :name="filterInputName(field.key)"
            :placeholder="`选择${field.label}`"
            @change="reload"
          />
          <ElDatePicker
            v-else-if="field.type === 'daterange'"
            v-model="dateRangeFilters[field.key]"
            type="daterange"
            value-format="YYYY-MM-DD"
            :name="[filterInputName(field.key, 'start'), filterInputName(field.key, 'end')]"
            range-separator="至"
            start-placeholder="开始日期"
            end-placeholder="结束日期"
            @change="reload"
          />
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            :name="filterInputName(field.key)"
            :placeholder="`输入${field.label}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" :disabled="!meta" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
          <ElButton
            v-if="isEmployeePerformance"
            :icon="RefreshRight"
            :disabled="!meta"
            @click="refresh"
          >
            刷新
          </ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="590"
        row-key="id"
        :show-summary="hasSummary"
        :summary-method="getSummaries"
        @selection-change="handleSelectionChange"
      >
        <ElTableColumn v-if="canExport" type="selection" width="46" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <strong v-if="amountColumns.includes(column.key)">
              {{ formatCell(row, column.key) }}
            </strong>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="pager">
        <ElPagination
          v-model:current-page="page.page"
          v-model:page-size="page.limit"
          background
          layout="prev, pager, next, total"
          :total="total"
          @current-change="loadRows"
        />
      </div>
    </div>

    <ElDrawer v-model="taskVisible" title="导出任务" size="760px">
      <ElTable v-loading="taskLoading" :data="taskRows" row-key="id" height="520">
        <ElTableColumn prop="id" label="任务ID" width="90" />
        <ElTableColumn prop="status" label="状态" width="110">
          <template #default="{ row }">
            <ElTag :type="taskStatusType(row.status)">
              {{ taskStatusText(row.status) }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="row_count" label="行数" width="90" />
        <ElTableColumn prop="file_name" label="文件名" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="error_message" label="错误" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="created_at" label="创建时间" width="170" />
        <ElTableColumn label="操作" width="150" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.status === 'SUCCESS'"
              link
              type="primary"
              :loading="downloadLoadingId === row.id"
              @click="downloadTask(row)"
            >
              下载
            </ElButton>
            <ElButton
              v-if="row.status === 'FAILED'"
              link
              type="primary"
              :loading="retryLoadingId === row.id"
              @click="retryTask(row)"
            >
              重试
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="taskPage.page"
          v-model:page-size="taskPage.limit"
          background
          layout="prev, pager, next, total"
          :total="taskTotal"
          @current-change="loadExportTasks"
        />
      </div>
    </ElDrawer>
  </section>
</template>

<script setup lang="ts">
  import { Download, Refresh, RefreshRight, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    downloadReportExportTask,
    fetchReportExportAll,
    fetchReportExportSelected,
    fetchReportExportTasks,
    fetchReportDetailList,
    fetchReportDetailMeta,
    retryReportExportTask,
    type WaimaoReportDetailSlug,
    type WaimaoReportExportTask,
    type WaimaoReportField,
    type WaimaoReportMeta,
    type WaimaoReportRow,
    type WaimaoReportSummary
  } from '@/api/waimao/report'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'

  const props = defineProps<{
    slug: WaimaoReportDetailSlug
    fallbackTitle: string
  }>()

  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const taskPage = reactive({ page: 1, limit: 10 })
  const filters = reactive<Record<string, string>>({})
  const dateRangeFilters = reactive<Record<string, string[]>>({})
  const rows = ref<WaimaoReportRow[]>([])
  const reportSummary = ref<WaimaoReportSummary | null>(null)
  const selectedRows = ref<WaimaoReportRow[]>([])
  const taskRows = ref<WaimaoReportExportTask[]>([])
  const total = ref(0)
  const taskTotal = ref(0)
  const meta = ref<WaimaoReportMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const taskVisible = ref(false)
  const taskLoading = ref(false)
  const exportAllLoading = ref(false)
  const exportSelectedLoading = ref(false)
  const retryLoadingId = ref(0)
  const downloadLoadingId = ref(0)
  const amountColumns = [
    'total_amount',
    'final_amount',
    'detail_total_amount',
    'other_fee_amount',
    'discount_amount',
    'dingdan_total_amount',
    'dingdan_total_amount_cny',
    'detail_sum',
    'received_total_amount',
    'received_total_amount_cny',
    'unreceived_amount',
    'unit_price',
    'quantity',
    'amount',
    'purchase_price',
    'sales_price',
    'case_qty',
    'total_net_weight',
    'total_gross_weight',
    'total_volume_m3'
  ]

  const pageTitle = computed(() => meta.value?.title || props.fallbackTitle)
  const summaryText = computed(() => `${total.value} 条记录`)
  const canExport = computed(() => hasAuth('export'))
  const isEmployeePerformance = computed(() => props.slug === 'employee-performance')
  const hasSummary = computed(() => isEmployeePerformance.value && reportSummary.value !== null)

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      purchase_no: 160,
      quotation_no: 160,
      sales_no: 160,
      shipping_no: 160,
      user_name: 150,
      supplier_name: 180,
      customer_name: 180,
      product_no: 150,
      sku_no: 150,
      name_zh: 190,
      name_en: 220,
      spec_en: 220,
      remark: 220,
      product_remark: 220,
      created_at: 170,
      updated_at: 170
    }
    return widths[key] || (amountColumns.includes(key) ? 130 : 140)
  }

  const filterInputName = (key: string, suffix = '') => {
    const baseName = `report-${props.slug}-${key}`.replace(/[^a-zA-Z0-9_-]/g, '-')
    return suffix ? `${baseName}-${suffix}` : baseName
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    Object.keys(dateRangeFilters).forEach((key) => {
      delete dateRangeFilters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: WaimaoReportField) => {
      if (field.type === 'daterange') {
        dateRangeFilters[field.key] = []
        return
      }

      filters[field.key] = ''
    })
  }

  const requestFilters = () => {
    return {
      ...filters,
      ...Object.fromEntries(
        Object.entries(dateRangeFilters).map(([key, value]) => [
          key,
          value.length === 2 ? `${value[0]} - ${value[1]}` : ''
        ])
      )
    }
  }

  const formatCell = (row: WaimaoReportRow, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchReportDetailMeta(props.slug)
      resetFilters()
    } finally {
      metaLoading.value = false
    }
  }

  const loadRows = async () => {
    if (!meta.value) {
      return
    }
    loading.value = true
    try {
      const result = await fetchReportDetailList(props.slug, { ...page, ...requestFilters() })
      rows.value = result.records
      reportSummary.value = result.summary || null
      selectedRows.value = []
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const refresh = () => {
    loadRows()
  }

  const getSummaries = ({ columns }: { columns: Array<{ property?: string }> }) => {
    return columns.map((column) => {
      const key = column.property || ''
      if (key === 'user_name') {
        return '合计'
      }
      if (key && reportSummary.value && key in reportSummary.value) {
        return String(reportSummary.value[key])
      }
      return ''
    })
  }

  const handleSelectionChange = (selection: WaimaoReportRow[]) => {
    selectedRows.value = selection
  }

  const exportAllRows = async () => {
    exportAllLoading.value = true
    try {
      await fetchReportExportAll(props.slug, requestFilters())
      ElMessage.success('导出任务已创建')
      openTaskDrawer()
    } finally {
      exportAllLoading.value = false
    }
  }

  const exportSelectedRows = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id)).filter((id) => id > 0)
    if (ids.length === 0) {
      ElMessage.warning('请先选择要导出的记录')
      return
    }

    exportSelectedLoading.value = true
    try {
      await fetchReportExportSelected(props.slug, ids.join(','))
      ElMessage.success('导出任务已创建')
      openTaskDrawer()
    } finally {
      exportSelectedLoading.value = false
    }
  }

  const openTaskDrawer = () => {
    taskVisible.value = true
    taskPage.page = 1
    loadExportTasks()
  }

  const loadExportTasks = async () => {
    taskLoading.value = true
    try {
      const result = await fetchReportExportTasks(props.slug, { ...taskPage })
      taskRows.value = result.records
      taskTotal.value = result.total
    } finally {
      taskLoading.value = false
    }
  }

  const retryTask = async (row: WaimaoReportExportTask) => {
    retryLoadingId.value = row.id
    try {
      await retryReportExportTask(props.slug, row.id)
      ElMessage.success('导出任务已重新提交')
      await loadExportTasks()
    } finally {
      retryLoadingId.value = 0
    }
  }

  const downloadTask = async (row: WaimaoReportExportTask) => {
    downloadLoadingId.value = row.id
    try {
      const result = await downloadReportExportTask(props.slug, row.id)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导出文件已生成')
    } finally {
      downloadLoadingId.value = 0
    }
  }

  const taskStatusText = (status?: string) => {
    const statusMap: Record<string, string> = {
      PENDING: '等待中',
      RUNNING: '执行中',
      SUCCESS: '已完成',
      FAILED: '失败'
    }
    return statusMap[String(status || '')] || '-'
  }

  const taskStatusType = (status?: string) => {
    if (status === 'SUCCESS') return 'success'
    if (status === 'FAILED') return 'danger'
    if (status === 'RUNNING') return 'warning'
    return 'info'
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-report-detail-page {
    padding: 16px;
  }

  .page-panel {
    padding: 18px;
    background: var(--el-bg-color);
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;
  }

  .page-head {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 16px;

    h1 {
      margin: 0;
      font-size: 20px;
      font-weight: 650;
      color: var(--el-text-color-primary);
    }

    p {
      margin: 6px 0 0;
      color: var(--art-text-gray-600);
    }
  }

  .page-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
  }

  .filters {
    margin-bottom: 14px;

    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (width <= 900px) {
    .filters {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }
  }
</style>
