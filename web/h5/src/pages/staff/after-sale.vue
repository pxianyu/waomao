<script setup lang="ts">
import DealerSearchInput from '@/components/dealer-search-input.vue'
import type { DealerReturn, DealerShipment } from '@/api/dealer'
import type { StaffProfile } from '@/api/staff'
import type { HttpError } from '@/http/types'
import { formatDealerMoney, dealerReturnKinds as kinds, dealerReturnStatuses as states } from '@/api/dealer'
import { staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '售后管理' } })

const endpoint = '/api/dealer-orders/returns'
const actions = {
  approve: { title: '同意申请', status: 'PENDING', permission: 'approve' },
  reject: { title: '拒绝申请', status: 'PENDING', permission: 'approve' },
  receive: { title: '验收入库', status: 'APPROVED', permission: 'approve' },
  replace: { title: '登记补发', status: 'REPLACEMENT_PENDING', permission: 'ship' },
  refund: { title: '确认线下出款', status: 'REFUND_PENDING', permission: 'settle' },
} as const
type Action = keyof typeof actions
interface ReturnRecord extends DealerReturn {
  order_id: number
  sales_no?: string
  customer_name?: string
  customer?: string
}
const profile = ref<StaffProfile>()
const has = (permission: string) => profile.value?.permissions.includes('*') || profile.value?.permissions.includes(permission)
const allowed = computed(() => has('waimao.menu.DmsAfterSales') && has('waimao.page.dealer_orders.view'))
const order = ref('')
const orderId = ref<number>()
const canApply = computed(() => allowed.value && profile.value?.afterSalesEnabled && orderId.value !== undefined && has('waimao.page.dealer_orders.create_return'))
const rows = ref<ReturnRecord[]>([])
const status = ref('')
const keyword = ref('')
const appliedKeyword = ref('')
const month = ref('')
const total = ref(0)
const page = ref(1)
const loading = ref(true)
const loadingMore = ref(false)
const saving = ref(false)
const error = ref('')
const actionError = ref('')
const notice = ref('')

function statusTone(code: string) {
  if (code === 'COMPLETED' || code === 'REFUNDED' || code === 'CREDITED')
    return 'dealer-pill--success'
  if (code === 'REJECTED' || code === 'CANCELLED')
    return 'dealer-pill--danger'
  return 'dealer-pill--transfer'
}

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: order.value ? `/pages/staff/index?order=${encodeURIComponent(order.value)}` : '/pages/staff/index' })
}
const form = ref<{ row: DealerReturn, action: Action, reason: string, carrier: string, tracking: string, good: Record<number, number | string> }>()
const batches = ref<DealerShipment[]>([])
const application = ref<{ batchId: number, kind: DealerReturn['kind'], reason: string, quantities: Record<number, number | string>, key: string }>()
const batch = computed(() => batches.value.find(item => item.id === application.value?.batchId))
const availableItems = computed(() => {
  if (!batch.value)
    return []
  const occupied = new Map<number, number>()
  for (const entry of rows.value) {
    if (entry.shipment_id !== batch.value.id || entry.status === 'REJECTED')
      continue
    for (const item of entry.items)
      occupied.set(item.id, (occupied.get(item.id) ?? 0) + item.quantity)
  }
  return batch.value.items
    .map(item => ({ ...item, remaining: item.quantity - (item.gift_quantity ?? 0) - (occupied.get(item.id) ?? 0) }))
    .filter(item => item.remaining > 0)
})
const validApplication = computed(() => {
  const draft = application.value
  if (!draft?.reason.trim())
    return false
  const quantities = availableItems.value.map(item => ({ value: Number(draft.quantities[item.id] ?? 0), max: item.remaining }))
  return quantities.some(item => item.value > 0) && quantities.every(item => Number.isInteger(item.value) && item.value >= 0 && item.value <= item.max)
})
const valid = computed(() => {
  const draft = form.value
  if (!draft?.reason.trim())
    return false
  if (draft.action === 'replace')
    return !!draft.carrier.trim() && !!draft.tracking.trim()
  if (draft.action === 'receive') {
    return draft.row.items.every((item) => {
      const quantity = Number(draft.good[item.id])
      return draft.good[item.id] !== '' && Number.isInteger(quantity) && quantity >= 0 && quantity <= item.quantity
    })
  }
  return true
})

