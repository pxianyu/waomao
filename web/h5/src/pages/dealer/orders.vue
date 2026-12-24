<script setup lang="ts">
import DealerSearchInput from '@/components/dealer-search-input.vue'
import type { DealerOrder, DealerProfile, DealerReturn, DealerShipment } from '@/api/dealer'
import { applyDealerReturn, cancelDealerOrder, dealerPaidQuantity, dealerTaxLabel, fetchDealerOrders, fetchDealerReturnAttachment, fetchDealerReturns, fetchDealerShipments, formatDealerMoney, receiveDealerShipment, dealerReturnKinds as returnKinds, dealerReturnStatuses as returnStatuses, reviseDealerOrder } from '@/api/dealer'
import DealerEvidencePicker from '@/components/dealer-evidence-picker.vue'
import DealerNavigation from '@/components/dealer-navigation.vue'
import type { HttpError } from '@/http/types'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '我的订单' } })

const user = useUserStore()
const profile = computed(() => user.userInfo as DealerProfile)
const rows = ref<DealerOrder[]>([])
const current = ref<DealerOrder>()
const total = ref(0)
const page = ref(1)
const loading = ref(false)
const loadingShipments = ref(false)
const error = ref('')
const states: Record<string, string> = {
  DEALER_PENDING: '待审核',
  DEALER_REJECTED: '审核拒绝',
  DEALER_CONFIRMED: '已确认',
  DEALER_COMPLETED: '已完成',
  DEALER_CANCELLED: '已取消',
  DEALER_PARTIAL_CANCELLED: '部分取消',
}
const shippingStates: Record<string, string> = { NOT_SHIPPED: '待发货', PARTIAL: '部分发货', SHIPPED: '已发货' }
const stateOptions = [{ code: '', label: '全部' }, ...Object.entries(states).map(([code, label]) => ({ code, label }))]
const selectedStatus = ref(0)
const keyword = ref('')
const from = ref('')
const to = ref('')
const scopedStore = ref<number>()
const scopedProduct = ref<number>()
const scopedUnit = ref<string>()
const confirmedOnly = ref(false)
const shipments = ref<DealerShipment[]>([])
const returns = ref<DealerReturn[]>([])
// #ifdef H5
const printShipment = ref<DealerShipment>()
const browserInput = 'input'
const browserTextarea = 'textarea'
// #endif
const returnRequest = ref<{ shipment: DealerShipment, items: Array<{ id: number, name: string, quantity: number, remaining: number }>, kind: DealerReturn['kind'], reason: string, key: string, attachment?: string }>()
const returnOptions = computed(() => (Object.keys(returnKinds) as Array<DealerReturn['kind']>)
  .filter(kind => returnRequest.value?.shipment.received_at || kind === 'SHORT' || kind === 'DAMAGED'))
const receiving = ref(false)
const readingAttachment = ref(false)
const cancelReason = ref<string>()
const revisionDraft = ref<{ reason: string, quantities: Record<number, number> }>()
const revisionPending = computed(() => current.value?.revisions.at(-1)?.status === 'PENDING')
const linkedOrderId = ref(0)
function orderChannel(order?: Pick<DealerOrder, 'dealer_store_id' | 'is_temporary_transfer'>) {
  const targetStoreId = order?.is_temporary_transfer ? 0 : order?.dealer_store_id
  return profile.value.channels?.find(channel => channel.id === targetStoreId)
}
function orderTargetStoreId(order: Pick<DealerOrder, 'dealer_store_id' | 'is_temporary_transfer'>) {
  return order.is_temporary_transfer ? 0 : order.dealer_store_id
}
const canReceive = computed(() => orderChannel(current.value)?.abilities.includes('receipt'))
const canPay = computed(() => current.value && current.value.payment_status !== 'PAID'
  && ['DEALER_CONFIRMED', 'DEALER_COMPLETED', 'DEALER_PARTIAL_CANCELLED'].includes(current.value.sales_status_code)
  && orderChannel(current.value)?.abilities.includes('payment'))
function allowsReorder(order: Pick<DealerOrder, 'dealer_store_id' | 'is_temporary_transfer'>) {
  return orderChannel(order)?.abilities.includes('order')
}
const canReorder = computed(() => current.value && allowsReorder(current.value))
const canCancel = computed(() => canReorder.value && current.value && !revisionPending.value && (
  current.value.sales_status_code === 'DEALER_PENDING'
  || (current.value.sales_status_code === 'DEALER_CONFIRMED' && current.value.shipping_status !== 'SHIPPED'
    && current.value.cancel_request?.status !== 'PENDING')
))
const canRevise = computed(() => canReorder.value && !current.value?.promotion && current.value?.sales_status_code === 'DEALER_CONFIRMED'
  && current.value.shipping_status === 'NOT_SHIPPED' && !current.value.quote_id && !current.value.exchange_return_id
  && !current.value.items.some(item => item.order_unit || item.order_lines)
  && current.value.cancel_request?.status !== 'PENDING' && !revisionPending.value)
