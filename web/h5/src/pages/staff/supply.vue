<script setup lang="ts">
import { formatDealerMoney } from '@/api/dealer'
import { staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '门店补货' } })

interface Supply {
  id: number
  status: 'PENDING' | 'CONFIRMED' | 'COMPLETED'
  created_at: string
}
interface SupplyItem {
  id: number
  name_zh: string
  unit_code: string
  quantity: number
}
interface SupplyBatch {
  id: number
  action: 'SHIP' | 'RECEIVE' | 'SHORT' | 'RETURN'
  shipment_id: number | null
  created_at: string
  items: SupplyItem[]
}
interface SupplyDetail extends Supply {
  items: SupplyItem[]
  events: SupplyBatch[]
  payables?: Array<{ id: number, payable_no: string, total_amount: string, paid_amount: string }>
}
const endpoint = '/api/stores/replenishments'
const statuses = { PENDING: '待确认', CONFIRMED: '履约中', COMPLETED: '已完成' }
const statusTone = { PENDING: 'dealer-pill--transfer', CONFIRMED: 'dealer-pill--accent', COMPLETED: 'dealer-pill--success' } as const
const stores = ref<Array<{ id: number, name: string, enabled: number }>>([])
const storeId = ref(0)
const store = computed(() => stores.value.find(item => item.id === storeId.value))
const orders = ref<Supply[]>([])
const total = ref(0)
const page = ref(1)
const detail = ref<SupplyDetail>()
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const notice = ref('')
const editor = ref<{ mode: 'request' | 'receive', shipment?: number, key: string }>()
const lines = ref<Array<{ id: number, name: string, quantity: number | string, max: number, unit?: string }>>([])
const search = ref('')
const products = ref<Array<{ id: number, label: string }>>([])
const valid = computed(() => lines.value.some(line => Number(line.quantity) > 0)
  && lines.value.every(line => Number.isInteger(Number(line.quantity)) && Number(line.quantity) >= 0 && Number(line.quantity) <= line.max))
const batches = computed(() => {
  if (!detail.value)
    return []
  const accounted = new Map<string, number>()
  for (const event of detail.value.events) {
    if (event.action !== 'RECEIVE' && event.action !== 'SHORT')
      continue
    for (const line of event.items) {
      const key = `${event.shipment_id}-${line.id}`
      accounted.set(key, (accounted.get(key) ?? 0) + line.quantity)
    }
  }
  return detail.value.events.filter(event => event.action === 'SHIP').map(event => ({
    ...event,
    items: event.items.map(line => ({ ...line, remaining: line.quantity - (accounted.get(`${event.id}-${line.id}`) ?? 0) })),
  }))
})

