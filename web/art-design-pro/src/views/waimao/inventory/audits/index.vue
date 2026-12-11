<template>
  <section class="waimao-inventory-audits-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('create')"
            :icon="Upload"
            :disabled="!meta"
            :loading="importing"
            @click="openImportDialog"
          >
            导入盘点
          </ElButton>
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openCreateDialog"
          >
            创建盘点
          </ElButton>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            :placeholder="`选择${field.label}`"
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
            clearable
            type="date"
            value-format="YYYY-MM-DD"
            :placeholder="`选择${field.label}`"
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
            <ElTag v-if="column.key === 'status_text'" effect="plain" type="success">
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
              :loading="deletingId === Number(row.id)"
              @click="deleteAudit(row)"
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

    <ElDialog
      v-model="importVisible"
      title="盘点导入"
      width="560px"
      destroy-on-close
      @closed="resetImportDialog"
    >
      <ol class="import-rules">
        <li>先在库存查询中筛选数据，并从“更多”下载盘点模板。</li>
        <li>同一个导入文件只能包含一个盘点仓库。</li>
        <li>盘点数量与系统库存相同时可以留空。</li>
        <li>支持 xls 和 csv 文件，请保持模板列名不变。</li>
        <li>单次最多导入 200 条数据。</li>
      </ol>
      <div class="import-file-row">
        <ArtMaterialUpload
          accept=".xls,.csv"
          :auto-upload="false"
          :show-file-list="false"
          :on-change="importAudit"
        >
          <ElButton :icon="Upload">选择文件</ElButton>
        </ArtMaterialUpload>
        <span>{{ selectedImportFile?.name || '未选择文件' }}</span>
      </div>
      <template #footer>
        <ElButton @click="importVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="importing" @click="submitImportAudit">
          点击导入
        </ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="createVisible" title="创建盘点" width="1080px" destroy-on-close>
      <ElForm class="audit-form" label-width="88px" :model="form">
        <ElFormItem label="盘点仓库" required>
          <ElSelect
            v-model="form.warehouse_id"
            class="warehouse-select"
            filterable
            :placeholder="'选择仓库'"
            @change="onWarehouseChange"
          >
            <ElOption
              v-for="option in meta?.warehouseOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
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
        <ElTableColumn prop="stock_qty" label="系统库存" min-width="110" show-overflow-tooltip />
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
        <ElTableColumn prop="stock_qty" label="系统库存" min-width="100" show-overflow-tooltip />
        <ElTableColumn label="盘点数量" min-width="140">
          <template #default="{ row }">
            <ElInput v-model="row.actual_qty" />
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
        <ElButton type="primary" :loading="saving" @click="saveAudit">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="detailVisible" :title="detailTitle" width="900px" destroy-on-close>
      <div v-loading="detailLoading">
        <div v-if="activeDetail?.summary?.length" class="detail-summary">
          <div v-for="item in activeDetail.summary" :key="item.label" class="summary-item">
            <span>{{ item.label }}</span>
            <strong>{{ item.value || '-' }}</strong>
          </div>
        </div>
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
  </section>
</template>

