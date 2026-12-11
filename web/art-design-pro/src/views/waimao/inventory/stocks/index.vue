<template>
  <section class="waimao-inventory-stocks-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ summaryText }}</p>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'warehouse' || field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            filterable
            :placeholder="`选择${field.label}`"
            @change="reload"
          >
            <ElOption
              v-for="option in fieldOptions(field)"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            :placeholder="field.placeholder || `输入${field.label}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" :disabled="!meta" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
          <ElDropdown trigger="click" :disabled="!meta" @command="handleMoreCommand">
            <ElButton :icon="MoreFilled" :loading="exporting" :disabled="!meta">
              更多
              <ElIcon class="dropdown-arrow"><ArrowDown /></ElIcon>
            </ElButton>
            <template #dropdown>
              <ElDropdownMenu>
                <ElDropdownItem command="export">库存导出</ElDropdownItem>
                <ElDropdownItem command="audit-template">导出盘点</ElDropdownItem>
                <ElDropdownItem command="inbound">入库明细</ElDropdownItem>
                <ElDropdownItem command="outbound">出库明细</ElDropdownItem>
              </ElDropdownMenu>
            </template>
          </ElDropdown>
        </ElFormItem>
      </ElForm>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        row-key="id"
        @sort-change="handleSortChange"
      >
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          :sortable="sortableColumn(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElImage
              v-if="column.key === 'pic' && imageUrl(row)"
              class="product-image"
              fit="cover"
              :src="imageUrl(row)"
              :preview-src-list="[imageUrl(row)]"
              preview-teleported
            />
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="110" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Document" @click="openDetail(row)">明细</ElButton>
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

    <ElDialog v-model="detailVisible" :title="detailTitle" width="860px" destroy-on-close>
      <div v-loading="detailLoading">
        <p v-if="activeDetail?.subject" class="detail-subject">{{ activeDetail.subject }}</p>
        <ElTable :data="activeDetail?.rows || []" max-height="460">
          <ElTableColumn
            v-for="(header, index) in activeDetail?.headers || []"
            :key="`${header}-${index}`"
            :label="header"
            :min-width="140"
            show-overflow-tooltip
          >
            <template #default="{ row }">
              {{ formatValue(row[index]) }}
            </template>
          </ElTableColumn>
        </ElTable>
      </div>
    </ElDialog>

    <InventoryMovementDetailsDialog
      ref="movementDialog"
      :warehouse-options="meta?.warehouseOptions || []"
    />
  </section>
</template>

<script setup lang="ts">
  import { ArrowDown, Document, MoreFilled, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    downloadInventoryAuditTemplate,
    downloadInventoryStockExport,
    fetchInventoryStockDetail,
    fetchInventoryStockList,
    fetchInventoryStockMeta
  } from '@/api/waimao/inventory-stock'
  import type {
    InventoryStockDetailPayload,
    InventoryStockField,
    InventoryStockItem,
    InventoryStockMeta
  } from '@/api/waimao/inventory-stock'
  import InventoryMovementDetailsDialog from '../components/InventoryMovementDetailsDialog.vue'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoInventoryStocks' })

  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const sortState = reactive<{ sort_by?: string; sort_order?: string }>({})
  const rows = ref<InventoryStockItem[]>([])
  const total = ref(0)
  const meta = ref<InventoryStockMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const detailVisible = ref(false)
  const exporting = ref(false)
  const activeDetail = ref<InventoryStockDetailPayload | null>(null)
  const movementDialog = ref<InstanceType<typeof InventoryMovementDetailsDialog>>()
  const summaryText = ref('0 条记录')

  const pageTitle = computed(() => meta.value?.title || '库存查询管理')
  const detailTitle = computed(() => activeDetail.value?.title || '库存明细')

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      product_no: 150,
      detail_text: 180,
      pic: 90,
      warehouse_name: 150,
      stock_qty: 110,
      sku_no: 130,
      name_zh: 180,
      name_en: 220,
      category_name: 150,
      unit_name: 110,
      spec_en: 180,
      hs_code: 130,
      purchase_price: 120,
      sales_price: 120,
      attr1: 130,
      package_unit: 120,
      inner_qty: 110,
      volume_m3: 110,
      gross_weight: 110,
      net_weight: 110
    }
    return widths[key] || 140
  }

  const sortableColumns = new Set([
    'product_no',
    'warehouse_name',
    'stock_qty',
    'sku_no',
    'name_zh',
    'name_en',
    'category_name',
    'unit_name',
    'spec_en',
    'attr1'
  ])

  const sortableColumn = (key: string) => {
    return sortableColumns.has(key) ? 'custom' : false
  }

  const fieldOptions = (field: InventoryStockField) => {
    if (field.type === 'warehouse') {
      return meta.value?.warehouseOptions || []
    }
    return field.options || []
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: InventoryStockField) => {
      filters[field.key] = ''
    })
  }

  const formatValue = (value: unknown) => {
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const formatCell = (row: InventoryStockItem, key: string) => {
    return formatValue(row[key])
  }

  const imageUrl = (row: InventoryStockItem) => {
    return String(row.pic_url ?? row.pic ?? '')
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchInventoryStockMeta()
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
      const result = await fetchInventoryStockList({ ...page, ...filters, ...sortState })
      rows.value = result.records
      total.value = result.total
      summaryText.value = result.summary?.summary_text || `${result.total} 条记录`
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

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    if (!prop || !order) {
      delete sortState.sort_by
      delete sortState.sort_order
      reload()
      return
    }

    sortState.sort_by = prop
    sortState.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  const openDetail = async (row: InventoryStockItem) => {
    const id = String(row.id || '').trim()
    if (!id) {
      ElMessage.warning('库存记录无效')
      return
    }

    detailVisible.value = true
    detailLoading.value = true
    activeDetail.value = null
    try {
      const result = await fetchInventoryStockDetail(id)
      activeDetail.value = result.payload
    } finally {
      detailLoading.value = false
    }
  }

  const exportStocks = async () => {
    if (!meta.value) {
      return
    }

    exporting.value = true
    try {
      const result = await downloadInventoryStockExport({ ...filters })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('库存导出已开始下载')
    } finally {
      exporting.value = false
    }
  }

  const exportAuditTemplate = async () => {
    if (!meta.value) {
      return
    }
    if (!filters.warehouse_id) {
      ElMessage.warning('请先选择一个仓库再导出盘点模板')
      return
    }

    exporting.value = true
    try {
      const result = await downloadInventoryAuditTemplate({ ...filters })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('盘点模板已开始下载')
    } finally {
      exporting.value = false
    }
  }

  const handleMoreCommand = (command: string) => {
    if (command === 'export') {
      exportStocks()
      return
    }
    if (command === 'audit-template') {
      exportAuditTemplate()
      return
    }
    if (command === 'inbound' || command === 'outbound') {
      movementDialog.value?.open(command)
    }
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-inventory-stocks-page {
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
    margin-bottom: 10px;

    :deep(.el-select),
    :deep(.el-input) {
      width: 210px;
    }
  }

  .product-image {
    width: 48px;
    height: 48px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 6px;
  }

  .detail-subject {
    margin: 0 0 12px;
    color: var(--art-text-gray-600);
  }

  .dropdown-arrow {
    margin-left: 6px;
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
      :deep(.el-select) {
        width: 100%;
      }
    }
  }
</style>
