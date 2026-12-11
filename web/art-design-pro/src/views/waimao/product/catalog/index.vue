<template>
  <section class="waimao-catalog-page">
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
            :disabled="selectedRows.length !== 1 || selectedRows[0]?.status === 'REVOKED'"
            @click="editSelected"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            :icon="Delete"
            :disabled="selectedRows.length === 0"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElButton :icon="Refresh" :disabled="!meta" @click="loadRows">刷新</ElButton>
          <ElButton :icon="QuestionFilled" :disabled="!meta" @click="helpVisible = true"
            >帮助</ElButton
          >
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >创建目录</ElButton
          >
        </div>
      </div>

      <ElRadioGroup v-model="filters.kind" class="mb-4" aria-label="目录类型" @change="reload">
        <ElRadioButton value="">全部目录</ElRadioButton>
        <ElRadioButton value="PUBLIC">普通目录</ElRadioButton>
        <ElRadioButton value="DEALER">专属目录</ElRadioButton>
      </ElRadioGroup>
      <ElRadioGroup
        v-model="filters.status"
        class="catalog-status-tabs"
        aria-label="目录状态"
        :disabled="loading || !meta"
        @change="reload"
      >
        <ElRadioButton value="">全部 {{ statusCounts.ALL }}</ElRadioButton>
        <ElRadioButton v-for="(label, status) in statusLabels" :key="status" :value="status">
          {{ label }} {{ statusCounts[status] }}
        </ElRadioButton>
      </ElRadioGroup>
      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElInput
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
        @selection-change="selectRows"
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
          <template #default="{ row }">{{ formatCell(row, column.key) }}</template>
        </ElTableColumn>
        <ElTableColumn label="类型" width="110">
          <template #default="{ row }">{{ row.customer_id ? '专属目录' : '普通目录' }}</template>
        </ElTableColumn>
        <ElTableColumn label="有效期至" min-width="120">
          <template #default="{ row }">{{ row.valid_until || '长期有效' }}</template>
        </ElTableColumn>
        <ElTableColumn label="状态" width="92">
          <template #default="{ row }">
            <ElTag size="small" :type="statusColors[row.status as ProductCatalogItem['status']]">
              {{ statusLabels[row.status as ProductCatalogItem['status']] }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="148" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.status !== 'ACCESS_CHANGED'"
              link
              type="primary"
              :icon="View"
              @click="openPreview(row)"
              >查看</ElButton
            >
            <ElButton v-else-if="hasAuth('update')" link type="primary" @click="openForm(row)"
              >重新选品</ElButton
            >
            <ElDropdown
              v-if="
                hasAuth('delete') ||
                hasAuth('create') ||
                (hasAuth('update') && row.status !== 'REVOKED') ||
                (hasAuth('export') && row.status === 'ACTIVE')
              "
              class="ml-3"
              trigger="click"
            >
              <ElButton
                link
                type="primary"
                :loading="pdfDownloadingId === row.id || pdfGeneratingId === row.id"
                >更多</ElButton
              >
              <template #dropdown>
                <ElDropdownMenu>
                  <ElDropdownItem v-if="hasAuth('create')" @click="openForm(row, true)"
                    >复制目录</ElDropdownItem
                  >
                  <ElDropdownItem
                    v-if="hasAuth('update') && row.status !== 'REVOKED'"
                    @click="openForm(row)"
                    >编辑</ElDropdownItem
                  >
                  <ElDropdownItem
                    v-if="hasAuth('export') && row.status === 'ACTIVE'"
                    @click="downloadPdf(row)"
                    >下载 PDF</ElDropdownItem
                  >
                  <ElDropdownItem
                    v-if="hasAuth('export') && row.status === 'ACTIVE'"
                    @click="savePdf(row)"
                    >生成 PDF</ElDropdownItem
                  >
                  <ElDropdownItem
                    v-if="hasAuth('export') && row.status === 'ACTIVE' && !row.customer_id"
                    @click="shareRow(row.id)"
                    >公开分享</ElDropdownItem
                  >
                  <ElDropdownItem
                    v-if="hasAuth('update') && row.status !== 'REVOKED'"
                    @click="revokeRow(row.id)"
                    >撤销</ElDropdownItem
                  >
                  <ElDropdownItem v-if="hasAuth('delete')" @click="deleteRow(row.id)"
                    >删除</ElDropdownItem
                  >
                </ElDropdownMenu>
              </template>
            </ElDropdown>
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

    <ElDialog v-model="shareVisible" title="公开分享链接" width="min(540px, 96vw)">
      <ElInput :model-value="catalogShareUrl" readonly aria-label="公开分享链接" />
      <template #footer>
        <ElButton @click="shareVisible = false">关闭</ElButton>
        <ElButton type="primary" @click="copyCatalogShare">复制链接</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="dialogVisible"
      :title="`${form.id ? '编辑' : '新增'}商品目录`"
      width="min(960px, 96vw)"
      top="5vh"
    >
      <ElForm v-loading="detailLoading" class="catalog-form" label-width="118px" :model="form">
        <ElFormItem label="目录类型">
          <ElSelect v-model="catalogKind" @change="changeCatalogKind">
            <ElOption label="普通商品目录" value="PUBLIC" />
            <ElOption label="经销商专属目录" value="DEALER" :disabled="!meta?.channels.length" />
          </ElSelect>
        </ElFormItem>
        <template v-if="catalogKind === 'DEALER'">
          <ElFormItem v-if="meta && meta.channels.length > 1" label="供货渠道" required>
            <ElSelect v-model="form.store_id" placeholder="选择供货渠道" @change="changeChannel">
              <ElOption
                v-for="channel in meta.channels"
                :key="channel.id"
                :label="channel.name"
                :value="channel.id"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="经销商" class="catalog-dealer-field" required>
            <ElSelect
              v-model="form.customer_id"
              filterable
              remote
              placeholder="搜索经销商名称或编号"
              aria-label="经销商"
              popper-class="catalog-dealer-options"
              :remote-method="loadCustomers"
              :disabled="form.store_id === undefined"
              :loading="customerLoading"
              @change="changeCustomer"
            >
              <ElOption
                v-for="customer in customers"
                :key="customer.id"
                :label="customer.name_zh"
                :value="customer.id"
              />
            </ElSelect>
          </ElFormItem>
        </template>
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect v-if="field.type === 'select'" v-model="form[field.key]" filterable>
            <ElOption
              v-if="
                field.key === 'template_id' &&
                originalTemplate &&
                !field.options?.some((option) => String(option.value) === originalTemplate?.id)
              "
              :label="`${originalTemplate.name}（原版快照）`"
              :value="originalTemplate.id"
            />
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElDatePicker
            v-else-if="field.type === 'date'"
            :model-value="String(form[field.key] ?? '')"
            value-format="YYYY-MM-DD"
            placeholder="长期有效"
            @update:model-value="form[field.key] = $event || ''"
          />
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="3"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
        <ElAlert
          v-if="unavailableProducts"
          class="catalog-scope-alert"
          type="warning"
          :closable="false"
          show-icon
          :title="`原目录有 ${unavailableProducts} 个商品已不可售，保存后将按当前选品重新生成。`"
        />
        <ElFormItem label="商品范围" v-if="catalogKind === 'PUBLIC' || form.customer_id">
          <ElSelect v-model="productScope" @change="changeProductScope">
            <ElOption value="MANUAL" label="手动选择" />
            <ElOption value="ALL" label="全部可售商品" />
            <ElOption value="CATEGORY" label="按分类选择" />
            <ElOption value="BRAND" label="按品牌选择" />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="productScope === 'CATEGORY'" label="商品分类" required>
          <ElSelect v-model="form.category_id" filterable placeholder="选择分类，包含其子分类">
            <ElOption
              v-for="category in meta?.categories"
              :key="category.value"
              v-bind="category"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="productScope === 'BRAND'" label="商品品牌" required>
          <ElSelect v-model="form.brand_id" filterable placeholder="选择品牌">
            <ElOption v-for="brand in meta?.brands" :key="brand.value" v-bind="brand" />
          </ElSelect>
        </ElFormItem>
        <ElFormItem
          v-if="productScope === 'MANUAL' && (catalogKind === 'PUBLIC' || form.customer_id)"
          class="product-picker-item"
          label="目录产品"
        >
          <div class="product-picker">
            <ElInput
              v-model="productKeyword"
              clearable
              placeholder="输入产品编号、货号或名称"
              :prefix-icon="Search"
              @keyup.enter="loadProducts()"
            />
            <ElButton :icon="Search" :loading="productLoading" @click="loadProducts()"
              >查找产品</ElButton
            >
          </div>
          <ElTable
            ref="productTableRef"
            v-loading="productLoading"
            class="product-table"
            :data="productRows"
            max-height="min(320px, 32dvh)"
            row-key="id"
            @selection-change="selectProducts"
          >
            <ElTableColumn type="selection" width="44" :reserve-selection="true" />
            <ElTableColumn
              prop="product_no"
              label="产品编号"
              min-width="130"
              show-overflow-tooltip
            />
            <ElTableColumn prop="sku_no" label="货号" min-width="120" show-overflow-tooltip />
            <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
            <ElTableColumn prop="unit_name" label="单位" min-width="90" show-overflow-tooltip />
          </ElTable>
          <div class="picker-summary">已选择 {{ selectedProductIds.length }} 个产品</div>
          <ElPagination
            v-if="productTotal > productLimit"
            :current-page="productPage"
            :page-size="productLimit"
            :total="productTotal"
            :disabled="productLoading"
            layout="prev, pager, next"
            @current-change="loadProducts"
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton
          :loading="draftLoading"
          :disabled="saving || detailLoading"
          @click="submitForm(true)"
          >保存前预览</ElButton
        >
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="draftLoading || detailLoading"
          @click="submitForm()"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog
      v-model="previewVisible"
      :title="previewData?.page_title || '商品目录预览'"
      width="min(1080px, 96vw)"
    >
      <div v-loading="previewLoading" class="catalog-preview">
        <div class="preview-head">
          <div>
            <h2>{{ previewData?.name || '-' }}</h2>
            <p>{{ previewData?.catalog_no || '' }}</p>
          </div>
          <div v-if="Number(previewData?.show_company_info || 0) === 1" class="company-info">
            <span>{{
              previewData?.template_snapshot?.company ||
              previewData?.company_profile?.company_name ||
              ''
            }}</span>
            <span>{{ previewData?.company_profile?.email || '' }}</span>
            <span>{{ previewData?.company_profile?.tel || '' }}</span>
          </div>
        </div>
        <div
          v-if="previewData?.template_snapshot && previewData.template_snapshot.layout !== 'LIST'"
          class="catalog-product-grid"
          :class="{ 'catalog-product-album': previewData.template_snapshot.layout === 'ALBUM' }"
        >
          <article
            v-for="product in previewData.products"
            :key="product.sku_no"
            class="catalog-product-card"
          >
            <img
              v-if="previewData.template_snapshot.show_image && product.pic_url"
              :src="product.pic_url"
              alt=""
              loading="lazy"
            />
            <h3>{{ product.name_zh }}</h3>
            <p>{{ product.sku_no }} · {{ product.unit_name }}</p>
            <strong v-if="previewData.show_price"
              >{{ product.currency_code }} {{ product.dealer_standard_price }}</strong
            >
            <div v-for="tier in product.quantity_tiers" :key="tier.min_quantity">
              {{ tier.min_quantity
              }}{{ tier.max_quantity === null ? '+' : `–${tier.max_quantity}` }} · {{ tier.price }}
            </div>
          </article>
          <ElEmpty v-if="!previewData.products?.length" description="暂无商品" />
        </div>
        <ElTable v-else :data="previewData?.products || []" height="520">
          <ElTableColumn
            v-if="previewData?.template_snapshot?.show_image"
            label="商品图"
            width="85"
          >
            <template #default="{ row }"
              ><img
                v-if="row.pic_url"
                :src="row.pic_url"
                alt=""
                class="size-12 rounded object-contain"
            /></template>
          </ElTableColumn>
          <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
          <ElTableColumn prop="sku_no" label="货号" min-width="120" show-overflow-tooltip />
          <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
          <ElTableColumn prop="name_en" label="英文名称" min-width="180" show-overflow-tooltip />
          <ElTableColumn prop="model" label="型号" min-width="120" show-overflow-tooltip />
          <ElTableColumn prop="category_name" label="分类" min-width="130" show-overflow-tooltip />
          <ElTableColumn v-if="previewData?.show_price" label="标准价与阶梯" min-width="165">
            <template #default="{ row }">
              <div>{{ row.dealer_standard_price }}</div>
              <div v-for="tier in row.quantity_tiers" :key="tier.min_quantity">
                {{ tier.min_quantity
                }}{{ tier.max_quantity === null ? '+' : `–${tier.max_quantity}` }} ·
                {{ tier.price }}
              </div>
            </template>
          </ElTableColumn>
          <ElTableColumn prop="currency_code" label="币种" min-width="90" show-overflow-tooltip />
          <ElTableColumn prop="unit_name" label="单位" min-width="90" show-overflow-tooltip />
        </ElTable>
      </div>
      <template #footer>
        <ElButton @click="previewVisible = false">{{
          previewData?.id ? '关闭' : '返回表单'
        }}</ElButton>
        <ElButton
          v-if="hasAuth('export') && previewData?.id && previewData.status === 'ACTIVE'"
          :loading="excelDownloading"
          :disabled="previewLoading"
          @click="downloadExcel(previewData.id)"
          >下载 Excel</ElButton
        >
        <ElButton
          v-if="hasAuth('export') && previewData?.id && previewData.status === 'ACTIVE'"
          type="primary"
          :loading="mailDownloading"
          :disabled="previewLoading"
          @click="downloadMail(previewData.id)"
          >下载邮件草稿</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="helpVisible" title="产品目录帮助" width="720px">
      <div class="help-content">
        <h3>产品目录</h3>
        <p>产品目录用于选择多个产品生成目录预览和 PDF 文件。</p>
        <ul>
          <li>先新增目录并填写目录名称，再在目录产品区域查找并勾选产品。</li>
          <li>预览只读展示当前目录及产品，不修改目录数据。</li>
          <li>生成会创建目录 PDF，下载用于保存当前目录文件。</li>
          <li>删除目录不会删除产品主档。</li>
        </ul>
      </div>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    Delete,
    Edit,
    Plus,
    QuestionFilled,
    Refresh,
    Search,
    View
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox, ElTable } from 'element-plus'
  import {
    CatalogProductItem,
    ProductCatalogDetail,
    ProductCatalogField,
    ProductCatalogItem,
    ProductCatalogMeta,
    ProductCatalogPayload,
    ProductCatalogPreview,
    fetchDeleteProductCatalog,
    fetchDownloadProductCatalogExcel,
    fetchDownloadProductCatalogMail,
    fetchDownloadProductCatalogPdf,
    fetchProductCatalogDetail,
    fetchProductCatalogDraft,
    fetchProductCatalogCustomers,
    fetchProductCatalogList,
    fetchProductCatalogMeta,
    fetchProductCatalogProducts,
    fetchProductCatalogPreview,
    fetchRevokeProductCatalog,
    fetchSaveProductCatalog,
    fetchSaveProductCatalogPdf,
    fetchShareProductCatalog
  } from '@/api/waimao/product-catalog'
  import { saveBlobFile } from '@/utils/download'
  import { useAuth } from '@/hooks/core/useAuth'

  defineOptions({ name: 'WaimaoProductCatalog' })
  const { hasAuth } = useAuth()
  const statusLabels = {
    ACTIVE: '有效',
    EXPIRED: '已过期',
    REVOKED: '已撤销',
    ACCESS_CHANGED: '授权变更'
  }
  const statusColors = {
    ACTIVE: 'success',
    EXPIRED: 'info',
    REVOKED: 'info',
    ACCESS_CHANGED: 'warning'
  } as const
  const statusCounts = ref({ ALL: 0, ACTIVE: 0, EXPIRED: 0, REVOKED: 0, ACCESS_CHANGED: 0 })

  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<ProductCatalogPayload>({})
  const catalogKind = ref<'PUBLIC' | 'DEALER'>('PUBLIC')
  const customers = ref<{ id: number; name_zh: string }[]>([])
  const customerLoading = ref(false)
  const rows = ref<ProductCatalogItem[]>([])
  const selectedRows = ref<ProductCatalogItem[]>([])
  const productRows = ref<CatalogProductItem[]>([])
  const selectedProductIds = ref<number[]>([])
  const previewData = ref<ProductCatalogPreview | null>(null)
  const originalTemplate = ref<{ id: string; name: string }>()
  const mailDownloading = ref(false)
  const excelDownloading = ref(false)
  const total = ref(0)
  const meta = ref<ProductCatalogMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const productLoading = ref(false)
  const previewLoading = ref(false)
  const saving = ref(false)
  const draftLoading = ref(false)
  const dialogVisible = ref(false)
  const previewVisible = ref(false)
  const shareVisible = ref(false)
  const catalogShareUrl = ref('')
  const helpVisible = ref(false)
  const productKeyword = ref('')
  const productScope = ref('MANUAL')
  const unavailableProducts = ref(0)
  const productPage = ref(1)
  const productTotal = ref(0)
  const productLimit = 20
  let productRequest = 0
  const pdfGeneratingId = ref(0)
  const pdfDownloadingId = ref(0)
  const productTableRef = ref<InstanceType<typeof ElTable>>()

  const pageTitle = computed(() => meta.value?.title || '商品目录')

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      catalog_no: 140,
      name: 180,
      customer_name: 130,
      product_count: 74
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
    filters.kind = ''
    filters.status = ''
  }

  const resetForm = () => {
    catalogKind.value = 'PUBLIC'
    customers.value = []
    originalTemplate.value = undefined
    Object.keys(form).forEach((key) => {
      delete form[key as keyof ProductCatalogPayload]
    })
    form.id = 0
    selectedProductIds.value = []
    productKeyword.value = ''
    productScope.value = 'MANUAL'
    unavailableProducts.value = 0
    productRows.value = []
    const defaults = meta.value?.formDefaults || {}
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key as keyof ProductCatalogPayload] =
        field.type === 'select'
          ? optionValue(field, defaults[field.key])
          : String(defaults[field.key] || '')
    })
  }

  const fillForm = (detail: ProductCatalogDetail) => {
    resetForm()
    form.id = Number(detail.id || 0)
    unavailableProducts.value = detail.unavailable_count
    if (detail.customer_id) {
      catalogKind.value = 'DEALER'
      form.customer_id = detail.customer_id
      form.store_id = detail.store_id
    }
    if (detail.template_id != null && detail.template_name) {
      originalTemplate.value = { id: String(detail.template_id), name: detail.template_name }
    }
    selectedProductIds.value = Array.isArray(detail.product_ids)
      ? detail.product_ids.map((id) => Number(id)).filter((id) => id > 0)
      : []
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key as keyof ProductCatalogPayload] =
        field.type === 'select'
          ? optionValue(field, detail[field.key] as string | number | undefined)
          : String(detail[field.key] || '')
    })
  }

  const optionValue = (field: ProductCatalogField, value: string | number | undefined) => {
    const text = String(value ?? '')
    const option = (field.options || []).find(
      (item) => String(item.value) === text || item.label === text
    )
    return option ? String(option.value) : text
  }

  const formatCell = (row: ProductCatalogItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchProductCatalogMeta()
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
      const result = await fetchProductCatalogList({ ...page, ...filters })
      rows.value = result.records
      total.value = result.total
      statusCounts.value = result.status_counts
    } finally {
      loading.value = false
    }
  }

  const loadProducts = async (nextPage = 1) => {
    if (catalogKind.value === 'DEALER' && !form.customer_id) return
    const current = ++productRequest
    productLoading.value = true
    try {
      const keyword = productKeyword.value.trim()
      const result = await fetchProductCatalogProducts({
        keyword,
        page: nextPage,
        limit: productLimit,
        store_id: Number(form.store_id ?? 0),
        customer_id: Number(form.customer_id ?? 0)
      })
      if (current !== productRequest) return
      productRows.value = result.records
      productPage.value = nextPage
      productTotal.value = result.total
      await nextTick()
      syncProductSelection()
    } finally {
      if (current === productRequest) productLoading.value = false
    }
  }

  /** 切换目标后清除旧客户的商品，避免混用两套可售范围。 */
  function changeCatalogKind() {
    form.store_id =
      catalogKind.value === 'DEALER' && meta.value?.channels.length === 1
        ? meta.value.channels[0].id
        : undefined
    changeChannel()
    if (catalogKind.value === 'PUBLIC') void loadProducts()
  }

  function changeChannel() {
    form.customer_id = undefined
    customers.value = []
    changeCustomer()
    if (form.store_id !== undefined) void loadCustomers()
  }

  function changeCustomer() {
    productRequest++
    productLoading.value = false
    selectedProductIds.value = []
    productRows.value = []
    productKeyword.value = ''
    productScope.value = 'MANUAL'
    unavailableProducts.value = 0
    productTotal.value = 0
    if (form.customer_id) void loadProducts()
  }

  function changeProductScope() {
    if (productScope.value === 'MANUAL') void loadProducts()
  }

  async function loadCustomers(keyword = '') {
    if (typeof form.store_id !== 'number') return
    const storeId = form.store_id
    customerLoading.value = true
    try {
      const result = await fetchProductCatalogCustomers(storeId, keyword)
      if (form.store_id === storeId) customers.value = result.customers
    } finally {
      customerLoading.value = false
    }
  }

  const syncProductSelection = () => {
    const selected = new Set(selectedProductIds.value)
    productTableRef.value?.clearSelection()
    productRows.value.forEach((row) => {
      if (selected.has(row.id)) {
        productTableRef.value?.toggleRowSelection(row, true)
      }
    })
  }

  const selectProducts = (selection: CatalogProductItem[]) => {
    if (productLoading.value) return
    const visibleIds = new Set(productRows.value.map((item) => item.id))
    const hiddenIds = selectedProductIds.value.filter((id) => !visibleIds.has(id))
    const visibleSelection = selection.filter((item) => visibleIds.has(item.id))
    selectedProductIds.value = [...hiddenIds, ...visibleSelection.map((item) => item.id)]
  }

  const selectRows = (items: ProductCatalogItem[]) => {
    selectedRows.value = items
  }

  const editSelected = () => {
    if (selectedRows.value.length === 1) {
      openForm(selectedRows.value[0])
    }
  }

  const deleteSelected = async () => {
    const ids = selectedRows.value.map((row) => row.id).join(',')
    if (!ids) {
      ElMessage.warning('请先选择产品目录')
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认删除选中的 ${selectedRows.value.length} 个产品目录？`,
        '删除确认',
        { type: 'warning' }
      )
    } catch {
      return
    }
    await fetchDeleteProductCatalog(ids)
    selectedRows.value = []
    ElMessage.success('产品目录已删除')
    loadRows()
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

  /** 复制沿用选品和表单，保存时生成新目录。 */
  const openForm = async (row?: ProductCatalogItem, copy = false) => {
    resetForm()
    dialogVisible.value = true
    if (row?.id) {
      detailLoading.value = true
      try {
        const result = await fetchProductCatalogDetail(row.id)
        fillForm(result.detail)
        if (copy) {
          form.id = 0
          form.name = `${String(form.name).slice(0, 251)}（副本）`
          if (row.status === 'EXPIRED') form.valid_until = ''
          const template = meta.value?.formFields.find((field) => field.key === 'template_id')
          if (!template?.options?.some((option) => String(option.value) === form.template_id)) {
            form.template_id = String(meta.value?.formDefaults.template_id)
          }
          originalTemplate.value = undefined
        }
        if (result.detail.customer_id && result.detail.store_id !== undefined) {
          customers.value = (
            await fetchProductCatalogCustomers(
              result.detail.store_id,
              '',
              result.detail.customer_id
            )
          ).customers
        }
      } finally {
        detailLoading.value = false
      }
    }
    await loadProducts()
  }

  /** 同一份表单可以先预览，再返回原位继续编辑。 */
  async function submitForm(draft = false) {
    if (!String(form.name || '').trim()) {
      ElMessage.warning('目录名称不能为空')
      return
    }
    if (catalogKind.value === 'DEALER' && !form.customer_id) {
      ElMessage.warning('请先选择经销商')
      return
    }
    if (productScope.value === 'MANUAL' && !selectedProductIds.value.length) {
      ElMessage.warning('请至少选择一个商品')
      return
    }
    if (productScope.value === 'CATEGORY' && !form.category_id) {
      ElMessage.warning('请选择商品分类')
      return
    }
    if (productScope.value === 'BRAND' && !form.brand_id) {
      ElMessage.warning('请选择商品品牌')
      return
    }

    const payload = {
      ...form,
      product_scope: productScope.value,
      product_ids: JSON.stringify(selectedProductIds.value)
    }
    if (draft) {
      draftLoading.value = true
      try {
        previewData.value = (await fetchProductCatalogDraft(payload)).preview
        previewVisible.value = true
      } finally {
        draftLoading.value = false
      }
      return
    }

    saving.value = true
    try {
      await fetchSaveProductCatalog(payload)
      ElMessage.success('产品目录已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const openPreview = async (row: ProductCatalogItem) => {
    previewData.value = null
    previewVisible.value = true
    previewLoading.value = true
    try {
      const result = await fetchProductCatalogPreview(row.id)
      previewData.value = result.preview
    } catch {
      previewVisible.value = false
    } finally {
      previewLoading.value = false
    }
  }

  /** 输入收件人后下载邮件草稿，由员工在本地邮箱客户端确认发送。 */
  async function downloadMail(id: number) {
    const recipient = await ElMessageBox.prompt('输入收件人邮箱', '目录邮件草稿', {
      inputType: 'email',
      inputPattern: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
      inputErrorMessage: '请输入有效邮箱',
      confirmButtonText: '下载草稿',
      cancelButtonText: '取消'
    }).then(
      ({ value }) => value.trim(),
      () => ''
    )
    if (!recipient) return
    mailDownloading.value = true
    try {
      const file = await fetchDownloadProductCatalogMail(id, recipient)
      saveBlobFile(file.blob, file.filename)
    } finally {
      mailDownloading.value = false
    }
  }

  /** 下载当前预览所用的商品与可见价格。 */
  async function downloadExcel(id: number) {
    excelDownloading.value = true
    try {
      const file = await fetchDownloadProductCatalogExcel(id)
      saveBlobFile(file.blob, file.filename)
    } finally {
      excelDownloading.value = false
    }
  }

  /** 已撤销目录保留在列表供回查。 */
  async function revokeRow(id: number) {
    try {
      await ElMessageBox.confirm('撤销后将停止导出该目录。', '撤销目录', {
        type: 'warning',
        confirmButtonText: '确认撤销',
        cancelButtonText: '取消'
      })
    } catch {
      return
    }
    await fetchRevokeProductCatalog(id)
    await loadRows()
  }

  /** 只有普通目录允许向免登录访问者公开。 */
  async function shareRow(id: number) {
    try {
      await ElMessageBox.confirm('链接可免登录访问。重新生成会让上一个链接失效。', '公开分享', {
        confirmButtonText: '生成链接',
        cancelButtonText: '取消'
      })
    } catch {
      return
    }
    const { share } = await fetchShareProductCatalog(id)
    catalogShareUrl.value = new URL(`/dealer-catalog.html#${share}`, location.origin).href
    shareVisible.value = true
  }

  /** 手动复制时仍可直接选中文本框内的链接。 */
  async function copyCatalogShare() {
    try {
      await navigator.clipboard.writeText(catalogShareUrl.value)
      ElMessage.success('链接已复制')
    } catch {
      ElMessage.info('请选中链接后手动复制')
    }
  }

  const savePdf = async (row: ProductCatalogItem) => {
    pdfGeneratingId.value = row.id
    try {
      const result = await fetchSaveProductCatalogPdf(row.id)
      await ElMessageBox.alert(`文件已生成：${result.pdf.filename}`, '目录PDF', { type: 'success' })
    } finally {
      pdfGeneratingId.value = 0
    }
  }

  const downloadPdf = async (row: ProductCatalogItem) => {
    pdfDownloadingId.value = row.id
    try {
      const result = await fetchDownloadProductCatalogPdf(row.id)
      saveBlobFile(result.blob, result.filename)
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '目录PDF下载失败')
    } finally {
      pdfDownloadingId.value = 0
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个产品目录？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteProductCatalog(String(id))
    ElMessage.success('产品目录已删除')
    loadRows()
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .catalog-product-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(210px, 100%), 1fr));
    gap: 12px;
    max-height: 55dvh;
    overflow-y: auto;
  }

  .catalog-product-album {
    grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr));
  }

  .catalog-product-card {
    display: grid;
    gap: 6px;
    align-content: start;
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;
    padding: 14px;
    overflow-wrap: anywhere;
  }

  .catalog-product-card img {
    width: 100%;
    height: 130px;
    object-fit: contain;
  }

  .catalog-product-album img {
    height: 230px;
  }
  .waimao-catalog-page {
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

  .head-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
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

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .catalog-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .catalog-status-tabs {
    display: flex;
    margin-bottom: 16px;
  }

  .catalog-dealer-field,
  .catalog-scope-alert,
  .product-picker-item {
    grid-column: 1 / -1;
  }

  .catalog-scope-alert {
    margin-bottom: 16px;
  }

  .product-picker {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) auto;
    gap: 10px;
    width: 100%;
  }

  .product-table {
    width: 100%;
    margin-top: 10px;
  }

  .picker-summary {
    margin-top: 8px;
    font-size: 13px;
    color: var(--art-gray-500);
  }

  .catalog-preview {
    min-height: 320px;
  }

  .help-content h3 {
    margin: 0 0 10px;
    font-size: 18px;
  }

  .help-content p {
    margin: 0 0 10px;
  }

  .help-content ul {
    margin: 0;
    padding-left: 22px;
  }

  .preview-head {
    display: flex;
    gap: 18px;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 16px;
  }

  .preview-head h2 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .preview-head p {
    margin: 6px 0 0;
    color: var(--art-gray-500);
  }

  .company-info {
    display: grid;
    gap: 4px;
    max-width: 360px;
    color: var(--art-gray-600);
    text-align: right;
  }

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .catalog-form {
      grid-template-columns: 1fr;
    }

    .catalog-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }

    .product-picker {
      grid-template-columns: 1fr;
    }

    .preview-head {
      flex-direction: column;
    }

    .company-info {
      max-width: none;
      text-align: left;
    }
  }
</style>
