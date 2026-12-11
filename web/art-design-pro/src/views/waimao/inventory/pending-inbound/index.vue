<template>
  <section class="waimao-inventory-pending-inbound-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            :placeholder="`选择${field.label}`"
            @change="reload"
          >
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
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

      <ElTable v-loading="loading" :data="rows" height="560" row-key="id">
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElTag v-if="statusColumns.includes(column.key)" effect="plain" type="info">
              {{ formatCell(row, column.key) }}
            </ElTag>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="130" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="Number(row.pending_total_qty || 0) > 0"
              link
              type="primary"
              :icon="Plus"
              @click="openCreateDialog(row)"
            >
              生成入库单
            </ElButton>
            <span v-else class="completed-action">已完成</span>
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

    <ElDialog
      v-model="createVisible"
      title="添加采购入库"
      width="min(1100px, 95vw)"
      destroy-on-close
    >
      <div v-loading="formLoading">
        <ElDescriptions :column="3" border class="order-summary">
          <ElDescriptionsItem label="采购单">{{
            inboundForm.purchase_no || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="供应商">{{
            inboundForm.supplier_name || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="订单状态">
            {{ inboundForm.purchase_status_text || '-' }} /
            {{ inboundForm.payment_status_text || '-' }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <ElForm :model="inboundForm" label-width="86px" class="inbound-form">
          <ElFormItem label="入库仓库" required>
            <ElSelect
              v-model="inboundForm.warehouse_id"
              class="warehouse-select"
              filterable
              placeholder="选择入库仓库"
            >
              <ElOption
                v-for="option in warehouseOptions"
                :key="String(option.value)"
                :label="option.label"
                :value="Number(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="入库日期" required>
            <ElDatePicker
              v-model="inboundForm.in_date"
              type="date"
              value-format="YYYY-MM-DD"
              placeholder="选择入库日期"
            />
          </ElFormItem>
        </ElForm>

        <ElTable :data="inboundForm.items" height="360" row-key="purchase_order_item_id">
          <ElTableColumn prop="product_no" label="产品编号" min-width="120" />
          <ElTableColumn prop="sku_no" label="产品货号" min-width="110" />
          <ElTableColumn prop="name_zh" label="产品名称" min-width="160" show-overflow-tooltip />
          <ElTableColumn prop="unit_name" label="单位" width="80" />
          <ElTableColumn prop="order_qty" label="采购数量" width="100" />
          <ElTableColumn prop="received_qty" label="已入库" width="100" />
          <ElTableColumn prop="pending_qty" label="可入库" width="100" />
          <ElTableColumn label="本次入库" width="150">
            <template #default="{ row }">
              <ElInputNumber
                v-model="row.quantity"
                :min="0"
                :max="Number(row.pending_qty || 0)"
                :precision="4"
                :step="1"
                controls-position="right"
              />
            </template>
          </ElTableColumn>
          <ElTableColumn label="备注" min-width="150">
            <template #default="{ row }">
              <ElInput v-model="row.remark" clearable />
            </template>
          </ElTableColumn>
        </ElTable>

        <div class="quantity-summary">
          采购 {{ quantityTotals.order }} / 已入库 {{ quantityTotals.received }} / 本次入库
          {{ quantityTotals.current }}
        </div>

        <ElFormItem label="备注" class="order-remark">
          <ElInput
            v-model="inboundForm.remark"
            type="textarea"
            :rows="3"
            placeholder="输入入库备注"
          />
        </ElFormItem>
      </div>
      <template #footer>
        <ElButton @click="createVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="creating" :disabled="formLoading" @click="createInOrder">
          确认入库
        </ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchCreateInventoryInOrder,
    fetchInventoryPendingInboundList,
    fetchInventoryPendingInboundForm,
    fetchInventoryPendingInboundMeta
  } from '@/api/waimao/inventory-inbound'
  import type {
    InventoryInboundField,
    InventoryInboundOption,
    InventoryPendingInboundFormDefaults,
    InventoryPendingInboundItem,
    InventoryPendingInboundMeta
  } from '@/api/waimao/inventory-inbound'

  defineOptions({ name: 'WaimaoInventoryPendingInbound' })

  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<InventoryPendingInboundItem[]>([])
  const total = ref(0)
  const meta = ref<InventoryPendingInboundMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const createVisible = ref(false)
  const creating = ref(false)
  const formLoading = ref(false)
  const warehouseOptions = ref<InventoryInboundOption[]>([])
  const inboundForm = reactive<InventoryPendingInboundFormDefaults>({
    purchase_order_id: 0,
    warehouse_id: 0,
    in_date: '',
    remark: '',
    items: []
  })
  const statusColumns = ['inbound_status_text', 'purchase_status_text', 'payment_status_text']

  const pageTitle = computed(() => meta.value?.title || '待入库采购订单')
  const quantityTotals = computed(() =>
    inboundForm.items.reduce(
      (totals, item) => ({
        order: totals.order + Number(item.order_qty || 0),
        received: totals.received + Number(item.received_qty || 0),
        current: totals.current + Number(item.quantity || 0)
      }),
      { order: 0, received: 0, current: 0 }
    )
  )

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      purchase_no: 150,
      inbound_status_text: 120,
      product_total_qty: 110,
      received_total_qty: 120,
      pending_total_qty: 120,
      supplier_name: 180,
      purchase_status_text: 120,
      order_date: 120,
      payment_status_text: 120,
      expected_delivery_date: 130,
      created_by_name: 120,
      created_at: 170
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: InventoryInboundField) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: InventoryPendingInboundItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchInventoryPendingInboundMeta()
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
      const result = await fetchInventoryPendingInboundList({ ...page, ...filters })
      rows.value = result.records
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

  const openCreateDialog = async (row: InventoryPendingInboundItem) => {
    if (Number(row.pending_total_qty || 0) <= 0) {
      ElMessage.info('该采购单已全部入库')
      return
    }

    createVisible.value = true
    formLoading.value = true
    try {
      const { payload } = await fetchInventoryPendingInboundForm(Number(row.id))
      warehouseOptions.value = payload.warehouse_options || []
      Object.assign(inboundForm, payload.defaults, {
        items: (payload.defaults.items || []).map((item) => ({ ...item }))
      })
    } catch (error) {
      createVisible.value = false
      throw error
    } finally {
      formLoading.value = false
    }
  }

  const createInOrder = async () => {
    const purchaseOrderId = Number(inboundForm.purchase_order_id || 0)
    if (purchaseOrderId <= 0) {
      ElMessage.warning('采购单无效')
      return
    }
    if (inboundForm.warehouse_id <= 0) {
      ElMessage.warning('请选择入库仓库')
      return
    }
    if (!inboundForm.in_date) {
      ElMessage.warning('请选择入库日期')
      return
    }
    if (quantityTotals.value.current <= 0) {
      ElMessage.warning('请至少填写一条本次入库数量')
      return
    }

    creating.value = true
    try {
      const result = await fetchCreateInventoryInOrder({
        purchase_order_id: purchaseOrderId,
        warehouse_id: inboundForm.warehouse_id,
        in_date: inboundForm.in_date,
        remark: inboundForm.remark || '',
        items: inboundForm.items.map((item) => ({
          purchase_order_item_id: item.purchase_order_item_id,
          quantity: item.quantity,
          remark: item.remark || ''
        }))
      })
      const inNo = result.in_no ? `：${result.in_no}` : ''
      ElMessage.success(`入库单已创建${inNo}`)
      createVisible.value = false
      await loadRows()
    } finally {
      creating.value = false
    }
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-inventory-pending-inbound-page {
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

  .filters {
    margin-bottom: 14px;

    :deep(.el-select),
    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  .warehouse-select {
    width: 300px;
  }

  .order-summary,
  .inbound-form,
  .quantity-summary,
  .order-remark {
    margin-bottom: 16px;
  }

  .inbound-form {
    display: flex;
    gap: 16px;
    margin-top: 16px;
  }

  .quantity-summary {
    margin-top: 12px;
    text-align: right;
    color: var(--el-text-color-regular);
  }

  .completed-action {
    color: var(--el-text-color-secondary);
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

    .filters {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-select),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }

    .warehouse-select {
      width: 100%;
    }
  }
</style>
