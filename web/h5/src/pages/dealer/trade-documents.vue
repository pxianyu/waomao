<script setup lang="ts">
import type { CustomRequestOptions } from '@/http/types'
import type { StaffProfile } from '@/api/staff'
import { staffRequest, staffSession } from '@/api/staff'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { http } from '@/http/http'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '商务单据' } })

const types = { PI: '形式发票', INV: '商业发票', PL: '装箱单' }
type DocumentType = keyof typeof types
interface DocumentRow {
  id: number
  number: string
  type: DocumentType
  order_no: string
  customer: string
  currency: string
  created_at: string
}
interface DocumentDetail extends DocumentRow {
  customer_po_no: string
  address: string
  terms: string
  exchange_rate: string
  shipment_id: number
  note: string
  items: { sku: string, name: string, quantity: number, gift_quantity?: number, unit: string, hs_code: string | null, gross_weight?: string, net_weight?: string, unit_price?: string, amount?: string }[]
  net?: string
  tax?: string
  total?: string
}
const staff = ref(false)
const canIssue = ref(false)
const endpoint = computed(() => staff.value ? '/api/dealer-trade-documents' : '/api/dealer/trade-documents')
const rows = ref<DocumentRow[]>([])
const detail = ref<DocumentDetail>()
const page = ref(1)
const total = ref(0)
const keyword = ref('')
const orderKeyword = ref('')
const creating = ref(false)
const busy = ref(false)
const error = ref('')
const orders = ref<{ id: number, sales_no: string, customer: string }[]>([])
const selectedOrder = ref<(typeof orders.value)[number]>()
const shipments = ref<{ id: number, created_at: string }[]>([])
const form = reactive({ type: 'PI' as DocumentType, shipment_id: 0, locale: 'zh-CN', currency: 'CNY', exchange_rate: '1', customer_po_no: '', terms: '', note: '' })
const currencies = ['CNY', 'USD', 'EUR', 'GBP', 'JPY', 'HKD', 'AUD', 'CAD']
const browserInput = 'input'
const browserSelect = 'select'
const browserOption = 'option'
const browserTextarea = 'textarea'

/** Keep navigation and errors in the same panel while requests complete. */
async function run(action: () => Promise<void>) {
  if (busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    await action()
  }
  catch (cause) {
    error.value = (cause as Error).message
  }
  finally {
    busy.value = false
  }
}

async function load(next: number) {
  const query = { keyword: keyword.value, page: next, limit: 12 }
  const result = staff.value
    ? await staffRequest<{ records: DocumentRow[], total: number }>(endpoint.value, { query })
    : await http.get<{ records: DocumentRow[], total: number }>(endpoint.value, query)
  rows.value = result.records
  total.value = result.total
  page.value = next
}

async function open(id: number) {
  const url = `${endpoint.value}/detail`
  const result = staff.value
    ? await staffRequest<{ document: DocumentDetail }>(url, { query: { id } })
    : await http.get<{ document: DocumentDetail }>(url, { id })
  detail.value = result.document
}

async function findOrders() {
  orders.value = (await staffRequest<{ orders: typeof orders.value }>(`${endpoint.value}/sources`, { query: { keyword: orderKeyword.value } })).orders
}

async function start() {
  Object.assign(form, { type: 'PI', shipment_id: 0, locale: 'zh-CN', currency: 'CNY', exchange_rate: '1', customer_po_no: '', terms: '', note: '' })
  selectedOrder.value = undefined
  shipments.value = []
  orderKeyword.value = ''
  creating.value = true
  await findOrders()
}

async function selectOrder(order: (typeof orders.value)[number]) {
  const result = await staffRequest<{ shipments: typeof shipments.value, customer_po_no: string }>(`${endpoint.value}/sources`, { query: { order_id: order.id } })
  shipments.value = result.shipments
  form.customer_po_no = result.customer_po_no
  form.shipment_id = 0
  selectedOrder.value = order
}

async function issue() {
  const result = await staffRequest<{ id: number }>(`${endpoint.value}/issue`, {
    method: 'POST',
    data: { ...form, order_id: selectedOrder.value?.id, shipment_id: form.type === 'PI' ? undefined : form.shipment_id },
  })
  creating.value = false
  await open(result.id)
  await load(1)
}

