<script setup lang="ts">
import { dealerQuantityRange, formatDealerMoney } from '@/api/dealer'
import type { StaffProfile } from '@/api/staff'
import { staffRequest } from '@/api/staff'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { http } from '@/http/http'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '商品目录' } })

interface Catalog {
  id: number
  name: string
  channel?: string
  valid_until: string | null
  status: 'ACTIVE' | 'EXPIRED' | 'REVOKED' | 'ACCESS_CHANGED'
}

interface CatalogDetail extends Catalog {
  show_image?: boolean
  show_company_info?: number
  template_snapshot?: { show_image: boolean, company: string, layout: 'CARD' | 'LIST' | 'ALBUM' }
  products: {
    sku_no: string
    name_zh: string
    spec_zh: string
    unit_name: string
    currency_code: string
    dealer_standard_price: string | null
    pic_url: string
    quantity_tiers: { min_quantity: number, max_quantity: number | null, price: string }[]
  }[]
}

const staff = ref(false)
const browserInput = 'input'
const staffCanCreate = ref(false)
const creating = ref(false)
const choosing = ref(false)
const form = reactive({ name: '', kind: 'PUBLIC', store: '', customer: '', template: '0', valid: '', showPrice: true })
const channels = ref<{ id: number, name: string }[]>([])
const customers = ref<{ id: number, name_zh: string }[]>([])
const templates = ref<{ label: string, value: number }[]>([])
const categories = ref<{ label: string, value: number }[]>([])
const brands = ref<{ label: string, value: number }[]>([])
const productSearch = ref('')
const productScope = ref('MANUAL')
const categoryId = ref('')
const brandId = ref('')
const productPage = ref(1)
const productTotal = ref(0)
const productLimit = 12
const customerSearch = ref('')
interface CatalogChoice { id: number, sku_no: string, name_zh: string }
const productOptions = ref<CatalogChoice[]>([])
const selected = ref<CatalogChoice[]>([])
const keyword = ref('')
const status = ref('')
const kind = ref('')
const rows = ref<Catalog[]>([])
const detail = ref<CatalogDetail>()
const page = ref(1)
const total = ref(0)
const loading = ref(false)
const error = ref('')
const statusLabels = { ALL: '全部', ACTIVE: '有效', EXPIRED: '已过期', REVOKED: '已撤销', ACCESS_CHANGED: '授权变更' }
const statusTone = { ACTIVE: 'dealer-pill--success', EXPIRED: '', REVOKED: 'dealer-pill--danger', ACCESS_CHANGED: 'dealer-pill--transfer' } as const
const statusCounts = ref({ ALL: 0, ACTIVE: 0, EXPIRED: 0, REVOKED: 0, ACCESS_CHANGED: 0 })

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: staff.value ? '/pages/staff/index' : '/pages/dealer/members' })
}
interface CatalogPage { records: Catalog[], total: number, status_counts: typeof statusCounts.value }
const kinds = [{ key: '', label: '全部目录' }, { key: 'PUBLIC', label: '普通目录' }, { key: 'DEALER', label: '专属目录' }]
const canSave = computed(() => form.name.trim() && (form.kind === 'PUBLIC' || form.customer) && (
  productScope.value === 'ALL'
  || (productScope.value === 'CATEGORY' && categoryId.value)
  || (productScope.value === 'BRAND' && brandId.value)
  || (productScope.value === 'MANUAL' && selected.value.length > 0)
))

/** 按当前身份读取目录，搜索与分页保留相同筛选条件。 */
async function load(next = 1) {
  if (loading.value)
    return
  loading.value = true
  error.value = ''
  const query = { page: next, limit: 12, keyword: keyword.value.trim(), status: status.value }
  try {
    const result = staff.value
      ? await staffRequest<CatalogPage>('/api/product/catalogs', { query: { ...query, kind: kind.value } })
      : await http.get<CatalogPage>('/api/dealer/digital-catalogs', query)
    rows.value = result.records
    page.value = next
    total.value = result.total
    statusCounts.value = result.status_counts
  }
  catch (cause) {
    error.value = cause instanceof Error ? cause.message : '目录读取失败'
  }
  finally {
    loading.value = false
  }
}

