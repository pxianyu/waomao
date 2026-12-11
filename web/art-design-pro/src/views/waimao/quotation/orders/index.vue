<template>
  <section class="waimao-quotation-page">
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
            :icon="CopyDocument"
            :disabled="selectedRows.length !== 1"
            @click="cloneSelected"
            >返单</ElButton
          >
          <ElButton v-if="hasAuth('import')" :icon="Upload" :disabled="!meta" @click="openImport"
            >导入</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="!meta"
            @click="openExportRange"
            >全部导出</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="!meta || selectedRows.length === 0"
            :loading="batchPrintLoading"
            @click="openBatchPrint"
            >批量打印</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Refresh"
            :disabled="!meta"
            @click="openExportTaskDrawer"
          >
            导出任务
          </ElButton>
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
        <ElTableColumn label="操作" width="330" fixed="right">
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
              v-if="hasAuth('create')"
              link
              type="primary"
              :icon="CopyDocument"
              :loading="cloningId === row.id"
              @click="cloneRow(row)"
              >返单</ElButton
            >
            <ElButton
              v-if="hasAuth('export')"
              link
              type="primary"
              :icon="Download"
              @click="openTemplateExport(row)"
              >导出</ElButton
            >
            <ElButton
              v-if="hasAuth('create')"
              link
              type="primary"
              :icon="ShoppingCart"
              @click="createSalesOrder(row)"
              >转订单</ElButton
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
      <ElForm v-loading="detailLoading" class="quotation-form" label-width="112px" :model="form">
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
        <ElButton
          v-if="hasAuth(Number(form.id || 0) > 0 ? 'update' : 'create')"
          :icon="Plus"
          @click="openProductPicker"
          >添加产品</ElButton
        >
      </div>

      <ElTable class="detail-table" :data="detailItems" height="280" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="spec_en" label="规格" min-width="140" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn label="数量" width="150">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.quantity"
              :min="0.0001"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="单价" width="150">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.unit_price"
              :min="0"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="金额" width="120">
          <template #default="{ row }">
            {{ itemAmount(row) }}
          </template>
        </ElTableColumn>
        <ElTableColumn label="备注" min-width="160">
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
        <ElButton
          v-if="hasAuth(Number(form.id || 0) > 0 ? 'update' : 'create')"
          type="primary"
          :loading="saving"
          @click="saveRow"
          >保存</ElButton
        >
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
        <ElTableColumn prop="unit_price" label="默认单价" width="120" />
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

    <ElDialog v-model="exportRangeVisible" title="全部导出" width="520px" destroy-on-close>
      <ElForm class="action-form" label-width="92px" :model="exportRangeForm">
        <ElFormItem label="起始条" required>
          <ElInputNumber v-model="exportRangeForm.num1" :min="1" :precision="0" />
        </ElFormItem>
        <ElFormItem label="结束条" required>
          <ElInputNumber v-model="exportRangeForm.num2" :min="1" :precision="0" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="exportRangeVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="exportRangeSaving" @click="createExportRange">
          创建导出任务
        </ElButton>
      </template>
    </ElDialog>

    <ElDrawer v-model="exportTaskVisible" title="导出任务" size="760px">
      <ElTable v-loading="exportTaskLoading" :data="exportTaskRows" row-key="id" height="520">
        <ElTableColumn prop="id" label="任务ID" width="90" />
        <ElTableColumn prop="status" label="状态" width="110">
          <template #default="{ row }">
            <ElTag :type="taskStatusType(row.status)">
              {{ taskStatusText(row.status) }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="row_count" label="行数" width="90" />
        <ElTableColumn prop="file_name" label="文件名" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="error_message" label="错误" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="created_at" label="创建时间" width="170" />
        <ElTableColumn label="操作" width="150" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.status === 'SUCCESS'"
              link
              type="primary"
              :loading="downloadExportTaskId === row.id"
              @click="downloadExportTask(row)"
            >
              下载
            </ElButton>
            <ElButton
              v-if="row.status === 'FAILED'"
              link
              type="primary"
              :loading="retryExportTaskId === row.id"
              @click="retryExportTask(row)"
            >
              重试
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="exportTaskPage.page"
          v-model:page-size="exportTaskPage.limit"
          background
          layout="prev, pager, next, total"
          :total="exportTaskTotal"
          @current-change="loadExportTasks"
        />
      </div>
    </ElDrawer>

    <ElDialog
      v-model="batchPrintVisible"
      title="批量打印报价单"
      width="1180px"
      class="batch-print-dialog"
      destroy-on-close
    >
      <div class="print-toolbar">
        <span>{{ printRows.length }} 张报价单</span>
        <ElButton type="primary" :icon="Download" @click="printBatch">打印</ElButton>
      </div>
      <div id="quotation-print-area" class="print-area">
        <section v-for="row in printRows" :key="row.id" class="print-card">
          <div class="print-meta">
            <div v-for="item in printMeta(row)" :key="item.label">
              <span>{{ item.label }}</span>
              <strong>{{ item.value || '-' }}</strong>
            </div>
          </div>
          <ElTable class="print-table" :data="row.items || []" border>
            <ElTableColumn prop="product_no" label="产品编号" min-width="110" />
            <ElTableColumn prop="sku_no" label="产品货号" min-width="110" />
            <ElTableColumn prop="name_en" label="产品名称(英文)" min-width="160" />
            <ElTableColumn prop="unit_code" label="单位" width="80" />
            <ElTableColumn prop="spec_en" label="规格描述(英文)" min-width="140" />
            <ElTableColumn prop="unit_price" label="单价" width="90" />
            <ElTableColumn prop="quantity" label="数量" width="90" />
            <ElTableColumn prop="amount" label="总价" width="100" />
            <ElTableColumn prop="remark" label="备注" min-width="120" />
          </ElTable>
        </section>
      </div>
      <template #footer>
        <ElButton @click="batchPrintVisible = false">关闭</ElButton>
        <ElButton type="primary" :icon="Download" @click="printBatch">打印</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="importVisible" title="导入报价单" width="660px" destroy-on-close>
      <ElForm class="action-form" label-width="112px">
        <ElFormItem label="导入模式">
          <ElRadioGroup v-model="importMode">
            <ElRadioButton label="new_product">自动创建新产品</ElRadioButton>
            <ElRadioButton label="product_no">按产品编号</ElRadioButton>
            <ElRadioButton label="sku_no">按产品货号</ElRadioButton>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem label="导入文件">
          <div class="upload-row">
            <ArtMaterialUpload
              accept=".xls,.csv"
              :auto-upload="false"
              :show-file-list="false"
              :on-change="pickImportFile"
            >
              <ElButton :icon="Upload">选择文件</ElButton>
            </ArtMaterialUpload>
            <span class="file-name">{{ importFile?.name || '未选择文件' }}</span>
          </div>
        </ElFormItem>
        <ElFormItem v-if="importMode === 'new_product'" label="产品图片">
          <div class="import-image-box">
            <div class="upload-row">
              <ArtMaterialUpload
                accept=".jpg,.jpeg,.png,.gif,.webp"
                multiple
                :auto-upload="false"
                :show-file-list="false"
                :on-change="pickImportImages"
              >
                <ElButton :icon="Upload" :loading="imageUploading">上传图片</ElButton>
              </ArtMaterialUpload>
              <span class="file-name">{{ importImages.length }} 张图片</span>
            </div>
            <div v-if="importImages.length > 0" class="import-image-list">
              <ElTag v-for="image in importImages" :key="image.path" effect="plain">
                {{ image.name }}
              </ElTag>
            </div>
          </div>
        </ElFormItem>
      </ElForm>
      <WaimaoImportResult :result="importResult" />
      <template #footer>
        <ElButton @click="importVisible = false">取消</ElButton>
        <ElButton
          :icon="Download"
          :loading="importTemplateDownloading"
          @click="downloadImportTemplate"
        >
          下载模板
        </ElButton>
        <ElButton :loading="importPreviewing" @click="previewImportRows">校验预览</ElButton>
        <ElButton type="primary" :loading="importing" @click="importRows">直接导入</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    CopyDocument,
    Delete,
    Download,
    Edit,
    Plus,
    Refresh,
    Search,
    ShoppingCart,
    Upload
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import type { UploadFile } from 'element-plus'
  import { useRoute, useRouter } from 'vue-router'
  import {
    downloadQuotationExportTask,
    QuotationDetailPayload,
    QuotationDictOption,
    QuotationExportTask,
    QuotationField,
    QuotationImportImage,
    QuotationImportMode,
    QuotationItem,
    QuotationMeta,
    QuotationOption,
    QuotationPrintRow,
    QuotationProductItem,
    QuotationTemplatePayload,
    QuotationTemplateRow,
    fetchCloneQuotation,
    fetchCreateQuotationExportRange,
    fetchDeleteQuotation,
    fetchDownloadQuotationImportTemplate,
    fetchDownloadQuotationTemplate,
    fetchImportQuotations,
    fetchQuotationBatchPrint,
    fetchQuotationExportTasks,
    fetchQuotationCustomers,
    fetchQuotationDetail,
    fetchQuotationList,
    fetchQuotationMeta,
    fetchQuotationProducts,
    fetchQuotationTemplates,
    fetchPreviewImportQuotations,
    fetchSaveQuotation,
    fetchUploadQuotationImportImages,
    retryQuotationExportTask
  } from '@/api/waimao/quotation'
  import type { WaimaoImportResult as WaimaoImportResultPayload } from '@/api/waimao/import'
  import { hasImportFailures, importResultMessage } from '@/api/waimao/import'
  import WaimaoImportResult from '@/components/waimao/WaimaoImportResult.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoQuotationOrders' })

  type QuotationForm = Record<string, string | number | undefined> & {
    id?: number
    customer_id?: number
  }

  const page = reactive({ page: 1, limit: 15 })
  const productPage = reactive({ page: 1, limit: 10 })
  const exportTaskPage = reactive({ page: 1, limit: 10 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<QuotationForm>({})
  const rows = ref<QuotationItem[]>([])
  const selectedRows = ref<QuotationItem[]>([])
  const detailItems = ref<QuotationProductItem[]>([])
  const customerOptions = ref<QuotationOption[]>([])
  const productRows = ref<QuotationProductItem[]>([])
  const exportTaskRows = ref<QuotationExportTask[]>([])
  const printRows = ref<QuotationPrintRow[]>([])
  const importImages = ref<QuotationImportImage[]>([])
  const templatePayload = ref<QuotationTemplatePayload | null>(null)
  const total = ref(0)
  const productTotal = ref(0)
  const exportTaskTotal = ref(0)
  const productKeyword = ref('')
  const templateOrderId = ref(0)
  const importMode = ref<QuotationImportMode>('new_product')
  const importFile = ref<File | null>(null)
  const importImageMap = ref<Record<string, string>>({})
  const importResult = ref<WaimaoImportResultPayload | null>(null)
  const meta = ref<QuotationMeta | null>(null)
  const detailPayload = ref<QuotationDetailPayload | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const templateLoading = ref(false)
  const saving = ref(false)
  const exportRangeSaving = ref(false)
  const exportTaskLoading = ref(false)
  const batchPrintLoading = ref(false)
  const importPreviewing = ref(false)
  const importing = ref(false)
  const importTemplateDownloading = ref(false)
  const imageUploading = ref(false)
  const customerLoading = ref(false)
  const productLoading = ref(false)
  const cloningId = ref(0)
  const downloadingTemplateId = ref(0)
  const retryExportTaskId = ref(0)
  const downloadExportTaskId = ref(0)
  const dialogVisible = ref(false)
  const productPickerVisible = ref(false)
  const templateVisible = ref(false)
  const exportRangeVisible = ref(false)
  const exportTaskVisible = ref(false)
  const batchPrintVisible = ref(false)
  const importVisible = ref(false)
  const exportRangeForm = reactive({
    num1: 1,
    num2: 1
  })

  const route = useRoute()
  const router = useRouter()
  const { hasAuth } = useAuth()
  const pageTitle = computed(() => meta.value?.title || '报价单')
  const dialogTitle = computed(
    () => detailPayload.value?.title || `${Number(form.id || 0) > 0 ? '编辑' : '新增'}报价单`
  )
  const templateRows = computed(() =>
    (templatePayload.value?.sections || []).flatMap((section) => section.rows || [])
  )

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      folder_path: 130,
      quotation_no: 150,
      customer_name: 190,
      product_summary: 130,
      trade_term_code: 120,
      valid_until: 130,
      currency_code: 100,
      final_amount: 120,
      status_text: 100,
      created_by: 120,
      created_at: 170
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
    detailItems.value = []
    detailPayload.value = null
    customerOptions.value = []
  }

  const formatCell = (row: QuotationItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const optionText = (value: string | number | undefined) => String(value ?? '')

  const fieldOptions = (field: QuotationField) => {
    const optionKey = field.optionKey || ''
    const rawOptions = optionKey
      ? detailPayload.value?.options?.[optionKey] || []
      : field.options || []
    return rawOptions.map((option: QuotationDictOption | QuotationOption) => {
      const value = 'item_value' in option ? option.item_value : option.value
      const label = 'item_label' in option ? option.item_label : option.label
      return {
        value: optionText(value),
        label: optionText(label || value)
      }
    })
  }

  const applyDetailPayload = (payload: QuotationDetailPayload) => {
    detailPayload.value = payload
    const defaults = payload.defaults || {}
    form.id = Number(defaults.id || 0)
    form.customer_id = Number(defaults.customer_id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      if (field.key === 'customer_id') {
        return
      }
      form[field.key] = defaultFieldValue(field, defaults[field.key] as string | number | undefined)
    })
    detailItems.value = Array.isArray(defaults.items) ? defaults.items.map(normalizeItem) : []
    const customerName = optionText(defaults.customer_name)
    if (form.customer_id && customerName) {
      customerOptions.value = [{ value: form.customer_id, label: customerName }]
    }
  }

  const defaultFieldValue = (field: QuotationField, value: string | number | undefined) => {
    if (field.type === 'number') {
      if (field.key === 'exchange_rate' && (value === undefined || value === '')) {
        return 1
      }
      return Number(value || 0)
    }
    return optionText(value)
  }

  const normalizeItem = (item: QuotationProductItem): QuotationProductItem => {
    const productId = Number(item.product_id || item.id || 0)
    const quantity = Number(item.quantity || 1)
    const unitPrice = Number(item.unit_price || 0)
    return {
      ...item,
      product_id: productId,
      quantity: Number.isFinite(quantity) && quantity > 0 ? quantity : 1,
      unit_price: Number.isFinite(unitPrice) ? unitPrice : 0,
      remark: optionText(item.remark)
    }
  }

  const itemAmount = (row: QuotationProductItem) => {
    const amount = Number(row.quantity || 0) * Number(row.unit_price || 0)
    return amount.toFixed(2)
  }

  const printMeta = (row: QuotationPrintRow) =>
    [
      ['报价单编号', row.quotation_no],
      ['客户名称', row.customer_name],
      ['价格条款', row.trade_term_code],
      ['有效日期', row.valid_until],
      ['币种', row.currency_code],
      ['汇率', row.exchange_rate],
      ['收汇方式', row.receipt_method_code],
      ['装运港口', row.loading_port_code],
      ['目的港口', row.destination_port_code],
      ['明细总金额', row.total_amount],
      ['总金额', row.final_amount],
      ['备注', row.remark]
    ].map(([label, value]) => ({
      label: String(label),
      value: optionText(value as string | number | undefined)
    }))

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchQuotationMeta()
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
      const result = await fetchQuotationList({ ...page, ...filters })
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

  const cloneSelected = () => {
    const row = selectedRows.value[0]
    if (row) {
      cloneRow(row)
    }
  }

  const deleteSelected = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      return
    }
    try {
      await ElMessageBox.confirm(`确认删除选中的 ${ids.length} 个报价单？`, '删除确认', {
        type: 'warning'
      })
    } catch {
      return
    }
    await fetchDeleteQuotation(ids.join(','))
    ElMessage.success('报价单已删除')
    loadRows()
  }

  const openForm = async (row?: QuotationItem) => {
    resetForm()
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchQuotationDetail(Number(row?.id || 0), 0)
      applyDetailPayload(result.payload)
      if (!row?.id) {
        await searchCustomers('')
      }
    } finally {
      detailLoading.value = false
    }
  }

  const searchCustomers = async (keyword: string) => {
    customerLoading.value = true
    try {
      const result = await fetchQuotationCustomers(keyword)
      customerOptions.value = result.items
    } finally {
      customerLoading.value = false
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
      const result = await fetchQuotationProducts({
        ...productPage,
        keyword: productKeyword.value
      })
      productRows.value = result.records.map(normalizeItem)
      productTotal.value = result.total
    } finally {
      productLoading.value = false
    }
  }

  const addProduct = (row: QuotationProductItem) => {
    const productId = Number(row.product_id || 0)
    if (!productId) {
      return
    }
    const existing = detailItems.value.find((item) => Number(item.product_id) === productId)
    if (existing) {
      existing.quantity = Number(existing.quantity || 0) + 1
      ElMessage.success('已增加产品数量')
      return
    }
    detailItems.value.push(normalizeItem(row))
    ElMessage.success('产品已加入报价明细')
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
      await fetchSaveQuotation({
        ...form,
        items: detailItems.value.map((item) => ({
          product_id: Number(item.product_id || 0),
          quantity: optionText(item.quantity || 1),
          unit_price: optionText(item.unit_price || 0),
          remark: optionText(item.remark)
        }))
      })
      ElMessage.success('报价单已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个报价单？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteQuotation(String(id))
    ElMessage.success('报价单已删除')
    loadRows()
  }

  const cloneRow = async (row: QuotationItem) => {
    try {
      await ElMessageBox.confirm(`确认返单「${row.quotation_no || row.id}」？`, '返单确认', {
        type: 'info'
      })
    } catch {
      return
    }

    cloningId.value = row.id
    try {
      await fetchCloneQuotation(row.id)
      ElMessage.success('返单成功')
      loadRows()
    } finally {
      cloningId.value = 0
    }
  }

  const createSalesOrder = (row: QuotationItem) => {
    router.push({
      path: '/waimao/order/sales',
      query: { quotationId: String(row.id) }
    })
  }

  const openImport = () => {
    importMode.value = 'new_product'
    importFile.value = null
    importImages.value = []
    importImageMap.value = {}
    importResult.value = null
    importVisible.value = true
  }

  const pickImportFile = (uploadFile: UploadFile) => {
    importFile.value = uploadFile.raw || null
  }

  const pickImportImages = async (uploadFile: UploadFile) => {
    const rawFile = uploadFile.raw
    if (!rawFile) {
      return
    }

    imageUploading.value = true
    try {
      const result = await fetchUploadQuotationImportImages([rawFile])
      importImageMap.value = {
        ...importImageMap.value,
        ...result.image_map
      }
      importImages.value = [...importImages.value, ...(result.uploaded || [])]
      ElMessage.success('图片已上传')
    } finally {
      imageUploading.value = false
    }
  }

  const downloadImportTemplate = async () => {
    importTemplateDownloading.value = true
    try {
      const result = await fetchDownloadQuotationImportTemplate(importMode.value)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导入模板已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '导入模板下载失败')
    } finally {
      importTemplateDownloading.value = false
    }
  }

  const importImagePayload = () => (importMode.value === 'new_product' ? importImageMap.value : {})

  const previewImportRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 xls/csv 文件')
      return
    }

    importPreviewing.value = true
    try {
      const result = await fetchPreviewImportQuotations(
        importFile.value,
        importMode.value,
        importImagePayload()
      )
      importResult.value = result
      const message = importResultMessage(result, '导入预览完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
      }
    } finally {
      importPreviewing.value = false
    }
  }

  const importRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 xls/csv 文件')
      return
    }

    importing.value = true
    try {
      const result = await fetchImportQuotations(
        importFile.value,
        importMode.value,
        importImagePayload()
      )
      importResult.value = result
      const message = importResultMessage(result, '报价单导入完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
        importVisible.value = false
      }
      await loadRows()
    } finally {
      importing.value = false
    }
  }

  const openBatchPrint = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      ElMessage.warning('请先选择报价单')
      return
    }

    batchPrintLoading.value = true
    try {
      const result = await fetchQuotationBatchPrint(ids)
      printRows.value = result.rows
      batchPrintVisible.value = true
    } finally {
      batchPrintLoading.value = false
    }
  }

  const printBatch = () => {
    window.print()
  }

  const openTemplateExport = async (row: QuotationItem) => {
    templateOrderId.value = Number(row.id || 0)
    if (!templateOrderId.value) {
      return
    }

    templateVisible.value = true
    templatePayload.value = null
    templateLoading.value = true
    try {
      templatePayload.value = await fetchQuotationTemplates(templateOrderId.value)
    } catch (error) {
      templateVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '模板列表加载失败')
    } finally {
      templateLoading.value = false
    }
  }

  const downloadTemplate = async (row: QuotationTemplateRow) => {
    const templateId = Number(row.template_id || 0)
    if (!templateOrderId.value || !templateId) {
      return
    }

    downloadingTemplateId.value = templateId
    try {
      const result = await fetchDownloadQuotationTemplate(templateOrderId.value, templateId)
      saveBlobFile(result.blob, result.filename)
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '报价单模板导出失败')
    } finally {
      downloadingTemplateId.value = 0
    }
  }

  const openExportRange = () => {
    const end = Math.min(Math.max(total.value || 1, 1), 200)
    exportRangeForm.num1 = 1
    exportRangeForm.num2 = end
    exportRangeVisible.value = true
  }

  const createExportRange = async () => {
    const start = Number(exportRangeForm.num1 || 0)
    const end = Number(exportRangeForm.num2 || 0)
    if (!Number.isInteger(start) || start <= 0) {
      ElMessage.warning('起始条必须为正整数')
      return
    }
    if (!Number.isInteger(end) || end <= 0) {
      ElMessage.warning('结束条必须为正整数')
      return
    }
    if (end < start) {
      ElMessage.warning('结束条不能小于起始条')
      return
    }
    if (end - start + 1 > 200) {
      ElMessage.warning('一次最多导出 200 条，请分批导出')
      return
    }

    exportRangeSaving.value = true
    try {
      const task = await fetchCreateQuotationExportRange({
        ...filters,
        num1: start,
        num2: end
      })
      ElMessage.success(task.id ? `导出任务已创建：#${task.id}` : '导出任务已创建')
      exportRangeVisible.value = false
      openExportTaskDrawer()
    } finally {
      exportRangeSaving.value = false
    }
  }

  const openExportTaskDrawer = () => {
    exportTaskVisible.value = true
    exportTaskPage.page = 1
    loadExportTasks()
  }

  const loadExportTasks = async () => {
    exportTaskLoading.value = true
    try {
      const result = await fetchQuotationExportTasks({ ...exportTaskPage })
      exportTaskRows.value = result.records
      exportTaskTotal.value = result.total
    } finally {
      exportTaskLoading.value = false
    }
  }

  const retryExportTask = async (row: QuotationExportTask) => {
    retryExportTaskId.value = row.id
    try {
      await retryQuotationExportTask(row.id)
      ElMessage.success('导出任务已重新提交')
      await loadExportTasks()
    } finally {
      retryExportTaskId.value = 0
    }
  }

  const downloadExportTask = async (row: QuotationExportTask) => {
    downloadExportTaskId.value = row.id
    try {
      const result = await downloadQuotationExportTask(row.id)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导出文件已生成')
    } finally {
      downloadExportTaskId.value = 0
    }
  }

  const taskStatusText = (status?: string) => {
    const statusMap: Record<string, string> = {
      PENDING: '等待中',
      RUNNING: '执行中',
      SUCCESS: '已完成',
      FAILED: '失败'
    }
    return statusMap[String(status || '')] || String(status || '-')
  }

  const taskStatusType = (status?: string) => {
    const typeMap: Record<string, 'success' | 'warning' | 'danger' | 'info'> = {
      PENDING: 'info',
      RUNNING: 'warning',
      SUCCESS: 'success',
      FAILED: 'danger'
    }
    return typeMap[String(status || '')] || 'info'
  }

  const openPendingCustomerForm = async () => {
    const customerId = Number(route.query.customerId || 0)
    if (String(route.query.create || '') !== '1' || customerId <= 0) {
      return
    }

    await openForm()
    form.customer_id = customerId
    customerOptions.value = [
      { value: customerId, label: String(route.query.customerName || customerId) }
    ]
  }

  const openPendingEditForm = async () => {
    const id = Number(route.query.editId || 0)
    if (id > 0) {
      await openForm({ id } as QuotationItem)
    }
  }

  onMounted(async () => {
    await loadPage()
    await openPendingEditForm()
    await openPendingCustomerForm()
  })