/** 从获授权的订单范围读取售后记录。 */
async function load(next = 1) {
  if (!staffSession()) {
    uni.redirectTo({ url: '/pages/login/index?staff=1' })
    return
  }
  if (next === 1)
    loading.value = true
  else
    loadingMore.value = true
  error.value = ''
  try {
    if (!profile.value)
      profile.value = await staffRequest<StaffProfile>('/api/user/info')
    if (allowed.value && orderId.value !== undefined) {
      const result = await staffRequest<{ items: ReturnRecord[], sales_no: string }>(endpoint, { query: { order_id: orderId.value } })
      rows.value = result.items
      order.value = result.sales_no
    }
    else if (allowed.value) {
      const result = await staffRequest<{ records: ReturnRecord[], total: number }>(endpoint, {
        query: { page: next, status: status.value || undefined, keyword: appliedKeyword.value || undefined, month: month.value || undefined },
      })
      rows.value = next === 1 ? result.records : [...rows.value, ...result.records]
      total.value = result.total
      page.value = next
    }
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
    loadingMore.value = false
  }
}

/** 保留已提交的关键词，翻页沿用同一组筛选。 */
function search() {
  appliedKeyword.value = keyword.value.trim()
  notice.value = ''
  return load()
}

/** 验收只登记可重新入库的良品。 */
function edit(row: DealerReturn, action: Action) {
  actionError.value = ''
  notice.value = ''
  form.value = { row, action, reason: '', carrier: '', tracking: '', good: Object.fromEntries(row.items.map(item => [item.id, item.quantity])) }
}

async function preview(row: ReturnRecord) {
  try {
    const { attachment } = await staffRequest<{ attachment: string }>(endpoint, { query: { order_id: row.order_id, attachment_id: row.id } })
    await uni.previewImage({ urls: [attachment] })
  }
  catch (failure) {
    uni.showToast({ title: (failure as Error).message || '凭证读取失败', icon: 'none' })
  }
}

/** 代客申请只使用当前获授权订单的实际发货批次。 */
async function startApplication() {
  saving.value = true
  notice.value = ''
  actionError.value = ''
  try {
    batches.value = (await staffRequest<{ items: DealerShipment[] }>('/api/dealer-orders/shipments', { query: { id: orderId.value } })).items
    const first = batches.value[0]
    if (!first) {
      uni.showToast({ title: '当前订单暂无可申请售后的发货批次', icon: 'none' })
      return
    }
    application.value = { batchId: first.id, kind: first.received_at ? 'RETURN' : 'SHORT', reason: '', quantities: {}, key: `${Date.now()}-${Math.random().toString(36).slice(2)}` }
  }
  catch (failure) {
    uni.showToast({ title: (failure as Error).message || '读取发货批次失败', icon: 'none' })
  }
  finally {
    saving.value = false
  }
}

async function applyForDealer() {
  const draft = application.value
  if (!draft || !validApplication.value || saving.value)
    return
  saving.value = true
  actionError.value = ''
  try {
    await staffRequest(endpoint, {
      method: 'POST',
      data: {
        order_id: orderId.value,
        shipment_id: draft.batchId,
        kind: draft.kind,
        reason: draft.reason.trim(),
        request_id: draft.key,
        items: availableItems.value.filter(item => Number(draft.quantities[item.id]) > 0)
          .map(item => ({ product_id: item.id, quantity: Number(draft.quantities[item.id]) })),
      },
    })
    application.value = undefined
    notice.value = '代客售后申请已提交。'
    await load()
  }
  catch (failure) {
    actionError.value = (failure as Error).message
    if ((failure as HttpError).code === 409)
      profile.value = await staffRequest<StaffProfile>('/api/user/info')
  }
  finally {
    saving.value = false
  }
}

/** 状态、库存、应收和补发由同一售后接口处理。 */
async function submit() {
  if (!form.value || !valid.value || saving.value)
    return
  const { row, action, reason, carrier, tracking, good } = form.value
  saving.value = true
  actionError.value = ''
  try {
    await staffRequest(`${endpoint}/change`, {
      method: 'POST',
      data: {
        id: row.id,
        action,
        reason: reason.trim(),
        ...(action === 'replace' ? { carrier: carrier.trim(), tracking_no: tracking.trim() } : {}),
        ...(action === 'receive'
          ? { good: row.items.filter(item => Number(good[item.id]) > 0).map(item => ({ product_id: item.id, quantity: Number(good[item.id]) })) }
          : {}),
      },
    })
    form.value = undefined
    notice.value = '售后处理结果已保存。'
    await load()
  }
  catch (failure) {
    actionError.value = (failure as Error).message
  }
  finally {
    saving.value = false
  }
}

