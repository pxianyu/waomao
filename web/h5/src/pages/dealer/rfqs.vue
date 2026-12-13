<script setup lang="ts">
import type { DealerChannel, DealerProduct, DealerProfile, DealerRfq } from '@/api/dealer'
import { acceptDealerRfq, closeDealerRfq, createDealerRfq, fetchDealerCatalog, fetchDealerRfq, fetchDealerRfqs, formatDealerMoney, messageDealerRfq } from '@/api/dealer'
import type { StaffProfile } from '@/api/staff'
import { staffRequest, staffSession } from '@/api/staff'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '询价' } })

const browserInput = 'input'
const browserTextarea = 'textarea'
const user = useUserStore()
const staff = ref(false)
const createMode = ref(false)
const current = ref<DealerRfq>()
const rows = ref<DealerRfq[]>([])
const total = ref(0)
const page = ref(1)
const status = ref('')
const keyword = ref('')
const loading = ref(false)
const error = ref('')
const channels = ref<DealerChannel[]>([])
const storeId = ref<number>()
const staffPermissions = ref<string[]>([])
const productKeyword = ref('')
const products = ref<DealerProduct[]>([])
const selected = ref<Array<DealerProduct & { quantity: number }>>([])
const requestedDate = ref('')
const customerPo = ref('')
const deliveryLocation = ref('')
const requirement = ref('')
const reply = ref('')
const validUntil = ref('')
const terms = ref('')
const listChannel = ref(-1)
const statusLabels: Record<string, string> = {
  PENDING: '待报价',
  QUOTED: '已报价',
  NEGOTIATING: '协商中',
  CONVERTED: '已转单',
  EXPIRED: '已过期',
  CLOSED: '已关闭',
}

const orderChannels = computed(() => channels.value.filter(channel => channel.abilities.includes('order')))
const canSubmit = computed(() => selected.value.length > 0 && selected.value.every(item =>
  Number.isInteger(item.quantity) && item.quantity >= 1 && item.quantity <= 999999,
))
const active = computed(() => !!current.value && !['CONVERTED', 'CLOSED'].includes(current.value.status))
const canUpdate = computed(() => staffPermissions.value.includes('*') || staffPermissions.value.includes('waimao.page.dealer_rfqs.update'))
const canQuote = computed(() => staff.value && active.value && current.value?.current_quote?.status !== 'ACCEPTED' && (staffPermissions.value.includes('*') || (
  staffPermissions.value.includes('waimao.page.dealer_rfqs.create')
  && staffPermissions.value.some(permission => ['waimao.page.dealer_quotes.publish', 'waimao.page.dealer_quotes.approve'].includes(permission))
)))
let lastSubmission = ''
let requestId = ''