const canViewReturnAttachment = computed(() => orderChannel(current.value)?.abilities.includes('after_sales'))
const canApplyReturn = computed(() => profile.value.afterSalesEnabled && canViewReturnAttachment.value)

// #ifdef H5
async function printOrder(shipment?: DealerShipment) {
  printShipment.value = shipment
  await nextTick()
  window.print()
}

async function showReturnAttachment(orderId: number, returnId: number) {
  try {
    const { attachment } = await fetchDealerReturnAttachment(orderId, returnId)
    await uni.previewImage({ urls: [attachment] })
  }
  catch {
    error.value = '售后凭证图片无法读取，请重试。'
  }
}
// #endif

function goBack() {
  if (current.value) {
    cancelReason.value = undefined
    revisionDraft.value = undefined
    returnRequest.value = undefined
    current.value = undefined
    error.value = ''
    if (linkedOrderId.value) {
      linkedOrderId.value = 0
      if (getCurrentPages().length > 1)
        uni.navigateBack()
      else
        load()
    }
  }
  else {
    linkedOrderId.value = 0
    if (getCurrentPages().length > 1)
      uni.navigateBack()
    else
      load()
  }
}

async function open(row: DealerOrder) {
  current.value = row
  shipments.value = []
  returns.value = []
  error.value = ''
  loadingShipments.value = true
  try {
    const [result, afterSales] = await Promise.all([fetchDealerShipments(row.id), fetchDealerReturns(row.id), user.fetchUserInfo()])
    if (current.value?.id === row.id) {
      shipments.value = result.items
      returns.value = afterSales.items
    }
  }
  catch {
    if (current.value?.id === row.id)
      error.value = '发货记录读取失败，请返回后重新打开订单。'
  }
  finally {
    loadingShipments.value = false
  }
}

async function cancel() {
  const reason = cancelReason.value?.trim()
  if (!current.value || !reason || receiving.value)
    return
  const id = current.value.id
  receiving.value = true
  error.value = ''
  try {
    const result = await cancelDealerOrder(id, reason)
    current.value.sales_status_code = result.status
    current.value.cancel_request = result.cancel_request
    if (result.status === 'DEALER_CANCELLED') {
      for (const line of current.value.items)
        line.cancelled_quantity = line.quantity
    }
    cancelReason.value = undefined
  }
  catch {
    error.value = '无法完成取消，请核对订单状态后重试。'
  }
  finally {
    receiving.value = false
  }
}

function startRevision(order: DealerOrder) {
  cancelReason.value = undefined
  revisionDraft.value = { reason: '', quantities: Object.fromEntries(order.items.map(item => [item.id, item.quantity])) }
}

async function submitRevision() {
  const order = current.value
  const draft = revisionDraft.value
  if (!order || !draft || !draft.reason.trim() || receiving.value)
    return
  receiving.value = true
  error.value = ''
  try {
    const items = order.items.flatMap(item => draft.quantities[item.id] > 0 ? [{ product_id: item.id, quantity: draft.quantities[item.id] }] : [])
    current.value = await reviseDealerOrder(order.id, draft.reason, items)
    revisionDraft.value = undefined
  }
  catch (failure) {
    error.value = (failure as HttpError).message
  }
  finally {
    receiving.value = false
  }
}

async function startReturn(shipment: DealerShipment) {
  const applied = returns.value.filter(item => item.shipment_id === shipment.id && item.status !== 'REJECTED')
    .flatMap(item => item.items)
  const items = shipment.items.map(item => ({
    id: item.id,
    name: item.name_zh,
    quantity: 0,
    remaining: item.quantity - (item.gift_quantity ?? 0) - applied.filter(line => line.id === item.id).reduce((sum, line) => sum + line.quantity, 0),
  })).filter(item => item.remaining > 0)
  if (!items.length) {
    error.value = '该批次没有可申请售后的商品。'
    return
  }
  error.value = ''
  returnRequest.value = { shipment, items, kind: shipment.received_at ? 'RETURN' : 'SHORT', reason: '', key: `${Date.now()}-${Math.random().toString(36).slice(2)}` }
  await nextTick()
  uni.pageScrollTo({ selector: '#dealer-after-sales-form', duration: 0 })
}

async function submitReturn() {
  const draft = returnRequest.value
  const order = current.value
  if (!draft || !order || receiving.value)
    return
  receiving.value = true
  try {
    await applyDealerReturn({
      order_id: order.id,
      shipment_id: draft.shipment.id,
      request_id: draft.key,
      kind: draft.kind,
      reason: draft.reason,
      items: draft.items.filter(item => item.quantity > 0).map(item => ({ product_id: item.id, quantity: item.quantity })),
      attachment: draft.attachment,
    })
    returnRequest.value = undefined
    await open(order)
  }
  catch (failure) {
    error.value = (failure as HttpError).message
    if ((failure as HttpError).code === 409)
      await user.fetchUserInfo()
  }
  finally {
    receiving.value = false
  }
}