onLoad((query) => {
  if (query?.id !== undefined)
    orderId.value = Number(query.id)
})
onShow(() => load())
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell after-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />{{ orderId === undefined ? '工作台' : '订单' }}
        </button>
        <view>
          <h1 class="dealer-title">
            售后管理
          </h1>
          <text v-if="allowed && !error" class="dealer-micro">{{ order }}</text>
        </view>
      </header>
      <view v-if="loading && !rows.length" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取售后记录">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button class="dealer-button" @click="load()">
          重试
        </button>
      </view>
      <view v-else-if="!allowed" class="dealer-empty">
        当前账号未获授权使用售后管理。
      </view>
      <section v-else-if="application" class="dealer-paper dealer-block" aria-label="代客售后申请">
        <h2 class="dealer-heading">
          代客售后
        </h2>
        <label class="dealer-field">
          发货批次
          <select v-model="application.batchId" :disabled="saving" @change="application.quantities = {}; application.kind = batch?.received_at ? 'RETURN' : 'SHORT'">
            <option v-for="item in batches" :key="item.id" :value="item.id">批次 {{ item.id }} · {{ item.received_at ? '已签收' : '待签收' }}</option>
          </select>
        </label>
        <label class="dealer-field">
          售后类型
          <select v-model="application.kind" :disabled="saving">
            <option v-for="(label, code) in kinds" :key="code" :value="code" :disabled="!batch?.received_at && code !== 'SHORT' && code !== 'DAMAGED'">{{ label }}</option>
          </select>
        </label>
        <label v-for="item in availableItems" :key="item.id" class="dealer-field">
          {{ item.name_zh }} · 可申请 {{ item.remaining }} {{ item.unit_code }}
          <input v-model="application.quantities[item.id]" type="number" min="0" :max="item.remaining" :aria-label="`${item.name_zh} 申请数量`" :disabled="saving">
        </label>
        <view v-if="!availableItems.length" class="dealer-empty">
          当前批次没有剩余可申请商品。
        </view>
        <label class="dealer-field">
          申请原因
          <textarea v-model="application.reason" :maxlength="500" :disabled="saving" />
        </label>
        <view v-if="actionError" class="dealer-error dealer-block" role="alert">
          {{ actionError }}
        </view>
        <view class="after-actions dealer-rule-row">
          <button class="dealer-button" :disabled="saving" @click="application = undefined">
            返回记录
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="!canApply || !validApplication || saving" @click="applyForDealer">
            提交售后
          </button>
        </view>
      </section>
      <section v-else-if="form" class="dealer-paper dealer-block" aria-label="售后操作">
        <h2 class="dealer-heading">
          {{ actions[form.action].title }}
        </h2>
        <template v-if="form.action === 'receive'">
          <label v-for="item in form.row.items" :key="item.id" class="dealer-field">
            {{ item.name_zh }} · 退回 {{ item.quantity }} {{ item.unit_code }}
            <input v-model="form.good[item.id]" type="number" class="dealer-input" :aria-label="`良品入库数 ${item.name_zh}`" :disabled="saving">
          </label>
        </template>
        <template v-if="form.action === 'replace'">
          <label class="dealer-field">
            承运商
            <input v-model="form.carrier" class="dealer-input" :maxlength="100" :disabled="saving">
          </label>
          <label class="dealer-field">
            运单号
            <input v-model="form.tracking" class="dealer-input" :maxlength="100" :disabled="saving">
          </label>
        </template>
        <label class="dealer-field">
          {{ form.action === 'refund' ? `本次出款 ¥${formatDealerMoney(form.row.refund_amount)}，请填写转账流水` : '处理说明' }}
          <textarea v-model="form.reason" class="dealer-input" :maxlength="500" :disabled="saving" />
        </label>
        <view v-if="actionError" class="dealer-error dealer-block" role="alert">
          {{ actionError }}
        </view>
        <view class="after-actions dealer-rule-row">
          <button class="dealer-button" :disabled="saving" @click="form = undefined">
            返回记录
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="!valid || saving" @click="submit">
            保存处理结果
          </button>
        </view>
      </section>
      <template v-else>
        <button v-if="canApply" class="dealer-button dealer-button--primary dealer-block" :disabled="saving" @click="startApplication">
          代客售后
        </button>
        <section v-if="orderId === undefined" class="dealer-paper dealer-block" aria-label="筛选售后记录">
          <view class="dealer-search" role="search">
            <text class="dealer-icon i-carbon-search" aria-hidden="true" />
            <DealerSearchInput v-model="keyword" label="搜索售后单" placeholder="售后单号、订单、经销商或商品" @confirm="search" />
            <button class="dealer-button" @click="search">
              查询
            </button>
          </view>
          <view class="after-actions after-filter-row dealer-block">
            <label class="dealer-field mt-0">
              售后状态
              <select v-model="status" aria-label="售后状态" @change="load()">
                <option value="">全部状态</option>
                <option value="PROCESSING">处理中</option>
                <option v-for="(label, code) in states" :key="code" :value="code">{{ label }}</option>
              </select>
            </label>
            <picker mode="date" fields="month" :value="month" @change="month = String($event.detail.value).slice(0, 7); load()">
              <view class="dealer-button">
                {{ month || '全部申请月份' }}
              </view>
            </picker>
            <button v-if="month" class="dealer-button dealer-button--plain" @click="month = ''; load()">
              清除月份
            </button>
          </view>
        </section>
        <view v-if="notice" class="dealer-banner dealer-banner--success dealer-block" role="status">
          {{ notice }}
        </view>
        <view v-if="!rows.length" class="dealer-empty">
          <view>暂无符合条件的售后申请</view>
          <view v-if="orderId === undefined" class="dealer-micro mt-1">
            如需代客发起售后，请从「订单」详情进入。
          </view>
        </view>
        <article v-for="row in rows" :key="row.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <strong>{{ kinds[row.kind] }} #{{ row.id }}</strong>
            <text class="dealer-pill" :class="statusTone(row.status)">{{ states[row.status] }}</text>
          </view>
          <view v-if="row.customer_name || row.customer" class="dealer-micro mt-1 font-semibold">
            {{ row.customer_name || row.customer }}
          </view>
          <view class="dealer-micro dealer-rule-row">
            发货批次 #{{ row.shipment_id }} · {{ row.reason }}
          </view>
          <navigator v-if="row.sales_no" class="market-link" :url="`/pages/staff/index?order=${encodeURIComponent(row.sales_no)}`">
            {{ row.sales_no }} · 查看订单
          </navigator>
          <view v-for="item in row.items" :key="item.id" class="dealer-summary-line dealer-rule-row">
            <text>{{ item.name_zh }}</text><strong>{{ item.quantity }} {{ item.unit_code }}</strong>
          </view>
          <view v-if="Number(row.refund_amount) > 0" class="dealer-summary-line dealer-rule-row">
            <text>退款金额</text><strong>¥{{ formatDealerMoney(row.refund_amount) }}</strong>
          </view>
          <view class="after-actions dealer-rule-row">
            <button v-if="row.has_attachment" class="dealer-button" @click="preview(row)">
              查看凭证
            </button>
            <template v-for="(item, key) in actions" :key="key">
              <button v-if="row.status === item.status && has(`waimao.page.dealer_orders.${item.permission}`)" class="dealer-button" :class="{ 'dealer-button--primary': key !== 'reject' }" @click="edit(row, key)">
                {{ item.title }}
              </button>
            </template>
            <navigator
              v-if="has('waimao.menu.DmsOrders') && has('waimao.page.dealer_orders.create') && (row.status === 'EXCHANGE_READY' || (row.status === 'EXCHANGE_ORDERED' && (row.exchange_order_status === 'DEALER_CANCELLED' || row.exchange_order_status === 'DEALER_REJECTED')))"
              class="dealer-button dealer-button--primary"
              :url="`/pages/staff/assisted?exchange_id=${row.id}`"
            >
              登记换出单
            </navigator>
            <navigator
              v-if="row.exchange_order_no && has('waimao.menu.DmsOrders')"
              class="dealer-button after-wrap-link"
              :url="`/pages/staff/index?order=${encodeURIComponent(row.exchange_order_no)}`"
            >
              {{ row.exchange_order_no }} · 差额 ¥{{ formatDealerMoney(row.exchange_difference ?? '0') }}
            </navigator>
          </view>
        </article>
        <button v-if="orderId === undefined && rows.length < total" class="dealer-button dealer-block" :disabled="loadingMore" @click="load(page + 1)">
          {{ loadingMore ? '加载中…' : '加载更多' }}
        </button>
      </template>
    </view>
  </view>
</template>

<style scoped>
.after-shell {
  max-width: var(--staff-measure);
}
.after-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.after-filter-row {
  align-items: flex-end;
}
.after-wrap-link {
  white-space: normal;
  text-align: left;
}
.after-actions > .dealer-button {
  margin: 0;
}
</style>
