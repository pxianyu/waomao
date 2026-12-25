<script setup lang="ts">
import type { DealerOrder, DealerReport } from '@/api/dealer'
import type { StaffProfile } from '@/api/staff'
import { formatDealerMoney } from '@/api/dealer'
import { downloadStaffCompensation, signOutStaff, staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '厂家工作台' } })

type Panel = 'report' | 'warehouse' | 'finance' | 'performance' | 'income' | 'personalCommission' | 'commission' | 'orders' | 'mine'
const panelTitles: Record<Panel, string> = {
  report: '业务工作台',
  warehouse: '仓库工作台',
  finance: '财务工作台',
  performance: '我的业绩',
  income: '我的收入',
  personalCommission: '我的提成',
  commission: '门店佣金',
  orders: '销售订单',
  mine: '我的',
}
interface Performance {
  month: string
  books: Array<{ id: number, label: string }>
  sales: string
  sales_target: string | null
  collections: string
  collection_target: string | null
  updated_at: string
}
interface Slip {
  id: number
  period_month: string
  basic_salary: string
  commission_amount: string
  total_earning: string
  total_deduction: string
  net_salary: string
}
interface StoreCommission {
  store_id: number
  name: string
  accounting_store_id: number
  earned: string
  settled: string
  outstanding: string
}
interface CommissionEvent {
  id: number
  order_id: number
  shipment_id: number
  amount: string
  calculation: 'RATE' | 'FIXED_PER_UNIT' | 'FIXED_PER_ORDER'
  calculation_base: string | null
  created_at: string
  store_settlement_id: number | null
  reverses_id?: number | null
  sales_no?: string | null
  customer_name?: string | null
  product_name?: string | null
}
interface PersonalCommissionSummary {
  net: string
  earned: string
  reversed: string
}
interface MerchantReport extends DealerReport {
  channels: Array<DealerReport['channels'][number] & { repeat_dealers: number }>
  allocations: Array<{ accounting_store_id: number, allocated_amount: string }>
  dealer_activity: Array<{ store_id: number, channel: string, active_dealers: number, new_dealers: number }>
  dealer_levels: Array<{ store_id: number, channel: string, level: string, dealers: number }>
  quote_activity: Array<{ store_id: number, channel: string, published_quotes: number, accepted_quotes: number, converted_quotes: number }>
}
interface MerchantOrder extends DealerOrder {
  warehouse_id: number
  warehouses: Record<number, number>
  warehouse_names: Record<number, string>
  customer: string
  mode: 'SHARED' | 'INDEPENDENT'
  submitted_by_self: boolean
}
type OrderAction = 'confirm' | 'reject' | 'ship' | 'cancel' | 'revise'
const profile = ref<StaffProfile>()
const has = (permission: string) => profile.value?.permissions.some(item => item === permission || item === '*')
const reports = computed(() => has('waimao.page.dealer_orders.report'))
const orders = computed(() => has('waimao.page.dealer_orders.view'))
const ownPerformance = computed(() => has('waimao.page.dealer_compensation.view'))
const canViewCommission = computed(() => ownPerformance.value && (
  has('waimao.page.dealer_compensation.store_view') || has('waimao.page.dealer_compensation.manage')
))
const canExportCommission = computed(() => has('waimao.menu.DmsCommissions') && has('waimao.page.dealer_compensation.export_commissions'))
const canExportIncome = computed(() => has('waimao.menu.DmsPayroll') && has('waimao.page.dealer_compensation.export'))
const canApprove = computed(() => has('waimao.menu.DmsOrders') && has('waimao.page.dealer_orders.approve'))
const canShip = computed(() => has('waimao.menu.DmsShipments') && has('waimao.page.dealer_orders.ship'))
const canSettle = computed(() => has('waimao.menu.DmsPayments') && has('waimao.page.dealer_orders.settle'))
const canSeeAfterSales = computed(() => orders.value && profile.value?.afterSalesVisible)
const canSeeTasks = computed(() => has('waimao.menu.DmsTasks') && has('waimao.page.gongzuorenwu_list.view'))
const warehouseWorkbench = computed(() => orders.value && canShip.value)
const shippingQueues = [
  { title: '待确认', query: { status: 'DEALER_PENDING' } },
  { title: '待出库', query: { awaiting_shipment: 1 as const } },
]
const canAssist = computed(() => has('waimao.page.dealer_orders.create'))
const homePanel = computed(() => warehouseWorkbench.value && !reports.value
  ? 'warehouse'
  : canSettle.value && !canAssist.value && !warehouseWorkbench.value ? 'finance' : reports.value ? 'report' : undefined)
const canDevelop = computed(() => has('waimao.page.dealer_accounts.view') || has('waimao.page.custom_list.view'))
const canSeeQuotes = computed(() => has('waimao.page.dealer_quotes.view'))
const canSeeRfqs = computed(() => has('waimao.page.dealer_rfqs.view'))
const canReceiveSupply = computed(() => has('waimao.page.sales_stores.view') && has('waimao.page.sales_stores.replenish'))
const visibleNavCount = computed(() => [Boolean(homePanel.value), Boolean(orders.value), Boolean(canAssist.value), Boolean(canDevelop.value), true].filter(Boolean).length)
const panel = ref<Panel>()
const channels = ref<Array<{ id: number, name: string }>>([])
const channelIndex = ref(0)
const browserInput = 'input'
const period = reactive({ from: '', to: '' })
const scope = ref<{ id?: number, store_id?: number, from?: string, to?: string, status?: string, awaiting_shipment?: 1, temporary_transfer?: 1, keyword?: string }>({})
const queueCounts = ref<number[]>([])
const keyword = ref('')
const openedOrder = ref('')
const report = ref<MerchantReport>()
const totalConfirmedAmount = computed(() => {
  const sum = (report.value?.channels ?? []).reduce((acc, item) => acc + Number(item.confirmed_amount || 0), 0)
  return formatDealerMoney(sum.toFixed(4))
})
const totalOutstandingAmount = computed(() => {
  const sum = (report.value?.balances ?? []).reduce((acc, item) => acc + Number(item.outstanding || 0), 0)
  return formatDealerMoney(sum.toFixed(4))
})
const pendingCount = ref<number>()
const performance = ref<Performance>()
const slips = ref<Slip[]>([])
const bookIndex = ref(0)
const month = ref('')
const commissionMonth = ref('')
const commissions = ref<StoreCommission[]>([])
const activeCommission = ref<StoreCommission>()
const commissionEvents = ref<CommissionEvent[]>([])
const commissionKeyword = ref('')
const appliedCommissionKeyword = ref('')
const commissionType = ref('')
const exportingCompensation = ref(false)
const compensationExportError = ref('')
const personalCommissionTotals = ref<PersonalCommissionSummary>()
const commissionPage = ref(1)
const commissionTotal = ref(0)
const rows = ref<MerchantOrder[]>([])
const count = ref(0)
const page = ref(1)
const loading = ref(false)
const loadingMore = ref(false)
const error = ref('')
const action = ref<{ kind: OrderAction, order: MerchantOrder }>()
const activeRevision = computed(() => action.value?.order.revisions.at(-1))
const actionError = ref('')
const notice = ref('')
const saving = ref(false)
const warehouses = ref<Array<{ value: number, label: string }>>([])
const warehouse = ref(0)
const reason = ref('')
const carrier = ref('')
const tracking = ref('')
const allocations = ref<Record<number, number>>({})
const pendingItems = ref<Array<{ id: number, name: string, unit: string, remaining: number, quantity: number | string, warehouse: number }>>([])
const batchWarehouses = computed(() => Array.from(new Set(pendingItems.value.map(item => item.warehouse))))
const shipment = computed(() => pendingItems.value.filter(item => item.warehouse === warehouse.value))
let shipmentKey = ''
const shipmentValid = computed(() => shipment.value.some(item => Number(item.quantity) > 0)
  && shipment.value.every(item => Number.isInteger(Number(item.quantity)) && Number(item.quantity) >= 0 && Number(item.quantity) <= item.remaining)
  && Boolean(carrier.value.trim()) === Boolean(tracking.value.trim()))
