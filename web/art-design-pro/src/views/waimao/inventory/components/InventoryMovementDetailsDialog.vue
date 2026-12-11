<template>
  <ElDialog v-model="visible" :title="title" width="95%" destroy-on-close @closed="close">
    <ElForm class="movement-filters" :inline="true" :model="filters">
      <ElFormItem label="编号/单据编号">
        <ElInput v-model="filters.document_keyword" clearable />
      </ElFormItem>
      <ElFormItem label="日期">
        <ElDatePicker v-model="filters.date" clearable type="date" value-format="YYYY-MM-DD" />
      </ElFormItem>
      <ElFormItem label="仓库">
        <ElSelect v-model="filters.warehouse_id" clearable filterable>
          <ElOption
            v-for="option in warehouseOptions"
            :key="String(option.value)"
            :label="option.label"
            :value="String(option.value)"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="单据类型">
        <ElSelect v-model="filters.source_type" clearable>
          <ElOption
            v-for="option in sourceTypeOptions"
            :key="option.value"
            :label="option.label"
            :value="option.value"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="单据备注">
        <ElInput v-model="filters.order_remark" clearable />
      </ElFormItem>
      <ElFormItem label="产品编号/货号">
        <ElInput v-model="filters.product_keyword" clearable />
      </ElFormItem>
      <ElFormItem label="产品名称(中英)">
        <ElInput v-model="filters.product_name" clearable />
      </ElFormItem>
      <ElFormItem label="产品规格(中英)">
        <ElInput v-model="filters.spec" clearable />
      </ElFormItem>
      <ElFormItem label="产品备注">
        <ElInput v-model="filters.item_remark" clearable />
      </ElFormItem>
      <ElFormItem label="创建人">
        <ElInput v-model="filters.created_by" clearable />
      </ElFormItem>
      <ElFormItem>
        <ElButton type="primary" :icon="Search" @click="reload">查询</ElButton>
        <ElButton :icon="Refresh" @click="reset">重置</ElButton>
      </ElFormItem>
    </ElForm>

    <ElTable v-loading="loading" :data="rows" height="470">
      <ElTableColumn
        v-for="column in columns"
        :key="column.key"
        :prop="column.key"
        :label="column.label"
        :min-width="columnWidth(column.key)"
        show-overflow-tooltip
      >
        <template #default="{ row }">
          {{ formatValue(row[column.key]) }}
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
        @current-change="load"
      />
    </div>
  </ElDialog>
</template>

<script setup lang="ts">
  import { Refresh, Search } from '@element-plus/icons-vue'
  import { fetchInventoryStockMovementDetails } from '@/api/waimao/inventory-stock'
  import type {
    InventoryStockItem,
    InventoryStockMovementColumn,
    InventoryStockMovementType,
    InventoryStockOption
  } from '@/api/waimao/inventory-stock'

  defineOptions({ name: 'InventoryMovementDetailsDialog' })

  defineProps<{ warehouseOptions: InventoryStockOption[] }>()

  const visible = ref(false)
  const loading = ref(false)
  const type = ref<InventoryStockMovementType>('inbound')
  const page = reactive({ page: 1, limit: 10 })
  const filters = reactive({
    document_keyword: '',
    date: '',
    warehouse_id: '',
    source_type: '',
    order_remark: '',
    product_keyword: '',
    product_name: '',
    spec: '',
    item_remark: '',
    created_by: ''
  })
  const rows = ref<InventoryStockItem[]>([])
  const columns = ref<InventoryStockMovementColumn[]>([])
  const total = ref(0)
  let requestId = 0

  const title = computed(() => (type.value === 'inbound' ? '入库明细' : '出库明细'))
  const sourceTypeOptions = computed(() =>
    type.value === 'inbound'
      ? [
          { value: 'PURCHASE', label: '采购入库' },
          { value: 'OTHER', label: '其他入库' }
        ]
      : [
          { value: 'SALES', label: '销售出库' },
          { value: 'OTHER', label: '其他出库' }
        ]
  )

  const clearFilters = () => {
    Object.keys(filters).forEach((key) => {
      filters[key as keyof typeof filters] = ''
    })
  }

  const load = async () => {
    const activeRequestId = ++requestId
    const activeType = type.value
    loading.value = true
    try {
      const result = await fetchInventoryStockMovementDetails(activeType, { ...page, ...filters })
      if (activeRequestId !== requestId || activeType !== type.value) return
      rows.value = result.records
      columns.value = result.columns
      total.value = result.total
    } finally {
      if (activeRequestId === requestId) loading.value = false
    }
  }

  const open = async (movementType: InventoryStockMovementType) => {
    type.value = movementType
    page.page = 1
    clearFilters()
    rows.value = []
    columns.value = []
    total.value = 0
    visible.value = true
    await load()
  }

  const reload = () => {
    page.page = 1
    load()
  }

  const reset = () => {
    clearFilters()
    reload()
  }

  const close = () => {
    requestId += 1
    loading.value = false
  }

  const formatValue = (value: unknown) =>
    value === undefined || value === null || value === '' ? '-' : String(value)

  const columnWidth = (key: string) => {
    if (['order_remark', 'item_remark', 'spec_zh'].includes(key)) return 180
    if (['name_zh', 'created_at'].includes(key)) return 160
    return 130
  }

  defineExpose({ open })
</script>

<style scoped lang="scss">
  .movement-filters {
    margin-bottom: 10px;

    :deep(.el-input),
    :deep(.el-select),
    :deep(.el-date-editor) {
      width: 190px;
    }
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }
</style>
