<template>
  <section class="waimao-inventory-out-orders-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <ElButton
            v-if="hasAuth('create')"
            class="create-button"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openCreateDialog"
          >
            新增出库单
          </ElButton>
          <ElButton
            class="create-button"
            :icon="Document"
            :disabled="!meta"
            @click="openOutboundDetails"
          >
            出库明细
          </ElButton>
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
            <ElTag v-if="column.key === 'source_type_text'" effect="plain" type="info">
              {{ formatCell(row, column.key) }}
            </ElTag>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="150" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Document" @click="openDetail(row)">详情</ElButton>
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              :loading="deletingId === row.id"
              @click="deleteOrder(row)"
            >
              删除
            </ElButton>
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

    <ElDialog v-model="createVisible" title="新增出库单" width="1080px" destroy-on-close>
      <ElForm class="out-order-form" label-width="88px" :model="form">
        <ElFormItem label="出库仓库" required>
          <ElSelect
            v-model="form.warehouse_id"
            class="warehouse-select"
            filterable
            placeholder="选择仓库"
            @change="onWarehouseChange"
          >
            <ElOption
              v-for="option in warehouseOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="出库日期" required>
          <ElDatePicker v-model="form.out_date" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="客户名称">
          <ElInput v-model="form.customer_name" />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="form.remark" type="textarea" :rows="2" />
        </ElFormItem>
      </ElForm>

      <div class="product-tools">
        <ElInput
          v-model="productFilters.keyword"
          clearable
          :disabled="form.warehouse_id <= 0"
          placeholder="产品编号/货号"
          :prefix-icon="Search"
          @keyup.enter="reloadProducts"
        />
        <ElInput
          v-model="productFilters.name_zh"
          clearable
          :disabled="form.warehouse_id <= 0"
          placeholder="产品名称"
          @keyup.enter="reloadProducts"
        />
        <ElInput
          v-model="productFilters.attr1"
          clearable
          :disabled="form.warehouse_id <= 0"
          placeholder="属性1"
          @keyup.enter="reloadProducts"
        />
        <ElInput
          v-model="productFilters.spec_zh"
          clearable
          :disabled="form.warehouse_id <= 0"
          placeholder="产品规格"
          @keyup.enter="reloadProducts"
        />
        <ElSelect
          v-model="productFilters.category_id"
          clearable
          :disabled="form.warehouse_id <= 0"
          placeholder="产品类别"
          @change="reloadProducts"
        >
          <ElOption
            v-for="option in productCategoryOptions"
            :key="String(option.value)"
            :label="option.label"
            :value="Number(option.value)"
          />
        </ElSelect>
        <ElInput
          v-model="productFilters.batch_keyword"
          clearable
          :disabled="form.warehouse_id <= 0"
          placeholder="批量编号/货号"
          @keyup.enter="reloadProducts"
        />
        <ElButton
          type="primary"
          :icon="Search"
          :disabled="form.warehouse_id <= 0"
          @click="reloadProducts"
        >
          查询产品
        </ElButton>
      </div>

      <ElTable v-loading="productsLoading" :data="productRows" height="260" row-key="id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="140" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="产品货号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="category_name" label="类型" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" min-width="90" show-overflow-tooltip />
        <ElTableColumn prop="stock_qty" label="当前库存" min-width="110" show-overflow-tooltip />
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Plus" @click="addProduct(row)">添加</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="product-pager">
        <ElPagination
          v-model:current-page="productPage.page"
          background
          layout="prev, pager, next, total"
          :total="productTotal"
          @current-change="loadProducts"
        />
      </div>

      <ElTable class="selected-table" :data="selectedItems" height="250" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="140" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="stock_qty" label="当前库存" min-width="100" show-overflow-tooltip />
        <ElTableColumn label="出库数量" min-width="140">
          <template #default="{ row }">
            <ElInput v-model="row.quantity" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="备注" min-width="180">
          <template #default="{ row }">
            <ElInput v-model="row.remark" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <ElButton link type="danger" :icon="Delete" @click="removeProduct(row.product_id)">
              移除
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <template #footer>
        <ElButton @click="createVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="saveOutOrder">保存</ElButton>
      </template>
    </ElDialog>

    <InventoryOrderDetailDialog
      v-model="detailVisible"
      :loading="detailLoading"
      :detail="activeDetail"
      direction-label="出库"
    />

    <InventoryMovementDetailsDialog
      ref="movementDialog"
      :warehouse-options="meta?.warehouseOptions || []"
    />
  </section>