const states: Record<string, string> = {
  DEALER_PENDING: '待审核',
  DEALER_CONFIRMED: '已确认',
  DEALER_COMPLETED: '已完成',
  DEALER_REJECTED: '已拒绝',
  DEALER_CANCELLED: '已取消',
  DEALER_PARTIAL_CANCELLED: '部分取消',
}
const actionLabels = { confirm: '确认并预占库存', reject: '确认拒绝订单', ship: '登记本次发货', cancel: '审核取消申请', revise: '审核数量变更' }
const shippingStates: Record<string, string> = { NOT_SHIPPED: '待发货', PARTIAL: '部分发货', SHIPPED: '已发货' }

function orderStatusTone(code: string) {
  if (code === 'DEALER_COMPLETED')
    return 'dealer-pill--success'
  if (code === 'DEALER_PENDING')
    return 'dealer-pill--transfer'
  if (code === 'DEALER_CONFIRMED')
    return 'dealer-pill--accent'
  if (code === 'DEALER_REJECTED' || code === 'DEALER_CANCELLED')
    return 'dealer-pill--danger'
  return ''
}

function fillAllShipment() {
  for (const item of shipment.value)
    item.quantity = item.remaining
}

async function load(next = 1) {
  if (loading.value || loadingMore.value)
    return
  if (next > 1)
    loadingMore.value = true
  else
    loading.value = true
  error.value = ''
  try {
    if (panel.value === 'report') {
      const id = channels.value[channelIndex.value]?.id ?? -1
      const [summary, pending] = await Promise.all([
        staffRequest<MerchantReport>('/api/dealer-orders/report', { query: { store_id: id, ...(period.from && period.to ? period : {}) } }),
        orders.value ? staffRequest<{ total: number }>('/api/dealer-orders', { query: { store_id: id, status: 'DEALER_PENDING', limit: 1 } }) : undefined,
      ])
      report.value = summary
      Object.assign(period, { from: summary.from, to: summary.to })
      pendingCount.value = pending?.total
    }
    else if (panel.value === 'performance' || panel.value === 'income' || panel.value === 'personalCommission') {
      const currentPanel = panel.value
      const accounting_store_id = performance.value?.books[bookIndex.value]?.id ?? 0
      const summary = await staffRequest<Performance>('/api/dealer-compensation/performance', { query: { accounting_store_id, ...(month.value ? { month: month.value } : {}) } })
      performance.value = summary
      month.value = summary.month
      if (currentPanel === 'personalCommission') {
        const result = await staffRequest<{ records: CommissionEvent[], total: number, summary: PersonalCommissionSummary }>('/api/dealer-compensation', {
          query: {
            kind: 'events',
            month: summary.month,
            mine: 1,
            accounting_store_id,
            page: next,
            keyword: appliedCommissionKeyword.value,
            event_type: commissionType.value,
          },
        })
        commissionEvents.value = next > 1 ? [...commissionEvents.value, ...result.records] : result.records
        commissionPage.value = next
        commissionTotal.value = result.total
        personalCommissionTotals.value = result.summary
      }
      else if (currentPanel === 'income') {
        slips.value = (await staffRequest<{ records: Slip[] }>('/api/dealer-compensation', { query: { kind: 'slips', month: summary.month, mine: 1, accounting_store_id } })).records
      }
    }
    else if (panel.value === 'finance' && reports.value) {
      report.value = await staffRequest<MerchantReport>('/api/dealer-orders/report', { query: { limit: 1 } })
    }
    else if (panel.value === 'warehouse') {
      queueCounts.value = await Promise.all(shippingQueues.map(async ({ query }) => (
        await staffRequest<{ total: number }>('/api/dealer-orders', { query: { ...query, limit: 1 } })
      ).total))
    }
    else if (panel.value === 'orders') {
      const list = await staffRequest<{ records: MerchantOrder[], total: number }>('/api/dealer-orders', { query: { ...scope.value, page: next } })
      rows.value = next > 1 ? [...rows.value, ...list.records] : list.records
      page.value = next
      count.value = list.total
    }
    else if (panel.value === 'commission') {
      const current = activeCommission.value
      if (current) {
        const result = await staffRequest<{ records: CommissionEvent[], total: number }>('/api/dealer-compensation', {
          query: { kind: 'events', month: commissionMonth.value, store_id: current.store_id, accounting_store_id: current.accounting_store_id, page: next },
        })
        commissionEvents.value = next > 1 ? [...commissionEvents.value, ...result.records] : result.records
        commissionPage.value = next
        commissionTotal.value = result.total
      }
      else {
        const result = await staffRequest<{ month: string, records: StoreCommission[] }>('/api/dealer-compensation', {
          query: { kind: 'store_summary', month: commissionMonth.value },
        })
        commissions.value = result.records
        commissionMonth.value = result.month
      }
    }
  }
  catch (failure) {
    if (!staffSession()) {
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
      return
    }
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
    loadingMore.value = false
  }
}

async function open() {
  if (!staffSession()) {
    uni.redirectTo({ url: '/pages/login/index?staff=1' })
    return
  }
  try {
    profile.value = await staffRequest<StaffProfile>('/api/user/info')
    if (reports.value) {
      const { items } = await staffRequest<{ items: Array<{ id: number, name: string }> }>('/api/dealer-orders/report', { query: { options: 'channel' } })
      channels.value = [{ id: -1, name: '所有授权渠道' }, ...items]
    }
    if (!panel.value) {
      if (orders.value && openedOrder.value)
        panel.value = 'orders'
      else
        panel.value = homePanel.value ?? (orders.value ? 'orders' : 'mine')
    }
    await load()
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    else
      error.value = (failure as Error).message
  }
}

function searchOrders() {
  action.value = undefined
  notice.value = ''
  scope.value.keyword = keyword.value.trim()
  return load()
}

function switchPanel(next: Panel) {
  compensationExportError.value = ''
  panel.value = next
  if (next === 'orders') {
    scope.value = {}
    keyword.value = ''
    searchOrders()
  }
  else if (next !== 'mine') {
    if (next === 'commission')
      activeCommission.value = undefined
    void load()
  }
  else {
    error.value = ''
  }
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
}

function searchPersonalCommission() {
  appliedCommissionKeyword.value = commissionKeyword.value.trim()
  return load()
}

async function exportPersonalCompensation(kind: 'events' | 'slips') {
  // #ifdef H5
  exportingCompensation.value = true
  compensationExportError.value = ''
  try {
    await downloadStaffCompensation(kind, {
      month: month.value,
      accounting_store_id: performance.value?.books[bookIndex.value]?.id ?? 0,
      ...(kind === 'events' ? { keyword: appliedCommissionKeyword.value, event_type: commissionType.value } : {}),
    })
  }
  catch (failure) {
    compensationExportError.value = (failure as Error).message
  }
  finally {
    exportingCompensation.value = false
  }
  // #endif
}

function showOrderQueue(query: typeof scope.value) {
  panel.value = 'orders'
  scope.value = { ...query }
  keyword.value = ''
  void searchOrders()
  uni.pageScrollTo({ scrollTop: 0, duration: 0 })
}

async function openAction(order: MerchantOrder, kind: OrderAction) {
  action.value = { kind, order }
  actionError.value = ''
  notice.value = ''
  reason.value = ''
  if (kind === 'ship') {
    carrier.value = ''
    tracking.value = ''
    shipmentKey = `${Date.now()}-${Math.random().toString(36).slice(2)}`
    pendingItems.value = order.items.map(item => ({
      warehouse: order.warehouses?.[item.id] ?? order.warehouse_id ?? 0,
      id: item.id,
      name: item.name_zh,
      unit: item.unit_code,
      remaining: item.quantity - (item.shipped_quantity ?? 0) - (item.cancelled_quantity ?? 0),
      quantity: '',
    })).filter(item => item.remaining > 0)
    warehouse.value = batchWarehouses.value[0] ?? 0
  }
  if (kind === 'confirm' && order.mode === 'SHARED') {
    allocations.value = {}
    saving.value = true
    warehouse.value = 0
    warehouses.value = []
    try {
      warehouses.value = (await staffRequest<{ items: typeof warehouses.value }>('/api/dealer-orders/warehouses')).items
      if (!warehouses.value.length)
        actionError.value = '当前没有可用发货仓库。'
    }
    catch (failure) {
      if (!staffSession())
        uni.reLaunch({ url: '/pages/login/index?staff=1' })
      actionError.value = (failure as Error).message
    }
    finally {
      saving.value = false
    }
  }
}

