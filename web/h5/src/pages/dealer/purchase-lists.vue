<script setup lang="ts">
import type { CartLine, DealerCartImport, DealerProduct } from '@/api/dealer'
import { addDealerCartImport, dealerCartKey, dealerMinimumOrder, fetchDealerCartDetails, fetchDealerCatalog, formatDealerMoney, previewDealerCartImport } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import DealerSearchInput from '@/components/dealer-search-input.vue'
import { http } from '@/http/http'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '采购清单' } })

const kinds = { REGULAR: '常购清单', PLANNED: '采购计划', BACKORDER: '缺货待订' } as const
type Kind = keyof typeof kinds
interface Summary {
  id: number
  name: string
  kind: Kind
  planned_date: string | null
  item_count: number
}
interface Form extends Omit<Summary, 'item_count'> {
  items: Array<CartLine & { product: Pick<DealerProduct, 'name_zh' | 'sku_no' | 'product_no' | 'unit_code'> | null }>
}
interface Review extends Omit<DealerCartImport, 'errors'> {
  errors: Array<{ product_id: number, unit_code?: string, message: string }>
  shortages: number[]
}

const endpoint = '/api/dealer/purchase-lists'
const user = useUserStore()
const channel = computed(() => user.dealerChannel)
const canOrder = computed(() => channel.value?.abilities.includes('order'))
const lists = ref<Summary[]>([])
const keyword = ref('')
const kind = ref<Kind | ''>('')
const page = ref(1)
const total = ref(0)
const form = ref<Form>()
const review = ref<Review>()
const reviewId = ref(0)
const deleting = ref<Summary>()
const selecting = ref(false)
const itemKeyword = ref('')
const bulk = ref('')
const products = ref<DealerProduct[]>([])
const selectedKeys = computed(() => new Set(form.value?.items.map(dealerCartKey)))
const choices = computed(() => products.value.map(product => ({
  product,
  units: [{ unit_code: product.unit_code, factor: 1 }, ...(product.order_units ?? [])].map(({ unit_code, factor }) => {
    const line = { product_id: product.id, unit_code: unit_code === product.unit_code ? undefined : unit_code }
    return { ...line, key: dealerCartKey(line), factor, label: unit_code }
  }),
})))
const productPage = ref(1)
const productTotal = ref(0)
const productTerm = ref('')
const busy = ref(false)
const loaded = ref(false)
const error = ref('')
const browserInput = 'input'
const browserTextarea = 'textarea'

