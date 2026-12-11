<template>
  <section class="waimao-supplier-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('import') || hasAuth('update') || hasAuth('main_column_config')"
            :icon="Upload"
            :disabled="!meta"
            @click="openImport('supplier')"
            >导入供应商</ElButton
          >
          <ElButton
            v-if="hasAuth('import') || hasAuth('update') || hasAuth('main_column_config')"
            :icon="Upload"
            :disabled="!meta"
            @click="openImport('summary')"
            >导入汇总</ElButton
          >
          <ElButton
            v-if="hasAuth('main_column_config') || hasAuth('update')"
            :icon="Setting"
            :disabled="!meta"
            @click="openFieldConfig"
            >字段配置</ElButton
          >
          <ElButton :icon="Tickets" :disabled="!meta" @click="openGlobalSummary">产品汇总</ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exporting"
            @click="exportCurrentRows"
            >导出当前页</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingSelected"
            :disabled="selectedRows.length === 0"
            @click="exportSelectedRows"
            >导出选中</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingAll"
            @click="exportAllRows"
            >导出全部</ElButton
          >
          <ElButton
            v-if="hasAuth('update')"
            :icon="Edit"
            :disabled="selectedRows.length === 0"
            @click="openBulkType"
            >批量类型</ElButton
          >
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
          <ElTooltip content="刷新">
            <ElButton
              circle
              :icon="Refresh"
              :disabled="!meta"
              aria-label="刷新"
              @click="loadRows"
            />
          </ElTooltip>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            filterable
            placeholder="Select"
            @change="reload"
          >
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            placeholder="Input"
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
        row-key="id"
        height="560"
        @selection-change="selectRows"
      >
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column)"
          show-overflow-tooltip
        >
          <template #default="{ row }">{{ formatCell(row, column.key) }}</template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="210" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openForm(row)"
              >编辑</ElButton
            >
            <ElButton link type="primary" :icon="Tickets" @click="openSummary(row)">汇总</ElButton>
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

    <ElDialog v-model="dialogVisible" :title="form.id ? '编辑供应商' : '新增供应商'" width="820px">
      <ElForm v-loading="detailLoading" class="supplier-form" label-width="118px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect v-if="field.type === 'select'" v-model="form[field.key]" filterable clearable>
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="3"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>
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

    <ElDialog
      v-model="summaryVisible"
      :title="summarySupplierId > 0 ? `${summarySupplierName}产品汇总` : '供应商产品汇总'"
      width="92vw"
    >
      <ElForm class="summary-filters" :inline="true" :model="summaryFilters">
        <ElFormItem v-if="summarySupplierId === 0" label="供应商">
          <ElInput
            v-model="summaryFilters.supplier_info"
            clearable
            placeholder="供应商编号、名称、联系人或电话"
            :prefix-icon="Search"
            @keyup.enter="reloadSummary"
          />
        </ElFormItem>
        <ElFormItem label="产品">
          <ElInput
            v-model="summaryFilters.product_info"
            clearable
            placeholder="产品编号、货号或名称"
            :prefix-icon="Search"
            @keyup.enter="reloadSummary"
          />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput
            v-model="summaryFilters.remark"
            clearable
            placeholder="产品备注"
            :prefix-icon="Search"
            @keyup.enter="reloadSummary"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" @click="reloadSummary">查询</ElButton>
          <ElButton :icon="Refresh" @click="resetSummary">重置</ElButton>
          <ElButton
            v-if="hasAuth('import') || hasAuth('update')"
            :icon="Upload"
            @click="openImport('summary')"
            >批量导入添加</ElButton
          >
          <ElButton
            v-if="summarySupplierId > 0 && hasAuth('update')"
            :icon="Plus"
            @click="openProductPicker"
            >选择产品</ElButton
          >
          <ElButton
            v-if="summarySupplierId > 0 && hasAuth('update')"
            :icon="Plus"
            @click="openProductCreatePage"
            >创建新产品</ElButton
          >
          <ElButton
            :icon="Download"
            :loading="summaryExporting"
            v-if="hasAuth('export')"
            @click="exportSummaryForCurrentSupplier"
            >导出</ElButton
          >
        </ElFormItem>
      </ElForm>
      <ElTable v-loading="summaryLoading" :data="summaryRows" height="430">
        <ElTableColumn
          prop="supplier_no"
          label="供应商编号"
          min-width="130"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="supplier_name"
          label="供应商名称"
          min-width="180"
          show-overflow-tooltip
        />
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn label="产品图片" width="92">
          <template #default="{ row }">
            <ElImage
              v-if="summaryImageUrl(row)"
              :src="summaryImageUrl(row)"
              fit="cover"
              class="product-thumb"
            />
            <span v-else>-</span>
          </template>
        </ElTableColumn>
        <ElTableColumn
          prop="supplier_sku"
          label="供应商货号"
          min-width="130"
          show-overflow-tooltip
        />
        <ElTableColumn prop="purchase_price" label="采购价" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="tax_rate" label="税率" min-width="90" show-overflow-tooltip />
        <ElTableColumn
          prop="min_order_qty"
          label="最小起订量"
          min-width="110"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="is_default_text"
          label="是否默认"
          min-width="100"
          show-overflow-tooltip
        />
        <ElTableColumn prop="rel_remark" label="关系备注" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="产品货号" min-width="120" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品中文名" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="name_en" label="产品英文名" min-width="180" show-overflow-tooltip />
        <ElTableColumn
          prop="category_name"
          label="产品类型"
          min-width="130"
          show-overflow-tooltip
        />
        <ElTableColumn prop="unit_name" label="单位" min-width="90" show-overflow-tooltip />
        <ElTableColumn prop="spec_en" label="英文规格" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="hs_code" label="海关编码" min-width="130" show-overflow-tooltip />
        <ElTableColumn
          prop="guide_purchase_price"
          label="采购指导价"
          min-width="120"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="guide_sales_price"
          label="销售指导价"
          min-width="120"
          show-overflow-tooltip
        />
        <ElTableColumn prop="attr1" label="属性1" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="package_unit" label="包装单位" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="inner_qty" label="内装数量" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="volume_m3" label="体积" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="gross_weight" label="毛重" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="net_weight" label="净重" min-width="100" show-overflow-tooltip />
        <ElTableColumn prop="contact_name" label="联系人" min-width="110" show-overflow-tooltip />
        <ElTableColumn prop="phone" label="电话" min-width="130" show-overflow-tooltip />
        <ElTableColumn
          prop="updated_by_name"
          label="更新人"
          min-width="110"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="updated_at_display"
          label="更新时间"
          min-width="165"
          show-overflow-tooltip
        />
        <ElTableColumn v-if="summarySupplierId > 0" label="操作" width="140" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openRelationForm(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              @click="deleteRelation(row.id)"
              >删除</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="summaryPage.page"
          v-model:page-size="summaryPage.limit"
          background
          layout="prev, pager, next, total"
          :total="summaryTotal"
          @current-change="loadSummary"
        />
      </div>
    </ElDialog>

    <ElDialog v-model="importVisible" :title="importDialogTitle" width="520px">
      <ElForm label-width="92px">
        <ElFormItem label="CSV 文件">
          <div class="upload-row">
            <ArtMaterialUpload
              accept=".csv"
              :auto-upload="false"
              :show-file-list="false"
              :on-change="pickImportFile"
            >
              <ElButton :icon="Upload">选择文件</ElButton>
            </ArtMaterialUpload>
            <span class="file-name">{{ importFile?.name || '未选择文件' }}</span>
          </div>
        </ElFormItem>
      </ElForm>
      <WaimaoImportResult :result="importResult" />
      <p v-if="supplierImportMessage" class="import-message">{{ supplierImportMessage }}</p>
      <template #footer>
        <ElButton @click="importVisible = false">取消</ElButton>
        <ElButton :icon="Download" :loading="templateDownloading" @click="downloadImportTemplate"
          >下载模板</ElButton
        >
        <ElButton :loading="previewing" :disabled="importing" @click="previewImportRows"
          >校验预览</ElButton
        >
        <ElButton type="primary" :loading="importing" :disabled="previewing" @click="importRows"
          >直接导入</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="bulkTypeVisible" title="批量修改供应商类型" width="460px">
      <ElForm label-width="110px" :model="bulkTypeForm">
        <ElFormItem label="供应商类型" required>
          <ElSelect
            v-model="bulkTypeForm.type_code"
            filterable
            clearable
            placeholder="请选择供应商类型"
          >
            <ElOption
              v-for="option in typeOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="bulkTypeVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="bulkSaving" @click="saveBulkType">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="relationVisible"
      :title="`${relationForm.id ? '编辑' : '新增'}产品关系`"
      width="620px"
    >
      <ElForm class="relation-form" label-width="112px" :model="relationForm">
        <ElFormItem label="产品编号">
          <ElInput
            v-model="relationForm.product_no"
            :disabled="Boolean(relationForm.id)"
            placeholder="产品编号或货号"
          />
        </ElFormItem>
        <ElFormItem label="产品货号">
          <ElInput
            v-model="relationForm.sku_no"
            :disabled="Boolean(relationForm.id)"
            placeholder="产品货号"
          />
        </ElFormItem>
        <ElFormItem label="供应商货号">
          <ElInput v-model="relationForm.supplier_sku" />
        </ElFormItem>
        <ElFormItem label="采购价">
          <ElInputNumber v-model="relationForm.purchase_price" :min="0" controls-position="right" />
        </ElFormItem>
        <ElFormItem label="税率">
          <ElInputNumber
            v-model="relationForm.tax_rate"
            :min="0"
            :max="100"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="最小起订量">
          <ElInputNumber v-model="relationForm.min_order_qty" :min="0" controls-position="right" />
        </ElFormItem>
        <ElFormItem label="是否默认">
          <ElRadioGroup v-model="relationForm.is_default">
            <ElRadio :value="1">是</ElRadio>
            <ElRadio :value="0">否</ElRadio>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="relationForm.remark" type="textarea" :rows="3" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="relationVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="relationSaving" @click="saveRelation">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="productPickerVisible" title="选择产品" width="980px">
      <ElForm :inline="true" :model="productPickerFilters">
        <ElFormItem label="编号/货号">
          <ElInput
            v-model="productPickerFilters.keyword"
            clearable
            placeholder="产品编号或货号"
            @keyup.enter="reloadProductPicker"
          />
        </ElFormItem>
        <ElFormItem label="产品名称">
          <ElInput
            v-model="productPickerFilters.name_zh"
            clearable
            placeholder="中文名称"
            @keyup.enter="reloadProductPicker"
          />
        </ElFormItem>
        <ElFormItem label="英文规格">
          <ElInput
            v-model="productPickerFilters.spec_en"
            clearable
            placeholder="英文规格"
            @keyup.enter="reloadProductPicker"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" @click="reloadProductPicker">查询</ElButton>
          <ElButton :icon="Refresh" @click="resetProductPicker">重置</ElButton>
        </ElFormItem>
      </ElForm>
      <ElTable
        v-loading="productPickerLoading"
        :data="productPickerRows"
        height="420"
        @selection-change="selectProducts"
      >
        <ElTableColumn type="selection" width="48" :selectable="canSelectProduct" />
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="产品货号" min-width="120" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="中文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="name_en" label="英文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="spec_en" label="英文规格" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="attr1" label="属性1" min-width="100" show-overflow-tooltip />
        <ElTableColumn label="状态" width="90">
          <template #default="{ row }">
            <ElTag v-if="isProductRelated(row)" type="info">已关联</ElTag>
            <ElTag v-else type="success">可选择</ElTag>
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="productPickerPage.page"
          v-model:page-size="productPickerPage.limit"
          background
          layout="prev, pager, next, total"
          :total="productPickerTotal"
          @current-change="loadProductPicker"
        />
      </div>
      <template #footer>
        <ElButton @click="productPickerVisible = false">取消</ElButton>
        <ElButton
          type="primary"
          :loading="productLinking"
          :disabled="selectedProducts.length === 0"
          @click="linkSelectedProducts"
          >添加选中产品</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="fieldConfigVisible" title="供应商字段配置" width="1040px">
      <ElTable v-loading="fieldConfigLoading" :data="fieldConfigs" height="560" row-key="id">
        <ElTableColumn prop="field_type" label="类型" width="120" />
        <ElTableColumn label="字段名称" min-width="180">
          <template #default="{ row }">
            <ElInput v-model="row.field_label_zh" :disabled="row.label_editable !== 1" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="宽度" width="130">
          <template #default="{ row }">
            <ElInputNumber v-model="row.width" :min="60" :step="10" controls-position="right" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="启用" width="90">
          <template #default="{ row }">
            <ElSwitch v-model="row.enabled" :active-value="1" :inactive-value="0" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="列表" width="90">
          <template #default="{ row }">
            <ElSwitch v-model="row.list_visible" :active-value="1" :inactive-value="0" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="搜索" width="90">
          <template #default="{ row }">
            <ElSwitch v-model="row.search_visible" :active-value="1" :inactive-value="0" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="排序" width="120">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Top" @click="moveFieldConfig(row, 'up')" />
            <ElButton link type="primary" :icon="Bottom" @click="moveFieldConfig(row, 'down')" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <ElButton
              link
              type="primary"
              :loading="fieldConfigSavingId === row.id"
              @click="saveFieldConfig(row)"
              >保存</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer>
        <ElButton @click="fieldConfigVisible = false">关闭</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    Bottom,
    Delete,
    Download,
    Edit,
    Plus,
    Refresh,
    Search,
    Setting,
    Tickets,
    Top,
    Upload
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import type { UploadFile } from 'element-plus'
  import { fetchProductList } from '@/api/waimao/product'
  import type { ProductItem } from '@/api/waimao/product'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    SupplierField,
    SupplierFieldConfig,
    SupplierItem,
    SupplierMeta,
    SupplierPayload,
    SupplierSummaryItem,
    fetchBulkUpdateSupplierType,
    fetchDeleteSupplier,
    fetchDeleteSupplierSummaryRelation,
    fetchExportAllSuppliers,
    fetchExportCurrentSuppliers,
    fetchExportSelectedSuppliers,
    fetchExportSupplierSummary,
    fetchImportSuppliers,
    fetchImportSupplierSummary,
    fetchMoveSupplierFieldConfig,
    fetchPreviewImportSuppliers,
    fetchPreviewImportSupplierSummary,
    fetchSaveSupplier,
    fetchSaveSupplierFieldConfig,
    fetchSaveSupplierSummaryRelation,
    fetchSupplierDetail,
    fetchSupplierFieldConfigs,
    fetchSupplierImportTemplate,
    fetchSupplierList,
    fetchSupplierMeta,
    fetchSupplierSummary,
    fetchSupplierSummaryImportTemplate
  } from '@/api/waimao/supplier'
  import type { WaimaoImportResult as WaimaoImportResultPayload } from '@/api/waimao/import'
  import { hasImportFailures, importResultMessage } from '@/api/waimao/import'
  import WaimaoImportResult from '@/components/waimao/WaimaoImportResult.vue'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoProductSupplier' })

  type SupplierImportTarget = 'supplier' | 'summary'

  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const summaryPage = reactive({ page: 1, limit: 15 })
  const productPickerPage = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const summaryFilters = reactive({ supplier_info: '', product_info: '', remark: '' })
  const productPickerFilters = reactive({ keyword: '', name_zh: '', spec_en: '' })
  const form = reactive<SupplierPayload>({})
  const bulkTypeForm = reactive({ type_code: '' })
  const relationForm = reactive({
    id: 0,
    supplier_id: 0,
    product_id: 0,
    product_no: '',
    sku_no: '',
    supplier_sku: '',
    purchase_price: 0,
    tax_rate: 0,
    min_order_qty: 0,
    is_default: 0,
    remark: ''
  })
  const rows = ref<SupplierItem[]>([])
  const selectedRows = ref<SupplierItem[]>([])
  const summaryRows = ref<SupplierSummaryItem[]>([])
  const productPickerRows = ref<ProductItem[]>([])
  const selectedProducts = ref<ProductItem[]>([])
  const fieldConfigs = ref<SupplierFieldConfig[]>([])
  const importFile = ref<File | null>(null)
  const importResult = ref<WaimaoImportResultPayload | null>(null)
  const importTarget = ref<SupplierImportTarget>('summary')
  const supplierImportMessage = ref('')
  const total = ref(0)
  const summaryTotal = ref(0)
  const productPickerTotal = ref(0)
  const meta = ref<SupplierMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const summaryLoading = ref(false)
  const saving = ref(false)
  const exporting = ref(false)
  const exportingSelected = ref(false)
  const exportingAll = ref(false)
  const summaryExporting = ref(false)
  const importing = ref(false)
  const previewing = ref(false)
  const templateDownloading = ref(false)
  const bulkSaving = ref(false)
  const relationSaving = ref(false)
  const productPickerLoading = ref(false)
  const productLinking = ref(false)
  const fieldConfigLoading = ref(false)
  const fieldConfigSavingId = ref(0)
  const dialogVisible = ref(false)
  const importVisible = ref(false)
  const bulkTypeVisible = ref(false)
  const relationVisible = ref(false)
  const productPickerVisible = ref(false)
  const summaryVisible = ref(false)
  const fieldConfigVisible = ref(false)
  const summarySupplierId = ref(0)
  const summarySupplierName = ref('')

  const pageTitle = computed(() => meta.value?.title || '供应商管理')
  const importDialogTitle = computed(() =>
    importTarget.value === 'supplier' ? '导入供应商' : '导入供应商产品汇总'
  )
  const typeOptions = computed(
    () => meta.value?.formFields.find((field) => field.key === 'type_code')?.options || []
  )
  const relatedProductIds = computed(
    () => new Set(summaryRows.value.map((row) => Number(row.product_id || 0)))
  )

  const columnWidth = (column: SupplierField) => {
    if (column.width) {
      return column.width
    }
    const key = column.key
    const widths: Record<string, number> = {
      supplier_no: 130,
      name: 200,
      type_name: 140,
      contact_name: 120,
      phone: 150,
      address: 220,
      bank_name: 180,
      bank_account: 180,
      taxpayer_no: 170,
      product_info: 120,
      updated_at_display: 170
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
    const defaults = meta.value?.formDefaults || {}
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, defaults[field.key])
          : String(defaults[field.key] || '')
    })
  }

  const fillForm = (detail: SupplierPayload) => {
    resetForm()
    form.id = Number(detail.id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, detail[field.key])
          : String(detail[field.key] || '')
    })
  }

  const optionValue = (field: SupplierField, value: string | number | undefined) => {
    const text = String(value ?? '')
    const option = (field.options || []).find(
      (item) => String(item.value) === text || item.label === text
    )
    return option ? String(option.value) : text
  }

  const formatCell = (row: SupplierItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const summaryImageUrl = (row: SupplierSummaryItem) => {
    const path = String(row.pic || '').trim()
    if (
      !path ||
      path === '/' ||
      /^https?:\/\/[^/]+\/?$/i.test(path) ||
      /^https?:\/\/wmerp\.dayou9\.com\//i.test(path)
    ) {
      return ''
    }
    if (path.startsWith('data:') || path.startsWith('http://') || path.startsWith('https://')) {
      return path
    }
    const baseUrl = String(import.meta.env.VITE_API_URL || '').replace(/\/$/, '')
    return `${baseUrl}${path.startsWith('/') ? path : `/${path}`}`
  }

  const selectRows = (selection: SupplierItem[]) => {
    selectedRows.value = selection
  }

  const selectedIds = () =>
    selectedRows.value
      .map((row) => Number(row.id || 0))
      .filter((id) => id > 0)
      .join(',')

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchSupplierMeta()
      resetFilters()
      resetForm()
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
      const result = await fetchSupplierList({ ...page, ...filters })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const loadSummary = async () => {
    summaryLoading.value = true
    try {
      const result = await fetchSupplierSummary({
        ...summaryPage,
        ...summaryFilters,
        supplier_id: summarySupplierId.value
      })
      summaryRows.value = result.records
      summaryTotal.value = result.total
    } finally {
      summaryLoading.value = false
    }
  }

  const loadProductPicker = async () => {
    productPickerLoading.value = true
    try {
      const result = await fetchProductList({
        ...productPickerPage,
        ...productPickerFilters
      })
      productPickerRows.value = result.records
      productPickerTotal.value = result.total
      selectedProducts.value = []
    } finally {
      productPickerLoading.value = false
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

  const reloadSummary = () => {
    summaryPage.page = 1
    loadSummary()
  }

  const resetSummary = () => {
    summaryFilters.supplier_info = ''
    summaryFilters.product_info = ''
    summaryFilters.remark = ''
    reloadSummary()
  }

  const resetRelationForm = () => {
    relationForm.id = 0
    relationForm.supplier_id = summarySupplierId.value
    relationForm.product_id = 0
    relationForm.product_no = ''
    relationForm.sku_no = ''
    relationForm.supplier_sku = ''
    relationForm.purchase_price = 0
    relationForm.tax_rate = 0
    relationForm.min_order_qty = 0
    relationForm.is_default = 0
    relationForm.remark = ''
  }

  const openForm = async (row?: SupplierItem) => {
    resetForm()
    dialogVisible.value = true
    if (!row?.id) {
      return
    }

    detailLoading.value = true
    try {
      const result = await fetchSupplierDetail(row.id)
      fillForm(result.detail)
    } finally {
      detailLoading.value = false
    }
  }

  const saveRow = async () => {
    if (!String(form.name || '').trim()) {
      ElMessage.warning('供应商名称不能为空')
      return
    }

    saving.value = true
    try {
      await fetchSaveSupplier({ ...form })
      ElMessage.success('供应商资料已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const openSummary = (row: SupplierItem) => {
    summarySupplierId.value = row.id
    summarySupplierName.value = row.name
    summaryVisible.value = true
    resetSummary()
  }

  const openGlobalSummary = () => {
    summarySupplierId.value = 0
    summarySupplierName.value = ''
    summaryVisible.value = true
    resetSummary()
  }

  const openImport = (target: SupplierImportTarget) => {
    importTarget.value = target
    importFile.value = null
    importResult.value = null
    supplierImportMessage.value = ''
    importVisible.value = true
  }

  const pickImportFile = (uploadFile: UploadFile) => {
    importFile.value = uploadFile.raw || null
  }

  const importRows = () =>
    importTarget.value === 'supplier' ? importSupplierRows() : importSummaryRows()

  const previewImportRows = () =>
    importTarget.value === 'supplier' ? previewImportSupplierRows() : previewImportSummaryRows()

  const importSupplierRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    importing.value = true
    try {
      const result = await fetchImportSuppliers(importFile.value)
      supplierImportMessage.value = `导入完成：新增 ${result.inserted || 0}，更新 ${result.updated || 0}`
      ElMessage.success(supplierImportMessage.value)
      importVisible.value = false
      loadRows()
    } finally {
      importing.value = false
    }
  }

  const previewImportSupplierRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    previewing.value = true
    try {
      const result = await fetchPreviewImportSuppliers(importFile.value)
      importResult.value = result
      const message = importResultMessage(result, '供应商导入预览完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
      }
    } finally {
      previewing.value = false
    }
  }

  const importSummaryRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    importing.value = true
    try {
      const result = await fetchImportSupplierSummary(importFile.value)
      importResult.value = result
      const message = importResultMessage(result, '供应商产品汇总导入完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
        importVisible.value = false
      }
      if (summaryVisible.value) {
        loadSummary()
      }
      loadRows()
    } finally {
      importing.value = false
    }
  }

  const previewImportSummaryRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    previewing.value = true
    try {
      const result = await fetchPreviewImportSupplierSummary(importFile.value)
      importResult.value = result
      const message = importResultMessage(result, '供应商产品汇总导入预览完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
      }
    } finally {
      previewing.value = false
    }
  }

  const downloadImportTemplate = async () => {
    templateDownloading.value = true
    try {
      const result =
        importTarget.value === 'supplier'
          ? await fetchSupplierImportTemplate()
          : await fetchSupplierSummaryImportTemplate()
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导入模板已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '导入模板下载失败')
    } finally {
      templateDownloading.value = false
    }
  }

  const exportCurrentRows = async () => {
    exporting.value = true
    try {
      const result = await fetchExportCurrentSuppliers({ ...page, ...filters })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('供应商当前页导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '供应商当前页导出失败')
    } finally {
      exporting.value = false
    }
  }

  const exportAllRows = async () => {
    exportingAll.value = true
    try {
      const result = await fetchExportAllSuppliers({ ...filters })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('供应商全部导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '供应商全部导出失败')
    } finally {
      exportingAll.value = false
    }
  }

  const exportSelectedRows = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择供应商')
      return
    }

    exportingSelected.value = true
    try {
      const result = await fetchExportSelectedSuppliers(ids)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('选中供应商导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '选中供应商导出失败')
    } finally {
      exportingSelected.value = false
    }
  }
  const exportSummaryForCurrentSupplier = async () => {
    summaryExporting.value = true
    try {
      const result = await fetchExportSupplierSummary({
        ...summaryFilters,
        supplier_id: summarySupplierId.value
      })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('当前供应商产品汇总导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '当前供应商产品汇总导出失败')
    } finally {
      summaryExporting.value = false
    }
  }

  const openBulkType = () => {
    if (!selectedIds()) {
      ElMessage.warning('请先选择供应商')
      return
    }
    bulkTypeForm.type_code = ''
    bulkTypeVisible.value = true
  }

  const saveBulkType = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择供应商')
      return
    }
    if (!bulkTypeForm.type_code) {
      ElMessage.warning('请选择供应商类型')
      return
    }

    bulkSaving.value = true
    try {
      const result = await fetchBulkUpdateSupplierType(ids, bulkTypeForm.type_code)
      ElMessage.success(`供应商类型已更新 ${result.updated || 0} 条`)
      bulkTypeVisible.value = false
      loadRows()
    } finally {
      bulkSaving.value = false
    }
  }

  const openRelationForm = (row?: SupplierSummaryItem) => {
    resetRelationForm()
    if (row?.id) {
      relationForm.id = row.id
      relationForm.product_id = Number(row.product_id || 0)
      relationForm.product_no = String(row.product_no || '')
      relationForm.sku_no = String(row.sku_no || '')
      relationForm.supplier_sku = String(row.supplier_sku || '')
      relationForm.purchase_price = Number(row.purchase_price || 0)
      relationForm.tax_rate = Number(row.tax_rate || 0)
      relationForm.min_order_qty = Number(row.min_order_qty || 0)
      relationForm.is_default = Number(row.is_default || 0)
      relationForm.remark = String(row.rel_remark || '')
    }
    relationVisible.value = true
  }

  const isProductRelated = (row: ProductItem) => relatedProductIds.value.has(Number(row.id || 0))

  const canSelectProduct = (row: ProductItem) => !isProductRelated(row)

  const selectProducts = (selection: ProductItem[]) => {
    selectedProducts.value = selection
  }

  const reloadProductPicker = () => {
    productPickerPage.page = 1
    loadProductPicker()
  }

  const resetProductPicker = () => {
    productPickerFilters.keyword = ''
    productPickerFilters.name_zh = ''
    productPickerFilters.spec_en = ''
    reloadProductPicker()
  }

  const openProductPicker = () => {
    productPickerPage.page = 1
    productPickerVisible.value = true
    loadProductPicker()
  }

  const openProductCreatePage = () => {
    const productUrl = `${location.origin}${location.pathname}#/waimao/product/list?action=create&supplierId=${summarySupplierId.value}`
    window.open(productUrl, '_blank')
  }

  const refreshLinkedSupplier = (event: MessageEvent) => {
    if (
      event.origin !== location.origin ||
      event.data?.type !== 'supplier-product-linked' ||
      Number(event.data?.supplierId || 0) !== summarySupplierId.value
    ) {
      return
    }
    loadSummary()
    loadRows()
  }

  const linkSelectedProducts = async () => {
    if (summarySupplierId.value <= 0 || selectedProducts.value.length === 0) {
      ElMessage.warning('请选择要添加的产品')
      return
    }

    productLinking.value = true
    try {
      for (const product of selectedProducts.value) {
        await fetchSaveSupplierSummaryRelation({
          supplier_id: summarySupplierId.value,
          product_id: product.id
        })
      }
      ElMessage.success(`已添加 ${selectedProducts.value.length} 个产品`)
      productPickerVisible.value = false
      await loadSummary()
      await loadRows()
    } finally {
      productLinking.value = false
    }
  }

  const saveRelation = async () => {
    if (summarySupplierId.value <= 0) {
      ElMessage.warning('请先选择供应商')
      return
    }
    if (
      !relationForm.product_id &&
      !relationForm.product_no.trim() &&
      !relationForm.sku_no.trim()
    ) {
      ElMessage.warning('请填写产品编号或货号')
      return
    }

    relationSaving.value = true
    try {
      await fetchSaveSupplierSummaryRelation({
        supplier_id: summarySupplierId.value,
        product_id: relationForm.product_id,
        product_no: relationForm.product_no,
        sku_no: relationForm.sku_no,
        supplier_sku: relationForm.supplier_sku,
        purchase_price: relationForm.purchase_price,
        tax_rate: relationForm.tax_rate,
        min_order_qty: relationForm.min_order_qty,
        is_default: relationForm.is_default,
        remark: relationForm.remark
      })
      ElMessage.success('供应商产品关系已保存')
      relationVisible.value = false
      loadSummary()
      loadRows()
    } finally {
      relationSaving.value = false
    }
  }

  const deleteRelation = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个产品关系？', '删除确认', { type: 'warning' })
    } catch {
      return
    }

    await fetchDeleteSupplierSummaryRelation(id, summarySupplierId.value)
    ElMessage.success('供应商产品关系已删除')
    loadSummary()
    loadRows()
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个供应商？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteSupplier(String(id))
    ElMessage.success('供应商资料已删除')
    loadRows()
  }

  const loadFieldConfigs = async () => {
    fieldConfigLoading.value = true
    try {
      const result = await fetchSupplierFieldConfigs()
      fieldConfigs.value = result.rows
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const openFieldConfig = async () => {
    fieldConfigVisible.value = true
    await loadFieldConfigs()
  }

  const saveFieldConfig = async (row: SupplierFieldConfig) => {
    fieldConfigSavingId.value = row.id
    try {
      const result = await fetchSaveSupplierFieldConfig(row)
      fieldConfigs.value = result.rows
      await loadMeta()
      await loadRows()
      ElMessage.success('供应商字段配置已保存')
    } finally {
      fieldConfigSavingId.value = 0
    }
  }

  const moveFieldConfig = async (row: SupplierFieldConfig, direction: 'up' | 'down') => {
    const result = await fetchMoveSupplierFieldConfig(row.id, direction)
    fieldConfigs.value = result.rows
    await loadMeta()
    await loadRows()
  }

  onMounted(() => {
    window.addEventListener('message', refreshLinkedSupplier)
    loadPage()
  })
  onBeforeUnmount(() => window.removeEventListener('message', refreshLinkedSupplier))
</script>

<style lang="scss" scoped>
  .waimao-supplier-page {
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
  }

  .page-head h1 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .page-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .head-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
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

  .summary-filters {
    margin-bottom: 8px;
  }

  .upload-row {
    display: flex;
    gap: 12px;
    align-items: center;
    min-width: 0;
  }

  .file-name {
    overflow: hidden;
    color: var(--art-gray-600);
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .import-message {
    margin: 8px 0 0;
    color: var(--art-gray-700);
  }

  .supplier-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .relation-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .product-thumb {
    width: 56px;
    height: 42px;
  }

  .supplier-form :deep(.el-form-item:nth-last-child(-n + 2)) {
    grid-column: 1 / -1;
  }

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .head-actions {
      justify-content: flex-start;
      width: 100%;
    }

    .supplier-form,
    .relation-form {
      grid-template-columns: 1fr;
    }

    .supplier-form :deep(.el-form-item),
    .relation-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }
  }
</style>