</script>

<style lang="scss" scoped>
  .waimao-quotation-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .page-head,
  .detail-head {
    display: flex;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
  }

  .page-head h1,
  .detail-head h2 {
    margin: 0;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .page-head h1 {
    font-size: 20px;
  }

  .detail-head h2 {
    font-size: 16px;
  }

  .page-head p,
  .detail-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .head-actions,
  .picker-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    justify-content: flex-end;
  }

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .quotation-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .quotation-form :deep(.el-form-item:nth-last-child(-n + 2)) {
    grid-column: 1 / -1;
  }

  .detail-head {
    padding-top: 10px;
    border-top: 1px solid var(--art-border-color);
  }

  .detail-table {
    margin-bottom: 4px;
  }

  .action-form {
    padding-top: 8px;
  }

  .upload-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
  }

  .file-name {
    max-width: 360px;
    overflow: hidden;
    font-size: 13px;
    color: var(--art-gray-600);
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .import-image-box {
    width: 100%;
  }

  .import-image-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
  }

  .print-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 14px;
    color: var(--art-gray-600);
  }

  .print-area {
    max-height: 64vh;
    overflow: auto;
  }

  .print-card {
    padding: 18px;
    margin-bottom: 16px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
    break-inside: avoid;
  }

  .print-meta {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px 16px;
    margin-bottom: 16px;
  }

  .print-meta span {
    display: block;
    margin-bottom: 4px;
    font-size: 12px;
    color: var(--art-gray-500);
  }

  .print-meta strong {
    display: block;
    min-height: 20px;
    font-size: 14px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    word-break: break-word;
  }

  .print-table {
    width: 100%;
  }

  .picker-toolbar {
    margin-bottom: 12px;
  }

  .picker-toolbar .el-input {
    width: 360px;
  }

  @media (width <= 768px) {
    .page-head,
    .detail-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .head-actions,
    .picker-toolbar {
      justify-content: flex-start;
      width: 100%;
    }

    .picker-toolbar .el-input {
      width: 100%;
    }

    .quotation-form {
      grid-template-columns: 1fr;
    }

    .quotation-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }

    .print-meta {
      grid-template-columns: 1fr;
    }
  }

  @media print {
    :global(body *) {
      visibility: hidden;
    }

    :global(#quotation-print-area),
    :global(#quotation-print-area *) {
      visibility: visible;
    }

    :global(#quotation-print-area) {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      max-height: none;
      overflow: visible;
      background: #fff;
    }

    .print-toolbar,
    :global(.el-dialog__header),
    :global(.el-dialog__footer) {
      display: none !important;
    }

    .print-card {
      border-color: #cbd5e1;
      box-shadow: none;
      page-break-inside: avoid;
    }
  }
</style>