function filter(next: string) {
  status.value = next
  void load()
}

function filterKind(next: string) {
  kind.value = next
  void load()
}

/** 进入新建目录时加载本账号可用的渠道和版式。 */
async function create() {
  loading.value = true
  error.value = ''
  try {
    const meta = await staffRequest<{
      channels: { id: number, name: string }[]
      categories: { label: string, value: number }[]
      brands: { label: string, value: number }[]
      formDefaults: { template_id: number }
      formFields: { key: string, options?: { label: string, value: number }[] }[]
    }>('/api/product/catalogs/meta')
    channels.value = meta.channels
    categories.value = meta.categories
    brands.value = meta.brands
    templates.value = meta.formFields.find(field => field.key === 'template_id')?.options ?? []
    Object.assign(form, { name: '', kind: 'PUBLIC', store: '', customer: '', template: String(meta.formDefaults.template_id), valid: '', showPrice: true })
    selected.value = []
    productSearch.value = ''
    productOptions.value = []
    productScope.value = 'MANUAL'
    categoryId.value = ''
    brandId.value = ''
    choosing.value = false
    creating.value = true
  }
  catch (cause) {
    error.value = cause instanceof Error ? cause.message : '目录表单读取失败'
  }
  finally {
    loading.value = false
  }
}

function changeKind() {
  form.store = form.kind === 'DEALER' && channels.value.length === 1 ? String(channels.value[0].id) : ''
  void changeStore()
}

/** 清除上一渠道的客户及选品，随后读取当前渠道客户。 */
async function changeStore() {
  form.customer = ''
  customerSearch.value = ''
  customers.value = []
  selected.value = []
  if (form.store !== '')
    await searchCustomers()
}

async function searchCustomers() {
  loading.value = true
  error.value = ''
  try {
    const result = await staffRequest<{ customers: { id: number, name_zh: string }[] }>('/api/product/catalogs/customers', {
      query: { store_id: Number(form.store), keyword: customerSearch.value.trim() },
    })
    const current = customers.value.find(item => String(item.id) === form.customer)
    customers.value = current && !result.customers.some(item => item.id === current.id)
      ? [current, ...result.customers]
      : result.customers
  }
  catch (cause) {
    error.value = cause instanceof Error ? cause.message : '经销商读取失败'
  }
  finally {
    loading.value = false
  }
}

/** 按当前目录类型搜索可选商品，已选项跨搜索保留。 */
async function findProducts(next = 1) {
  choosing.value = true
  loading.value = true
  error.value = ''
  try {
    const result = await staffRequest<{ records: CatalogChoice[], total: number }>('/api/product/catalogs/products', {
      query: {
        keyword: productSearch.value.trim(),
        store_id: Number(form.store),
        customer_id: Number(form.customer),
        page: next,
        limit: productLimit,
      },
    })
    productOptions.value = result.records
    productPage.value = next
    productTotal.value = result.total
  }
  catch (cause) {
    error.value = cause instanceof Error ? cause.message : '商品读取失败'
  }
  finally {
    loading.value = false
  }
}

function toggleProduct(product: CatalogChoice) {
  selected.value = selected.value.some(item => item.id === product.id)
    ? selected.value.filter(item => item.id !== product.id)
    : [...selected.value, product]
}