async function submitAction(decision?: 'approve' | 'reject') {
  if (!action.value || saving.value)
    return
  const { order, kind } = action.value
  const data: Record<string, unknown> = { id: order.id, reason: reason.value.trim() }
  if (kind === 'ship') {
    Object.assign(data, {
      request_id: shipmentKey,
      carrier: carrier.value.trim(),
      tracking_no: tracking.value.trim(),
      items: shipment.value.filter(item => Number(item.quantity) > 0).map(item => ({ product_id: item.id, quantity: Number(item.quantity) })),
    })
  }
  else if (kind === 'confirm') {
    data.warehouse_id = order.mode === 'SHARED' ? warehouse.value : 0
    if (order.mode === 'SHARED')
      data.warehouses = allocations.value
  }
  else if (kind === 'cancel') {
    data.decision = decision
  }
  else if (kind === 'revise') {
    data.action = decision
    data.version = activeRevision.value?.version
  }
  saving.value = true
  actionError.value = ''
  try {
    await staffRequest(`/api/dealer-orders/${kind}`, { method: 'POST', data })
    const result = { confirm: '已确认并预占库存', reject: '已拒绝', ship: '已登记本次发货', cancel: '取消申请已审核', revise: '数量变更已审核' }
    notice.value = `${order.sales_no} ${result[kind]}`
    action.value = undefined
    await load()
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    actionError.value = (failure as Error).message
  }
  finally {
    saving.value = false
  }
}

async function logout() {
  if (!(await uni.showModal({ title: '退出登录', content: '确定退出当前员工账号？' })).confirm)
    return
  try {
    await signOutStaff()
  }
  finally {
    uni.reLaunch({ url: '/pages/login/index?staff=1' })
  }
}