async function load(next = 1, id?: number) {
  if (loading.value)
    return
  loading.value = true
  error.value = ''
  try {
    if (!stores.value.length) {
      for (let current = 1; ; current++) {
        const result = await staffRequest<{ records: typeof stores.value, total: number }>('/api/stores', { query: { mode: 'INDEPENDENT', page: current, limit: 100 } })
        stores.value.push(...result.records)
        if (stores.value.length >= result.total)
          break
      }
      storeId.value = stores.value[0]?.id ?? 0
    }
    if (!storeId.value)
      return
    if (id) {
      detail.value = (await staffRequest<{ order: SupplyDetail }>(endpoint, { query: { store_id: storeId.value, id } })).order
    }
    else {
      const result = await staffRequest<{ records: Supply[], total: number }>(endpoint, { query: { store_id: storeId.value, page: next } })
      orders.value = next === 1 ? result.records : [...orders.value, ...result.records]
      total.value = result.total
      page.value = next
      detail.value = undefined
    }
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

async function searchProducts() {
  if (loading.value)
    return
  loading.value = true
  error.value = ''
  try {
    products.value = (await staffRequest<{ items: typeof products.value }>(endpoint, { query: { store_id: storeId.value, kind: 'product', keyword: search.value.trim() } })).items
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

function edit(batch?: typeof batches.value[number]) {
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')
  const key = `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`
  notice.value = ''
  error.value = ''
  editor.value = { mode: batch ? 'receive' : 'request', shipment: batch?.id, key }
  lines.value = batch?.items.filter(line => line.remaining > 0).map(line => ({
    id: line.id,
    name: line.name_zh,
    unit: line.unit_code,
    max: line.remaining,
    quantity: '',
  })) ?? []
  if (!batch) {
    products.value = []
    search.value = ''
    void searchProducts()
  }
}

function fillAllReceive() {
  for (const line of lines.value)
    line.quantity = line.max
}

async function save() {
  if (!editor.value || !valid.value || loading.value || saving.value)
    return
  const { mode, shipment, key } = editor.value
  saving.value = true
  error.value = ''
  let record: number
  try {
    const result = await staffRequest<{ id: number }>(endpoint, { method: 'POST', data: {
      action: mode,
      store_id: storeId.value,
      id: detail.value?.id,
      shipment_id: shipment,
      request_id: key,
      items: lines.value.filter(line => Number(line.quantity) > 0).map(line => ({ product_id: line.id, quantity: Number(line.quantity) })),
    } })
    record = mode === 'request' ? result.id : detail.value!.id
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    error.value = (failure as Error).message
    return
  }
  finally {
    saving.value = false
  }
  editor.value = undefined
  notice.value = mode === 'request' ? '补货申请已提交' : '本批收货已入库'
  await load(1, record)
}

function goBack() {
  if (editor.value) {
    editor.value = undefined
    error.value = ''
    return
  }
  if (detail.value) {
    detail.value = undefined
    notice.value = ''
    void load()
    return
  }
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/staff/index' })
}

onShow(() => {
  if (!staffSession()) {
    uni.redirectTo({ url: '/pages/login/index?staff=1' })
    return
  }
  if (!editor.value)
    void load(1, detail.value?.id)
})
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell supply-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          门店补货
        </h1>
      </header>
      <label v-if="stores.length && !detail && !editor" class="dealer-field">
        独立经营门店
        <select v-model.number="storeId" :disabled="loading" @change="notice = ''; load()">
          <option v-for="item in stores" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
      <view v-if="loading || saving" class="dealer-micro dealer-block" role="status">
        {{ saving ? '正在提交…' : '正在加载…' }}
      </view>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </view>
      <view v-if="notice" class="dealer-banner dealer-banner--success dealer-block" role="status">
        {{ notice }}
      </view>

      <section v-if="editor" class="dealer-paper dealer-block" :aria-busy="loading || saving">
        <view class="dealer-section-head">
          <h2 class="dealer-heading">
            {{ editor.mode === 'request' ? '申请补货' : `收货批次 #${editor.shipment}` }}
          </h2>
          <button v-if="editor.mode === 'receive'" class="dealer-button" :disabled="loading || saving" @click="fillAllReceive">
            全部收齐
          </button>
          <button v-else class="dealer-button" :disabled="loading || saving" @click="editor = undefined; error = ''">
            返回
          </button>
        </view>
        <view class="dealer-micro">
          {{ store?.name }}
        </view>
        <template v-if="editor.mode === 'request'">
          <view class="dealer-search dealer-block" role="search">
            <text class="dealer-icon i-carbon-search" aria-hidden="true" />
            <input v-model="search" aria-label="搜索补货商品" placeholder="商品名称" confirm-type="search" :disabled="loading" @confirm="searchProducts">
            <button class="dealer-button" :disabled="loading" @click="searchProducts">
              查询
            </button>
          </view>
          <view v-if="!loading && !products.length" class="dealer-micro dealer-block">
            没有匹配的可补货商品
          </view>
          <view v-for="product in products" :key="product.id" class="dealer-rule-row dealer-summary-line">
            <text>{{ product.label }}</text>
            <button class="dealer-button" :disabled="loading || lines.length >= 100 || lines.some(line => line.id === product.id)" @click="lines.push({ id: product.id, name: product.label, quantity: 1, max: 999999 })">
              加入
            </button>
          </view>
        </template>
        <view v-for="(line, index) in lines" :key="line.id" class="dealer-rule-row supply-line">
          <view class="supply-line-name">
            <view>{{ line.name }}</view>
            <text v-if="editor.mode === 'receive'" class="dealer-micro">待收 {{ line.max }} {{ line.unit }}</text>
          </view>
          <input v-model.number="line.quantity" class="dealer-control supply-line-input" type="number" inputmode="numeric" min="0" :max="line.max" step="1" :aria-label="`${line.name} ${editor.mode === 'request' ? '补货数量' : '本次收货数量'}`" :disabled="loading || saving" placeholder="0">
          <button v-if="editor.mode === 'request'" class="dealer-button dealer-button--plain" :disabled="loading || saving" @click="lines.splice(index, 1)">
            移除
          </button>
        </view>
        <button class="dealer-button dealer-button--primary dealer-block" :disabled="loading || saving || !valid" @click="save">
          {{ editor.mode === 'request' ? '提交补货申请' : '确认批次收货' }}
        </button>
      </section>

      <template v-else-if="detail">
        <view class="dealer-paper dealer-block">
          <view class="dealer-section-head">
            <h2 class="dealer-heading">
              补货单 #{{ detail.id }}
            </h2>
            <text class="dealer-pill" :class="statusTone[detail.status]">{{ statuses[detail.status] }}</text>
          </view>
          <view class="dealer-micro">
            {{ store?.name }} · {{ detail.created_at }}
          </view>
          <view v-for="line in detail.items" :key="line.id" class="dealer-rule-row dealer-summary-line">
            <text>{{ line.name_zh }}</text><text class="dealer-figure">申请 {{ line.quantity }} {{ line.unit_code }}</text>
          </view>
          <button class="dealer-button dealer-block" :disabled="loading" @click="notice = ''; load()">
            返回补货列表
          </button>
        </view>
        <view v-for="batch in batches" :key="batch.id" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            发货批次 {{ batch.id }}
          </h2>
          <view class="dealer-micro">
            {{ batch.created_at }}
          </view>
          <view v-for="line in batch.items" :key="line.id" class="dealer-rule-row">
            <view>{{ line.name_zh }}</view>
            <view class="dealer-micro dealer-figure">
              发出 {{ line.quantity }} · 待收 {{ line.remaining }} {{ line.unit_code }}
            </view>
          </view>
          <button v-if="detail.status === 'CONFIRMED' && batch.items.some(line => line.remaining > 0)" class="dealer-button dealer-button--primary dealer-block" :disabled="loading" @click="edit(batch)">
            登记收货
          </button>
        </view>
        <view v-if="detail.payables?.length" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            本门店补货应付
          </h2>
          <view v-for="bill in detail.payables" :key="bill.id" class="dealer-rule-row">
            <view>{{ bill.payable_no }}</view>
            <view class="dealer-summary-line dealer-figure">
              <text>应付 ¥{{ formatDealerMoney(bill.total_amount) }}</text><text>已付 ¥{{ formatDealerMoney(bill.paid_amount) }}</text>
            </view>
          </view>
        </view>
      </template>

      <template v-else-if="store">
        <button v-if="store.enabled" class="dealer-button dealer-button--primary dealer-block" :disabled="loading" @click="edit()">
          申请补货
        </button>
        <view v-else class="dealer-banner dealer-banner--warn dealer-block">
          该门店当前已停用，仅可查看历史补货记录。
        </view>
        <view v-if="!loading && !orders.length && !error" class="dealer-empty">
          当前门店暂无补货记录
        </view>
        <view v-for="order in orders" :key="order.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <strong>补货单 #{{ order.id }}</strong><text class="dealer-pill" :class="statusTone[order.status]">{{ statuses[order.status] }}</text>
          </view>
          <view class="dealer-summary-line">
            <text class="dealer-micro">{{ order.created_at }}</text>
            <button class="dealer-button dealer-button--plain" :disabled="loading" @click="load(1, order.id)">
              查看详情
            </button>
          </view>
        </view>
        <button v-if="orders.length < total" class="dealer-button dealer-block" :disabled="loading" @click="load(page + 1)">
          查看更多补货单
        </button>
      </template>
      <view v-else-if="!loading && !error" class="dealer-empty">
        当前账号没有可访问的独立门店
      </view>
      <button v-if="error && !loading && !editor" class="dealer-button dealer-block" @click="load(1, detail?.id)">
        重试
      </button>
    </view>
  </view>
</template>

<style scoped>
.supply-shell {
  max-width: var(--staff-measure);
}
.supply-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
}
.supply-line-name {
  flex: 1 1 140px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.supply-line-input {
  width: 92px;
  margin-top: 0;
}
</style>