// #ifdef H5
/** 下载请求通过同一代理，并保留员工与经销商各自的会话。 */
async function download(row: DocumentRow) {
  const options: CustomRequestOptions = { url: `${endpoint.value}/detail`, query: { id: row.id, format: 'pdf' }, responseType: 'arraybuffer' }
  if (staff.value) {
    const session = staffSession()
    if (!session)
      throw new Error('员工会话已失效，请重新登录')
    options.skipDealerAuth = true
    options.header = { Authorization: `Bearer ${session.accessToken}` }
  }
  const response = await uni.request(options)
  if (response.statusCode !== 200 || !Object.entries(response.header).some(([name, value]) => name.toLowerCase() === 'content-type' && String(value).includes('application/pdf')))
    throw new Error('下载失败，请检查当前会话及单据权限')
  const url = URL.createObjectURL(new Blob([response.data as ArrayBuffer], { type: 'application/pdf' }))
  const link = document.createElement('a')
  link.href = url
  link.download = `${row.number}.pdf`
  document.body.append(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
// #endif

onLoad((options) => {
  staff.value = options?.staff === '1'
  void run(async () => {
    if (staff.value) {
      const profile = await staffRequest<StaffProfile>('/api/user/info')
      canIssue.value = profile.permissions.some(permission => permission === '*' || permission === 'waimao.page.dealer_trade_documents.create')
    }
    await load(1)
  })
})
</script>

<template>
  <view class="market-page document-page">
    <DealerNavigation v-if="!staff" active="documents" desktop-only />
    <view class="document-shell">
      <view class="document-header">
        <navigator v-if="staff && !creating && !detail" url="/pages/staff/index" class="document-back">
          返回工作台
        </navigator>
        <navigator v-else-if="!staff && !detail" url="/pages/dealer/orders" class="document-back">
          返回订单
        </navigator>
        <button v-else class="document-back" :disabled="busy" @click="detail = undefined; creating = false; error = ''">
          返回列表
        </button>
        <h1>{{ creating ? '生成商务单据' : detail ? types[detail.type] : staff ? '国际商务单据' : '商务单据' }}</h1>
      </view>
      <view v-if="error" class="dealer-error" role="alert">
        {{ error }}
      </view>
      <view v-if="creating" class="document-card document-form">
        <view v-if="!selectedOrder">
          <view class="document-search">
            <component :is="browserInput" :value="orderKeyword" class="dealer-control" name="orderSearch" placeholder="订单编号或经销商" aria-label="搜索来源订单" @input="orderKeyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="run(findOrders)" />
            <button class="dealer-button dealer-button--plain" :disabled="busy" @click="run(findOrders)">
              查询
            </button>
          </view>
          <button v-for="order in orders" :key="order.id" class="document-source" :disabled="busy" @click="run(() => selectOrder(order))">
            {{ order.sales_no }} · {{ order.customer }}
          </button>
          <view v-if="!orders.length && !busy" class="document-muted">
            暂无可制单订单
          </view>
        </view>
        <view v-else class="document-fields">
          <view class="document-line">
            <strong>{{ selectedOrder.sales_no }} · {{ selectedOrder.customer }}</strong>
            <button class="dealer-button dealer-button--plain" :disabled="busy" @click="selectedOrder = undefined">
              更换订单
            </button>
          </view>
          <label>单据类型
            <component :is="browserSelect" :value="form.type" class="dealer-control" name="type" @change="form.type = ($event.target as HTMLSelectElement).value as DocumentType">
              <component :is="browserOption" v-for="(label, type) in types" :key="type" :value="type">{{ label }}</component>
            </component>
          </label>
          <label v-if="form.type !== 'PI'">发货批次
            <component :is="browserSelect" :value="form.shipment_id" class="dealer-control" name="shipment" @change="form.shipment_id = Number(($event.target as HTMLSelectElement).value)">
              <component :is="browserOption" :value="0" disabled>{{ shipments.length ? '请选择发货批次' : '该订单暂无实际发货批次' }}</component>
              <component :is="browserOption" v-for="batch in shipments" :key="batch.id" :value="batch.id">#{{ batch.id }} · {{ batch.created_at }}</component>
            </component>
          </label>
          <label>客户 PO 编号<component :is="browserInput" :value="form.customer_po_no" class="dealer-control" name="customerPo" maxlength="120" @input="form.customer_po_no = ($event.target as HTMLInputElement).value" /></label>
          <label>单据语言
            <component :is="browserSelect" :value="form.locale" class="dealer-control" name="locale" @change="form.locale = ($event.target as HTMLSelectElement).value">
              <component :is="browserOption" value="zh-CN">简体中文</component>
              <component :is="browserOption" value="en-US">English</component>
            </component>
          </label>
          <label>币种
            <component :is="browserSelect" :value="form.currency" class="dealer-control" name="currency" @change="form.currency = ($event.target as HTMLSelectElement).value; form.exchange_rate = form.currency === 'CNY' ? '1' : ''">
              <component :is="browserOption" v-for="currency in currencies" :key="currency" :value="currency">{{ currency }}</component>
            </component>
          </label>
          <label>冻结汇率（1 外币 = CNY）<component :is="browserInput" :value="form.exchange_rate" class="dealer-control" name="rate" inputmode="decimal" :disabled="form.currency === 'CNY'" @input="form.exchange_rate = ($event.target as HTMLInputElement).value" /></label>
          <label>贸易条款<component :is="browserInput" :value="form.terms" class="dealer-control" name="terms" maxlength="120" @input="form.terms = ($event.target as HTMLInputElement).value" /></label>
          <label>备注 / 包装说明<component :is="browserTextarea" :value="form.note" class="dealer-control" name="note" maxlength="3000" @input="form.note = ($event.target as HTMLInputElement).value" /></label>
          <button class="dealer-button dealer-button--primary" :disabled="busy || !form.exchange_rate || (form.type !== 'PI' && !form.shipment_id)" @click="run(issue)">
            签发单据
          </button>
        </view>
      </view>
      <view v-else-if="detail" class="document-card">
        <strong>{{ detail.number }}</strong>
        <view class="document-muted">
          {{ detail.created_at }} · {{ detail.order_no }}
        </view>
        <dl class="document-meta">
          <dt>经销商</dt><dd>{{ detail.customer }}</dd>
          <dt>客户 PO</dt><dd>{{ detail.customer_po_no || '—' }}</dd>
          <dt>收货地址</dt><dd>{{ detail.address || '—' }}</dd>
          <dt>贸易条款</dt><dd>{{ detail.terms || '—' }}</dd>
          <dt>币种 / 汇率</dt><dd>{{ detail.currency }} / {{ detail.exchange_rate }}</dd>
          <dt v-if="detail.shipment_id">
            发货批次
          </dt><dd v-if="detail.shipment_id">
            #{{ detail.shipment_id }}
          </dd>
        </dl>
        <view v-for="(item, index) in detail.items" :key="index" class="document-item">
          <strong>{{ item.name }}</strong>
          <view class="document-muted">
            {{ item.sku }} · {{ item.quantity }} {{ item.unit }}<template v-if="item.gift_quantity">
              （赠 {{ item.gift_quantity }}）
            </template><template v-if="item.hs_code">
              · HS {{ item.hs_code }}
            </template>
          </view>
          <view v-if="detail.type === 'PL'">
            净重 {{ item.net_weight ?? '—' }} / 毛重 {{ item.gross_weight ?? '—' }} kg
          </view>
          <view v-else>
            {{ detail.currency }} {{ item.unit_price }} / {{ item.unit }} · 金额 {{ item.amount }}
          </view>
        </view>
        <view v-if="detail.type !== 'PL'" class="document-item">
          未税 {{ detail.net }} · 税额 {{ detail.tax }} · <strong>含税 {{ detail.currency }} {{ detail.total }}</strong>
        </view>
        <view v-if="detail.note" class="document-item">
          {{ detail.note }}
        </view>
        <view class="document-muted">
          商业文件仅用于交易沟通与履约凭证，不作为正式税务发票。
        </view>
        <!-- #ifdef H5 -->
        <button class="dealer-button dealer-button--primary document-download" :disabled="busy" @click="run(() => download(detail!))">
          下载 PDF
        </button>
        <!-- #endif -->
      </view>
      <template v-else>
        <view class="document-search">
          <component :is="browserInput" :value="keyword" class="dealer-control" name="documentSearch" placeholder="单据编号、订单编号或经销商" aria-label="搜索商务单据" @input="keyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="run(() => load(1))" />
          <button class="dealer-button dealer-button--plain" :disabled="busy" @click="run(() => load(1))">
            查询
          </button>
          <button v-if="canIssue" class="dealer-button dealer-button--primary" :disabled="busy" @click="run(start)">
            新增单据
          </button>
        </view>
        <view v-for="row in rows" :key="row.id" class="document-card">
          <view class="document-line">
            <strong>{{ types[row.type] }}</strong><text>{{ row.currency }}</text>
          </view>
          <view>{{ row.number }}</view>
          <view class="document-muted">
            {{ row.order_no }} · {{ row.customer }}
          </view>
          <view class="document-muted">
            {{ row.created_at }}
          </view>
          <view class="document-actions">
            <button class="dealer-button dealer-button--plain" :disabled="busy" @click="run(() => open(row.id))">
              详情
            </button>
            <!-- #ifdef H5 -->
            <button class="dealer-button dealer-button--plain" :disabled="busy" @click="run(() => download(row))">
              下载 PDF
            </button>
            <!-- #endif -->
          </view>
        </view>
        <view v-if="!rows.length" class="document-card document-muted">
          {{ busy ? '正在读取单据…' : '暂无商务单据' }}
        </view>
        <view v-if="total > 12" class="document-line">
          <button class="dealer-button dealer-button--plain" :disabled="busy || page === 1" @click="run(() => load(page - 1))">
            上一页
          </button>
          <text>{{ page }} / {{ Math.ceil(total / 12) }}</text>
          <button class="dealer-button dealer-button--plain" :disabled="busy || page * 12 >= total" @click="run(() => load(page + 1))">
            下一页
          </button>
        </view>
      </template>
    </view>
  </view>
</template>

<style scoped>
.document-shell {
  max-width: 880px;
  margin: 0 auto;
  padding: 24px 16px 36px;
  display: grid;
  gap: 12px;
}
.document-header h1 {
  font-size: clamp(24px, 5vw, 32px);
  margin: 4px 0;
}
.document-back {
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  color: var(--dealer-accent);
  background: transparent;
  font-size: 14px;
  padding: 0;
  margin: 0;
}
.document-back::after,
.document-source::after {
  border: 0;
}
.document-card {
  background: var(--dealer-paper, #fff);
  border: 1px solid var(--dealer-border, #dce7ef);
  border-radius: 16px;
  padding: 16px;
  display: grid;
  gap: 8px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.document-search {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.document-search .dealer-control {
  flex: 1;
  min-width: 165px;
}
.document-search button,
.document-actions button,
.document-line button {
  margin: 0;
}
.document-line,
.document-actions {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}
.document-actions {
  justify-content: flex-end;
}
.document-source {
  width: 100%;
  margin: 8px 0 0;
  padding: 9px;
  text-align: left;
  white-space: normal;
  font-size: 14px;
  color: var(--dealer-accent);
  background: var(--dealer-ground);
}
.document-fields,
.document-fields label {
  display: grid;
  gap: 8px;
}
.document-fields .dealer-control,
.document-download {
  width: 100%;
}
.document-fields textarea {
  height: 80px;
  padding-block: 8px;
}
.document-meta {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 8px 12px;
  margin: 8px 0;
}
.document-meta dd {
  margin: 0;
}
.document-meta dt,
.document-muted {
  color: var(--dealer-muted, #506477);
  font-size: 13px;
}
.document-item {
  border-top: 1px solid var(--dealer-border, #dce7ef);
  padding-top: 8px;
}
@media (min-width: 900px) {
  .document-page .document-shell {
    padding-top: 100px;
  }
}
</style>