onLoad((query) => {
  openedOrder.value = typeof query?.order === 'string' ? query.order : ''
  keyword.value = openedOrder.value
  scope.value.keyword = openedOrder.value
})
onShow(open)
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell staff-shell">
      <header v-if="panel === 'performance' || panel === 'income' || panel === 'personalCommission' || panel === 'commission' || (panel === 'warehouse' && reports)" class="dealer-nav-head">
        <button class="dealer-nav-back" :disabled="saving || loading" @click="switchPanel('mine')">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />我的
        </button>
        <h1 class="dealer-title">
          {{ panelTitles[panel] }}
        </h1>
      </header>
      <header v-else class="market-page-head">
        <view>
          <h1 class="dealer-title">
            {{ panel ? panelTitles[panel] : panelTitles.report }}
          </h1>
          <view v-if="profile" class="dealer-micro">
            {{ profile.nickname || profile.username }}
          </view>
        </view>
      </header>
      <view v-if="panel === 'mine' && profile" class="dealer-paper dealer-account-list dealer-block">
        <navigator v-if="canSeeTasks" class="dealer-account-row" url="/pages/staff/tasks">
          <text class="dealer-icon i-carbon-task" aria-hidden="true" /><text>工作任务</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <button v-if="ownPerformance" class="dealer-account-row" :disabled="loading" @click="switchPanel('performance')">
          <text class="dealer-icon i-carbon-chart-line" aria-hidden="true" /><text>我的业绩</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </button>
        <button v-if="ownPerformance" class="dealer-account-row" :disabled="loading" @click="switchPanel('personalCommission')">
          <text class="dealer-icon i-carbon-wallet" aria-hidden="true" /><text>我的提成</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </button>
        <button v-if="ownPerformance" class="dealer-account-row" :disabled="loading" @click="switchPanel('income')">
          <text class="dealer-icon i-carbon-receipt" aria-hidden="true" /><text>我的收入</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </button>
        <navigator v-if="canSeeQuotes" class="dealer-account-row" url="/pages/dealer/quotes?staff=1">
          <text class="dealer-icon i-carbon-document-signed" aria-hidden="true" /><text>报价管理</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="canSeeRfqs" class="dealer-account-row" url="/pages/dealer/rfqs?staff=1">
          <text class="dealer-icon i-carbon-chat" aria-hidden="true" /><text>询价中心</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="has('waimao.page.dealer_trade_documents.view')" class="dealer-account-row" url="/pages/dealer/trade-documents?staff=1">
          <text class="dealer-icon i-carbon-document" aria-hidden="true" /><text>国际商务单据</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="has('waimao.page.product_catalog_list.view')" class="dealer-account-row" url="/pages/dealer/digital-catalogs?staff=1">
          <text class="dealer-icon i-carbon-catalog" aria-hidden="true" /><text>商品目录</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="canReceiveSupply" class="dealer-account-row" url="/pages/staff/supply">
          <text class="dealer-icon i-carbon-delivery" aria-hidden="true" /><text>门店补货</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="canSettle" class="dealer-account-row" url="/pages/staff/finance">
          <text class="dealer-icon i-carbon-wallet" aria-hidden="true" /><text>财务工作台</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="canSeeAfterSales" class="dealer-account-row" url="/pages/staff/after-sale">
          <text class="dealer-icon i-carbon-renew" aria-hidden="true" /><text>售后管理</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <!-- #ifdef H5 -->
        <navigator v-if="canAssist" class="dealer-account-row" url="/pages/staff/assisted?mode=import">
          <text class="dealer-icon i-carbon-document" aria-hidden="true" /><text>采购单识别</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <!-- #endif -->
        <button v-if="warehouseWorkbench && reports" class="dealer-account-row" :disabled="loading" @click="switchPanel('warehouse')">
          <text class="dealer-icon i-carbon-delivery" aria-hidden="true" /><text>仓库工作台</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </button>
        <button v-if="canViewCommission" class="dealer-account-row" :disabled="loading" @click="switchPanel('commission')">
          <text class="dealer-icon i-carbon-receipt" aria-hidden="true" /><text>门店佣金</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </button>
        <navigator class="dealer-account-row" url="/pages/staff/access">
          <text class="dealer-icon i-carbon-security" aria-hidden="true" /><text>我的权限</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <button class="dealer-account-row dealer-error" @click="logout">
          <text class="dealer-icon i-carbon-logout" aria-hidden="true" /><text>退出登录</text>
        </button>
      </view>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button class="dealer-button" :disabled="loading" @click="panel ? load() : open()">
          重试
        </button>
      </view>
      <view v-if="loading" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取数据">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>

      <section v-if="panel === 'warehouse'" class="dealer-paper staff-overview dealer-block" aria-label="发货任务">
        <h2 class="dealer-heading">
          发货任务
        </h2>
        <view class="staff-overview-actions">
          <button v-for="(queue, index) in shippingQueues" :key="queue.title" class="staff-metric" :disabled="loading" @click="showOrderQueue(queue.query)">
            <text>{{ queue.title }}</text><strong v-if="queueCounts[index] !== undefined" class="dealer-figure">{{ queueCounts[index] }} 笔</strong>
          </button>
        </view>
      </section>
      <section v-if="panel === 'finance' && canSettle" class="dealer-paper staff-overview dealer-block" aria-label="财务业务">
        <view v-for="balance in report?.balances" :key="balance.accounting_store_id" class="dealer-summary-line dealer-rule-row">
          <text>{{ balance.accounting_store_id ? channels.find(channel => channel.id === balance.accounting_store_id)?.name : '厂家账套' }}</text>
          <strong>未结 ¥{{ formatDealerMoney(balance.outstanding) }}</strong>
        </view>
        <view class="staff-overview-actions">
          <navigator class="staff-metric" url="/pages/staff/finance">
            收款登记
          </navigator>
          <navigator v-if="reports" class="staff-metric" url="/pages/staff/finance?tab=receivables">
            应收账款
          </navigator>
        </view>
      </section>
      <template v-if="panel === 'commission'">
        <view class="dealer-section-head dealer-block">
          <h2 class="dealer-heading">
            {{ activeCommission?.name ?? '门店佣金' }}
          </h2>
          <button v-if="activeCommission" class="dealer-button" :disabled="loading" @click="activeCommission = undefined; load()">
            返回汇总
          </button>
          <picker v-else mode="date" fields="month" :value="commissionMonth" :disabled="loading" @change="commissionMonth = String($event.detail.value).slice(0, 7); load()">
            <view class="dealer-button">
              {{ commissionMonth || '选择月份' }}
            </view>
          </picker>
        </view>
        <template v-if="!loading && !error">
          <view v-if="activeCommission" class="dealer-paper dealer-figure">
            <view v-if="!commissionEvents.length" class="dealer-micro">
              暂无佣金明细
            </view>
            <view v-for="entry in commissionEvents" :key="entry.id" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>发货批次 {{ entry.shipment_id }}</text><strong>¥{{ formatDealerMoney(entry.amount) }}</strong>
              </view>
              <view class="dealer-micro">
                {{ entry.created_at }} · {{ entry.store_settlement_id ? '已结算' : '待结算' }}
              </view>
              <button v-if="orders" class="dealer-button dealer-button--plain" @click="panel = 'orders'; scope = { id: entry.order_id }; load()">
                查看关联订货单
              </button>
            </view>
            <button v-if="commissionEvents.length < commissionTotal" class="dealer-button" @click="load(commissionPage + 1)">
              查看更多明细
            </button>
          </view>
          <template v-else>
            <view v-if="!commissions.length" class="dealer-empty">
              该月暂无门店佣金
            </view>
            <view v-for="item in commissions" :key="`${item.store_id}-${item.accounting_store_id}`" class="dealer-paper dealer-block dealer-figure">
              <view class="dealer-summary-line">
                <strong>{{ item.name }}</strong><text class="dealer-micro">{{ item.accounting_store_id ? '独立门店账套' : '厂家账套' }}</text>
              </view>
              <view class="dealer-summary-line dealer-rule-row">
                <text>期间应计</text><text>¥{{ formatDealerMoney(item.earned) }}</text>
              </view>
              <view class="dealer-summary-line">
                <text>已结算</text><text>¥{{ formatDealerMoney(item.settled) }}</text>
              </view>
              <view class="dealer-summary-line">
                <text>待结算</text><text>¥{{ formatDealerMoney(item.outstanding) }}</text>
              </view>
              <button class="dealer-button dealer-button--plain" @click="activeCommission = item; load()">
                查看佣金明细
              </button>
            </view>
          </template>
        </template>
      </template>
      <template v-if="panel === 'report' && report && !loading">
        <view class="dealer-section-head staff-report-tools dealer-block">
          <picker v-if="channels.length" :range="channels" range-key="name" :value="channelIndex" @change="channelIndex = Number($event.detail.value); load()">
            <view class="market-channel">
              <text class="dealer-icon i-carbon-store" aria-hidden="true" />{{ channels[channelIndex]?.name || '所有授权渠道' }} <text class="dealer-icon i-carbon-chevron-down" aria-hidden="true" />
            </view>
          </picker>
          <!-- #ifdef H5 -->
          <details class="staff-interval staff-interval--compact">
            <summary><text class="dealer-icon i-carbon-calendar" aria-hidden="true" />{{ report.from }} 至 {{ report.to }}</summary>
            <div class="staff-period dealer-paper">
              <label class="dealer-field">
                开始日期
                <component :is="browserInput" class="dealer-input" type="date" aria-label="开始日期" :value="period.from" :max="period.to" @input="period.from = ($event.target as HTMLInputElement).value" />
              </label>
              <label class="dealer-field">
                结束日期
                <component :is="browserInput" class="dealer-input" type="date" aria-label="结束日期" :value="period.to" :min="period.from" @input="period.to = ($event.target as HTMLInputElement).value" />
              </label>
              <button class="dealer-button dealer-button--primary staff-period-submit" :disabled="!period.from || !period.to || period.from > period.to" @click="load()">
                查询期间
              </button>
            </div>
          </details>
          <!-- #endif -->
        </view>
        <section class="dealer-paper staff-overview dealer-block">
          <view class="dealer-section-head">
            <h2 class="dealer-heading">
              经营概览
            </h2>
            <text v-if="orders" class="dealer-micro">点击指标查单</text>
          </view>
          <view class="staff-overview-actions">
            <button v-if="orders && pendingCount !== undefined" class="staff-metric staff-metric--primary" :class="{ 'staff-metric--alert': pendingCount > 0 }" @click="panel = 'orders'; scope = { status: 'DEALER_PENDING', store_id: channels[channelIndex]?.id ?? -1 }; keyword = ''; searchOrders()">
              <view class="staff-queue-title">
                待审核 <text class="dealer-icon i-carbon-arrow-right" aria-hidden="true" />
              </view>
              <strong class="dealer-figure">{{ pendingCount }} 笔</strong>
            </button>
            <button v-if="orders" class="staff-metric" @click="panel = 'orders'; scope = { store_id: channels[channelIndex]?.id ?? -1, from: report.from, to: report.to }; keyword = ''; searchOrders()">
              <view class="staff-queue-title">
                期间已确认 <text class="dealer-icon i-carbon-arrow-right" aria-hidden="true" />
              </view>
              <strong class="dealer-figure">{{ report.channels.reduce((sum, item) => sum + Number(item.confirmed_orders), 0) }} 笔</strong>
            </button>
            <view v-else class="staff-metric">
              <text>期间已确认</text><strong class="dealer-figure">{{ report.channels.reduce((sum, item) => sum + Number(item.confirmed_orders), 0) }} 笔</strong>
            </view>
            <button v-if="orders" class="staff-metric" @click="panel = 'orders'; scope = { store_id: channels[channelIndex]?.id ?? -1, from: report.from, to: report.to }; keyword = ''; searchOrders()">
              <view class="staff-queue-title">
                期间订货额 <text class="dealer-icon i-carbon-arrow-right" aria-hidden="true" />
              </view>
              <strong class="dealer-figure">¥{{ totalConfirmedAmount }}</strong>
            </button>
            <view v-else class="staff-metric">
              <text>期间订货额</text><strong class="dealer-figure">¥{{ totalConfirmedAmount }}</strong>
            </view>
            <navigator v-if="canSettle" class="staff-metric" url="/pages/staff/finance">
              <view class="staff-queue-title">
                未结应收 <text class="dealer-icon i-carbon-arrow-right" aria-hidden="true" />
              </view>
              <strong class="dealer-figure">¥{{ totalOutstandingAmount }}</strong>
            </navigator>
            <view v-else class="staff-metric">
              <text>未结应收</text><strong class="dealer-figure">¥{{ totalOutstandingAmount }}</strong>
            </view>
          </view>
        </section>
        <section class="dealer-paper staff-shortcuts-card dealer-block" aria-label="常用功能">
          <h2 class="dealer-heading">
            快捷业务
          </h2>
          <view class="staff-shortcuts">
            <!-- #ifdef H5 -->
            <navigator v-if="canAssist" class="staff-shortcut" url="/pages/staff/assisted?mode=import">
              <text class="staff-shortcut-icon staff-shortcut-icon--blue"><text class="dealer-icon i-carbon-document-add" aria-hidden="true" /></text>
              <text>采购单识别</text>
            </navigator>
            <!-- #endif -->
            <navigator v-if="canSeeQuotes" class="staff-shortcut" url="/pages/dealer/quotes?staff=1">
              <text class="staff-shortcut-icon staff-shortcut-icon--amber"><text class="dealer-icon i-carbon-document-signed" aria-hidden="true" /></text>
              <text>报价管理</text>
            </navigator>
            <navigator v-if="canSeeRfqs" class="staff-shortcut" url="/pages/dealer/rfqs?staff=1">
              <text class="staff-shortcut-icon staff-shortcut-icon--blue"><text class="dealer-icon i-carbon-chat" aria-hidden="true" /></text>
              <text>询价中心</text>
            </navigator>
            <navigator v-if="canDevelop" class="staff-shortcut" url="/pages/staff/prospects">
              <text class="staff-shortcut-icon staff-shortcut-icon--green"><text class="dealer-icon i-carbon-user-multiple" aria-hidden="true" /></text>
              <text>我的经销商</text>
            </navigator>
            <navigator v-if="canSeeTasks" class="staff-shortcut" url="/pages/staff/tasks">
              <text class="staff-shortcut-icon staff-shortcut-icon--slate"><text class="dealer-icon i-carbon-task" aria-hidden="true" /></text>
              <text>工作任务</text>
            </navigator>
            <navigator v-if="canSeeAfterSales" class="staff-shortcut" url="/pages/staff/after-sale">
              <text class="staff-shortcut-icon staff-shortcut-icon--amber"><text class="dealer-icon i-carbon-renew" aria-hidden="true" /></text>
              <text>售后管理</text>
            </navigator>
            <navigator v-if="canSettle" class="staff-shortcut" url="/pages/staff/finance">
              <text class="staff-shortcut-icon staff-shortcut-icon--green"><text class="dealer-icon i-carbon-wallet" aria-hidden="true" /></text>
              <text>收款核销</text>
            </navigator>
            <button v-if="ownPerformance" class="staff-shortcut staff-shortcut-btn" @click="switchPanel('personalCommission')">
              <text class="staff-shortcut-icon staff-shortcut-icon--slate"><text class="dealer-icon i-carbon-chart-line" aria-hidden="true" /></text>
              <text>我的提成</text>
            </button>
          </view>
        </section>
        <view class="staff-grid dealer-block">
          <view class="dealer-paper">
            <h2 class="dealer-heading">
              渠道销售
            </h2>
            <view v-if="!report.channels.length" class="dealer-micro dealer-block">
              本期暂无订单
            </view>
            <view v-for="item in report.channels" :key="item.dealer_store_id" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>{{ item.channel }}</text><text class="dealer-figure">¥{{ formatDealerMoney(item.confirmed_amount) }}</text>
              </view>
              <view class="dealer-micro">
                确认 {{ item.confirmed_orders }} 单 · {{ item.ordering_dealers }} 家订货 · {{ item.repeat_dealers }} 家期间复购
              </view>
              <button v-if="orders" class="dealer-button dealer-button--plain" @click="panel = 'orders'; scope = { store_id: item.dealer_store_id, from: report.from, to: report.to }; keyword = ''; searchOrders()">
                查看期间订单
              </button>
            </view>
          </view>
          <view class="dealer-paper">
            <h2 class="dealer-heading">
              各账套应收概况
            </h2>
            <view v-if="!report.balances.length" class="dealer-micro dealer-block">
              暂无应收
            </view>
            <view v-for="item in report.balances" :key="item.accounting_store_id" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>{{ item.accounting_store_id === 0 ? '厂家账套' : channels.find(channel => channel.id === item.accounting_store_id)?.name }}</text>
                <text class="dealer-figure">¥{{ formatDealerMoney(item.outstanding) }}</text>
              </view>
              <view class="dealer-micro">
                未结应收 · 逾期 ¥{{ formatDealerMoney(item.overdue) }}
              </view>
              <view class="dealer-micro">
                期间核销 ¥{{ formatDealerMoney(report.allocations.find(entry => entry.accounting_store_id === item.accounting_store_id)?.allocated_amount ?? '0') }}
              </view>
              <view class="dealer-micro">
                期间发货 ¥{{ formatDealerMoney(report.shipments.find(entry => entry.accounting_store_id === item.accounting_store_id)?.gross_shipped_amount ?? '0') }}
              </view>
            </view>
          </view>
        </view>
        <view v-if="report.dealer_activity.length || report.quote_activity.length" class="staff-grid dealer-block">
          <section v-if="report.dealer_activity.length" class="dealer-paper">
            <h2 class="dealer-heading">
              经销商拓展
            </h2>
            <div v-for="item in report.dealer_activity" :key="item.store_id" class="dealer-rule-row dealer-block">
              <div>{{ item.channel }}</div>
              <div class="dealer-micro dealer-figure">
                新增在册 {{ item.new_dealers }} 家 · 当前在册 {{ item.active_dealers }} 家
              </div>
            </div>
          </section>
          <section v-if="report.quote_activity.length" class="dealer-paper">
            <h2 class="dealer-heading">
              报价转化
            </h2>
            <div v-for="item in report.quote_activity" :key="item.store_id" class="dealer-rule-row dealer-block">
              <div class="dealer-summary-line">
                <span>{{ item.channel }}</span><strong class="dealer-figure">{{ item.published_quotes > 0 ? (100 * item.converted_quotes / item.published_quotes).toFixed(1) : '0.0' }}%</strong>
              </div>
              <div class="dealer-micro dealer-figure">
                发布 {{ item.published_quotes }} · 接受 {{ item.accepted_quotes }} · 转单 {{ item.converted_quotes }}
              </div>
              <navigator class="dealer-button dealer-button--plain" :url="`/pages/dealer/quotes?staff=1&store_id=${item.store_id}&from=${report.from}&to=${report.to}`">
                查看期间报价
              </navigator>
            </div>
          </section>
        </view>
        <view v-if="report.dealer_levels.length" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            经销商等级分布
          </h2>
          <view v-for="item in report.dealer_levels" :key="`${item.store_id}-${item.level}`" class="dealer-summary-line dealer-rule-row">
            <text>{{ item.channel }} · {{ item.level }}</text><strong>{{ item.dealers }} 家</strong>
          </view>
        </view>
      </template>
      <template v-else-if="(panel === 'performance' || panel === 'income' || panel === 'personalCommission') && performance">
        <view class="dealer-section-head staff-report-tools dealer-block">
          <picker mode="date" fields="month" :value="month" :disabled="loading" @change="month = String($event.detail.value).slice(0, 7); load()">
            <view class="dealer-button">
              {{ month }} <text class="dealer-icon i-carbon-calendar" aria-hidden="true" />
            </view>
          </picker>
          <picker v-if="performance.books.length" :range="performance.books" range-key="label" :value="bookIndex" :disabled="loading" @change="bookIndex = Number($event.detail.value); load()">
            <view class="dealer-button staff-book-picker">
              <text class="staff-book-label">{{ performance.books[bookIndex]?.label }}</text> <text class="dealer-icon i-carbon-chevron-down" aria-hidden="true" />
            </view>
          </picker>
        </view>
        <template v-if="panel === 'personalCommission' && !loading && !error">
          <view class="dealer-search dealer-block" role="search">
            <text class="dealer-icon i-carbon-search" aria-hidden="true" />
            <input v-model="commissionKeyword" aria-label="搜索提成" placeholder="订单、经销商、商品或批次" confirm-type="search" @confirm="searchPersonalCommission">
            <button class="dealer-button" @click="searchPersonalCommission">
              查询
            </button>
          </view>
          <view class="staff-order-chips dealer-block" aria-label="提成流水类型">
            <button v-for="filter in [{ value: '', label: '全部' }, { value: 'EARNED', label: '计提' }, { value: 'REVERSED', label: '冲减' }]" :key="filter.value" class="dealer-button" :class="{ 'dealer-button--primary': commissionType === filter.value }" :aria-pressed="commissionType === filter.value" @click="commissionType = filter.value; searchPersonalCommission()">
              {{ filter.label }}
            </button>
          </view>
          <view v-if="personalCommissionTotals" class="dealer-block">
            <view class="dealer-summary-line">
              <text>期间净提成</text><strong class="staff-amount dealer-figure">¥{{ formatDealerMoney(personalCommissionTotals.net) }}</strong>
            </view>
            <view class="dealer-summary-line dealer-micro">
              <text>正向计提 ¥{{ formatDealerMoney(personalCommissionTotals.earned) }}</text>
              <text>售后冲减 ¥{{ formatDealerMoney(personalCommissionTotals.reversed) }}</text>
            </view>
          </view>
          <view v-if="!commissionEvents.length" class="dealer-empty">
            该月暂无个人提成
          </view>
          <view v-for="entry in commissionEvents" :key="entry.id" class="dealer-paper dealer-block">
            <view class="dealer-summary-line">
              <strong>{{ entry.reverses_id ? '售后冲减' : '发货计提' }}</strong>
              <strong class="dealer-figure" :class="{ 'dealer-error': entry.reverses_id }">¥{{ formatDealerMoney(entry.amount) }}</strong>
            </view>
            <view class="dealer-micro dealer-rule-row">
              {{ entry.sales_no || entry.order_id }} · 发货批次 {{ entry.shipment_id }} · {{ entry.created_at }}
            </view>
            <view v-if="entry.customer_name || entry.product_name" class="dealer-micro">
              {{ [entry.customer_name, entry.product_name].filter(Boolean).join(' · ') }}
            </view>
            <view v-if="entry.calculation_base !== null" class="dealer-micro">
              计提基数 {{ entry.calculation_base }} {{ { RATE: '元', FIXED_PER_UNIT: '件', FIXED_PER_ORDER: '单' }[entry.calculation] }}
            </view>
            <button v-if="orders" class="dealer-button dealer-button--plain" @click="panel = 'orders'; scope = { id: entry.order_id }; load()">
              查看关联订货单
            </button>
          </view>
          <button v-if="commissionEvents.length < commissionTotal" class="dealer-button dealer-block" :disabled="loadingMore" @click="load(commissionPage + 1)">
            {{ loadingMore ? '加载中…' : '查看更多明细' }}
          </button>
        </template>
        <view v-if="panel === 'performance' && !loading && !error" class="staff-grid dealer-block">
          <view class="dealer-paper">
            <h2 class="dealer-heading">
              确认销售额
            </h2>
            <view class="staff-amount dealer-figure">
              ¥{{ formatDealerMoney(performance.sales) }}
            </view>
            <text class="dealer-micro">{{ performance.sales_target === null ? '目标未设定' : `目标 ¥${formatDealerMoney(performance.sales_target)}` }}</text>
          </view>
          <view class="dealer-paper">
            <h2 class="dealer-heading">
              已核销回款
            </h2>
            <view class="staff-amount dealer-figure">
              ¥{{ formatDealerMoney(performance.collections) }}
            </view>
            <text class="dealer-micro">{{ performance.collection_target === null ? '目标未设定' : `目标 ¥${formatDealerMoney(performance.collection_target)}` }}</text>
          </view>
        </view>
        <view v-if="panel === 'income' && !loading && !error" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            本人已确认工资单
          </h2>
          <view v-if="!slips.length" class="dealer-micro dealer-block">
            当月暂无已确认工资单
          </view>
          <view v-for="slip in slips" :key="slip.id" class="dealer-rule-row">
            <view class="dealer-summary-line">
              <text>{{ slip.period_month }} 实发</text><text class="dealer-figure">¥{{ formatDealerMoney(slip.net_salary) }}</text>
            </view>
            <view class="dealer-micro">
              底薪 ¥{{ formatDealerMoney(slip.basic_salary) }} · 提成 ¥{{ formatDealerMoney(slip.commission_amount) }}
            </view>
            <view class="dealer-micro">
              应发 ¥{{ formatDealerMoney(slip.total_earning) }} · 扣款 ¥{{ formatDealerMoney(slip.total_deduction) }}
            </view>
          </view>
        </view>
        <button v-if="panel === 'income' && !loading" class="dealer-button dealer-button--plain" @click="switchPanel('personalCommission')">
          查看我的提成
        </button>
        <!-- #ifdef H5 -->
        <button v-if="!loading && !error && ((panel === 'income' && canExportIncome) || (panel === 'personalCommission' && canExportCommission))" class="dealer-button dealer-block" :disabled="exportingCompensation" @click="exportPersonalCompensation(panel === 'income' ? 'slips' : 'events')">
          导出 Excel
        </button>
        <view v-if="compensationExportError" class="dealer-error dealer-block" role="alert">
          {{ compensationExportError }}
        </view>
        <!-- #endif -->
      </template>
      <template v-else-if="panel === 'orders'">
        <view class="dealer-section-head staff-report-tools dealer-block">
          <view class="flex items-baseline gap-2">
            <h2 class="dealer-heading">
              订货单
            </h2>
            <text v-if="!loading && !error" class="dealer-micro">{{ count }} 笔</text>
          </view>
          <navigator v-if="has('waimao.page.dealer_trade_documents.view')" class="dealer-button" url="/pages/dealer/trade-documents?staff=1">
            国际商务单据
          </navigator>
        </view>
        <view v-if="scope.id || scope.status || scope.awaiting_shipment || scope.from || scope.temporary_transfer" class="dealer-section-head dealer-block">
          <text class="dealer-micro">{{ [scope.id ? `关联订单 #${scope.id}` : '', scope.status ? '待审核' : '', scope.awaiting_shipment ? '待出库' : '', scope.temporary_transfer ? '临时调货' : '', scope.from ? `${scope.from} 至 ${scope.to}` : ''].filter(Boolean).join(' · ') }}</text>
          <button class="dealer-button" :disabled="loading || saving" @click="scope = {}; keyword = ''; searchOrders()">
            查看全部订单
          </button>
        </view>
        <view class="dealer-search dealer-block" role="search">
          <text class="dealer-icon i-carbon-search" aria-hidden="true" />
          <input v-model="keyword" aria-label="搜索订货单" placeholder="单号、采购单号、经销商或渠道" confirm-type="search" :disabled="loading || saving" @confirm="searchOrders">
          <button class="dealer-button" :disabled="loading || saving" @click="searchOrders">
            查询
          </button>
        </view>
        <view class="staff-order-chips dealer-block">
          <button class="dealer-button" :class="{ 'dealer-button--primary': scope.status === 'DEALER_PENDING' }" :aria-pressed="scope.status === 'DEALER_PENDING'" :disabled="loading || saving" @click="scope = { ...scope, id: undefined, status: scope.status === 'DEALER_PENDING' ? undefined : 'DEALER_PENDING', awaiting_shipment: undefined }; searchOrders()">
            待审核
          </button>
          <button class="dealer-button" :class="{ 'dealer-button--primary': scope.awaiting_shipment === 1 }" :aria-pressed="scope.awaiting_shipment === 1" :disabled="loading || saving" @click="scope = { ...scope, id: undefined, status: undefined, awaiting_shipment: scope.awaiting_shipment === 1 ? undefined : 1 }; searchOrders()">
            待出库
          </button>
          <button class="dealer-button" :class="{ 'dealer-button--primary': scope.temporary_transfer === 1 }" :aria-pressed="scope.temporary_transfer === 1" :disabled="loading || saving" @click="scope = { ...scope, id: undefined, temporary_transfer: scope.temporary_transfer === 1 ? undefined : 1 }; searchOrders()">
            临时调货
          </button>
        </view>
        <view v-if="notice" class="dealer-banner dealer-banner--success dealer-block" role="status">
          {{ notice }}
        </view>
        <view v-if="!loading && !rows.length" class="dealer-empty">
          <view>暂无符合条件的订单</view>
          <button v-if="scope.id || scope.status || scope.awaiting_shipment || scope.from || scope.temporary_transfer || keyword" class="dealer-button dealer-block" @click="scope = {}; keyword = ''; searchOrders()">
            查看全部订单
          </button>
        </view>
        <details v-for="order in rows" v-show="!loading" :key="order.id" :open="order.sales_no === openedOrder" class="dealer-paper staff-order dealer-block">
          <summary>
            <view class="dealer-summary-line">
              <strong class="dealer-figure">{{ order.sales_no }}</strong>
              <view class="flex items-center gap-1">
                <text class="dealer-pill" :class="orderStatusTone(order.sales_status_code)">{{ states[order.sales_status_code] }}</text>
                <text class="dealer-icon i-carbon-chevron-down staff-order-chevron" aria-hidden="true" />
              </view>
            </view>
            <view class="dealer-summary-line dealer-micro">
              <text>{{ order.customer }} · {{ order.channel }}</text><text class="dealer-figure">¥{{ formatDealerMoney(order.total) }}</text>
            </view>
            <view class="dealer-summary-line dealer-micro">
              <text>{{ order.order_date }}<template v-if="order.is_temporary_transfer"> · <text class="dealer-pill dealer-pill--transfer">临时调货</text></template><template v-else-if="order.source === 'ASSISTED'"> · 代客下单</template></text><text v-if="order.sales_status_code === 'DEALER_CONFIRMED'">{{ shippingStates[order.shipping_status] }}</text>
            </view>
          </summary>
          <view class="dealer-rule-row dealer-micro">
            <view>{{ order.delivery === 'PICKUP' ? '到店自提' : '配送' }} · {{ order.recipient }} · {{ order.phone }}</view>
            <view v-if="order.address">
              {{ order.address }}
            </view>
            <view v-if="order.requested_date">
              期望交货 {{ order.requested_date }}
            </view>
            <view v-if="order.customer_po_no">
              客户采购单号 {{ order.customer_po_no }}
            </view>
            <view v-if="order.remark">
              {{ order.remark }}
            </view>
          </view>
          <view v-for="item in order.items" :key="item.id" class="dealer-rule-row dealer-summary-line">
            <text>{{ item.name_zh }}</text><text class="dealer-figure">{{ item.quantity }} {{ item.unit_code }}</text>
          </view>
          <navigator v-if="canSeeAfterSales && order.shipping_status !== 'NOT_SHIPPED'" class="dealer-button dealer-button--plain" :url="`/pages/staff/after-sale?id=${order.id}`">
            查看售后记录
          </navigator>
          <view v-if="action?.order.id === order.id" class="dealer-rule-row" :aria-busy="saving">
            <h2 class="dealer-heading">
              {{ actionLabels[action.kind] }}
            </h2>
            <template v-if="action.kind === 'ship'">
              <label v-if="batchWarehouses[0]" class="dealer-field">
                本次出库仓
                <select v-model.number="warehouse" :disabled="saving" @change="carrier = tracking = ''">
                  <option v-for="id in batchWarehouses" :key="id" :value="id">{{ order.warehouse_names?.[id] ?? '仓库' }} #{{ id }}</option>
                </select>
              </label>
              <view class="dealer-section-head dealer-block">
                <text class="dealer-micro">填写本次发货数量</text>
                <button class="dealer-button" :disabled="saving" @click="fillAllShipment">
                  一键填满
                </button>
              </view>
              <label v-for="item in shipment" :key="item.id" class="staff-ship-line dealer-field">
                <view>{{ item.name }} <text class="dealer-micro">待发 {{ item.remaining }} {{ item.unit }}</text></view>
                <input v-model.number="item.quantity" type="number" inputmode="numeric" min="0" :max="item.remaining" step="1" :aria-label="`${item.name} 本次发货数量`" :disabled="saving" placeholder="0">
              </label>
              <view class="staff-grid">
                <label class="dealer-field">承运商（选填）<input v-model="carrier" aria-label="承运商" :maxlength="100" :disabled="saving"></label>
                <label class="dealer-field">运单号（选填）<input v-model="tracking" aria-label="运单号" :maxlength="100" :disabled="saving"></label>
              </view>
              <view v-if="Boolean(carrier.trim()) !== Boolean(tracking.trim())" class="dealer-micro dealer-error mt-1">
                承运商和运单号需同时填写，或同时留空。
              </view>
            </template>
            <template v-else>
              <view v-if="action.kind === 'cancel'" class="dealer-rule-row">
                {{ order.cancel_request?.reason }}
              </view>
              <template v-if="action.kind === 'revise' && activeRevision">
                <view class="dealer-rule-row">
                  {{ activeRevision.reason }}
                </view>
                <view v-for="line in activeRevision.previous_items" :key="line.id" class="dealer-rule-row dealer-summary-line">
                  <text>{{ line.name_zh }}</text>
                  <text class="dealer-figure">{{ line.quantity }} → {{ activeRevision.items.find(item => item.id === line.id)?.quantity ?? 0 }} {{ line.unit_code }}</text>
                </view>
                <view class="dealer-rule-row dealer-summary-line">
                  <text>订单合计</text>
                  <text class="dealer-figure">¥{{ formatDealerMoney(activeRevision.previous_total) }} → ¥{{ formatDealerMoney(activeRevision.total) }}</text>
                </view>
              </template>
              <label v-if="action.kind === 'confirm' && order.mode === 'SHARED'" class="dealer-field">
                发货仓库
                <select v-model.number="warehouse" :disabled="saving || !warehouses.length">
                  <option :value="0" disabled>选择厂家仓库</option>
                  <option v-for="item in warehouses" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select>
              </label>
              <template v-if="action.kind === 'confirm' && order.mode === 'SHARED' && !order.exchange_return_id && warehouses.length > 1">
                <view v-if="order.items.length > 1" class="dealer-micro break-all">
                  {{ order.items[0].name_zh }} 及下方未单独选仓的商品从发货仓库出库
                </view>
                <label v-for="line in order.items.slice(1)" :key="line.id" class="dealer-field">
                  {{ line.name_zh }}
                  <select v-model.number="allocations[line.id]" :disabled="saving">
                    <option :value="undefined">沿用发货仓库</option>
                    <option v-for="item in warehouses" :key="item.value" :value="item.value">{{ item.label }}</option>
                  </select>
                </label>
              </template>
              <label class="dealer-field">
                {{ action.kind === 'confirm' ? '审核说明（选填）' : '审核说明（必填）' }}
                <textarea v-model="reason" :maxlength="500" :disabled="saving" />
              </label>
            </template>
            <view v-if="actionError" class="dealer-error dealer-block" role="alert">
              {{ actionError }}
            </view>
            <view class="staff-actions dealer-block">
              <button class="dealer-button" :disabled="saving" @click="action = undefined">
                返回订单明细
              </button>
              <template v-if="action.kind === 'cancel' || action.kind === 'revise'">
                <button class="dealer-button" :disabled="saving || !reason.trim()" @click="submitAction('reject')">
                  驳回申请
                </button>
                <button class="dealer-button dealer-button--primary" :disabled="saving || !reason.trim()" @click="submitAction('approve')">
                  同意申请
                </button>
              </template>
              <button v-else class="dealer-button dealer-button--primary" :loading="saving" :disabled="saving || (action.kind === 'ship' ? !shipmentValid : action.kind === 'reject' ? !reason.trim() : order.mode === 'SHARED' && !warehouse)" @click="submitAction()">
                {{ actionLabels[action.kind] }}
              </button>
            </view>
          </view>
          <view v-else-if="order.cancel_request?.status === 'PENDING' || order.revisions.at(-1)?.status === 'PENDING'" class="staff-actions dealer-rule-row">
            <button v-if="canApprove" class="dealer-button dealer-button--primary" :disabled="saving" @click="openAction(order, order.cancel_request?.status === 'PENDING' ? 'cancel' : 'revise')">
              {{ order.cancel_request?.status === 'PENDING' ? actionLabels.cancel : actionLabels.revise }}
            </button>
            <text v-else class="dealer-micro">等待取消或变更申请审核</text>
          </view>
          <view v-else-if="order.sales_status_code === 'DEALER_PENDING' && canApprove" class="staff-actions dealer-rule-row">
            <text v-if="order.submitted_by_self" class="dealer-micro">本人代客下单，由其他审核人处理</text>
            <template v-else>
              <button class="dealer-button" :disabled="saving" @click="openAction(order, 'reject')">
                拒绝订单
              </button>
              <button class="dealer-button dealer-button--primary" :disabled="saving" @click="openAction(order, 'confirm')">
                审核订单
              </button>
            </template>
          </view>
          <view v-else-if="canShip && order.sales_status_code === 'DEALER_CONFIRMED' && ['NOT_SHIPPED', 'PARTIAL'].includes(order.shipping_status)" class="staff-actions dealer-rule-row">
            <button class="dealer-button dealer-button--primary" :disabled="saving" @click="openAction(order, 'ship')">
              登记发货
            </button>
          </view>
        </details>
        <button v-if="!loading && rows.length < count" class="dealer-button dealer-block" :disabled="loadingMore || saving" @click="load(page + 1)">
          {{ loadingMore ? '加载中…' : '查看更多订单' }}
        </button>
      </template>
    </view>
    <nav v-if="profile && visibleNavCount > 1" class="market-nav" aria-label="业务工作台">
      <view class="market-nav-inner">
        <button v-if="homePanel" class="market-nav-item staff-nav-button" :class="{ 'market-nav-active': panel === homePanel || (panel === 'warehouse' && !reports) }" :aria-pressed="panel === homePanel || (panel === 'warehouse' && !reports)" :disabled="loading || saving" @click="switchPanel(homePanel)">
          <text class="market-nav-icon"><text class="dealer-icon i-carbon-dashboard" aria-hidden="true" /></text>工作台
        </button>
        <navigator v-if="canDevelop" class="market-nav-item" url="/pages/staff/prospects">
          <text class="market-nav-icon"><text class="dealer-icon i-carbon-user-multiple" aria-hidden="true" /></text>经销商
        </navigator>
        <navigator v-if="canAssist" class="market-nav-item staff-assist" aria-label="代客下单" url="/pages/staff/assisted">
          <text class="staff-assist-mark"><text class="dealer-icon i-carbon-add" aria-hidden="true" /></text><text>代下单</text>
        </navigator>
        <button v-if="orders" class="market-nav-item staff-nav-button" :class="{ 'market-nav-active': panel === 'orders' }" :aria-pressed="panel === 'orders'" :disabled="loading || saving" @click="switchPanel('orders')">
          <text class="market-nav-icon"><text class="dealer-icon i-carbon-document" aria-hidden="true" /></text>订单
        </button>
        <button class="market-nav-item staff-nav-button" :class="{ 'market-nav-active': panel === 'mine' || panel === 'performance' || panel === 'income' || panel === 'personalCommission' || panel === 'commission' || (panel === 'warehouse' && reports) }" :aria-pressed="panel === 'mine'" :disabled="saving" @click="switchPanel('mine')">
          <text class="market-nav-icon"><text class="dealer-icon i-carbon-user-avatar" aria-hidden="true" /></text>我的
        </button>
      </view>
    </nav>
  </view>
