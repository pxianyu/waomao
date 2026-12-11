<template>
  <section class="waimao-sample-order-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('update')"
            :icon="Edit"
            :disabled="selectedRows.length !== 1"
            @click="openSelectedForm"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            :icon="Delete"
            :disabled="selectedRows.length === 0"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElButton :icon="Refresh" :disabled="!meta" @click="reload">刷新</ElButton>
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
        </div>
      </div>

      <ElTabs v-model="statusView" class="status-tabs" @tab-change="reload">
        <ElTabPane
          v-for="view in meta?.statusViews || []"
          :key="String(view.value)"
          :label="view.label"
          :name="String(view.value)"
        />
      </ElTabs>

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
        <ElTableColumn type="selection" width="46" fixed="left" />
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
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="360" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openForm(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="canCreateSalesOrder"
              link
              type="primary"
              :icon="ShoppingCart"
              @click="createSalesOrder(row)"
              >生成订单</ElButton
            >
            <ElButton link type="primary" :icon="Download" @click="openTemplateExport(row)"
              >一键导出单据</ElButton
            >
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              @click="deleteRow(row.id)"
              >删除</ElButton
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

    <ElDialog v-model="dialogVisible" :title="dialogTitle" width="1080px" destroy-on-close>
      <ElForm v-loading="detailLoading" class="sample-order-form" label-width="126px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect
            v-if="field.type === 'customer'"
            v-model="form.customer_id"
            clearable
            filterable
            remote
            :remote-method="searchCustomers"
            :loading="customerLoading"
            placeholder="搜索客户编号或名称"
          >
            <ElOption
              v-for="option in customerOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
          <ElSelect
            v-else-if="field.type === 'service_provider'"
            v-model="form.service_provider_id"
            clearable
            filterable
            remote
            :remote-method="searchServiceProviders"
            :loading="serviceProviderLoading"
            placeholder="选择服务商"
          >
            <ElOption
              v-for="option in serviceProviderOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
          <ElSelect
            v-else-if="field.type === 'select'"
            v-model="form[field.key]"
            filterable
            clearable
          >
            <ElOption
              v-for="option in fieldOptions(field)"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElDatePicker
            v-else-if="field.type === 'date'"
            v-model="form[field.key]"
            type="date"
            value-format="YYYY-MM-DD"
            :placeholder="`选择${field.label}`"
          />
          <ElInputNumber
            v-else-if="field.type === 'number'"
            v-model="form[field.key]"
            :min="0"
            :precision="4"
            controls-position="right"
          />
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="3"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>

      <div class="detail-head">
        <div>
          <h2>产品明细</h2>
          <p>{{ detailItems.length }} 项产品</p>
        </div>
        <ElButton :icon="Plus" @click="openProductPicker">添加产品</ElButton>
      </div>

      <ElTable class="detail-table" :data="detailItems" height="280" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="spec_en" label="规格" min-width="140" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn label="寄样数量" width="150">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.quantity"
              :min="0.0001"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn prop="package_unit" label="包装单位" width="110" />
        <ElTableColumn prop="inner_qty" label="内装数量" width="110" />
        <ElTableColumn prop="volume_m3" label="体积(m3)" width="110" />
        <ElTableColumn prop="gross_weight" label="毛重(kg)" width="110" />
        <ElTableColumn prop="net_weight" label="净重(kg)" width="110" />
        <ElTableColumn label="件数(箱数)" width="110">
          <template #default="{ row }">{{ detailMetric(row, 'box_count') }}</template>
        </ElTableColumn>
        <ElTableColumn label="总净重(kg)" width="120">
          <template #default="{ row }">{{ detailMetric(row, 'total_net_weight') }}</template>
        </ElTableColumn>
        <ElTableColumn label="总毛重(kg)" width="120">
          <template #default="{ row }">{{ detailMetric(row, 'total_gross_weight') }}</template>
        </ElTableColumn>
        <ElTableColumn label="总体积(m3)" width="120">
          <template #default="{ row }">{{ detailMetric(row, 'total_volume_m3') }}</template>
        </ElTableColumn>
        <ElTableColumn label="备注" min-width="180">
          <template #default="{ row }">
            <ElInput v-model="row.remark" clearable />
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ $index }">
            <ElButton link type="danger" :icon="Delete" @click="removeItem($index)">移除</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="saveRow">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="productPickerVisible" title="选择产品" width="960px">
      <div class="picker-toolbar">
        <ElInput
          v-model="productKeyword"
          clearable
          :prefix-icon="Search"
          placeholder="搜索产品编号、SKU、中文名或英文名"
          @keyup.enter="reloadProducts"
        />
        <ElButton type="primary" :icon="Search" @click="reloadProducts">查询</ElButton>
      </div>
      <ElTable v-loading="productLoading" :data="productRows" height="420" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="SKU" min-width="120" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="中文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="name_en" label="英文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn prop="inventory_qty" label="库存" width="110" />
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Plus" @click="addProduct(row)">添加</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="productPage.page"
          v-model:page-size="productPage.limit"
          background
          layout="prev, pager, next, total"
          :total="productTotal"
          @current-change="loadProducts"
        />
      </div>
      <template #footer>
        <ElButton @click="productPickerVisible = false">关闭</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="templateVisible" :title="templatePayload?.title || '模板导出'" width="760px">
      <ElTable v-loading="templateLoading" :data="templateRows" row-key="template_id">
        <ElTableColumn prop="type_label" label="类型" min-width="120" show-overflow-tooltip />
        <ElTableColumn
          prop="template_name"
          label="模板名称"
          min-width="180"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="export_name"
          label="导出文件命名"
          min-width="160"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_by" label="创建人" width="110" />
        <ElTableColumn label="操作" width="110" fixed="right">
          <template #default="{ row }">
            <ElButton
              link
              type="primary"
              :icon="Download"
              :loading="downloadingTemplateId === row.template_id"
              @click="downloadTemplate(row)"
            >
              导出
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer>
        <ElButton @click="templateVisible = false">关闭</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    Delete,
    Download,
    Edit,
    Plus,
    Refresh,
    Search,
    ShoppingCart
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useRouter } from 'vue-router'
  import {
    fetchDeleteSampleOrder,
    fetchDownloadSampleOrderTemplate,
    fetchSampleOrderCustomers,
    fetchSampleOrderDetail,
    fetchSampleOrderList,
    fetchSampleOrderMeta,
    fetchSampleOrderProducts,
    fetchSampleOrderServiceProviders,
    fetchSampleOrderTemplates,
    fetchSaveSampleOrder
  } from '@/api/waimao/sample-order'
  import type {
    SampleOrderDetailPayload,
    SampleOrderDictOption,
    SampleOrderField,
    SampleOrderItem,
    SampleOrderMeta,
    SampleOrderOption,
    SampleOrderProductItem,
    SampleOrderTemplatePayload,
    SampleOrderTemplateRow
  } from '@/api/waimao/sample-order'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useMenuStore } from '@/store/modules/menu'
  import { saveBlobFile } from '@/utils/download'
  import { hasMenuAuth } from '@/utils/menu-tree'

  defineOptions({ name: 'WaimaoOrderSamples' })

  type SampleOrderForm = Record<string, string | number | undefined> & {
    id?: number
    customer_id?: number
    quotation_id?: number
    service_provider_id?: number
  }

  const page = reactive({ page: 1, limit: 15 })
  const productPage = reactive({ page: 1, limit: 10 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<SampleOrderForm>({})
  const rows = ref<SampleOrderItem[]>([])
  const selectedRows = ref<SampleOrderItem[]>([])
  const detailItems = ref<SampleOrderProductItem[]>([])
  const customerOptions = ref<SampleOrderOption[]>([])
  const serviceProviderOptions = ref<SampleOrderOption[]>([])
  const productRows = ref<SampleOrderProductItem[]>([])
  const templatePayload = ref<SampleOrderTemplatePayload | null>(null)
  const total = ref(0)
  const productTotal = ref(0)
  const productKeyword = ref('')
  const statusView = ref('ALL')
  const templateOrderId = ref(0)
  const meta = ref<SampleOrderMeta | null>(null)
  const detailPayload = ref<SampleOrderDetailPayload | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const templateLoading = ref(false)
  const saving = ref(false)
  const customerLoading = ref(false)
  const serviceProviderLoading = ref(false)
  const productLoading = ref(false)
  const downloadingTemplateId = ref(0)
  const dialogVisible = ref(false)
  const productPickerVisible = ref(false)
  const templateVisible = ref(false)

  const SALES_ORDER_PATH = '/waimao/order/sales'
  const router = useRouter()
  const menuStore = useMenuStore()
  const { hasAuth } = useAuth()
  const pageTitle = computed(() => meta.value?.title || '寄样管理')
  const dialogTitle = computed(
    () => detailPayload.value?.title || `${Number(form.id || 0) > 0 ? '编辑' : '新增'}寄样单`
  )
  const templateRows = computed(() =>
    (templatePayload.value?.sections || []).flatMap((section) => section.rows || [])
  )
  const canCreateSalesOrder = computed(() =>
    hasMenuAuth(menuStore.menuList, SALES_ORDER_PATH, 'create')
  )

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      sample_no: 150,
      customer_name: 190,
      sample_summary: 120,
      sample_date: 120,
      service_company: 150,
      logistics_no: 150,
      receiver_name: 120,
      country_name: 120,
      status_text: 110,
      created_by_name: 120,
      updated_at: 170
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = () => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    form.customer_id = 0
    form.quotation_id = 0
    form.service_provider_id = 0
    detailItems.value = []
    detailPayload.value = null
    customerOptions.value = []
    serviceProviderOptions.value = []
  }

  const formatCell = (row: SampleOrderItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const optionText = (value: string | number | undefined) => String(value ?? '')

  const fieldOptions = (field: SampleOrderField) => {
    const optionKey = field.optionKey || ''
    const rawOptions = optionKey
      ? detailPayload.value?.options?.[optionKey] || []
      : field.options || []
    return rawOptions.map((option: SampleOrderDictOption | SampleOrderOption) => {
      const value = 'item_value' in option ? option.item_value : option.value
      const label = 'item_label' in option ? option.item_label : option.label
      return {
        value: optionText(value),
        label: optionText(label || value)
      }
    })
  }

  const applyDetailPayload = (payload: SampleOrderDetailPayload) => {
    detailPayload.value = payload
    const defaults = payload.defaults || {}
    form.id = Number(defaults.id || 0)
    form.customer_id = Number(defaults.customer_id || 0)
    form.quotation_id = Number(defaults.quotation_id || 0)
    form.service_provider_id = Number(defaults.service_provider_id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      if (field.key === 'customer_id' || field.key === 'service_provider_id') {
        return
      }
      form[field.key] = defaultFieldValue(field, defaults[field.key] as string | number | undefined)
    })
    detailItems.value = Array.isArray(defaults.items) ? defaults.items.map(normalizeItem) : []
    const customerName = optionText(defaults.customer_name)
    if (form.customer_id && customerName) {
      customerOptions.value = [{ value: form.customer_id, label: customerName }]
    }
    const serviceProviderName = optionText(defaults.service_provider_name)
    if (form.service_provider_id && serviceProviderName) {
      serviceProviderOptions.value = [
        { value: form.service_provider_id, label: serviceProviderName }
      ]
    }
  }

  const defaultFieldValue = (field: SampleOrderField, value: string | number | undefined) => {
    if (field.type === 'number') {
      return Number(value || 0)
    }
    return optionText(value)
  }

  watch(
    () => [form.customer_fee, form.exchange_rate],
    ([customerFee, exchangeRate]) => {
      const fee = Number(customerFee || 0)
      const rate = Number(exchangeRate || 0)
      form.rmb_amount = Number.isFinite(fee * rate) ? Number((fee * rate).toFixed(4)) : 0
    }
  )

  const normalizeItem = (item: SampleOrderProductItem): SampleOrderProductItem => {
    const productId = Number(item.product_id || item.id || 0)
    const quantity = Number(item.quantity || 1)
    return {
      ...item,
      product_id: productId,
      quantity: Number.isFinite(quantity) && quantity > 0 ? quantity : 1,
      remark: optionText(item.remark)
    }
  }

  const detailMetric = (
    row: SampleOrderProductItem,
    key: 'box_count' | 'total_net_weight' | 'total_gross_weight' | 'total_volume_m3'
  ) => {
    const quantity = Number(row.quantity || 0)
    const innerQty = Number(row.inner_qty || 0)
    const boxCount = innerQty > 0 ? quantity / innerQty : quantity
    const values = {
      box_count: boxCount,
      total_net_weight: boxCount * Number(row.net_weight || 0),
      total_gross_weight: boxCount * Number(row.gross_weight || 0),
      total_volume_m3: boxCount * Number(row.volume_m3 || 0)
    }
    const precision = key === 'total_volume_m3' ? 6 : 4
    return Number(values[key].toFixed(precision))
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchSampleOrderMeta()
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
      const result = await fetchSampleOrderList({
        ...page,
        ...filters,
        status_view: statusView.value
      })
      rows.value = result.records
      total.value = result.total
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

  const openSelectedForm = () => {
    const row = selectedRows.value[0]
    if (row) {
      openForm(row)
    }
  }

  const deleteSelected = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      return
    }
    try {
      await ElMessageBox.confirm(`确认删除选中的 ${ids.length} 个寄样单？`, '删除确认', {
        type: 'warning'
      })
    } catch {
      return
    }
    await fetchDeleteSampleOrder(ids.join(','))
    ElMessage.success('寄样单已删除')
    loadRows()
  }

  const openForm = async (row?: SampleOrderItem) => {
    resetForm()
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchSampleOrderDetail(Number(row?.id || 0), 0)
      applyDetailPayload(result.payload)
      if (!row?.id) {
        await Promise.all([searchCustomers(''), searchServiceProviders('')])
      }
    } finally {
      detailLoading.value = false
    }
  }

  const searchCustomers = async (keyword: string) => {
    customerLoading.value = true
    try {
      const result = await fetchSampleOrderCustomers(keyword)
      customerOptions.value = result.items
    } finally {
      customerLoading.value = false
    }
  }

  const searchServiceProviders = async (keyword: string) => {
    serviceProviderLoading.value = true
    try {
      const result = await fetchSampleOrderServiceProviders(keyword)
      serviceProviderOptions.value = result.items
    } finally {
      serviceProviderLoading.value = false
    }
  }

  const openProductPicker = async () => {
    productPickerVisible.value = true
    productKeyword.value = ''
    productPage.page = 1
    await loadProducts()
  }

  const reloadProducts = () => {
    productPage.page = 1
    loadProducts()
  }

  const loadProducts = async () => {
    productLoading.value = true
    try {
      const result = await fetchSampleOrderProducts({
        ...productPage,
        keyword: productKeyword.value
      })
      productRows.value = result.records.map(normalizeItem)
      productTotal.value = result.total
    } finally {
      productLoading.value = false
    }
  }

  const addProduct = (row: SampleOrderProductItem) => {
    const productId = Number(row.product_id || 0)
    if (!productId) {
      return
    }
    const existing = detailItems.value.find((item) => Number(item.product_id) === productId)
    if (existing) {
      existing.quantity = Number(existing.quantity || 0) + 1
      ElMessage.success('已增加寄样数量')
      return
    }
    detailItems.value.push(normalizeItem(row))
    ElMessage.success('产品已加入寄样明细')
  }

  const removeItem = (index: number) => {
    detailItems.value.splice(index, 1)
  }

  const saveRow = async () => {
    if (!Number(form.customer_id || 0)) {
      ElMessage.warning('请选择客户')
      return
    }
    if (detailItems.value.length === 0) {
      ElMessage.warning('请至少添加一个产品')
      return
    }

    saving.value = true
    try {
      await fetchSaveSampleOrder({
        ...form,
        items: detailItems.value.map((item) => ({
          product_id: Number(item.product_id || 0),
          quantity: optionText(item.quantity || 1),
          remark: optionText(item.remark)
        }))
      })
      ElMessage.success('寄样单已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个寄样单？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteSampleOrder(String(id))
    ElMessage.success('寄样单已删除')
    loadRows()
  }

  const createSalesOrder = (row: SampleOrderItem) => {
    router.push({
      path: SALES_ORDER_PATH,
      query: { sampleOrderId: String(row.id) }
    })
  }

  const openTemplateExport = async (row: SampleOrderItem) => {
    templateOrderId.value = Number(row.id || 0)
    if (!templateOrderId.value) {
      return
    }

    templateVisible.value = true
    templatePayload.value = null
    templateLoading.value = true
    try {
      templatePayload.value = await fetchSampleOrderTemplates(templateOrderId.value)
    } catch (error) {
      templateVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '模板列表加载失败')
    } finally {
      templateLoading.value = false
    }
  }

  const downloadTemplate = async (row: SampleOrderTemplateRow) => {
    const templateId = Number(row.template_id || 0)
    if (!templateOrderId.value || !templateId) {
      return
    }

    downloadingTemplateId.value = templateId
    try {
      const result = await fetchDownloadSampleOrderTemplate(templateOrderId.value, templateId)
      saveBlobFile(result.blob, result.filename)
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '寄样单模板导出失败')
    } finally {
      downloadingTemplateId.value = 0
    }
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-sample-order-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .page-head {
    display: flex;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;

    h1 {
      margin: 0;
      font-size: 22px;
      font-weight: 650;
    }

    p {
      margin: 6px 0 0;
      color: var(--art-text-gray-600);
    }
  }

  .head-actions {
    display: flex;
    gap: 10px;
  }

  .filters {
    margin-bottom: 14px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .sample-order-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;

    :deep(.el-form-item) {
      margin-bottom: 14px;
    }

    :deep(.el-select),
    :deep(.el-date-editor),
    :deep(.el-input-number) {
      width: 100%;
    }
  }

  .detail-head,
  .picker-toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin: 10px 0 12px;
  }

  .detail-head {
    h2 {
      margin: 0;
      font-size: 16px;
      font-weight: 650;
    }

    p {
      margin: 4px 0 0;
      color: var(--art-text-gray-600);
    }
  }

  .picker-toolbar {
    :deep(.el-input) {
      max-width: 420px;
    }
  }

  @media (width <= 900px) {
    .sample-order-form {
      grid-template-columns: 1fr;
    }

    .page-head,
    .detail-head,
    .picker-toolbar {
      flex-direction: column;
      align-items: stretch;
    }
  }
</style>
