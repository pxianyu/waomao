<template>
  <section class="waimao-finance-sales-payables-page">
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
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElDatePicker
            v-if="field.type === 'date'"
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
            <strong v-else-if="amountColumns.includes(column.key)">
              {{ formatCell(row, column.key) }}
            </strong>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="110" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Wallet" @click="openPayment(row)">去付款</ElButton>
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
  import { Download, Refresh, Search, Wallet } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchDownloadFinanceExport,
    fetchFinanceSalesPayableList,
    fetchFinanceSalesPayableMeta
  } from '@/api/waimao/finance'
  import type {
    WaimaoFinanceField,
    WaimaoFinancePageMeta,
    WaimaoFinanceSalesPayableItem
  } from '@/api/waimao/finance'
  import type { WaimaoFinanceExportScope } from '@/api/waimao/finance'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoFinanceSalesPayables' })

  const { hasAuth } = useAuth()
  const router = useRouter()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<WaimaoFinanceSalesPayableItem[]>([])
  const selectedRows = ref<WaimaoFinanceSalesPayableItem[]>([])
  const total = ref(0)
  const summary = ref<string | null>(null)
  const meta = ref<WaimaoFinancePageMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const exportingScope = ref<WaimaoFinanceExportScope | ''>('')
  const amountColumns = ['total_amount', 'paid_amount', 'amount']

  const pageTitle = computed(() => meta.value?.title || '销售订单应付款')
  const summaryText = computed(() => summary.value || `${total.value} 条记录`)
  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      source_order_no: 150,
      payee_name: 150,
      account_name: 160,
      bank_name: 160,
      account_no: 180,
      settlement_account_name: 150,
      payment_date: 120,
      amount: 120,
      payment_type_code: 120,
      remark: 200,
      customer_name: 180,
      status_text: 120,
      trade_term_code: 120,
      order_date: 120,
      delivery_date: 120,
      currency_code: 100,
      receipt_method_code: 130,
      created_by_name: 120,
      created_at: 170,
      updated_by_name: 120,
      updated_at: 170
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: WaimaoFinanceField) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: WaimaoFinanceSalesPayableItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchFinanceSalesPayableMeta()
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
      const result = await fetchFinanceSalesPayableList({ ...page, ...filters })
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

  const openPayment = (row: WaimaoFinanceSalesPayableItem) => {
    const salesOrderId = Number(row.sales_order_id || row.yw_xiaoshoudingdan_id || 0)
    if (salesOrderId <= 0) {
      ElMessage.warning('销售订单无效')
      return
    }

    router.push({
      path: '/waimao/order/sales',
      query: {
        paymentOrderId: String(salesOrderId),
        salesNo: String(row.source_order_no || salesOrderId)
      }
    })
  }

  const selectedIds = () =>
    selectedRows.value
      .map((item) => Number(item.id))
      .filter((id) => id > 0)
      .join(',')

  const exportRows = async (scope: WaimaoFinanceExportScope) => {
    const ids = scope === 'selected' ? selectedIds() : ''
    if (scope === 'selected' && !ids) {
      ElMessage.warning('请选择要导出的记录')
      return
    }

    exportingScope.value = scope
    try {
      const result = await fetchDownloadFinanceExport({
        scene: 'sales-payables',
        scope,
        ids,
        ...page,
        ...filters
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
  .waimao-finance-sales-payables-page {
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
      gap: 12px;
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
