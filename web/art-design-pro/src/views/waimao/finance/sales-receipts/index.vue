<template>
  <section class="waimao-finance-sales-receipts-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ summaryText }}</p>
        </div>
        <WaimaoTableToolbar :summary="selectedSummary">
          <WaimaoAuthButton
            auth="export"
            :icon="Download"
            :loading="exportingScope === 'current'"
            :disabled="!meta"
            @click="exportRows('current')"
          >
            导出当前页
          </WaimaoAuthButton>
          <WaimaoAuthButton
            auth="export"
            :icon="Download"
            :loading="exportingScope === 'selected'"
            :disabled="selectedRows.length === 0"
            @click="exportRows('selected')"
          >
            导出选中
          </WaimaoAuthButton>
          <WaimaoAuthButton
            auth="export"
            :icon="Download"
            :loading="exportingScope === 'all'"
            :disabled="!meta"
            @click="exportRows('all')"
          >
            全部导出
          </WaimaoAuthButton>
        </WaimaoTableToolbar>
        <WaimaoAuthButton
          auth="delete"
          type="danger"
          :icon="Delete"
          :disabled="selectedRows.length === 0"
          :loading="deleting"
          @click="deleteSelected"
        >
          删除
        </WaimaoAuthButton>
      </div>

      <WaimaoFilterBar
        v-model="filters"
        :fields="meta?.searchFields || []"
        :disabled="!meta"
        @search="reload"
        @reset="reset"
      />

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        row-key="id"
        @selection-change="selectedRows = $event"
      >
        <template #empty>
          <WaimaoPageState
            :type="errorMessage ? 'error' : 'empty'"
            :description="errorMessage"
            @retry="loadRows"
          />
        </template>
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
            <WaimaoStatusTag v-if="column.key === 'status_text'" :value="row[column.key]" />
            <WaimaoAmountText
              v-else-if="amountColumns.includes(column.key)"
              :value="row[column.key]"
            />
            <WaimaoDateText
              v-else-if="dateColumns.includes(column.key)"
              :value="row[column.key]"
              :mode="dateMode(column.key)"
            />
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <WaimaoAuthButton
              auth="delete"
              link
              type="danger"
              :icon="Delete"
              @click="deleteRows([row])"
              >删除</WaimaoAuthButton
            >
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
  import { Delete, Download } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchDeleteFinanceSalesReceipt,
    fetchDownloadFinanceExport,
    fetchFinanceSalesReceiptList,
    fetchFinanceSalesReceiptMeta
  } from '@/api/waimao/finance'
  import type {
    WaimaoFinanceField,
    WaimaoFinancePage,
    WaimaoFinancePageMeta,
    WaimaoFinanceSalesReceiptItem
  } from '@/api/waimao/finance'
  import type { WaimaoFinanceExportScope } from '@/api/waimao/finance'
  import { useWaimaoPage } from '@/hooks/waimao/useWaimaoPage'
  import WaimaoAuthButton from '@/components/waimao/WaimaoAuthButton.vue'
  import WaimaoAmountText from '@/components/waimao/WaimaoAmountText.vue'
  import WaimaoDateText from '@/components/waimao/WaimaoDateText.vue'
  import WaimaoFilterBar from '@/components/waimao/WaimaoFilterBar.vue'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import WaimaoStatusTag from '@/components/waimao/WaimaoStatusTag.vue'
  import WaimaoTableToolbar from '@/components/waimao/WaimaoTableToolbar.vue'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoFinanceSalesReceipts' })

  const filters = reactive<Record<string, string>>({})
  const selectedRows = ref<WaimaoFinanceSalesReceiptItem[]>([])
  const summary = ref<string | null>(null)
  const meta = ref<WaimaoFinancePageMeta | null>(null)
  const metaLoading = ref(false)
  const deleting = ref(false)
  const exportingScope = ref<WaimaoFinanceExportScope | ''>('')
  const amountColumns = ['amount', 'amount_cny']
  const dateColumns = ['payment_date', 'created_at', 'updated_at']

  const pageTitle = computed(() => meta.value?.title || '销售订单已收款')
  const summaryText = computed(() => summary.value || `${total.value} 条记录`)
  const selectedSummary = computed(() =>
    selectedRows.value.length > 0 ? `已选 ${selectedRows.value.length} 条` : ''
  )

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      source_order_no: 150,
      amount: 120,
      amount_cny: 150,
      settlement_account_name: 160,
      receipt_type_code: 120,
      payment_date: 120,
      customer_name: 180,
      status_text: 120,
      trade_term_code: 120,
      currency_code: 100,
      receipt_method_code: 130,
      remark: 200,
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

  const formatCell = (row: WaimaoFinanceSalesReceiptItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const dateMode = (key: string) => (key.endsWith('_at') ? 'datetime' : 'date')

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchFinanceSalesReceiptMeta()
      resetFilters()
    } finally {
      metaLoading.value = false
    }
  }

  const { page, rows, total, loading, errorMessage, loadRows, reload, reset } = useWaimaoPage<
    WaimaoFinanceSalesReceiptItem,
    Record<string, string>,
    WaimaoFinancePage<WaimaoFinanceSalesReceiptItem>
  >({
    filters,
    fetcher: fetchFinanceSalesReceiptList,
    beforeLoad: () => Boolean(meta.value),
    afterLoad: (result) => {
      summary.value = result.summary || null
      selectedRows.value = []
    },
    resetFilters
  })

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
  }

  const deleteSelected = () => {
    deleteRows(selectedRows.value)
  }

  const deleteRows = async (items: WaimaoFinanceSalesReceiptItem[]) => {
    const ids = items.map((item) => Number(item.id)).filter((id) => id > 0)
    if (ids.length === 0) {
      ElMessage.warning('请选择收款记录')
      return
    }

    try {
      await ElMessageBox.confirm(`确认删除 ${ids.length} 条收款记录？`, '删除收款记录', {
        type: 'warning'
      })
    } catch {
      return
    }

    deleting.value = true
    try {
      await fetchDeleteFinanceSalesReceipt(ids.join(','))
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

  const exportRows = async (scope: WaimaoFinanceExportScope) => {
    const ids = scope === 'selected' ? selectedIds() : ''
    if (scope === 'selected' && !ids) {
      ElMessage.warning('请选择要导出的记录')
      return
    }

    exportingScope.value = scope
    try {
      const result = await fetchDownloadFinanceExport({
        scene: 'sales-receipts',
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
  .waimao-finance-sales-receipts-page {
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
  }
</style>