</template>

<style scoped>
.staff-shell {
  max-width: var(--staff-measure);
}
.staff-period {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: end;
  gap: var(--space-2);
}
.staff-period .dealer-field {
  min-width: 0;
  margin-top: 0;
}
.staff-period-submit {
  grid-column: 1 / -1;
}
@media (max-width: 479px) {
  .staff-period {
    grid-template-columns: minmax(0, 1fr);
  }
}
@media (min-width: 600px) {
  .staff-period {
    grid-template-columns: repeat(2, minmax(0, 180px)) auto;
    justify-content: start;
  }
  .staff-period-submit {
    grid-column: auto;
  }
}
.staff-book-picker {
  max-width: 100%;
}
.staff-book-label {
  overflow: hidden;
  text-overflow: ellipsis;
}
.staff-order-chevron {
  width: 16px;
  height: 16px;
  color: var(--dealer-muted);
  transition: transform var(--motion-fast) var(--motion-ease);
}
.staff-order[open] .staff-order-chevron {
  transform: rotate(180deg);
}
.staff-grid {
  display: grid;
  gap: var(--dealer-gap);
}
.staff-amount {
  margin-block: var(--space-2);
  color: var(--dealer-accent);
  font-size: 25px;
  font-weight: 700;
}
.staff-order summary {
  min-height: var(--dealer-control-height);
  cursor: pointer;
}
.staff-order summary > view + view {
  padding-top: var(--space-1);
}
.staff-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-2);
}
.staff-queue-title {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.staff-overview-actions {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin-top: 12px;
}

.staff-overview .staff-metric {
  display: grid;
  min-width: 0;
  gap: 6px;
  padding: 12px;
  margin: 0;
  border: 0;
  border-radius: var(--dealer-control-radius);
  background: var(--dealer-control-fill);
  color: var(--dealer-muted);
  font-size: 13px;
  text-align: left;
}

.staff-overview button.staff-metric,
.staff-overview .staff-metric {
  cursor: pointer;
}

.staff-metric :deep(.navigator-wrap) {
  display: grid;
  gap: 6px;
  width: 100%;
}

.staff-overview .staff-metric--primary {
  color: var(--dealer-accent);
  background: var(--dealer-accent-light);
}

.staff-overview .staff-metric--alert {
  color: var(--dealer-warn);
  background: var(--dealer-warn-light);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--dealer-warn) 28%, transparent);
}