/** 预览和保存发送相同的表单，返回表单时保留选品。 */
async function submitForm(preview = false) {
  loading.value = true
  error.value = ''
  const data = {
    name: form.name.trim(),
    customer_id: form.kind === 'DEALER' ? Number(form.customer) : null,
    store_id: Number(form.store),
    template_id: Number(form.template),
    valid_until: form.valid || null,
    show_company_info: 1,
    show_price: form.showPrice,
    product_ids: JSON.stringify(selected.value.map(item => item.id)),
    product_scope: productScope.value,
    category_id: categoryId.value ? Number(categoryId.value) : null,
    brand_id: brandId.value ? Number(brandId.value) : null,
  }
  try {
    if (preview) {
      detail.value = (await staffRequest<{ preview: CatalogDetail }>('/api/product/catalogs/preview', { method: 'POST', data })).preview
      return
    }
    await staffRequest('/api/product/catalogs/save', { method: 'POST', data })
    creating.value = false
    status.value = ''
    kind.value = ''
    keyword.value = form.name.trim()
  }
  catch (cause) {
    error.value = cause instanceof Error ? cause.message : preview ? '目录预览失败' : '目录保存失败'
  }
  finally {
    loading.value = false
  }
  if (!creating.value)
    await load()
}

/** 经销商打开目录时由服务端重新校验账号、渠道和有效期。 */
async function open(row: Catalog) {
  if (loading.value)
    return
  loading.value = true
  error.value = ''
  try {
    const result = staff.value
      ? await staffRequest<{ preview: CatalogDetail }>('/api/product/catalogs/preview', { query: { id: row.id } })
      : await http.get<{ preview: CatalogDetail }>('/api/dealer/digital-catalogs', { id: row.id })
    detail.value = result.preview
  }
  catch (cause) {
    error.value = cause instanceof Error ? cause.message : '目录已失效或无权查看'
  }
  finally {
    loading.value = false
  }
}

onLoad(async (options) => {
  staff.value = options?.staff === '1'
  if (staff.value) {
    try {
      const profile = await staffRequest<StaffProfile>('/api/user/info')
      staffCanCreate.value = profile.permissions.some(permission => permission === '*' || permission === 'waimao.page.product_catalog_list.create')
    }
    catch (cause) {
      error.value = cause instanceof Error ? cause.message : '员工会话已失效'
      return
    }
  }
  await load()
})
</script>