function orderStatusTone(code: string) {
  if (code === 'DEALER_COMPLETED')
    return 'dealer-pill--success'
  if (code === 'DEALER_PENDING')
    return 'dealer-pill--transfer'
  if (code === 'DEALER_CONFIRMED')
    return 'dealer-pill--accent'
  if (code === 'DEALER_CANCELLED' || code === 'DEALER_REJECTED')
    return 'dealer-pill--danger'
  return ''
}

async function receive(shipment: DealerShipment) {
  const row = current.value
  if (!row || receiving.value)
    return
  if (!(await uni.showModal({ title: '确认收货', content: '确认已收到本批次全部商品？确认后将更新订单收货进度。' })).confirm)
    return
  receiving.value = true
  error.value = ''
  try {
    row.sales_status_code = (await receiveDealerShipment(row.id, shipment.id)).status
    await open(row)
    uni.showToast({ title: '已确认收货', icon: 'success' })
  }
  catch {
    error.value = '签收未完成，请重试。'
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    receiving.value = false
  }
}

async function load(next = 1) {
  loading.value = true
  error.value = ''
  try {
    const [result] = await Promise.all([
      fetchDealerOrders(next, {
        keyword: keyword.value.trim(),
        status: stateOptions[selectedStatus.value].code,
        from: from.value,
        to: to.value,
        store_id: scopedStore.value,
        product_id: scopedProduct.value,
        unit_code: scopedUnit.value,
        confirmed: confirmedOnly.value ? 1 : undefined,
      }),
      next === 1 ? user.fetchUserInfo() : undefined,
    ])
    rows.value = next === 1 ? result.records : [...rows.value, ...result.records]
    page.value = next
    total.value = result.total
  }
  catch {
    error.value = '订单读取失败，请重试。'
  }
  finally {
    loading.value = false
  }
}

onLoad(async (options) => {
  if (options?.store_id !== undefined)
    scopedStore.value = Number(options.store_id)
  if (options?.product_id)
    scopedProduct.value = Number(options.product_id)
  if (options?.confirmed === '1') {
    confirmedOnly.value = true
    scopedUnit.value = options.unit_code
  }
  from.value = options?.from ?? ''
  to.value = options?.to ?? ''
  selectedStatus.value = Math.max(0, stateOptions.findIndex(item => item.code === options?.status))
  const id = Number(options?.id)
  if (!Number.isInteger(id) || id <= 0)
    return
  linkedOrderId.value = id
  loading.value = true
  try {
    const [row] = (await fetchDealerOrders(1, { id })).records
    if (row) {
      await open(row)
      const returnId = Number(options?.return_id)
      if (returns.value.some(item => item.id === returnId)) {
        await nextTick()
        uni.pageScrollTo({ selector: `#after-sale-${returnId}`, duration: 0 })
      }
    }
    else {
      error.value = '没有找到可查看的订单。'
    }
  }
  catch {
    error.value = '订单详情读取失败。'
  }
  finally {
    loading.value = false
  }
})

/** 从统计下钻时，清除整套统计条件，回到普通订单列表。 */
function clearOrderScope() {
  scopedStore.value = undefined
  scopedProduct.value = undefined
  scopedUnit.value = undefined
  if (confirmedOnly.value) {
    confirmedOnly.value = false
    from.value = ''
    to.value = ''
  }
  load()
}

