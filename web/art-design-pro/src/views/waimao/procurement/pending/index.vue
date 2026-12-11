<template>
  <section class="waimao-procurement-pending-page">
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
        <ElTableColumn label="操作" width="180" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openSinglePurchase(row)">单一采购</ElButton>
            <ElButton link type="primary" @click="openBatchPurchase(row)">批量采购</ElButton>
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

    <ElDialog v-model="batchDialogVisible" title="批量生成采购订单" width="95%" destroy-on-close>
      <ElForm v-loading="batchLoading" :inline="true" label-width="96px">
        <ElFormItem label="订单状态">
          <ElSelect v-model="batchForm.purchase_status_code">
            <ElOption label="已下单" value="已下单" />
            <ElOption label="付预付款" value="付预付款" />
            <ElOption label="已付尾款" value="已付尾款" />
            <ElOption label="已收货" value="已收货" />
            <ElOption label="已结束" value="已结束" />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="单据日期">
          <ElDatePicker v-model="batchForm.order_date" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="预计交货">
          <ElDatePicker
            v-model="batchForm.expected_delivery_date"
            type="date"
            value-format="YYYY-MM-DD"
          />
        </ElFormItem>
      </ElForm>

      <ElTable :data="batchItems" height="420" row-key="product_id">
        <ElTableColumn label="产品图片" width="86">
          <template #default="{ row }">
            <ElImage
              v-if="row.pic"
              class="batch-product-image"
              :src="row.pic"
              :preview-src-list="[row.pic]"
              preview-teleported
              fit="cover"
            />
            <span v-else>-</span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="product_no" label="产品编号" min-width="125" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="产品货号" min-width="105" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="80" />
        <ElTableColumn prop="purchase_price" label="采购指导价" width="115" />
        <ElTableColumn prop="order_qty" label="订单数量" width="100" />
        <ElTableColumn prop="inventory_qty" label="库存数量" width="100" />
        <ElTableColumn prop="purchased_qty" label="已采购" width="90" />
        <ElTableColumn label="本次采购" width="145">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.current_purchase_qty"
              :min="0"
              :max="pendingQuantity(row)"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="供应商" min-width="230">
          <template #default="{ row }">
            <ElSelect
              v-model="row.supplier_id"
              filterable
              :loading="supplierLoading"
              placeholder="请选择供应商"
            >
              <ElOption
                v-for="option in supplierOptions"
                :key="option.value"
                :label="option.label"
                :value="option.value"
              />
            </ElSelect>
          </template>
        </ElTableColumn>
        <ElTableColumn label="采购单价" width="145">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.unit_price"
              :min="0"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="总价" width="110">
          <template #default="{ row }">{{ batchItemAmount(row) }}</template>
        </ElTableColumn>
        <ElTableColumn prop="package_unit" label="包装单位" width="100" />
        <ElTableColumn prop="inner_qty" label="内装数量" width="100" />
        <ElTableColumn prop="length_cm" label="长(cm)" width="90" />
        <ElTableColumn prop="width_cm" label="宽(cm)" width="90" />
        <ElTableColumn prop="height_cm" label="高(cm)" width="90" />
        <ElTableColumn prop="volume_m3" label="体积(m³)" width="100" />
        <ElTableColumn prop="gross_weight" label="毛重(kg)" width="100" />
        <ElTableColumn prop="net_weight" label="净重(kg)" width="100" />
        <ElTableColumn label="件数(箱数)" width="110">
          <template #default="{ row }">{{ batchBoxCount(row) }}</template>
        </ElTableColumn>
        <ElTableColumn label="总净重(kg)" width="110">
          <template #default="{ row }">{{ batchTotalWeight(row, 'net_weight') }}</template>
        </ElTableColumn>
        <ElTableColumn label="总毛重(kg)" width="110">
          <template #default="{ row }">{{ batchTotalWeight(row, 'gross_weight') }}</template>
        </ElTableColumn>
      </ElTable>

      <ElForm class="batch-remark" label-width="96px">
        <ElFormItem label="备注">
          <ElInput v-model="batchForm.remark" type="textarea" :rows="2" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="batchDialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="creating" @click="confirmBatchCreate">提交保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchProcurementOrderDetail,
    fetchProcurementPendingList,
    fetchProcurementPendingMeta,
    fetchProcurementSuppliers,
    fetchSaveProcurementOrder
  } from '@/api/waimao/procurement'
  import type {
    ProcurementField,
    ProcurementOrderProductItem,
    ProcurementPendingItem,
    ProcurementPendingMeta,
    ProcurementSupplierOption
  } from '@/api/waimao/procurement'
  import { useRoute, useRouter } from 'vue-router'

  defineOptions({ name: 'WaimaoProcurementPending' })

  interface BatchPurchaseItem extends ProcurementOrderProductItem {
    supplier_id?: number
  }

  const router = useRouter()
  const route = useRoute()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<ProcurementPendingItem[]>([])
  const supplierOptions = ref<ProcurementSupplierOption[]>([])
  const batchItems = ref<BatchPurchaseItem[]>([])
  const batchForm = reactive({
    sales_order_id: 0,
    sales_no: '',
    purchase_status_code: '已下单',
    order_date: '',
    expected_delivery_date: '',
    remark: ''
  })
  const total = ref(0)
  const meta = ref<ProcurementPendingMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const supplierLoading = ref(false)
  const batchLoading = ref(false)
  const creating = ref(false)
  const batchDialogVisible = ref(false)
  const statusColumns = ['procurement_status_text', 'sales_status_text', 'receipt_status_text']

  const pageTitle = computed(() => meta.value?.title || '待采购订单')

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      sales_no: 150,
      customer_name: 190,
      order_date: 120,
      delivery_date: 120,
      product_total_qty: 110,
      purchased_total_qty: 120,
      pending_total_qty: 120,
      procurement_status_text: 120,
      sales_status_text: 120,
      receipt_status_text: 120,
      created_by_name: 120
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: ProcurementField) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: ProcurementPendingItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchProcurementPendingMeta()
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
      const result = await fetchProcurementPendingList({ ...page, ...filters })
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

  const loadSuppliers = async (keyword: string) => {
    supplierLoading.value = true
    try {
      const result = await fetchProcurementSuppliers(keyword)
      supplierOptions.value = result.items
    } finally {
      supplierLoading.value = false
    }
  }

  const openSinglePurchase = async (row: ProcurementPendingItem) => {
    await router.push({
      path: '/waimao/procurement/orders',
      query: { salesOrderId: String(row.id) }
    })
  }

  const pendingQuantity = (item: ProcurementOrderProductItem) =>
    Math.max(0, Number(item.order_qty || 0) - Number(item.purchased_qty || 0))

  const batchItemAmount = (item: BatchPurchaseItem) =>
    (Number(item.current_purchase_qty || 0) * Number(item.unit_price || 0)).toFixed(2)

  const batchBoxCount = (item: BatchPurchaseItem) => {
    const quantity = Number(item.current_purchase_qty || 0)
    const innerQty = Number(item.inner_qty || 0)
    return innerQty > 0 ? (quantity / innerQty).toFixed(4) : quantity.toFixed(4)
  }

  const batchTotalWeight = (item: BatchPurchaseItem, key: 'net_weight' | 'gross_weight') =>
    (Number(batchBoxCount(item)) * Number(item[key] || 0)).toFixed(4)

  const openBatchPurchase = async (row: ProcurementPendingItem) => {
    batchDialogVisible.value = true
    batchLoading.value = true
    supplierOptions.value = []
    batchItems.value = []
    try {
      const [detail] = await Promise.all([
        fetchProcurementOrderDetail(0, Number(row.id)),
        loadSuppliers('')
      ])
      const defaults = detail.payload.defaults
      Object.assign(batchForm, {
        sales_order_id: Number(row.id),
        sales_no: String(row.sales_no || ''),
        purchase_status_code: String(defaults.purchase_status_code || '已下单'),
        order_date: String(defaults.order_date || ''),
        expected_delivery_date: String(defaults.expected_delivery_date || ''),
        remark: String(defaults.remark || '')
      })
      batchItems.value = (defaults.items || []).map((item) => ({
        ...item,
        supplier_id: Number(item.default_supplier_id || 0) || undefined,
        current_purchase_qty: 0
      }))
    } finally {
      batchLoading.value = false
    }
  }

  const openRequestedBatchPurchase = async () => {
    const salesOrderId = Number(route.query.batchSalesOrderId || 0)
    if (salesOrderId <= 0) return
    const row = rows.value.find((item) => Number(item.id) === salesOrderId)
    await openBatchPurchase(
      row ||
        ({
          id: salesOrderId,
          sales_no: String(route.query.salesNo || '')
        } as ProcurementPendingItem)
    )
  }

  const confirmBatchCreate = async () => {
    const activeItems = batchItems.value.filter(
      (item) => Number(item.current_purchase_qty || 0) > 0
    )
    if (activeItems.length === 0) {
      ElMessage.warning('请至少填写一个产品的本次采购数量')
      return
    }
    if (activeItems.some((item) => !Number(item.supplier_id || 0))) {
      ElMessage.warning('请为所有采购产品选择供应商')
      return
    }

    creating.value = true
    try {
      const groups = new Map<number, BatchPurchaseItem[]>()
      activeItems.forEach((item) => {
        const supplierId = Number(item.supplier_id)
        groups.set(supplierId, [...(groups.get(supplierId) || []), item])
      })
      for (const [supplierId, items] of groups) {
        await fetchSaveProcurementOrder({
          sales_order_id: batchForm.sales_order_id,
          supplier_id: supplierId,
          purchase_status_code: batchForm.purchase_status_code,
          order_date: batchForm.order_date,
          expected_delivery_date: batchForm.expected_delivery_date,
          remark: batchForm.remark,
          items: items.map((item) => ({
            product_id: Number(item.product_id),
            current_purchase_qty: Number(item.current_purchase_qty),
            quantity: Number(item.current_purchase_qty),
            unit_price: Number(item.unit_price || 0)
          }))
        })
      }
      ElMessage.success(`成功生成 ${groups.size} 张采购单`)
      batchDialogVisible.value = false
      await loadRows()
    } finally {
      creating.value = false
    }
  }

  onMounted(async () => {
    await loadPage()
    await openRequestedBatchPurchase()
  })

  watch(
    () => route.query.batchSalesOrderId,
    async (value, previousValue) => {
      if (value && value !== previousValue && meta.value) await openRequestedBatchPurchase()
    }
  )
</script>

<style scoped lang="scss">
  .waimao-procurement-pending-page {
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

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  :deep(.el-dialog .el-select) {
    width: 100%;
  }

  .batch-remark {
    margin-top: 16px;
  }

  .batch-product-image {
    width: 42px;
    height: 42px;
    border-radius: 4px;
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
  }
</style>