<template>
  <view class="dealer-screen" :class="{ 'dealer-screen--dock': !staff }">
    <main class="dealer-shell catalog-page">
      <header class="dealer-nav-head catalog-header">
        <button v-if="choosing && creating" class="dealer-nav-back" @click="choosing = false">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />目录表单
        </button>
        <button v-else-if="detail && creating" class="dealer-nav-back" @click="detail = undefined">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />目录表单
        </button>
        <button v-else-if="detail" class="dealer-nav-back" @click="detail = undefined">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />列表
        </button>
        <button v-else-if="creating" class="dealer-nav-back" @click="creating = false">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />取消
        </button>
        <button v-else class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          {{ detail?.name || (creating ? (choosing ? '选择商品' : '创建目录') : '商品目录') }}
        </h1>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </view>
      <view v-if="creating && choosing" class="catalog-stack">
        <view class="catalog-search">
          <component :is="browserInput" :value="productSearch" class="catalog-control catalog-search-input" aria-label="搜索商品" placeholder="商品名称或货号" @input="productSearch = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="findProducts()" />
          <button class="catalog-link" :disabled="loading" @click="findProducts()">
            查询
          </button>
        </view>
        <view v-for="product in productOptions" :key="product.id" class="catalog-card catalog-line">
          <view><strong>{{ product.name_zh }}</strong><text class="catalog-muted">{{ product.sku_no }}</text></view>
          <button class="catalog-link" :aria-pressed="selected.some(item => item.id === product.id)" @click="toggleProduct(product)">
            {{ selected.some(item => item.id === product.id) ? '移除' : '选择' }}
          </button>
        </view>
        <view v-if="!productOptions.length && !loading" class="catalog-message">
          暂无可选商品
        </view>
        <view v-if="productTotal > productLimit" class="catalog-line">
          <button class="catalog-link" :disabled="loading || productPage === 1" @click="findProducts(productPage - 1)">
            上一页
          </button>
          <text>{{ productPage }} / {{ Math.ceil(productTotal / productLimit) }}</text>
          <button class="catalog-link" :disabled="loading || productPage * productLimit >= productTotal" @click="findProducts(productPage + 1)">
            下一页
          </button>
        </view>
        <button class="catalog-link" @click="choosing = false">
          确定 · 已选 {{ selected.length }} 件
        </button>
      </view>
      <view v-else-if="creating && !detail" class="catalog-card">
        <label>目录名称<component :is="browserInput" :value="form.name" class="catalog-control" aria-label="目录名称" maxlength="255" @input="form.name = ($event.target as HTMLInputElement).value" /></label>
        <label>目录类型
          <select v-model="form.kind" class="catalog-control" :disabled="loading" @change="changeKind">
            <option value="PUBLIC">普通商品目录</option>
            <option value="DEALER" :disabled="!channels.length">经销商专属目录</option>
          </select>
        </label>
        <template v-if="form.kind === 'DEALER'">
          <label v-if="channels.length > 1">供货渠道
            <select v-model="form.store" class="catalog-control" :disabled="loading" @change="changeStore">
              <option value="">选择供货渠道</option>
              <option v-for="channel in channels" :key="channel.id" :value="String(channel.id)">{{ channel.name }}</option>
            </select>
          </label>
          <view v-if="form.store !== ''" class="catalog-search catalog-customer-search">
            <component :is="browserInput" :value="customerSearch" class="catalog-control catalog-search-input" aria-label="搜索经销商" placeholder="经销商名称或编号" @input="customerSearch = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="searchCustomers" />
            <button class="catalog-link" :disabled="loading" @click="searchCustomers">
              查找
            </button>
          </view>
          <label>经销商
            <select v-model="form.customer" class="catalog-control" :disabled="loading || form.store === ''" @change="selected = []">
              <option value="">选择经销商</option>
              <option v-for="customer in customers" :key="customer.id" :value="String(customer.id)">{{ customer.name_zh }}</option>
            </select>
          </label>
        </template>
        <label>版式
          <select v-model="form.template" class="catalog-control">
            <option v-for="item in templates" :key="item.value" :value="String(item.value)">{{ item.label }}</option>
          </select>
        </label>
        <label>有效期至<component :is="browserInput" :value="form.valid" class="catalog-control" type="date" @input="form.valid = ($event.target as HTMLInputElement).value" /></label>
        <label class="catalog-line">显示商品价格<component :is="browserInput" :checked="form.showPrice" type="checkbox" @change="form.showPrice = ($event.target as HTMLInputElement).checked" /></label>
        <template v-if="form.kind === 'PUBLIC' || form.customer">
          <label>商品范围
            <select v-model="productScope" class="catalog-control" aria-label="商品范围">
              <option value="MANUAL">手动选择</option>
              <option value="ALL">全部可售商品</option>
              <option value="CATEGORY">按分类选择</option>
              <option value="BRAND">按品牌选择</option>
            </select>
          </label>
          <label v-if="productScope === 'CATEGORY'">商品分类
            <select v-model="categoryId" class="catalog-control" aria-label="商品分类">
              <option value="">选择分类，包含其子分类</option>
              <option v-for="category in categories" :key="category.value" :value="String(category.value)">{{ category.label }}</option>
            </select>
          </label>
          <label v-if="productScope === 'BRAND'">商品品牌
            <select v-model="brandId" class="catalog-control" aria-label="商品品牌">
              <option value="">选择品牌</option>
              <option v-for="brand in brands" :key="brand.value" :value="String(brand.value)">{{ brand.label }}</option>
            </select>
          </label>
          <button v-if="productScope === 'MANUAL'" class="catalog-link" :disabled="loading" @click="findProducts()">
            选择商品 · 已选 {{ selected.length }} 件
          </button>
        </template>
        <view class="catalog-form-actions">
          <button class="catalog-link" :disabled="loading || !canSave" @click="submitForm(true)">
            保存前预览
          </button>
          <button class="catalog-link catalog-primary" :disabled="loading || !canSave" @click="submitForm()">
            保存目录
          </button>
        </view>
      </view>
      <view v-else-if="detail" class="catalog-stack">
        <text v-if="creating" class="catalog-muted">未保存的目录预览</text>
        <text v-if="detail.show_company_info && detail.template_snapshot?.company" class="catalog-company">{{ detail.template_snapshot.company }}</text>
        <text class="catalog-muted">有效期至 {{ detail.valid_until || '长期有效' }}</text>
        <view
          class="catalog-stack"
          :class="{ 'catalog-sheet': detail.template_snapshot?.layout === 'LIST', 'catalog-album': detail.template_snapshot?.layout === 'ALBUM' }"
        >
          <view v-for="product in detail.products" :key="product.sku_no" class="catalog-card catalog-product">
            <image v-if="(detail.show_image ?? detail.template_snapshot?.show_image) && product.pic_url" :src="product.pic_url" class="catalog-image" mode="aspectFit" />
            <view class="catalog-product-copy">
              <strong>{{ product.name_zh }}</strong>
              <text class="catalog-muted">{{ [product.sku_no, product.spec_zh, product.unit_name].filter(Boolean).join(' · ') }}</text>
              <text v-if="product.dealer_standard_price !== null" class="catalog-price">{{ product.currency_code }} {{ formatDealerMoney(product.dealer_standard_price) }} / {{ product.unit_name }}</text>
              <text v-for="tier in product.quantity_tiers" :key="tier.min_quantity" class="catalog-muted">
                {{ dealerQuantityRange(tier) }} · {{ formatDealerMoney(tier.price) }}
              </text>
            </view>
          </view>
        </view>
        <view v-if="!detail.products.length" class="catalog-message">
          暂无可展示商品
        </view>
      </view>
      <view v-else class="catalog-stack">
        <view v-if="staff" class="catalog-filters" aria-label="目录类型">
          <button v-for="item in kinds" :key="item.key" class="catalog-link" :aria-pressed="kind === item.key" :disabled="loading" @click="filterKind(item.key)">
            {{ item.label }}
          </button>
        </view>
        <button v-if="staffCanCreate" class="catalog-link catalog-primary" :disabled="loading" @click="create">
          创建目录
        </button>
        <view class="catalog-search">
          <component :is="browserInput" :value="keyword" class="catalog-control catalog-search-input" aria-label="搜索目录名称" placeholder="搜索目录名称" @input="keyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="load()" />
          <button class="catalog-link" :disabled="loading" @click="load()">
            查询
          </button>
        </view>
        <view class="catalog-filters catalog-status-filters" aria-label="目录状态">
          <button v-for="(label, key) in statusLabels" :key="key" class="catalog-link" :aria-pressed="(status || 'ALL') === key" :disabled="loading" @click="filter(key === 'ALL' ? '' : key)">
            <text>{{ label }}</text><text class="catalog-status-count">{{ statusCounts[key] }}</text>
          </button>
        </view>
        <view v-for="row in rows" :key="row.id" class="catalog-card">
          <view class="catalog-line">
            <strong>{{ row.name }}</strong><text class="dealer-pill" :class="statusTone[row.status]">{{ statusLabels[row.status] }}</text>
          </view>
          <text v-if="staff && row.channel" class="catalog-muted">{{ row.channel }}</text>
          <text v-if="row.status === 'ACCESS_CHANGED'" class="catalog-muted">
            {{ staff ? '请在商户后台重新选择当前可售的商品。' : '该目录的商品授权已变更，请联系供货方更新。' }}
          </text>
          <view class="catalog-line">
            <text class="catalog-muted">{{ row.valid_until || '长期有效' }}</text>
            <button v-if="row.status === 'ACTIVE' || (staff && row.status !== 'ACCESS_CHANGED')" class="catalog-link" :disabled="loading" @click="open(row)">
              查看目录
            </button>
          </view>
        </view>
        <view v-if="!rows.length && !error" class="catalog-message">
          {{ loading ? '正在读取目录' : '暂无商品目录' }}
        </view>
        <view v-if="total > 12" class="catalog-line">
          <button class="catalog-link" :disabled="loading || page <= 1" @click="load(page - 1)">
            上一页
          </button>
          <text>{{ page }} / {{ Math.ceil(total / 12) }}</text>
          <button class="catalog-link" :disabled="loading || page * 12 >= total" @click="load(page + 1)">
            下一页
          </button>
        </view>
      </view>
    </main>
    <DealerNavigation v-if="!staff" active="catalogs" />
  </view>
