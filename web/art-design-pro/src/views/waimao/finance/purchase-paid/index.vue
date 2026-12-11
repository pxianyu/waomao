<template>
  <section class="waimao-finance-purchase-paid-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ summaryText }}</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingScope === 'current'"
            :disabled="!meta"
            @click="exportRows('current')"
          >
            导出当前页
          </ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingScope === 'selected'"
            :disabled="selectedRows.length === 0"
            @click="exportRows('selected')"
          >
            导出选中
          </ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingScope === 'all'"
            :disabled="!meta"
            @click="exportRows('all')"
          >
            全部导出
          </ElButton>
        </div>
        <ElButton
          type="danger"
          :icon="Delete"
          :disabled="selectedRows.length === 0"
          :loading="deleting"
          @click="deleteSelected"
        >
          删除
        </ElButton>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElDatePicker
            v-if="field.key === 'payment_date'"
            v-model="paymentDateRange"
            type="daterange"
            value-format="YYYY-MM-DD"
            start-placeholder="开始日期"
            end-placeholder="结束日期"
            range-separator="至"
            @change="reload"
          />
          <ElDatePicker
            v-else-if="field.type === 'date'"
            v-model="filters[field.key]"
            type="date"
            value-format="YYYY-MM-DD"
            :placeholder="`选择${field.label}`"
            @change="reload"
          />
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            :placeholder="`输入${field.label}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" :disabled="!meta" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        row-key="id"
        @selection-change="selectedRows = $event"
      >
        <ElTableColumn type="selection" width="44" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElTag v-if="column.key === 'status_text'" effect="plain" type="info">
              {{ formatCell(row, column.key) }}
            </ElTag>
            <strong v-else-if="column.key === 'amount'">
              {{ formatCell(row, column.key) }}
            </strong>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <ElButton link type="danger" :icon="Delete" @click="deleteRows([row])">删除</ElButton>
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
  </section>
</template>

<script setup lang="ts">
  import { Delete, Download, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchDeleteFinancePurchasePaid,
    fetchDownloadFinanceExport,
    fetchFinancePurchasePaidList,
    fetchFinancePurchasePaidMeta
  } from '@/api/waimao/finance'
  import type {
    WaimaoFinanceField,
    WaimaoFinancePageMeta,
    WaimaoFinancePurchasePaidItem
  } from '@/api/waimao/finance'
  import type { WaimaoFinanceExportScope } from '@/api/waimao/finance'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoFinancePurchasePaid' })

  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const paymentDateRange = ref<string[]>([])
  const rows = ref<WaimaoFinancePurchasePaidItem[]>([])
  const selectedRows = ref<WaimaoFinancePurchasePaidItem[]>([])
  const total = ref(0)
  const summary = ref<string | null>(null)
  const meta = ref<WaimaoFinancePageMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const deleting = ref(false)
  const exportingScope = ref<WaimaoFinanceExportScope | ''>('')

  const pageTitle = computed(() => meta.value?.title || '采购订单已付款')
  const summaryText = computed(() => summary.value || `${total.value} 条记录`)

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      source_order_no: 150,
      payment_date: 120,
      payee_name: 150,
      bank_name: 160,
      account_no: 180,
      settlement_account_name: 150,
      payment_type_text: 120,
      amount: 120,
      remark: 200,
      supplier_name: 180,
      status_text: 120,
      order_date: 120,
      expected_delivery_date: 140,
      created_by_name: 120,
      created_at: 170,
      updated_by_name: 120,
      updated_at: 170
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    paymentDateRange.value = []
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: WaimaoFinanceField) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: WaimaoFinancePurchasePaidItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchFinancePurchasePaidMeta()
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
      const result = await fetchFinancePurchasePaidList(financeQueryParams())
      rows.value = result.records
      total.value = result.total
      summary.value = result.summary || null
      selectedRows.value = []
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

  const deleteSelected = () => {
    deleteRows(selectedRows.value)
  }

  const deleteRows = async (items: WaimaoFinancePurchasePaidItem[]) => {
    const ids = items.map((item) => Number(item.id)).filter((id) => id > 0)
    if (ids.length === 0) {
      ElMessage.warning('请选择付款记录')
      return
    }

    try {
      await ElMessageBox.confirm(`确认删除 ${ids.length} 条付款记录？`, '删除付款记录', {
        type: 'warning'
      })
    } catch {
      return
    }

    deleting.value = true
    try {
      await fetchDeleteFinancePurchasePaid(ids.join(','))
      ElMessage.success('删除成功')
      await loadRows()
    } finally {
      deleting.value = false
    }
  }

  const selectedIds = () =>
    selectedRows.value
      .map((item) => Number(item.id))
      .filter((id) => id > 0)
      .join(',')

  const financeQueryParams = () => ({
    ...page,
    ...filters,
    payment_date: '',
    payment_date_start: paymentDateRange.value[0] || '',
    payment_date_end: paymentDateRange.value[1] || ''
  })

  const exportRows = async (scope: WaimaoFinanceExportScope) => {
    const ids = scope === 'selected' ? selectedIds() : ''
    if (scope === 'selected' && !ids) {
      ElMessage.warning('请选择要导出的记录')
      return
    }

    exportingScope.value = scope
    try {
      const result = await fetchDownloadFinanceExport({
        scene: 'purchase-paid',
        scope,
        ids,
        ...financeQueryParams()
      })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导出文件已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '财务导出失败')
    } finally {
      exportingScope.value = ''
    }
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-finance-purchase-paid-page {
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
    align-items: center;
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

  .head-actions {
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
    .page-head {
      flex-direction: column;
      align-items: stretch;
    }

    .head-actions {
      justify-content: flex-start;
    }

    .filters {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }
  }
</style>