onShow(() => {
  if (current.value && returns.value.some(item => item.exchange_order_id))
    // 从换出单返回时，刷新由签收操作变更的原单售后状态。
    open(current.value)
  else if (!linkedOrderId.value && !current.value)
    load()
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell">
      <view v-if="current || linkedOrderId" class="dealer-topbar">
        <button class="dealer-nav-back" :disabled="receiving" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <text v-if="current" class="dealer-pill" :class="orderStatusTone(current.sales_status_code)">
          {{ states[current.sales_status_code] }}
        </text>
      </view>
      <template v-if="current">
        <!-- #ifdef H5 -->
        <view class="dealer-print">
          <h1 class="dealer-title">
            {{ printShipment?.replacement_return_id ? '经销商补发单' : printShipment ? '经销商发货单' : '经销商订货单' }}
          </h1>
          <view class="dealer-block">
            <view>订单号 {{ current.sales_no }}  {{ current.order_date }}</view>
            <view v-if="current.customer_po_no">
              客户采购单号 {{ current.customer_po_no }}
            </view>
            <view>{{ current.is_temporary_transfer ? '临时调货  ' : '' }}{{ states[current.sales_status_code] }}</view>
            <view>{{ current.delivery === 'PICKUP' ? '自提' : '配送' }}  {{ current.recipient }}  {{ current.phone }}</view>
            <view v-if="current.address">
              {{ current.address }}
            </view>
            <view v-if="current.requested_date">
              期望交货 {{ current.requested_date }}
            </view>
          </view>
          <view v-if="printShipment" class="dealer-block">
            <view>发货批次 {{ printShipment.id }}  {{ printShipment.created_at }}</view>
            <view v-if="printShipment.tracking_no">
              {{ printShipment.carrier }}  {{ printShipment.tracking_no }}
            </view>
          </view>
          <view v-for="line in printShipment ? printShipment.items : current.items" :key="line.id" class="dealer-summary-line order-line">
            <view>{{ line.name_zh }} {{ line.spec_zh }}</view>
            <text>{{ line.quantity }} {{ line.unit_code }}</text>
            <text v-if="!printShipment">¥{{ formatDealerMoney(line.amount) }}</text>
          </view>
          <view v-if="!printShipment" class="dealer-summary-line order-line">
            <text>原订单合计</text><text class="dealer-figure">¥{{ formatDealerMoney(current.total) }}</text>
          </view>
          <view v-if="!printShipment && current.tax" class="dealer-summary-line order-line">
            <text>{{ dealerTaxLabel(current.tax) }}</text><text class="dealer-figure">¥{{ formatDealerMoney(current.tax.amount) }}</text>
          </view>
        </view>
        <!-- #endif -->
        <h1 class="dealer-title">
          订货单详情
        </h1>
        <view class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <text class="dealer-figure order-no">{{ current.sales_no }}</text>
            <text class="dealer-micro dealer-figure">{{ current.order_date }}<template v-if="!current.is_temporary_transfer && current.source === 'ASSISTED'"> · 代客下单</template></text>
          </view>
          <view class="dealer-summary-line order-channel">
            <text v-if="current.is_temporary_transfer" class="dealer-pill dealer-pill--transfer">临时调货</text>
            <text class="dealer-micro">{{ shippingStates[current.shipping_status] }}</text>
          </view>
          <view v-for="line in current.items" :key="line.id" class="dealer-summary-line order-line">
            <view>
              <view class="order-item-name">
                {{ line.name_zh }}
              </view>
              <view v-for="part in line.order_lines" :key="part.unit_code" class="dealer-micro dealer-figure">
                {{ part.order_quantity }} {{ part.unit_code }} × ¥{{ formatDealerMoney(part.order_price) }}
              </view>
              <view v-if="!line.order_lines && dealerPaidQuantity(line)" class="dealer-micro dealer-figure">
                {{ dealerPaidQuantity(line) }} {{ line.order_unit ?? line.unit_code }} × ¥{{ formatDealerMoney(line.order_price ?? line.price) }}
                <text v-if="line.order_unit"> · 每{{ line.order_unit }} {{ line.unit_factor }} {{ line.unit_code }}</text>
              </view>
              <view v-if="line.gift_quantity" class="dealer-micro">
                赠送 {{ line.gift_quantity }} {{ line.unit_code }} · 共 {{ line.quantity }} {{ line.unit_code }}
              </view>
              <view v-if="line.shipped_quantity || line.cancelled_quantity" class="dealer-micro dealer-figure">
                已发 {{ line.shipped_quantity ?? 0 }}，已取消 {{ line.cancelled_quantity ?? 0 }}，待发 {{ line.quantity - (line.shipped_quantity ?? 0) - (line.cancelled_quantity ?? 0) }} {{ line.unit_code }}
              </view>
            </view>
            <text class="dealer-figure">¥{{ formatDealerMoney(line.amount) }}</text>
          </view>
          <view v-if="current.tax" class="dealer-summary-line order-line">
            <text>{{ dealerTaxLabel(current.tax) }}</text><text class="dealer-figure">¥{{ formatDealerMoney(current.tax.amount) }}</text>
          </view>
          <view v-if="current.promotion" class="dealer-summary-line order-line">
            <text>{{ current.promotion.name }}</text>
            <text v-if="current.promotion.gift">赠 {{ current.promotion.gift.name }} × {{ current.promotion.gift.quantity }} {{ current.promotion.gift.unit }}</text>
            <text v-else class="dealer-figure">−¥{{ formatDealerMoney(current.discount) }}</text>
          </view>
          <view class="dealer-summary-line order-line">
            <text>订单合计</text><text class="dealer-figure order-total">¥{{ formatDealerMoney(current.total) }}</text>
          </view>
          <view v-if="current.exchange_return_id" class="dealer-summary-line dealer-rule-row">
            <text>原订单 {{ current.exchange_original_no }}</text>
            <text class="dealer-figure">换货差额 ¥{{ formatDealerMoney(current.exchange_difference ?? '0') }}</text>
          </view>
        </view>
        <view v-if="current.recipient" class="dealer-paper dealer-block">
          <view class="dealer-section-head">
            <h2 class="dealer-heading">
              交货信息
            </h2>
            <text class="dealer-pill">{{ current.delivery === 'PICKUP' ? '自提' : '配送' }}</text>
          </view>
          <view class="dealer-summary-line order-line">
            <text>{{ current.recipient }}</text><text class="dealer-figure">{{ current.phone }}</text>
          </view>
          <view v-if="current.address" class="dealer-micro">
            {{ current.address }}
          </view>
          <view v-if="current.requested_date" class="dealer-micro dealer-figure">
            期望交货 {{ current.requested_date }}
          </view>
          <view v-if="current.customer_po_no" class="dealer-micro">
            客户采购单号 {{ current.customer_po_no }}
          </view>
          <view v-if="current.remark" class="dealer-micro">
            备注 {{ current.remark }}
          </view>
        </view>
        <view v-if="current.cancel_request" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            取消申请{{ { PENDING: '待审核', APPROVED: '已通过', REJECTED: '已拒绝' }[current.cancel_request.status] }}
          </h2>
          <view class="dealer-micro mt-2">
            {{ current.cancel_request.reason }}
          </view>
          <view v-if="current.cancel_request.review_reason" class="dealer-micro mt-2">
            审核说明 {{ current.cancel_request.review_reason }}
          </view>
        </view>
        <view v-if="current.revisions.length" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            订单变更
          </h2>
          <view v-for="change in [...current.revisions].reverse()" :key="change.version" class="dealer-block">
            <view class="dealer-summary-line">
              <text>第 {{ change.version }} 次变更</text>
              <text class="dealer-pill">{{ { PENDING: '待审核', APPROVED: '已通过', REJECTED: '已拒绝' }[change.status] }}</text>
            </view>
            <text class="dealer-micro">{{ change.reason }}</text>
            <view v-for="line in change.previous_items" :key="line.id" class="dealer-summary-line dealer-micro">
              <text>{{ line.name_zh }}</text>
              <text>{{ line.quantity }} → {{ change.items.find(item => item.id === line.id)?.quantity ?? 0 }} {{ line.unit_code }}</text>
            </view>
            <view class="dealer-micro dealer-figure">
              ¥{{ formatDealerMoney(change.previous_total) }} → ¥{{ formatDealerMoney(change.total) }}
            </view>
            <text v-if="change.review_reason" class="dealer-micro">审核说明 {{ change.review_reason }}</text>
          </view>
        </view>
        <view v-if="canRevise" class="dealer-block">
          <button v-if="!revisionDraft" class="dealer-button" @click="startRevision(current)">
            申请修改数量
          </button>
          <view v-else class="dealer-paper">
            <h2 class="dealer-heading">
              修改订购数量
            </h2>
            <text class="dealer-micro">填写 0 可移除该商品。审核通过后更新商品、金额和库存预占。</text>
            <label v-for="line in current.items" :key="line.id" class="dealer-field">
              <text>{{ line.name_zh }}（{{ line.unit_code }}）</text>
              <input v-model.number="revisionDraft.quantities[line.id]" class="dealer-input" type="number" :aria-label="line.name_zh" :disabled="receiving">
            </label>
            <label class="dealer-field">
              <text>变更原因</text>
              <textarea v-model.trim="revisionDraft.reason" :maxlength="500" :disabled="receiving" aria-label="变更原因" />
            </label>
            <view class="dealer-block flex flex-wrap gap-2">
              <button class="dealer-button dealer-button--primary" :disabled="receiving || !revisionDraft.reason || Object.values(revisionDraft.quantities).some(value => !Number.isInteger(value) || value < 0)" @click="submitRevision">
                提交变更
              </button>
              <button class="dealer-button" :disabled="receiving" @click="revisionDraft = undefined">
                返回订单
              </button>
            </view>
          </view>
        </view>
        <view v-if="canCancel && !revisionDraft" class="dealer-block">
          <button v-if="cancelReason === undefined" class="dealer-button" :disabled="receiving" @click="cancelReason = ''">
            {{ current.sales_status_code === 'DEALER_PENDING' ? '取消订货' : '申请取消待发商品' }}
          </button>
          <view v-else class="dealer-paper">
            <h2 class="dealer-heading">
              {{ current.sales_status_code === 'DEALER_PENDING' ? '取消待审核订单' : '取消申请' }}
            </h2>
            <label class="dealer-field">
              <text>取消原因</text>
              <textarea v-model="cancelReason" :maxlength="500" :disabled="receiving" aria-label="取消原因" />
            </label>
            <view class="dealer-block flex flex-wrap gap-2">
              <button class="dealer-button dealer-button--primary" :disabled="receiving || !cancelReason.trim()" @click="cancel">
                {{ current.sales_status_code === 'DEALER_PENDING' ? '确认取消订单' : '提交取消申请' }}
              </button>
              <button class="dealer-button" :disabled="receiving" @click="cancelReason = undefined">
                保留订单
              </button>
            </view>
          </view>
        </view>
        <view class="dealer-block">
          <view class="order-actions">
            <navigator
              v-if="canReorder" class="dealer-button dealer-button--primary"
              :url="`/pages/dealer/checkout?store_id=${orderTargetStoreId(current)}&reorder_id=${current.id}`"
            >
              再订一次
            </navigator>
            <navigator
              v-if="canPay" class="dealer-button"
              :url="`/pages/dealer/billing?store_id=${orderTargetStoreId(current)}&section=payment`"
            >
              查看收款账户
            </navigator>
            <!-- #ifdef H5 -->
            <button class="dealer-button" role="button" tabindex="0" @click="printOrder()" @keydown.enter.space.prevent="printOrder()">
              <text class="dealer-icon i-carbon-printer" aria-hidden="true" /> 打印订单
            </button>
            <!-- #endif -->
          </view>
          <h2 class="dealer-heading">
            发货记录
          </h2>
          <view v-if="loadingShipments" class="dealer-empty" role="status">
            正在读取发货记录…
          </view>
          <view v-else-if="!shipments.length && !error" class="dealer-empty">
            暂无发货记录
          </view>
          <view v-for="shipment in shipments" :key="shipment.id" class="dealer-paper dealer-block">
            <view class="dealer-summary-line">
              <text class="order-item-name">{{ shipment.replacement_return_id ? '补发批次' : '发货批次' }} {{ shipment.id }}</text>
              <text v-if="shipment.received_at" class="dealer-pill dealer-pill--success">已签收</text>
            </view>
            <view class="dealer-micro dealer-figure">
              {{ shipment.created_at }}
            </view>
            <view v-if="shipment.tracking_no" class="order-channel">
              {{ shipment.carrier }} {{ shipment.tracking_no }}
            </view>
            <view v-for="item in shipment.items" :key="item.id" class="dealer-summary-line order-line">
              <text>{{ item.name_zh }}</text><text class="dealer-figure">{{ item.quantity }} {{ item.unit_code }}<template v-if="item.gift_quantity">（赠 {{ item.gift_quantity }}）</template></text>
            </view>
            <view v-if="shipment.received_at" class="dealer-micro order-channel">
              签收时间 {{ shipment.received_at }}
            </view>
            <button v-else-if="canReceive" class="dealer-button dealer-button--primary order-channel" :disabled="receiving" @click="receive(shipment)">
              确认收货
            </button>
            <button v-if="canApplyReturn && shipment.items.some(item => item.quantity > (item.gift_quantity ?? 0))" class="dealer-button order-channel" :disabled="receiving" @click="startReturn(shipment)">
              申请售后
            </button>
            <!-- #ifdef H5 -->
            <button class="dealer-button order-channel" role="button" tabindex="0" @click="printOrder(shipment)" @keydown.enter.space.prevent="printOrder(shipment)">
              打印发货单
            </button>
            <!-- #endif -->
          </view>
        </view>
        <view v-if="returnRequest" id="dealer-after-sales-form" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            售后申请
          </h2>
          <view class="dealer-field">
            <text>售后类型</text>
            <picker
              :range="returnOptions.map(kind => returnKinds[kind])" :value="returnOptions.indexOf(returnRequest.kind)"
              :disabled="receiving" @change="returnRequest.kind = returnOptions[Number($event.detail.value)]"
            >
              <view class="dealer-button">
                {{ returnKinds[returnRequest.kind] }} <text class="dealer-icon i-carbon-chevron-down" aria-hidden="true" />
              </view>
            </picker>
          </view>
          <label v-for="item in returnRequest.items" :key="item.id" class="dealer-field">
            <text>{{ item.name }}（最多 {{ item.remaining }}）</text>
            <!-- #ifdef H5 -->
            <component
              :is="browserInput" class="dealer-input" type="number" inputmode="numeric" min="0" :max="item.remaining" step="1"
              :value="item.quantity" :disabled="receiving" :aria-label="item.name"
              @input="item.quantity = Number(($event.target as HTMLInputElement).value)"
            />
            <!-- #endif -->
            <!-- #ifndef H5 -->
            <input v-model.number="item.quantity" class="dealer-input" type="number" :disabled="receiving" :aria-label="item.name">
            <!-- #endif -->
          </label>
          <label class="dealer-field">
            <text>售后原因</text>
            <!-- #ifdef H5 -->
            <component
              :is="browserTextarea" :value="returnRequest.reason" maxlength="500" aria-label="售后原因" :disabled="receiving"
              @input="returnRequest.reason = ($event.target as HTMLTextAreaElement).value"
            />
            <!-- #endif -->
            <!-- #ifndef H5 -->
            <textarea v-model="returnRequest.reason" :maxlength="500" aria-label="售后原因" :disabled="receiving" />
            <!-- #endif -->
          </label>
          <!-- #ifdef H5 -->
          <DealerEvidencePicker v-model="returnRequest.attachment" v-model:reading="readingAttachment" label="售后凭证图片" :disabled="receiving" />
          <!-- #endif -->
          <view class="dealer-block flex gap-2">
            <button
              class="dealer-button dealer-button--primary" :loading="receiving"
              :disabled="!canApplyReturn || receiving || readingAttachment || !returnRequest.reason.trim() || !returnRequest.items.some(item => item.quantity > 0) || returnRequest.items.some(item => item.quantity < 0 || item.quantity > item.remaining)"
              @click="submitReturn"
            >
              提交售后
            </button>
            <button class="dealer-button" :disabled="receiving" @click="returnRequest = undefined">
              取消
            </button>
          </view>
        </view>
        <view v-if="returns.length" class="dealer-block">
          <h2 class="dealer-heading">
            售后进度
          </h2>
          <view v-for="item in returns" :id="`after-sale-${item.id}`" :key="item.id" class="dealer-paper dealer-block">
            <view class="dealer-summary-line">
              <text>{{ returnKinds[item.kind] }} · {{ item.id }}</text><text class="dealer-pill">{{ returnStatuses[item.status] }}</text>
            </view>
            <view class="dealer-micro">
              {{ item.reason }}
            </view>
            <navigator v-if="item.exchange_order_id" class="market-link" :url="`/pages/dealer/orders?id=${item.exchange_order_id}`">
              查看换出单 {{ item.exchange_order_no }} · 差额 ¥{{ formatDealerMoney(item.exchange_difference ?? '0') }}
            </navigator>
            <view v-if="Number(item.refund_amount) > 0" class="dealer-figure">
              退款 ¥{{ formatDealerMoney(item.refund_amount) }}
            </view>
            <!-- #ifdef H5 -->
            <button v-if="item.has_attachment && canViewReturnAttachment" class="dealer-button dealer-button--plain" @click="showReturnAttachment(current.id, item.id)">
              查看凭证
            </button>
            <!-- #endif -->
          </view>
        </view>
      </template>
      <template v-else>
        <header class="market-page-head order-header">
          <h1 class="dealer-title">
            订单 <text v-if="!loading && !error" class="dealer-micro">{{ total }} 笔</text>
          </h1>
          <navigator v-if="profile.channels?.some(channel => channel.abilities.includes('orders'))" class="dealer-button" url="/pages/dealer/trade-documents">
            商务单据
          </navigator>
          <navigator v-if="profile.afterSalesVisible" class="dealer-button" url="/pages/dealer/after-sales">
            售后记录
          </navigator>
        </header>
        <view v-if="scopedProduct || confirmedOnly" class="dealer-summary-line order-scope">
          <text>{{ confirmedOnly ? '有效订单' : '筛选范围' }}{{ scopedProduct ? ' · 指定商品' : '' }}{{ scopedUnit ? ` / ${scopedUnit}` : '' }}</text>
          <button class="dealer-button dealer-button--plain" :disabled="loading" @click="clearOrderScope">
            清除范围
          </button>
        </view>
        <view class="dealer-search dealer-block">
          <text class="dealer-icon i-carbon-search" aria-hidden="true" />
          <DealerSearchInput v-model="keyword" label="按订单号或采购单号搜索" placeholder="订单号、采购单号" @confirm="load()" />
          <button class="dealer-button" :disabled="loading" @click="load()">
            搜索
          </button>
        </view>
        <view class="order-statuses" tabindex="0" role="group" aria-label="订单状态">
          <button
            v-for="(status, index) in stateOptions"
            v-show="!confirmedOnly || !status.code || ['DEALER_CONFIRMED', 'DEALER_COMPLETED', 'DEALER_PARTIAL_CANCELLED'].includes(status.code)"
            :key="status.code"
            class="dealer-button"
            :class="{ 'dealer-button--primary': selectedStatus === index }"
            :aria-pressed="selectedStatus === index" :disabled="loading" @click="selectedStatus = index; load()"
          >
            {{ status.label }}
          </button>
        </view>
        <view class="dealer-block order-filters">
          <picker mode="date" :value="from" :disabled="loading" @change="from = String($event.detail.value); load()">
            <view class="dealer-button">
              {{ from || '开始日期' }}
            </view>
          </picker>
          <picker mode="date" :value="to" :disabled="loading" @change="to = String($event.detail.value); load()">
            <view class="dealer-button">
              {{ to || '结束日期' }}
            </view>
          </picker>
          <button v-if="selectedStatus || from || to || keyword" class="dealer-button dealer-button--plain" :disabled="loading" @click="keyword = ''; selectedStatus = 0; from = ''; to = ''; load()">
            重置
          </button>
        </view>
        <view v-if="rows.length" class="dealer-paper dealer-block order-list">
          <view v-for="row in rows" :key="row.id" class="order-card">
            <button role="button" class="order-row" :aria-label="`查看订单 ${row.sales_no}`" @click="open(row)">
              <view>
                <view class="dealer-figure order-no">
                  {{ row.sales_no }}
                </view>
                <view class="dealer-micro order-row-meta">
                  <text>{{ row.order_date }}</text>
                  <text v-if="row.is_temporary_transfer" class="dealer-pill dealer-pill--transfer">临时调货</text>
                  <text v-else-if="row.source === 'ASSISTED'">代客下单</text>
                </view>
                <view v-if="row.items.length" class="dealer-micro order-row-products">
                  {{ row.items[0].name_zh }}<template v-if="row.items.length > 1">
                    等 {{ row.items.length }} 种商品
                  </template><template v-else>
                    × {{ row.items[0].quantity }} {{ row.items[0].unit_code }}
                  </template>
                </view>
              </view>
              <text class="dealer-pill" :class="orderStatusTone(row.sales_status_code)">{{ states[row.sales_status_code] }}</text>
            </button>
            <view class="order-footer">
              <strong class="order-amount dealer-figure">¥{{ formatDealerMoney(row.total) }}</strong>
              <navigator
                v-if="allowsReorder(row)" class="dealer-button order-repeat"
                :url="`/pages/dealer/checkout?store_id=${orderTargetStoreId(row)}&reorder_id=${row.id}`"
              >
                <text class="dealer-icon i-carbon-renew" aria-hidden="true" /> 再订一次
              </navigator>
            </view>
          </view>
        </view>
        <view v-if="loading && !rows.length" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取订单">
          <view class="dealer-skeleton-line dealer-skeleton-line--title" />
          <view class="dealer-skeleton-line" />
          <view class="dealer-skeleton-line dealer-skeleton-line--short" />
        </view>
        <view v-else-if="!rows.length && !loading && !error" class="dealer-empty order-empty">
          <text class="dealer-icon i-carbon-document" aria-hidden="true" />
          <view>{{ selectedStatus || keyword || from || to ? '没有符合条件的订单' : '还没有订单' }}</view>
          <navigator v-if="!selectedStatus && !keyword && !from && !to && scopedStore === undefined && !scopedProduct" class="dealer-button dealer-button--primary dealer-block" url="/pages/index/index" open-type="redirect">
            去选商品
          </navigator>
        </view>
        <button v-if="rows.length && rows.length < total" class="dealer-button dealer-block" :loading="loading" :disabled="loading" @click="load(page + 1)">
          加载更多
        </button>
        <button v-if="error && !rows.length" class="dealer-button dealer-block" @click="load()">
          重新加载
        </button>
      </template>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <navigator v-if="current && profile.afterSalesEnabled === false" class="dealer-button" :url="`/pages/dealer/contact?store_id=${current.dealer_store_id}`">
          联系业务员
        </navigator>
      </view>
    </view>
    <DealerNavigation active="orders" />
  </view>
</template>

<style scoped>
.order-header .dealer-title {
  flex: 1;
  white-space: nowrap;
}

.order-header .dealer-micro {
  font-weight: 400;
}

.order-header {
  gap: 4px;
}

.order-scope {
  color: var(--dealer-muted);
  font-size: 14px;
}

.order-empty .dealer-icon {
  width: 36px;
  height: 36px;
  margin-bottom: 12px;
}

.order-statuses {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  padding: 4px 3px;
  margin-top: 10px;
}

.order-statuses .dealer-button {
  padding: 0 12px;
  border: 0;
  border-radius: 0;
  background: transparent;
  color: var(--dealer-muted);
  font-size: 14px;
  font-weight: 500;
}

.order-statuses .dealer-button[aria-pressed='true'] {
  color: var(--dealer-accent);
  font-weight: 700;
  box-shadow: inset 0 -2px var(--dealer-accent);
}

.order-row-products {
  margin-top: 4px;
  overflow-wrap: anywhere;
}

.order-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
}

.order-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.order-list {
  padding-block: 0;
}

.order-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  gap: 4px 8px;
  width: 100%;
  min-height: 56px;
  margin: 0;
  padding: 16px 0;
  border: 0;
  border-radius: 0;
  background: var(--dealer-paper);
  color: var(--dealer-ink);
  font-size: 15px;
  line-height: 1.4;
  text-align: left;
  cursor: pointer;
}

.order-row::after {
  border: 0;
}

.order-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  padding-bottom: 12px;
}

.order-repeat {
  display: flex;
  width: fit-content;
  margin: 0 0 0 auto;
  background: var(--dealer-accent-light);
  border-color: transparent;
  color: var(--dealer-accent);
  font-size: 14px;
}

.order-card + .order-card {
  border-top: 1px solid var(--dealer-rule);
}

.order-no,
.order-item-name {
  min-width: 0;
  overflow-wrap: anywhere;
  font-weight: 650;
}

.order-row-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin-top: 4px;
}

.order-amount {
  font-size: 18px;
  overflow-wrap: anywhere;
  font-weight: 650;
  text-align: right;
}

.order-line {
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--dealer-rule);
}

.order-channel {
  margin-top: 8px;
}

.order-total {
  font-size: 22px;
  font-weight: 670;
}

@media (hover: hover) {
  .order-row:hover .order-no {
    color: var(--dealer-accent);
  }
}
</style>