/** 查询当前账号和渠道的清单。 */
async function load(next = 1) {
  if (!channel.value || busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    const result = await http.get<{ records: Summary[], total: number }>(endpoint, {
      store_id: channel.value.id,
      page: next,
      keyword: keyword.value.trim(),
      kind: kind.value,
    })
    lists.value = next === 1 ? result.records : [...lists.value, ...result.records]
    total.value = result.total
    page.value = next
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

async function open() {
  try {
    await user.fetchUserInfo()
    if (canOrder.value)
      await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loaded.value = true
  }
}

/** 载入编辑、复制或从订货车创建的草稿。 */
async function edit(id = 0, mode: 'edit' | 'copy' | 'cart' = 'edit') {
  if (!channel.value || busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    const store_id = channel.value.id
    const draft = id
      ? await http.get<Form>(endpoint, { store_id, id })
      : { id: 0, name: '', kind: 'REGULAR' as const, planned_date: null, items: [] }
    if (mode === 'copy') {
      draft.id = 0
      draft.name = `${Array.from(draft.name).slice(0, 77).join('')} 副本`
    }
    if (mode === 'cart')
      draft.items = (await fetchDealerCartDetails(store_id)).items
    form.value = draft
    review.value = undefined
    bulk.value = ''
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

/** 从当前渠道目录分页选品，保存前可继续修改计划数量。 */
async function findProducts(next = 1) {
  if (!channel.value || busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    const term = next === 1 ? itemKeyword.value.trim() : productTerm.value
    const result = await fetchDealerCatalog(channel.value.id, term, next, 0, undefined, undefined, true)
    products.value = next === 1 ? result.records : [...products.value, ...result.records]
    productTotal.value = result.total
    productPage.value = next
    productTerm.value = term
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

function pick(product: DealerProduct, unit: typeof choices.value[number]['units'][number]) {
  if (!form.value || selectedKeys.value.has(unit.key))
    return
  form.value.items.push({ product_id: product.id, unit_code: unit.unit_code, quantity: dealerMinimumOrder(product, unit.factor), product })
}

/** 批量录入先校验编码和单位，再写入清单草稿。 */
async function pickBulk() {
  if (!channel.value || !form.value || busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    const result = await previewDealerCartImport(channel.value.id, bulk.value, undefined, true)
    if (result.errors.length) {
      error.value = result.errors.map(({ line, message }) => `第 ${line} 行 ${message}`).join('\n')
      return
    }
    for (const item of result.items) {
      const current = form.value.items.find(line => dealerCartKey(line) === dealerCartKey(item))
      if (current) {
        current.quantity = item.quantity
      }
      else {
        form.value.items.push({ product_id: item.product_id, quantity: item.quantity, unit_code: item.unit_code, product: { name_zh: item.name, sku_no: item.sku, product_no: item.sku, unit_code: item.base_unit } })
      }
    }
    bulk.value = ''
    selecting.value = false
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

/** 保存和删除只影响清单。 */
async function save() {
  if (!channel.value || busy.value || (!form.value && !deleting.value))
    return
  if (form.value && form.value.items.some(item => !Number.isInteger(Number(item.quantity)) || Number(item.quantity) <= 0)) {
    error.value = '请确保所有商品的计划数量为正整数。'
    uni.showToast({ title: error.value, icon: 'none' })
    return
  }
  const isDelete = Boolean(deleting.value)
  busy.value = true
  error.value = ''
  const store_id = channel.value.id
  try {
    await http.post(endpoint, deleting.value
      ? { store_id, id: deleting.value.id, action: 'delete' }
      : { ...form.value, store_id, items: form.value!.items.map(({ product_id, quantity, unit_code }) => ({ product_id, quantity: Number(quantity), unit_code })) })
    form.value = undefined
    deleting.value = undefined
    uni.showToast({ title: isDelete ? '已删除清单' : '清单已保存', icon: 'success' })
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
    return
  }
  finally {
    busy.value = false
  }
  await load()
}

/** 再次加购只使用当时的渠道权限、有效价格和数量约束。 */
async function reorder(id?: number) {
  if (!channel.value || busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    const store_id = channel.value.id
    if (id !== undefined) {
      review.value = await http.get<Review>(endpoint, { store_id, id, preview: 1 })
      reviewId.value = id
    }
    else if (review.value?.preview_key) {
      const { preview_key, items } = review.value
      await addDealerCartImport(store_id, items.map(({ product_id, quantity, unit_code }) => ({ product_id, quantity, unit_code })), preview_key)
      uni.showToast({ title: '已加入订货车', icon: 'success' })
      uni.redirectTo({ url: '/pages/dealer/cart' })
    }
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    busy.value = false
  }
}

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/index/index' })
}

onShow(open)
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell purchase-list-shell">
      <header class="market-page-head">
        <view class="dealer-nav-head">
          <button class="dealer-nav-back" @click="goBack">
            <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
          </button>
          <h1 class="dealer-title">
            采购清单
          </h1>
        </view>
        <navigator v-if="canOrder" class="dealer-button" url="/pages/dealer/quick-order" open-type="redirect">
          快速订货
        </navigator>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block purchase-list-error" role="alert">
        {{ error }}
      </view>
      <view v-if="!loaded" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取采购清单">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="!canOrder" class="dealer-empty">
        当前账号暂未开放订货。
      </view>
      <section v-else-if="deleting" class="dealer-paper dealer-block" aria-label="删除采购清单">
        <h2 class="dealer-heading">
          删除「{{ deleting.name }}」？
        </h2>
        <view class="purchase-list-actions dealer-rule-row">
          <button class="dealer-button" :disabled="busy" @click="deleting = undefined">
            取消
          </button>
          <button class="dealer-button dealer-button--danger" :disabled="busy" @click="save">
            确认删除
          </button>
        </view>
      </section>
      <section v-else-if="review" class="dealer-paper dealer-block" aria-label="核对清单加购">
        <h2 class="dealer-heading">
          核对清单加购
        </h2>
        <view v-for="item in review.errors" :key="dealerCartKey(item)" class="dealer-error dealer-rule-row">
          <strong v-if="item.product_id">商品 {{ item.product_id }} · {{ item.unit_code || '基本单位' }}：</strong>{{ item.message }}
        </view>
        <view v-for="item in review.items" :key="dealerCartKey(item)" class="dealer-rule-row">
          <view class="dealer-summary-line">
            <strong>{{ item.name }}</strong><strong>¥{{ formatDealerMoney(item.unit_price) }} / {{ item.unit }}</strong>
          </view>
          <text class="dealer-micro">原有 {{ item.cart_quantity }} + 本次 {{ item.quantity }} = {{ item.merged_quantity }} {{ item.unit }}</text>
          <view class="dealer-micro">
            <template v-if="item.unit_code">
              1 {{ item.unit }} = {{ item.unit_factor }} {{ item.base_unit }} ·
            </template>合并小计 ¥{{ formatDealerMoney(item.amount) }}
          </view>
          <view v-if="review.shortages.includes(item.product_id)" class="dealer-micro dealer-error">
            当前库存不足，交货数量以订单确认结果为准。
          </view>
        </view>
        <view class="purchase-list-actions dealer-rule-row">
          <button class="dealer-button" :disabled="busy" @click="review = undefined; error = ''">
            返回清单
          </button>
          <button v-if="review.errors.length" class="dealer-button dealer-button--primary" :disabled="busy" @click="edit(reviewId)">
            修改清单
          </button>
          <button v-else-if="error" class="dealer-button dealer-button--primary" :disabled="busy" @click="reorder(reviewId)">
            重新核对
          </button>
          <button v-else class="dealer-button dealer-button--primary" :disabled="busy || !review.preview_key" @click="reorder()">
            确认加入订货车
          </button>
        </view>
      </section>
      <section v-else-if="form && selecting" class="dealer-paper dealer-block" aria-label="选择商品">
        <view class="dealer-section-head">
          <h2 class="dealer-heading">
            选择商品
          </h2>
          <button class="dealer-button" :disabled="busy" @click="selecting = false; error = ''">
            返回清单明细
          </button>
        </view>
        <view class="dealer-search dealer-rule-row">
          <DealerSearchInput v-model="itemKeyword" label="商品关键词" placeholder="商品名、货号或条码" :disabled="busy" @confirm="findProducts()" />
          <button class="dealer-button" :disabled="busy" @click="findProducts()">
            搜索商品
          </button>
        </view>
        <view v-for="{ product, units } in choices" :key="product.id" class="dealer-rule-row">
          <strong>{{ product.name_zh }}</strong>
          <view class="dealer-micro">
            {{ product.sku_no || product.product_no }}
          </view>
          <view class="purchase-list-actions dealer-rule-row">
            <button v-for="unit in units" :key="unit.key" class="dealer-button" :disabled="busy || selectedKeys.has(unit.key)" @click="pick(product, unit)">
              {{ selectedKeys.has(unit.key) ? '已选择' : '选入' }} {{ unit.label }}<template v-if="unit.unit_code">
                （{{ unit.factor }} {{ product.unit_code }}）
              </template>
            </button>
          </view>
        </view>
        <button v-if="products.length < productTotal" class="dealer-button" :disabled="busy" @click="findProducts(productPage + 1)">
          加载更多商品
        </button>
        <label class="dealer-field dealer-rule-row">
          批量录入
          <!-- #ifdef H5 -->
          <component :is="browserTextarea" :value="bulk" aria-label="批量录入" class="dealer-input" placeholder="货号(SKU) | 单位 | 数量" @input="bulk = ($event.target as HTMLTextAreaElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <textarea v-model="bulk" aria-label="批量录入" :maxlength="-1" class="dealer-input" placeholder="货号(SKU) | 单位 | 数量" />
          <!-- #endif -->
        </label>
        <button class="dealer-button" :disabled="busy || !bulk.trim()" @click="pickBulk">
          解析并选入清单
        </button>
      </section>
      <section v-else-if="form" class="dealer-paper dealer-block" aria-label="清单明细">
        <h2 class="dealer-heading">
          {{ form.id ? '编辑采购清单' : '新建采购清单' }}
        </h2>
        <label class="dealer-field">
          清单名称
          <!-- #ifdef H5 -->
          <component :is="browserInput" :value="form.name" aria-label="清单名称" class="dealer-input" :maxlength="80" :disabled="busy" @input="form.name = ($event.target as HTMLInputElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <input v-model="form.name" aria-label="清单名称" class="dealer-input" :maxlength="80" :disabled="busy">
          <!-- #endif -->
        </label>
        <label class="dealer-field">
          清单类型
          <select v-model="form.kind" aria-label="清单类型">
            <option v-for="(label, value) in kinds" :key="value" :value="value">{{ label }}</option>
          </select>
        </label>
        <label class="dealer-field">计划日期
          <component :is="browserInput" type="date" aria-label="计划日期" :value="form.planned_date" @change="form.planned_date = ($event.target as HTMLInputElement).value || null" />
        </label>
        <view v-for="(item, index) in form.items" :key="dealerCartKey(item)" class="dealer-rule-row">
          <view class="dealer-summary-line">
            <strong>{{ item.product?.name_zh || `商品 ${item.product_id} 当前不可订` }}</strong>
            <button class="dealer-button" :disabled="busy" @click="form.items.splice(index, 1)">
              移除
            </button>
          </view>
          <label class="dealer-field">计划数量 {{ item.unit_code ?? item.product?.unit_code }}
            <input v-model.number="item.quantity" aria-label="计划数量" type="number" class="dealer-input" :disabled="busy">
          </label>
        </view>
        <view class="purchase-list-actions dealer-rule-row">
          <button class="dealer-button" :disabled="busy" @click="form = undefined; error = ''">
            取消
          </button>
          <button class="dealer-button" :disabled="busy" @click="selecting = true; findProducts()">
            选择商品
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="busy || !form.name.trim() || !form.items.length" @click="save">
            保存清单
          </button>
        </view>
      </section>
      <template v-else>
        <view class="purchase-list-actions dealer-block">
          <button class="dealer-button" :disabled="busy" @click="edit(0, 'cart')">
            从订货车新建
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="busy" @click="edit()">
            新建清单
          </button>
        </view>
        <label class="dealer-field">
          清单类型
          <select v-model="kind" aria-label="筛选清单类型" :disabled="busy" @change="load()">
            <option value="">全部类型</option>
            <option v-for="(label, value) in kinds" :key="value" :value="value">{{ label }}</option>
          </select>
        </label>
        <view class="dealer-search dealer-block">
          <DealerSearchInput v-model="keyword" label="清单关键词" placeholder="搜索清单名称" :disabled="busy" @confirm="load()" />
          <button class="dealer-button" :disabled="busy" @click="load()">
            查询
          </button>
        </view>
        <view v-if="!lists.length && !busy && !error" class="dealer-empty">
          暂无采购清单。
        </view>
        <article v-for="list in lists" :key="list.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <strong>{{ list.name }}</strong><text class="dealer-pill">{{ kinds[list.kind] }}</text>
          </view>
          <view class="dealer-micro">
            {{ list.item_count }} 项<template v-if="list.planned_date">
              · 计划 {{ list.planned_date }}
            </template>
          </view>
          <view class="purchase-list-actions dealer-rule-row">
            <button class="dealer-button" :disabled="busy" @click="edit(list.id)">
              详情与编辑
            </button>
            <button class="dealer-button" :disabled="busy" @click="edit(list.id, 'copy')">
              复制
            </button>
            <button class="dealer-button" :disabled="busy" @click="deleting = list; error = ''">
              删除
            </button>
            <button class="dealer-button dealer-button--primary" :disabled="busy" @click="reorder(list.id)">
              加入订货车
            </button>
          </view>
        </article>
        <button v-if="lists.length < total" class="dealer-button" :disabled="busy" @click="load(page + 1)">
          加载更多清单
        </button>
      </template>
    </main>
    <DealerNavigation active="quick" />
  </view>
</template>

<style scoped>
.purchase-list-shell {
  max-width: 900px;
}
.purchase-list-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.purchase-list-actions > .dealer-button {
  margin: 0;
}
.purchase-list-error {
  white-space: pre-line;
}
</style>