async function load(next = 1) {
  if (loading.value)
    return
  loading.value = true
  error.value = ''
  try {
    const query = { page: next, status: status.value, keyword: keyword.value.trim() }
    const result = staff.value
      ? await staffRequest<{ records: DealerRfq[], total: number }>('/api/dealer-rfqs', {
          query: { ...query, store_id: listChannel.value },
        })
      : await fetchDealerRfqs(query)
    rows.value = next === 1 ? result.records : [...rows.value, ...result.records]
    total.value = result.total
    page.value = next
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

async function open(id: number) {
  loading.value = true
  error.value = ''
  try {
    const result = staff.value
      ? await staffRequest<{ rfq: DealerRfq }>('/api/dealer-rfqs', { query: { id } })
      : await fetchDealerRfq(id)
    current.value = result.rfq
    validUntil.value = defaultValidUntil()
    terms.value = current.value.requirement ?? ''
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

function defaultValidUntil() {
  const date = new Date()
  date.setDate(date.getDate() + 30)
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

async function loadProducts() {
  if (storeId.value === undefined || loading.value)
    return
  loading.value = true
  error.value = ''
  try {
    const result = await fetchDealerCatalog(storeId.value, productKeyword.value.trim(), 1, 0)
    products.value = result.records
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

function startCreate() {
  storeId.value = orderChannels.value.find(channel => channel.id === user.dealerChannel?.id)?.id ?? orderChannels.value[0]?.id
  current.value = undefined
  selected.value = []
  requestedDate.value = ''
  customerPo.value = ''
  deliveryLocation.value = ''
  requirement.value = ''
  productKeyword.value = ''
  lastSubmission = ''
  createMode.value = true
  void loadProducts()
}

function addProduct(product: DealerProduct) {
  if (selected.value.some(item => item.id === product.id))
    return
  selected.value.push({ ...product, quantity: Math.max(1, product.dealer_min_quantity ?? 1) })
}

async function submit() {
  if (loading.value || storeId.value === undefined || !canSubmit.value)
    return
  loading.value = true
  error.value = ''
  try {
    const form = {
      store_id: storeId.value,
      items: selected.value.map(item => ({ product_id: item.id, quantity: item.quantity })),
      requested_date: requestedDate.value || null,
      customer_po_no: customerPo.value,
      delivery_location: deliveryLocation.value,
      requirement: requirement.value,
    }
    const payload = JSON.stringify(form)
    if (payload !== lastSubmission) {
      requestId = `${Date.now()}-${Math.random().toString(36).slice(2)}`
      lastSubmission = payload
    }
    const result = await createDealerRfq({ ...form, request_id: requestId })
    createMode.value = false
    await open(result.id)
    await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

async function sendMessage() {
  if (!current.value || !reply.value.trim() || loading.value)
    return
  loading.value = true
  try {
    if (staff.value)
      await staffRequest('/api/dealer-rfqs/message', { method: 'POST', data: { id: current.value.id, message: reply.value.trim() } })
    else
      await messageDealerRfq(current.value.id, reply.value.trim())
    reply.value = ''
    await open(current.value.id)
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

async function close() {
  if (!current.value || loading.value)
    return
  loading.value = true
  try {
    const { confirm } = await uni.showModal({ title: '关闭询价', content: '关闭后将结束本次询价及后续沟通。' })
    if (!confirm)
      return
    if (staff.value)
      await staffRequest('/api/dealer-rfqs/close', { method: 'POST', data: { id: current.value.id } })
    else
      await closeDealerRfq(current.value.id)
    current.value = undefined
    loading.value = false
    await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

function rfqStatusTone(code: string) {
  if (code === 'ACCEPTED' || code === 'CONVERTED')
    return 'dealer-pill--success'
  if (code === 'CLOSED' || code === 'EXPIRED')
    return 'dealer-pill--danger'
  if (code === 'QUOTED')
    return 'dealer-pill--accent'
  return 'dealer-pill--transfer'
}

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: staff.value ? '/pages/staff/index' : '/pages/dealer/members' })
}

async function acceptQuote() {
  if (!current.value?.current_quote || loading.value)
    return
  if (!(await uni.showModal({ title: '接受报价', content: `确认接受正式报价 ${current.value.quote_version || ''}（合计 ¥${formatDealerMoney(current.value.current_quote.final_amount)}）？` })).confirm)
    return
  loading.value = true
  error.value = ''
  try {
    await acceptDealerRfq(current.value.id, current.value.current_quote.id)
    await open(current.value.id)
    uni.showToast({ title: '已接受报价', icon: 'success' })
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    loading.value = false
  }
}

async function sendQuote() {
  if (!current.value || loading.value)
    return
  loading.value = true
  try {
    await staffRequest('/api/dealer-rfqs/quote', {
      method: 'POST',
      data: {
        id: current.value.id,
        valid_until: validUntil.value,
        terms: terms.value,
        items: current.value.items.map(item => ({ product_id: item.product_id, unit_price: item.unit_price })),
      },
    })
    await open(current.value.id)
    uni.showToast({ title: '报价版本已保存' })
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

onLoad(async (query) => {
  staff.value = query?.staff === '1'
  if (staff.value) {
    if (!staffSession()) {
      uni.redirectTo({ url: '/pages/login/index?staff=1' })
      return
    }
    try {
      const [profile, options] = await Promise.all([
        staffRequest<StaffProfile>('/api/user/info'),
        staffRequest<{ channels: DealerChannel[] }>('/api/dealer-rfqs/meta'),
      ])
      staffPermissions.value = profile.permissions
      channels.value = options.channels
    }
    catch (failure) {
      error.value = (failure as Error).message
      return
    }
  }
  else {
    const profile: DealerProfile = await user.fetchUserInfo()
    channels.value = profile.channels
  }
  if (typeof query?.id === 'string')
    await open(Number(query.id))
  else
    await load()
})

onShow(() => {
  if (current.value && !loading.value)
    void open(current.value.id)
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell">
      <header class="market-page-head">
        <view class="dealer-nav-head">
          <button v-if="current || createMode" class="dealer-nav-back" :disabled="loading" @click="current = undefined; createMode = false; load()">
            <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />列表
          </button>
          <button v-else class="dealer-nav-back" @click="goBack">
            <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />{{ staff ? '工作台' : '返回' }}
          </button>
          <h1 class="dealer-title">
            {{ createMode ? '提交询价' : current ? `询价 #${current.id}` : staff ? '询价中心' : '我的询价' }}
          </h1>
        </view>
        <button v-if="!current && !createMode && !staff && orderChannels.length" class="dealer-button dealer-button--primary" :disabled="loading" @click="startCreate">
          新增询价
        </button>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </view>
      <view v-if="loading" class="dealer-micro dealer-block" role="status">
        正在读取询价…
      </view>

      <section v-if="createMode" class="dealer-paper dealer-block">
        <view class="rfq-search dealer-block">
          <h2 class="dealer-heading">
            选择商品
          </h2>
          <component :is="browserInput" :value="productKeyword" class="dealer-control" aria-label="搜索商品" placeholder="搜索商品名称或货号" @input="productKeyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="loadProducts" />
          <button class="dealer-button" :disabled="loading" @click="loadProducts">
            搜索
          </button>
        </view>
        <view class="rfq-results">
          <view v-for="item in products" :key="item.id" class="rfq-product dealer-rule-row">
            <view>
              <strong>{{ item.name_zh }}</strong>
              <view class="dealer-micro">
                {{ item.sku_no }} · {{ item.unit_code }} · ¥{{ formatDealerMoney(item.price) }}
              </view>
            </view>
            <button class="dealer-button" :aria-label="`添加${item.name_zh}`" :disabled="loading || selected.some(row => row.id === item.id)" @click="addProduct(item)">
              {{ selected.some(row => row.id === item.id) ? '已选' : '添加' }}
            </button>
          </view>
          <p v-if="!loading && !products.length" class="dealer-micro">
            没有匹配的商品
          </p>
        </view>
        <section v-if="selected.length" class="dealer-block">
          <h2 class="dealer-heading">
            已选商品（{{ selected.length }}）
          </h2>
          <view v-for="item in selected" :key="item.id" class="rfq-selected dealer-rule-row">
            <span>{{ item.name_zh }} · {{ item.unit_code }}</span>
            <component :is="browserInput" :value="item.quantity" class="dealer-control" type="number" min="1" max="999999" :aria-label="`${item.name_zh}询价数量`" @input="item.quantity = ($event.target as HTMLInputElement).valueAsNumber" />
            <button class="dealer-button" :aria-label="`移除${item.name_zh}`" :disabled="loading" @click="selected = selected.filter(row => row.id !== item.id)">
              移除
            </button>
          </view>
          <p v-if="!canSubmit" class="dealer-error dealer-micro">
            询价数量须为 1 至 999999 的整数
          </p>
        </section>
        <label class="dealer-field dealer-block"><span>期望交货日期</span><component :is="browserInput" :value="requestedDate" class="dealer-control" type="date" @input="requestedDate = ($event.target as HTMLInputElement).value" /></label>
        <label class="dealer-field dealer-block"><span>客户采购单号</span><component :is="browserInput" :value="customerPo" class="dealer-control" maxlength="120" @input="customerPo = ($event.target as HTMLInputElement).value" /></label>
        <label class="dealer-field dealer-block"><span>交付地点</span><component :is="browserInput" :value="deliveryLocation" class="dealer-control" maxlength="255" @input="deliveryLocation = ($event.target as HTMLInputElement).value" /></label>
        <label class="dealer-field dealer-block"><span>需求说明</span><component :is="browserTextarea" :value="requirement" class="dealer-control" rows="3" maxlength="3000" @input="requirement = ($event.target as HTMLTextAreaElement).value" /></label>
        <button class="dealer-button dealer-button--primary dealer-block" :disabled="loading || !canSubmit" @click="submit">
          提交询价
        </button>
      </section>

      <template v-else-if="current">
        <section class="dealer-paper dealer-block rfq-detail">
          <view class="dealer-summary-line">
            <strong>状态</strong><span class="dealer-pill" :class="rfqStatusTone(current.status)">{{ statusLabels[current.status] }}</span>
          </view>
          <view v-if="staff" class="dealer-summary-line dealer-rule-row">
            <span>接单渠道</span><strong>{{ channels.find(item => item.id === current?.store_id)?.name ?? '厂家直营' }}</strong>
          </view>
          <view v-if="current.customer_po_no" class="dealer-summary-line dealer-rule-row">
            <span>客户采购单号</span><strong>{{ current.customer_po_no }}</strong>
          </view>
          <view v-if="current.requested_date" class="dealer-summary-line dealer-rule-row">
            <span>期望交货日期</span><strong>{{ current.requested_date }}</strong>
          </view>
          <view v-if="current.delivery_location" class="dealer-summary-line dealer-rule-row">
            <span>交付地点</span><strong>{{ current.delivery_location }}</strong>
          </view>
          <view v-if="current.requirement" class="dealer-rule-row">
            <strong>需求说明</strong>
            <p class="whitespace-pre-wrap">
              {{ current.requirement }}
            </p>
          </view>
          <view v-for="item in current.items" :key="item.product_id" class="dealer-rule-row">
            <strong>{{ item.name_zh }}</strong>
            <view class="dealer-micro">
              {{ item.sku_no }} · {{ Number(item.quantity) }} {{ item.unit_code }}
            </view>
            <label v-if="canQuote" class="dealer-field"><span>正式报价单价</span><component :is="browserInput" :value="item.unit_price" class="dealer-control" inputmode="decimal" @input="item.unit_price = ($event.target as HTMLInputElement).value" /></label>
          </view>
          <section v-if="current.current_quote" class="dealer-rule-row">
            <h2 class="dealer-heading">
              正式报价 {{ current.quote_version }}
            </h2>
            <view v-for="item in current.current_quote.items" :key="item.id" class="dealer-summary-line dealer-rule-row">
              <span>{{ item.name_zh }} · {{ item.quantity }} {{ item.unit_code }}</span><strong>¥{{ formatDealerMoney(item.price) }}</strong>
            </view>
            <view class="dealer-summary-line dealer-rule-row">
              <span>报价合计</span><strong>¥{{ formatDealerMoney(current.current_quote.final_amount) }}</strong>
            </view>
            <button v-if="!staff && current.status === 'QUOTED' && current.current_quote.status === 'PUBLISHED'" class="dealer-button dealer-button--primary dealer-block" :disabled="loading" @click="acceptQuote">
              接受报价
            </button>
            <navigator v-if="!staff && active && current.current_quote.status === 'ACCEPTED'" :url="`/pages/dealer/checkout?store_id=${current.store_id}&quote_id=${current.current_quote.id}`" class="dealer-button dealer-button--primary dealer-block">
              按报价订货
            </navigator>
          </section>
          <label v-if="canQuote" class="dealer-field dealer-block"><span>报价有效期</span><component :is="browserInput" :value="validUntil" class="dealer-control" type="date" @input="validUntil = ($event.target as HTMLInputElement).value" /></label>
          <label v-if="canQuote" class="dealer-field dealer-block"><span>报价说明</span><component :is="browserTextarea" :value="terms" class="dealer-control" rows="3" maxlength="3000" @input="terms = ($event.target as HTMLTextAreaElement).value" /></label>
          <navigator v-if="current.quote_id && !staff" :url="`/pages/dealer/quotes?id=${current.quote_id}`" class="dealer-button dealer-button--primary dealer-block">
            查看正式报价
          </navigator>
          <button v-if="canQuote" class="dealer-button dealer-button--primary dealer-block" :disabled="loading || !validUntil || current.items.some(item => !(Number(item.unit_price) > 0))" @click="sendQuote">
            保存并发送报价版本
          </button>
          <navigator v-if="current.order_id && !staff" :url="`/pages/dealer/orders?id=${current.order_id}`" class="dealer-button dealer-block">
            查看已转订货单
          </navigator>
          <button v-if="active && (!staff || canUpdate)" class="dealer-button dealer-block" :disabled="loading" @click="close">
            关闭询价
          </button>
        </section>
        <section class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            沟通与报价版本
          </h2>
          <view v-for="item in current.messages" :key="item.id" class="dealer-rule-row">
            <strong>{{ item.kind === 'QUOTE' ? `报价版本 ${item.version}` : item.actor_type === 'DEALER' ? '经销商留言' : '业务员回复' }}</strong>
            <p v-if="item.message" class="dealer-micro">
              {{ item.message }}
            </p>
            <navigator v-if="item.quote_id && !staff" :url="`/pages/dealer/quotes?id=${item.quote_id}`" class="market-link">
              查看正式报价 <text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
            </navigator>
            <p class="dealer-micro">
              {{ item.created_at }}
            </p>
          </view>
          <component :is="browserTextarea" v-if="active && (!staff || canUpdate)" :value="reply" class="dealer-control dealer-block" rows="3" maxlength="2000" aria-label="询价留言" placeholder="提出价格、交期或商品要求" @input="reply = ($event.target as HTMLTextAreaElement).value" />
          <button v-if="active && (!staff || canUpdate)" class="dealer-button dealer-block" :disabled="loading || !reply.trim()" @click="sendMessage">
            发送留言
          </button>
        </section>
      </template>

      <template v-else>
        <view class="dealer-paper dealer-block rfq-search">
          <select v-if="staff" v-model.number="listChannel" class="dealer-control" aria-label="接单渠道" :disabled="loading" @change="load()">
            <option :value="-1">
              全部授权渠道
            </option>
            <option v-for="channel in channels" :key="channel.id" :value="channel.id">
              {{ channel.name }}
            </option>
          </select>
          <select v-model="status" class="dealer-control" aria-label="询价状态" :disabled="loading" @change="load()">
            <option value="">
              全部状态
            </option><option v-for="(label, key) in statusLabels" :key="key" :value="key">
              {{ label }}
            </option>
          </select>
          <component :is="browserInput" :value="keyword" class="dealer-control" aria-label="询价编号或采购单号" placeholder="询价编号或采购单号" @input="keyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="load()" />
          <button class="dealer-button" :disabled="loading" @click="load()">
            查询
          </button>
        </view>
        <view v-if="rows.length" class="dealer-paper dealer-account-list dealer-block">
          <button v-for="item in rows" :key="item.id" class="dealer-account-row rfq-list-row" :disabled="loading" @click="open(item.id)">
            <view class="rfq-row-copy">
              <strong>询价 #{{ item.id }}</strong>
              <text class="dealer-micro">{{ item.items.length }} 种商品 · {{ item.customer_po_no || '未填写采购单号' }}</text>
            </view>
            <span class="dealer-pill" :class="rfqStatusTone(item.status)">{{ statusLabels[item.status] }}</span>
          </button>
        </view>
        <view v-else-if="!loading" class="dealer-paper dealer-block dealer-micro">
          暂无询价记录
        </view>
        <button v-if="rows.length < total" class="dealer-button dealer-block" :disabled="loading" @click="load(page + 1)">
          加载更多
        </button>
      </template>
    </main>
    <DealerNavigation v-if="!staff" active="rfqs" />
  </view>
</template>

<style scoped>
.rfq-search,
.rfq-product,
.rfq-selected {
  display: grid;
  align-items: center;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 8px 12px;
}

.rfq-search :is(h2, select),
.rfq-selected span {
  grid-column: 1 / -1;
}

.rfq-results {
  max-height: 18rem;
  overflow-y: auto;
}

.rfq-list-row {
  justify-content: space-between;
}

.rfq-row-copy {
  display: grid;
  gap: 2px;
  min-width: 0;
  flex: 1;
}

.rfq-detail .dealer-summary-line > :first-child {
  flex-shrink: 0;
}

.rfq-detail .dealer-summary-line > :last-child {
  min-width: 0;
  overflow-wrap: anywhere;
}

@media (min-width: 540px) {
  .rfq-selected {
    grid-template-columns: minmax(0, 1fr) 8rem auto;
  }

  .rfq-selected span {
    grid-column: auto;
  }
}
</style>