<script setup lang="ts">
  import { Delete, Document, Plus, Refresh, Search, Upload } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchDeleteInventoryAudit,
    fetchInventoryAuditDetail,
    fetchInventoryAuditList,
    fetchInventoryAuditMeta,
    fetchInventoryAuditProducts,
    fetchImportInventoryAudit,
    fetchSaveInventoryAudit
  } from '@/api/waimao/inventory-audit'
  import { useAuth } from '@/hooks/core/useAuth'
  import type {
    InventoryAuditDetailPayload,
    InventoryAuditField,
    InventoryAuditItem,
    InventoryAuditMeta,
    InventoryAuditProductItem
  } from '@/api/waimao/inventory-audit'

  defineOptions({ name: 'WaimaoInventoryAudits' })

  const { hasAuth } = useAuth()

  interface InventoryAuditDraftItem extends InventoryAuditProductItem {
    product_id: number
    actual_qty: string
    remark: string
  }

  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<InventoryAuditItem[]>([])
  const total = ref(0)
  const meta = ref<InventoryAuditMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const importing = ref(false)
  const importVisible = ref(false)
  const selectedImportFile = ref<File | null>(null)
  const deletingId = ref<number>()

  const createVisible = ref(false)
  const saving = ref(false)
  const form = reactive({ warehouse_id: 0, remark: '' })
  const productPage = reactive({ page: 1, limit: 10 })
  const productFilters = reactive({
    keyword: '',
    name_zh: '',
    attr1: ''
  })
  const productRows = ref<InventoryAuditProductItem[]>([])
  const productTotal = ref(0)
  const productsLoading = ref(false)
  const selectedItems = ref<InventoryAuditDraftItem[]>([])

  const detailVisible = ref(false)
  const detailLoading = ref(false)
  const activeDetail = ref<InventoryAuditDetailPayload | null>(null)

  const pageTitle = computed(() => meta.value?.title || '盘点单管理')
  const detailTitle = computed(() => activeDetail.value?.title || '盘点详情')

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      audit_no: 150,
      status_text: 110,
      warehouse_name: 150,
      audit_date: 130,
      remark: 220,
      created_by_name: 120,
      created_at: 170,
      updated_by_name: 120,
      updated_at: 170
    }
    return widths[key] || 140
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: InventoryAuditField) => {
      filters[field.key] = ''
    })
  }

  const formatValue = (value: unknown) => {
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const formatCell = (row: InventoryAuditItem, key: string) => {
    return formatValue(row[key])
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchInventoryAuditMeta()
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
      const result = await fetchInventoryAuditList({ ...page, ...filters })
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

  const openCreateDialog = () => {
    if (!hasAuth('create')) {
      ElMessage.warning('暂无创建权限')
      return
    }

    form.warehouse_id = 0
    form.remark = ''
    productPage.page = 1
    productRows.value = []
    productTotal.value = 0
    selectedItems.value = []
    productFilters.keyword = ''
    productFilters.name_zh = ''
    productFilters.attr1 = ''
    createVisible.value = true
  }

  const openImportDialog = () => {
    if (!hasAuth('create')) {
      ElMessage.warning('暂无创建权限')
      return
    }

    selectedImportFile.value = null
    importVisible.value = true
  }

  const importAudit = (upload: import('element-plus').UploadFile) => {
    const file = upload.raw
    if (!file) {
      return
    }
    if (!hasAuth('create')) {
      ElMessage.warning('暂无创建权限')
      return
    }

    selectedImportFile.value = file
  }

  const resetImportDialog = () => {
    selectedImportFile.value = null
  }

  const submitImportAudit = async () => {
    const file = selectedImportFile.value
    if (!file) {
      ElMessage.warning('请先选择盘点文件')
      return
    }

    importing.value = true
    try {
      const result = await fetchImportInventoryAudit(file)
      ElMessage.success(`盘点导入完成：${result.audit_no || '已生成盘点单'}`)
      importVisible.value = false
      await loadRows()
    } finally {
      importing.value = false
    }
  }

  const onWarehouseChange = () => {
    selectedItems.value = []
    productRows.value = []
    productTotal.value = 0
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
      const result = await fetchInventoryAuditProducts({
        ...productPage,
        warehouse_id: form.warehouse_id,
        ...productFilters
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

  const addProduct = (row: InventoryAuditProductItem) => {
    const productId = Number(row.id)
    if (selectedItems.value.some((item) => item.product_id === productId)) {
      ElMessage.warning('产品已在盘点明细中')
      return
    }

    selectedItems.value.push({
      ...row,
      product_id: productId,
      actual_qty: String(row.stock_qty ?? 0),
      remark: ''
    })
  }

  const removeProduct = (productId: number) => {
    selectedItems.value = selectedItems.value.filter((item) => item.product_id !== productId)
  }

  const saveAudit = async () => {
    if (!hasAuth('create')) {
      ElMessage.warning('暂无创建权限')
      return
    }

    if (form.warehouse_id <= 0) {
      ElMessage.warning('请选择盘点仓库')
      return
    }
    if (selectedItems.value.length === 0) {
      ElMessage.warning('请添加盘点产品')
      return
    }

    saving.value = true
    try {
      await fetchSaveInventoryAudit({
        warehouse_id: form.warehouse_id,
        remark: form.remark,
        items: selectedItems.value.map((item) => ({
          product_id: item.product_id,
          actual_qty: String(item.actual_qty || '').trim(),
          remark: String(item.remark || '').trim()
        }))
      })
      ElMessage.success('盘点单已保存')
      createVisible.value = false
      await loadRows()
    } finally {
      saving.value = false
    }
  }

  const openDetail = async (row: InventoryAuditItem) => {
    const id = Number(row.id)
    if (id <= 0) {
      ElMessage.warning('盘点单无效')
      return
    }

    detailVisible.value = true
    detailLoading.value = true
    activeDetail.value = null
    try {
      const result = await fetchInventoryAuditDetail(id)
      activeDetail.value = result.payload
    } finally {
      detailLoading.value = false
    }
  }

  const deleteAudit = async (row: InventoryAuditItem) => {
    const id = Number(row.id)
    if (id <= 0) {
      ElMessage.warning('盘点单无效')
      return
    }

    try {
      await ElMessageBox.confirm(`确认删除 ${row.audit_no || '当前盘点单'}？`, '删除盘点单', {
        type: 'warning'
      })
    } catch {
      return
    }

    deletingId.value = id
    try {
      await fetchDeleteInventoryAudit([id])
      ElMessage.success('盘点单已删除')
      await loadRows()
    } finally {
      deletingId.value = undefined
    }
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-inventory-audits-page {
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
    margin-bottom: 10px;

    :deep(.el-input),
    :deep(.el-select),
    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  .import-rules {
    padding-left: 22px;
    margin: 0 0 18px;
    color: var(--el-text-color-regular);

    li + li {
      margin-top: 8px;
    }
  }

  .import-file-row {
    display: flex;
    gap: 12px;
    align-items: center;

    span {
      overflow: hidden;
      color: var(--art-text-gray-600);
      text-overflow: ellipsis;
      white-space: nowrap;
    }
  }

  .warehouse-select {
    width: 280px;
  }

  .audit-form {
    margin-bottom: 12px;
  }

  .product-tools {
    display: flex;
    gap: 10px;
    align-items: center;
    margin-bottom: 10px;

    .el-input {
      width: 180px;
    }
  }

  .product-pager,
  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .selected-table {
    margin-top: 14px;
  }

  .detail-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 14px;
  }

  .summary-item {
    padding: 10px;
    border: 1px solid var(--el-border-color-light);
    border-radius: 6px;

    span,
    strong {
      display: block;
    }

    span {
      margin-bottom: 4px;
      font-size: 12px;
      color: var(--art-text-gray-600);
    }

    strong {
      font-size: 14px;
      font-weight: 600;
      color: var(--el-text-color-primary);
    }
  }

  @media (width <= 900px) {
    .page-head,
    .product-tools {
      flex-direction: column;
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

    .warehouse-select,
    .product-tools .el-input {
      width: 100%;
    }

    .detail-summary {
      grid-template-columns: 1fr;
    }
  }
</style>