.staff-overview button.staff-metric::after {
  border: 0;
}

.staff-metric strong {
  color: var(--dealer-ink);
  font-size: clamp(15px, 4.4vw, 19px);
  line-height: 1.2;
  overflow-wrap: anywhere;
}

.staff-overview .staff-metric--primary strong {
  color: var(--dealer-accent);
}

.staff-overview .staff-metric--alert strong {
  color: var(--dealer-warn);
}

.staff-shortcuts {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px 6px;
  margin-top: 14px;
}

.staff-shortcut {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  color: var(--dealer-ink);
  font-size: 12px;
  font-weight: 550;
  text-align: center;
}

.staff-shortcut :deep(.navigator-wrap) {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
}

.staff-shortcut-btn {
  margin: 0;
  padding: 0;
  border: 0;
  background: transparent;
  line-height: 1.3;
  cursor: pointer;
}

.staff-shortcut-btn::after {
  border: 0;
}

.staff-shortcut-icon {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
}

.staff-shortcut-icon--blue {
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
}

.staff-shortcut-icon--green {
  background: var(--dealer-good-light);
  color: var(--dealer-good);
}

.staff-shortcut-icon--amber {
  background: var(--dealer-warn-light);
  color: var(--dealer-warn);
}

.staff-shortcut-icon--slate {
  background: var(--dealer-raised);
  color: var(--dealer-ink);
}