</template>

<style scoped>
.catalog-page {
  max-width: 900px;
}
.catalog-status-filters {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  justify-items: stretch;
}
.catalog-status-filters .catalog-link {
  gap: 4px;
  padding-inline: 7px;
}
.catalog-status-count {
  font-weight: 700;
}
.catalog-header {
  margin-bottom: 14px;
}
.catalog-stack,
.catalog-card {
  display: grid;
  gap: 10px;
}
.catalog-card,
.catalog-search {
  min-width: 0;
  padding: 16px;
  background: var(--dealer-paper);
  border: 1px solid color-mix(in srgb, var(--dealer-rule) 72%, transparent);
  border-radius: var(--dealer-radius);
  box-shadow: var(--dealer-card-shadow);
  overflow-wrap: anywhere;
}
.catalog-image {
  width: 100%;
  height: 150px;
  border-radius: var(--radius-sm);
  background: var(--dealer-raised);
}
.catalog-product-copy {
  display: grid;
  gap: 5px;
  min-width: 0;
}
.catalog-company {
  font-weight: 600;
}
.catalog-album .catalog-image {
  height: 220px;
}
.catalog-sheet .catalog-product:has(.catalog-image) {
  grid-template-columns: 64px minmax(0, 1fr);
  align-items: start;
}
.catalog-sheet .catalog-image {
  height: 64px;
}
.catalog-price {
  color: var(--dealer-accent);
  font-weight: 700;
}
.catalog-card label {
  display: grid;
  gap: 5px;
}
.catalog-card label.catalog-line {
  display: flex;
}
.catalog-form-actions {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}
.catalog-warning {
  color: var(--dealer-warn);
  font-size: 13px;
  flex-shrink: 0;
}
.catalog-control {
  box-sizing: border-box;
  width: 100%;
  min-height: var(--dealer-control-height);
  padding: 8px 12px;
  border: 1px solid var(--dealer-rule);
  border-radius: var(--dealer-control-radius);
  background: var(--dealer-control-fill);
  color: var(--dealer-ink);
}
.catalog-control:focus {
  outline: 2px solid var(--dealer-focus);
  outline-offset: 0;
  background: var(--dealer-paper);
}
.catalog-customer-search {
  padding: 0;
  border: 0;
  box-shadow: none;
  background: transparent;
}
.catalog-link.catalog-primary {
  color: var(--dealer-on-accent);
  background: var(--dealer-accent);
}
.catalog-line,
.catalog-search,
.catalog-filters {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.catalog-filters {
  flex-wrap: wrap;
  justify-content: flex-start;
}
.catalog-search-input {
  flex: 1;
  min-width: 0;
}
.catalog-muted {
  color: var(--dealer-muted);
  font-size: 13px;
}
.catalog-message {
  padding: 20px 12px;
  text-align: center;
  color: var(--dealer-muted);
}
.catalog-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: var(--size-touch);
  margin: 0;
  padding: 4px 12px;
  border: 0;
  border-radius: var(--dealer-control-radius);
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
}
.catalog-link[aria-pressed='true'] {
  background: var(--dealer-accent);
  color: var(--dealer-on-accent);
}
.catalog-link[disabled] {
  background: var(--dealer-disabled-bg);
  color: var(--dealer-disabled-ink);
  cursor: not-allowed;
}
.catalog-link[aria-pressed='true'][disabled] {
  box-shadow: inset 0 0 0 1px currentColor;
}
</style>