</template>

<script setup lang="ts">
  import { Delete, Document, Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchDeleteInventoryOutOrder,
    fetchInventoryOutOrderDetail,
    fetchInventoryOutOrderList,
    fetchInventoryOutOrderMeta,
    fetchInventoryOutOrderProducts,
    fetchSaveInventoryOutOrder
  } from '@/api/waimao/inventory-outbound'
  import InventoryMovementDetailsDialog from '../components/InventoryMovementDetailsDialog.vue'
  import InventoryOrderDetailDialog from '../components/InventoryOrderDetailDialog.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import type {
    InventoryOutOrderDetailPayload,
    InventoryOutOrderItem,
    InventoryOutOrderMeta,
    InventoryOutOrderProductItem,
    InventoryOutOrderProductParams,
    InventoryOutboundField
  } from '@/api/waimao/inventory-outbound'

  defineOptions({ name: 'WaimaoInventoryOutOrders' })

  const { hasAuth } = useAuth()

  interface InventoryOutOrderDraftItem extends InventoryOutOrderProductItem {
    product_id: number
    quantity: string
    remark: string
  }

  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<InventoryOutOrderItem[]>([])
  const total = ref(0)
  const meta = ref<InventoryOutOrderMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const deletingId = ref<number>()
  const movementDialog = ref<InstanceType<typeof InventoryMovementDetailsDialog>>()

  const detailVisible = ref(false)
  const detailLoading = ref(false)
  const activeDetail = ref<InventoryOutOrderDetailPayload | null>(null)
  const createVisible = ref(false)
  const saving = ref(false)
  const productsLoading = ref(false)
  const productRows = ref<InventoryOutOrderProductItem[]>([])
  const productTotal = ref(0)
  const productPage = reactive({ page: 1, limit: 10 })
  const productFilters = reactive<InventoryOutOrderProductParams>({})
  const selectedItems = ref<InventoryOutOrderDraftItem[]>([])
  const form = reactive({
    warehouse_id: 0,
    out_date: '',
    customer_name: '',
    remark: ''
  })

  const pageTitle = computed(() => meta.value?.title || '出库单管理')
  const warehouseOptions = computed(() => meta.value?.warehouseOptions || [])
  const productCategoryOptions = computed(() => meta.value?.productCategoryOptions || [])

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      out_no: 150,
      warehouse_name: 150,
      out_date: 120,
      source_no: 150,
      source_type_text: 120,
      remark: 220,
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
    ;(meta.value?.searchFields || []).forEach((field: InventoryOutboundField) => {
      filters[field.key] = ''
    })
  }

  const formatValue = (value: unknown) => {
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const formatCell = (row: InventoryOutOrderItem, key: string) => {
    return formatValue(row[key])
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchInventoryOutOrderMeta()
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
      const result = await fetchInventoryOutOrderList({ ...page, ...filters })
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

  const openOutboundDetails = () => {
    movementDialog.value?.open('outbound')
  }

  const today = () => {
    const date = new Date()
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')
    return `${date.getFullYear()}-${month}-${day}`
  }

  const openCreateDialog = async () => {
    form.warehouse_id = Number(warehouseOptions.value[0]?.value || 0)
    form.out_date = today()
    form.customer_name = ''
    form.remark = ''
    selectedItems.value = []
    productRows.value = []
    productTotal.value = 0
    productPage.page = 1
    productFilters.keyword = ''
    productFilters.name_zh = ''
    productFilters.attr1 = ''
    productFilters.spec_zh = ''
    productFilters.category_id = undefined
    productFilters.batch_keyword = ''
    createVisible.value = true
    if (form.warehouse_id > 0) {
      await loadProducts()
    }
  }

  const onWarehouseChange = () => {
    selectedItems.value = []
    reloadProducts()
  }

  const loadProducts = async () => {
    if (form.warehouse_id <= 0) {
      productRows.value = []
      productTotal.value = 0
      return
    }

    productsLoading.value = true
    try {
      const result = await fetchInventoryOutOrderProducts({
        ...productPage,
        ...productFilters,
        warehouse_id: form.warehouse_id
      })
      productRows.value = result.records
      productTotal.value = result.total
    } finally {
      productsLoading.value = false
    }
  }

  const reloadProducts = () => {
    productPage.page = 1
    loadProducts()
  }

  const addProduct = (row: InventoryOutOrderProductItem) => {
    const productId = Number(row.id)
    if (productId <= 0 || selectedItems.value.some((item) => item.product_id === productId)) {
      return
    }

    selectedItems.value.push({
      ...row,
      product_id: productId,
      quantity: '1',
      remark: ''
    })
  }

  const removeProduct = (productId: number) => {
    selectedItems.value = selectedItems.value.filter((item) => item.product_id !== productId)
  }

  const saveOutOrder = async () => {
    if (form.warehouse_id <= 0) {
      ElMessage.warning('请选择出库仓库')
      return
    }
    if (selectedItems.value.length === 0) {
      ElMessage.warning('请添加出库产品')
      return
    }

    saving.value = true
    try {
      const result = await fetchSaveInventoryOutOrder({
        warehouse_id: form.warehouse_id,
        out_date: form.out_date,
        customer_name: form.customer_name,
        remark: form.remark,
        items: selectedItems.value.map((item) => ({
          product_id: item.product_id,
          quantity: item.quantity,
          remark: item.remark
        }))
      })
      createVisible.value = false
      await nextTick()
      ElMessage.success(`出库单已保存：${result.out_no}`)
      await loadRows()
    } finally {
      saving.value = false
    }
  }

  const openDetail = async (row: InventoryOutOrderItem) => {
    const id = Number(row.id)
    if (id <= 0) {
      ElMessage.warning('出库单无效')
      return
    }

    detailVisible.value = true
    detailLoading.value = true
    activeDetail.value = null
    try {
      const result = await fetchInventoryOutOrderDetail(id)
      activeDetail.value = result.payload
    } finally {
      detailLoading.value = false
    }
  }

  const deleteOrder = async (row: InventoryOutOrderItem) => {
    const id = Number(row.id)
    if (id <= 0) {
      ElMessage.warning('出库单无效')
      return
    }

    try {
      await ElMessageBox.confirm(`确认删除出库单 ${row.out_no || ''}？`, '删除出库单', {
        type: 'warning'
      })
    } catch {
      return
    }

    deletingId.value = id
    try {
      await fetchDeleteInventoryOutOrder(String(id))
      ElMessage.success('出库单已删除')
      await loadRows()
    } finally {
      deletingId.value = undefined
    }
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-inventory-out-orders-page {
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

  .create-button {
    margin-top: 12px;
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

  .out-order-form {
    margin-bottom: 14px;
  }

  .warehouse-select {
    width: 260px;
  }

  .product-tools {
    display: grid;
    grid-template-columns: repeat(3, minmax(160px, 1fr)) auto;
    gap: 10px;
    margin-bottom: 12px;
  }

  .product-pager {
    display: flex;
    justify-content: flex-end;
    margin: 10px 0 14px;
  }

  .selected-table {
    margin-top: 12px;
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

    .product-tools {
      grid-template-columns: 1fr;
    }
  }
</style>
