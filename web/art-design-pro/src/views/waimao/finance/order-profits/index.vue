<template>
  <section class="waimao-finance-order-profits-page">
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
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElButton
              v-if="column.key === 'commission_action_text'"
              link
              type="primary"
              :icon="Plus"
              @click="openCommissionDrawer(row)"
            >
              提成管理
            </ElButton>
            <ElButton
              v-else-if="column.key === 'detail_text'"
              link
              type="primary"
              :icon="Document"
              @click="openDetailDrawer(row)"
            >
              详情
            </ElButton>
            <ElTag v-else-if="profitColumns.includes(column.key)" effect="plain" type="success">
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
            <ElButton link type="primary" :icon="Document" @click="openDetailDrawer(row)">
              详情
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <div v-if="footerValues.length > 0" class="footer-summary">
        <span class="footer-label">{{ footerLabel }}</span>
        <span v-for="item in footerValues" :key="item.key">{{ item.label }}：{{ item.value }}</span>
      </div>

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

    <WaimaoDetailDrawer
      v-model="detailVisible"
      title="订单利润详情"
      size="720px"
      :loading="detailLoading"
    >
      <div class="detail-drawer">
        <ElDescriptions :column="2" border>
          <ElDescriptionsItem label="销售订单">{{
            detailData?.summary.sales_no || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="客户">{{
            detailData?.summary.customer_name || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="订单金额">{{
            detailData?.summary.order_amount || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="采购金额">{{
            detailData?.summary.purchase_total_amount || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="已收款折 RMB">{{
            detailData?.receipt_total || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="订单付款">{{
            detailData?.payment_total || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="实时利润">{{
            detailData?.summary.realtime_profit_amount || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="含退税利润">{{
            detailData?.summary.profit_with_rebate || '-'
          }}</ElDescriptionsItem>
        </ElDescriptions>

        <h2>收款记录</h2>
        <ElTable :data="detailData?.receipts || []" border>
          <ElTableColumn prop="payment_date" label="收款日期" width="110" />
          <ElTableColumn prop="settlement_account_name" label="收款账户" min-width="140" />
          <ElTableColumn prop="receipt_type_code" label="收款类型" width="110" />
          <ElTableColumn prop="amount" label="金额" width="110" />
          <ElTableColumn prop="exchange_rate" label="汇率" width="90" />
          <ElTableColumn prop="amount_cny" label="折 RMB" width="110" />
          <ElTableColumn prop="remark" label="备注" min-width="140" show-overflow-tooltip />
        </ElTable>

        <h2>付款记录</h2>
        <ElTable :data="detailData?.payments || []" border>
          <ElTableColumn prop="payment_date" label="付款日期" width="110" />
          <ElTableColumn prop="payee_name" label="收款方" min-width="140" />
          <ElTableColumn prop="settlement_account_name" label="付款账户" min-width="140" />
          <ElTableColumn prop="amount" label="金额" width="110" />
          <ElTableColumn prop="payment_type_code" label="付款类型" width="110" />
          <ElTableColumn prop="is_paid_text" label="已付" width="80" />
          <ElTableColumn prop="remark" label="备注" min-width="140" show-overflow-tooltip />
        </ElTable>
      </div>
    </WaimaoDetailDrawer>

    <WaimaoDetailDrawer
      v-model="commissionDrawerVisible"
      title="提成管理"
      size="760px"
      :loading="commissionLoading"
    >
      <div class="commission-drawer">
        <div class="drawer-toolbar">
          <div>
            <strong>{{ commissionData?.summary.sales_no || activeRow?.sales_no || '-' }}</strong>
            <span>{{
              commissionData?.summary.customer_name || activeRow?.customer_name || ''
            }}</span>
          </div>
          <div class="drawer-actions">
            <ElButton
              v-if="hasAuth('export')"
              :icon="Download"
              :loading="exportingCommissions"
              :disabled="activeSnapshotId <= 0"
              @click="exportCommissions"
            >
              导出提成
            </ElButton>
            <ElButton
              v-if="hasAuth('create')"
              type="primary"
              :icon="Plus"
              @click="openCommissionDialog()"
            >
              新增提成
            </ElButton>
          </div>
        </div>

        <ElDescriptions class="commission-summary" :column="3" border>
          <ElDescriptionsItem label="实时利润">
            {{ commissionData?.summary.realtime_profit_amount || '-' }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="退税金额">
            {{ commissionData?.summary.tax_rebate_amount || '-' }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="含退税利润">
            {{ commissionData?.summary.profit_with_rebate || '-' }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <ElTable :data="commissionData?.records || []" border>
          <ElTableColumn prop="user_name" label="人员" min-width="120" />
          <ElTableColumn prop="other_name" label="其他名称" min-width="120" />
          <ElTableColumn prop="commission_rate" label="比例(%)" width="100" />
          <ElTableColumn prop="commission_amount" label="金额" width="120" />
          <ElTableColumn prop="remark" label="备注" min-width="150" show-overflow-tooltip />
          <ElTableColumn prop="created_by_name" label="创建人" width="110" />
          <ElTableColumn label="操作" width="150" fixed="right">
            <template #default="{ row }">
              <ElButton
                v-if="hasAuth('update')"
                link
                type="primary"
                @click="openCommissionDialog(row)"
              >
                编辑
              </ElButton>
              <ElButton v-if="hasAuth('delete')" link type="danger" @click="deleteCommission(row)">
                删除
              </ElButton>
            </template>
          </ElTableColumn>
        </ElTable>
      </div>
    </WaimaoDetailDrawer>

    <ElDialog v-model="commissionVisible" title="提成记录" width="460px" destroy-on-close>
      <ElForm label-width="96px">
        <ElFormItem label="销售订单">
          <span>{{ commissionData?.summary.sales_no || activeRow?.sales_no || '-' }}</span>
        </ElFormItem>
        <ElFormItem label="含退税利润">
          <span>{{ commissionData?.summary.profit_with_rebate ?? '-' }}</span>
        </ElFormItem>
        <ElFormItem label="提成人员" required>
          <ElSelect v-model="commissionForm.userId" filterable placeholder="选择人员">
            <ElOption
              v-for="item in userOptions"
              :key="item.id"
              :label="item.name"
              :value="item.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="其他名称">
          <ElInput v-model="commissionForm.otherName" clearable placeholder="其他名称" />
        </ElFormItem>
        <ElFormItem label="提成比例">
          <ElInputNumber
            v-model="commissionForm.rate"
            class="amount-input"
            :min="0"
            :precision="2"
            :step="1"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="提成金额" required>
          <ElInputNumber
            v-model="commissionForm.amount"
            class="amount-input"
            :min="0"
            :precision="2"
            :step="100"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput
            v-model="commissionForm.remark"
            type="textarea"
            :rows="3"
            maxlength="200"
            show-word-limit
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="commissionVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="savingCommission" @click="saveCommission">保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Document, Download, Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchDeleteFinanceOrderProfitCommissions,
    fetchDownloadFinanceExport,
    fetchDownloadFinanceOrderProfitCommissions,
    fetchFinanceOrderProfitCommissions,
    fetchFinanceOrderProfitDetail,
    fetchFinanceOrderProfitList,
    fetchFinanceOrderProfitMeta,
    fetchFinanceOrderProfitUsers,
    fetchSaveFinanceOrderProfitCommission
  } from '@/api/waimao/finance'
  import type {
    WaimaoFinanceField,
    WaimaoFinanceOrderProfitCommission,
    WaimaoFinanceOrderProfitCommissionList,
    WaimaoFinanceOrderProfitDetail,
    WaimaoFinanceOrderProfitItem,
    WaimaoFinancePageMeta,
    WaimaoFinanceUserOption
  } from '@/api/waimao/finance'
  import type { WaimaoFinanceExportScope } from '@/api/waimao/finance'
  import { useAuth } from '@/hooks/core/useAuth'
  import WaimaoDetailDrawer from '@/components/waimao/WaimaoDetailDrawer.vue'
  import { saveBlobFile } from '@/utils/download'
  import { useRoute } from 'vue-router'

  defineOptions({ name: 'WaimaoFinanceOrderProfits' })

  const { hasAuth } = useAuth()
  const route = useRoute()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<WaimaoFinanceOrderProfitItem[]>([])
  const selectedRows = ref<WaimaoFinanceOrderProfitItem[]>([])
  const total = ref(0)
  const summary = ref<string | null>(null)
  const footerSummary = ref<{
    label?: string
    values?: Record<string, string | number>
  } | null>(null)
  const meta = ref<WaimaoFinancePageMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const commissionVisible = ref(false)
  const detailVisible = ref(false)
  const detailLoading = ref(false)
  const commissionDrawerVisible = ref(false)
  const commissionLoading = ref(false)
  const savingCommission = ref(false)
  const exportingCommissions = ref(false)
  const exportingScope = ref<WaimaoFinanceExportScope | ''>('')
  const activeRow = ref<WaimaoFinanceOrderProfitItem | null>(null)
  const detailData = ref<WaimaoFinanceOrderProfitDetail | null>(null)
  const commissionData = ref<WaimaoFinanceOrderProfitCommissionList | null>(null)
  const userOptions = ref<WaimaoFinanceUserOption[]>([])
  const commissionForm = reactive({
    recordId: 0,
    userId: 0,
    otherName: '',
    rate: 0,
    amount: 0,
    remark: ''
  })
  const amountColumns = [
    'order_amount',
    'order_amount_cny',
    'purchase_total_amount',
    'estimated_profit_amount',
    'received_total_amount',
    'received_total_amount_cny',
    'order_paid_amount',
    'actual_purchase_cost_amount',
    'tax_rebate_amount',
    'commission_total_amount'
  ]
  const profitColumns = [
    'realtime_profit_amount',
    'profit_with_rebate',
    'realtime_profit_after_commission',
    'profit_with_rebate_after_commission'
  ]

  const pageTitle = computed(() => meta.value?.title || '订单利润')
  const summaryText = computed(() => summary.value || `${total.value} 条记录`)
  const footerLabel = computed(() => footerSummary.value?.label || '合计')
  const footerValues = computed(() => {
    const values = footerSummary.value?.values || {}
    const columns = meta.value?.columns || []
    return Object.entries(values)
      .map(([key, value]) => ({
        key,
        value,
        label: columns.find((column) => column.key === key)?.label || key
      }))
      .filter((item) => item.value !== '')
  })
  const activeSnapshotId = computed(() =>
    Number(activeRow.value?.id || commissionData.value?.summary.id || 0)
  )

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      sales_no: 150,
      order_date: 120,
      customer_name: 180,
      owner_user_name: 120,
      commission_action_text: 120,
      detail_text: 90
    }
    return widths[key] || (amountColumns.includes(key) || profitColumns.includes(key) ? 150 : 130)
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: WaimaoFinanceField) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: WaimaoFinanceOrderProfitItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchFinanceOrderProfitMeta()
      resetFilters()
    } finally {
      metaLoading.value = false
    }
  }

  const loadUsers = async () => {
    const options = await fetchFinanceOrderProfitUsers()
    userOptions.value = options.users
  }

  const loadRows = async () => {
    if (!meta.value) {
      return
    }
    loading.value = true
    try {
      const result = await fetchFinanceOrderProfitList({ ...page, ...filters })
      rows.value = result.records
      total.value = result.total
      summary.value = result.summary || null
      footerSummary.value = result.footerSummary || null
      selectedRows.value = []
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    await Promise.all([loadMeta(), loadUsers()])
    filters.sales_no = String(route.query.salesNo || '').trim()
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

  const openDetailDrawer = async (row: WaimaoFinanceOrderProfitItem) => {
    activeRow.value = row
    detailVisible.value = true
    detailLoading.value = true
    detailData.value = null
    try {
      detailData.value = await fetchFinanceOrderProfitDetail(Number(row.id))
    } finally {
      detailLoading.value = false
    }
  }

  const openCommissionDrawer = async (row: WaimaoFinanceOrderProfitItem) => {
    activeRow.value = row
    commissionDrawerVisible.value = true
    await loadCommissions()
  }

  const loadCommissions = async () => {
    const snapshotId = activeSnapshotId.value
    if (snapshotId <= 0) {
      return
    }
    commissionLoading.value = true
    try {
      commissionData.value = await fetchFinanceOrderProfitCommissions(snapshotId)
    } finally {
      commissionLoading.value = false
    }
  }

  const openCommissionDialog = (record?: WaimaoFinanceOrderProfitCommission) => {
    commissionForm.userId = 0
    commissionForm.recordId = 0
    commissionForm.otherName = ''
    commissionForm.rate = 0
    commissionForm.amount = 0
    commissionForm.remark = ''
    if (record) {
      commissionForm.recordId = Number(record.id || 0)
      commissionForm.userId = Number(record.user_id || 0)
      commissionForm.otherName = String(record.other_name || '')
      commissionForm.rate = Number(record.commission_rate || 0)
      commissionForm.amount = Number(record.commission_amount || 0)
      commissionForm.remark = String(record.remark || '')
    }
    commissionVisible.value = true
  }

  const saveCommission = async () => {
    const snapshotId = activeSnapshotId.value
    if (snapshotId <= 0) {
      ElMessage.warning('利润快照无效')
      return
    }
    if (commissionForm.userId <= 0) {
      ElMessage.warning('请选择提成人员')
      return
    }
    if (commissionForm.amount <= 0) {
      ElMessage.warning('请输入提成金额')
      return
    }

    savingCommission.value = true
    try {
      await fetchSaveFinanceOrderProfitCommission({
        snapshot_id: snapshotId,
        record_id: commissionForm.recordId,
        user_id: commissionForm.userId,
        other_name: commissionForm.otherName,
        commission_rate: commissionForm.rate,
        commission_amount: commissionForm.amount,
        remark: commissionForm.remark
      })
      ElMessage.success('提成保存成功')
      commissionVisible.value = false
      await loadCommissions()
      await loadRows()
    } finally {
      savingCommission.value = false
    }
  }

  const deleteCommission = async (record: WaimaoFinanceOrderProfitCommission) => {
    const snapshotId = activeSnapshotId.value
    if (snapshotId <= 0 || Number(record.id || 0) <= 0) {
      ElMessage.warning('提成记录无效')
      return
    }
    try {
      await ElMessageBox.confirm('确认删除这条提成记录？', '删除确认', { type: 'warning' })
    } catch {
      return
    }

    await fetchDeleteFinanceOrderProfitCommissions(snapshotId, String(record.id))
    ElMessage.success('提成记录已删除')
    await loadCommissions()
    await loadRows()
  }

  const exportCommissions = async () => {
    const snapshotId = activeSnapshotId.value
    if (snapshotId <= 0) {
      ElMessage.warning('利润快照无效')
      return
    }
    exportingCommissions.value = true
    try {
      const result = await fetchDownloadFinanceOrderProfitCommissions(snapshotId)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('提成导出文件已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '提成导出失败')
    } finally {
      exportingCommissions.value = false
    }
  }

  const selectedIds = () =>
    selectedRows.value
      .map((row) => Number(row.id))
      .filter((id) => id > 0)
      .join(',')

  const exportRows = async (scope: 'current' | 'selected' | 'all') => {
    const ids = scope === 'selected' ? selectedIds() : ''
    if (scope === 'selected' && !ids) {
      ElMessage.warning('请选择要导出的记录')
      return
    }
    exportingScope.value = scope
    try {
      const result = await fetchDownloadFinanceExport({
        scene: 'order-profits',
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

  watch(
    () => route.query.salesNo,
    async (salesNo) => {
      if (!meta.value) {
        return
      }
      resetFilters()
      filters.sales_no = String(salesNo || '').trim()
      page.page = 1
      await loadRows()
    }
  )

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-finance-order-profits-page {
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

  .footer-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 18px;
    padding: 12px 0 0;
    color: var(--el-text-color-regular);

    .footer-label {
      font-weight: 650;
      color: var(--el-text-color-primary);
    }
  }

  .amount-input {
    width: 220px;
  }

  .detail-drawer,
  .commission-drawer {
    display: flex;
    flex-direction: column;
    gap: 18px;

    h2 {
      margin: 2px 0 -6px;
      font-size: 15px;
      font-weight: 650;
      color: var(--el-text-color-primary);
    }
  }

  .drawer-toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--el-border-color-lighter);

    strong {
      display: block;
      color: var(--el-text-color-primary);
    }

    span {
      display: block;
      margin-top: 4px;
      color: var(--el-text-color-secondary);
    }
  }

  .drawer-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
  }

  .commission-summary {
    margin-bottom: 2px;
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

    .drawer-toolbar {
      align-items: stretch;
    }

    .drawer-toolbar,
    .drawer-actions {
      flex-direction: column;
    }

    .filters {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }

    .amount-input {
      width: 100%;
    }
  }
</style>