.staff-order-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.staff-interval--compact {
  position: relative;
}

.staff-interval--compact .staff-period {
  margin-top: 8px;
}
.staff-interval summary {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
  color: var(--dealer-muted);
  font-size: 13px;
  cursor: pointer;
}
.staff-report-tools {
  flex-wrap: wrap;
}
.staff-assist {
  position: relative;
  color: var(--dealer-accent);
  font-weight: 750;
}
.staff-assist :deep(.navigator-wrap) {
  display: grid;
  justify-items: center;
  gap: 3px;
  transform: translateY(-10px);
}
.staff-assist-mark {
  display: grid;
  width: 46px;
  height: 46px;
  place-items: center;
  border: 3px solid var(--dealer-paper);
  border-radius: 50%;
  background: var(--dealer-accent);
  color: var(--dealer-on-accent);
  box-shadow: 0 4px 12px color-mix(in srgb, var(--dealer-accent) 28%, transparent);
}
.staff-assist-mark .dealer-icon {
  width: 25px;
  height: 25px;
}
.staff-nav-button {
  margin: 0;
  padding-inline: 3px;
  border: 0;
  background: transparent;
}
.staff-nav-button::after {
  border: 0;
}
.staff-ship-line {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(72px, 94px);
  gap: var(--space-2);
  align-items: center;
}
.staff-ship-line input {
  min-width: 0;
  margin-top: 0;
}
@media (min-width: 640px) {
  .staff-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
