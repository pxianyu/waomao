<script setup lang="ts">
import type { DealerProfile, DealerReceiptAccount, DealerReport, DealerStatement, DealerVoucher } from '@/api/dealer'
import { fetchDealerReport, fetchDealerStatement, fetchDealerVoucherAttachment, fetchDealerVouchers, formatDealerMoney, registerDealerVoucher } from '@/api/dealer'
import DealerEvidencePicker from '@/components/dealer-evidence-picker.vue'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '账款中心' } })

const user = useUserStore()
const profile = ref<DealerProfile>()
const requestedStore = ref<number>()
const channel = computed(() => {
  const current = requestedStore.value === undefined
    ? user.dealerChannel
    : (profile.value?.channels.find(item => item.id === requestedStore.value) ?? user.dealerChannel)
  return current?.abilities.some(ability => ability === 'bill' || ability === 'payment') ? current : undefined
})
const section = ref<'balances' | 'stats' | 'payment'>('balances')
const canReadBills = computed(() => channel.value?.abilities.includes('bill'))
const canReadPayments = computed(() => channel.value?.abilities.includes('payment'))
const report = ref<DealerReport>()
const periodSummary = computed(() => {
  const rows = report.value?.channels ?? []
  if (!rows.length)
    return undefined
  return rows.reduce((acc, item) => ({
    submitted_orders: acc.submitted_orders + Number(item.submitted_orders || 0),
    submitted_amount: acc.submitted_amount + Number(item.submitted_amount || 0),
    confirmed_orders: acc.confirmed_orders + Number(item.confirmed_orders || 0),
    confirmed_amount: acc.confirmed_amount + Number(item.confirmed_amount || 0),
    cancelled_orders: acc.cancelled_orders + Number(item.cancelled_orders || 0),
  }), { submitted_orders: 0, submitted_amount: 0, confirmed_orders: 0, confirmed_amount: 0, cancelled_orders: 0 })
})
const statement = ref<DealerStatement>()
const statementKinds = { SHIPMENT: '发货记账', ALLOCATION: '付款核销', REVERSAL: '核销冲正', CREDIT: '售后冲减', REFUND: '实际退款' }
const from = ref('')
const to = ref('')
const page = ref(1)
const vouchers = ref<DealerVoucher[]>([])
const voucherPage = ref(1)
const voucherTotal = ref(0)
const unallocated = ref<string>()
const pendingAmount = ref<string>()
const receiptAccount = ref<DealerReceiptAccount | null>(null)
const saving = ref(false)
const error = ref('')
function todayDate() {
  const now = new Date()
  return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}
const form = reactive({ amount: '', payment_date: todayDate(), reference: '' })
const correction = ref<DealerVoucher>()
const paymentNotice = ref('')
const attachment = ref<string>()
const readingAttachment = ref(false)
const states = { PENDING: '待核实', CONFIRMED: '已确认', REJECTED: '已退回' }
const stateTone = { PENDING: 'dealer-pill--transfer', CONFIRMED: 'dealer-pill--success', REJECTED: 'dealer-pill--danger' } as const

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/dealer/members' })
}

function copyReceiptAccount() {
  if (!receiptAccount.value)
    return
  const text = `${receiptAccount.value.name}\n${receiptAccount.value.bank}\n${receiptAccount.value.number}`
  uni.setClipboardData({
    data: text,
    success: () => uni.showToast({ title: '已复制收款账户信息', icon: 'success' }),
  })
}
const agingLabels = {
  not_due: '未逾期',
  overdue_1_30: '逾期 1–30 天',
  overdue_31_60: '逾期 31–60 天',
  overdue_61_90: '逾期 61–90 天',
  overdue_over_90: '逾期 91 天以上',
  no_due_date: '未设到期日',
} as const

// #ifdef H5
// Native browser controls expose the date and the selected File without uni-app conversion.
const browserInput = 'input'

async function showAttachment(voucher: DealerVoucher) {
  try {
    const result = await fetchDealerVoucherAttachment(channel.value!.id, voucher.id)
    await uni.previewImage({ urls: [result.attachment] })
  }
  catch {
    error.value = '付款凭证图片无法读取，请重试。'
  }
}

function printStatement() {
  window.print()
}
// #endif

async function openStatement() {
  const current = channel.value
  if (saving.value || !current?.abilities.includes('bill'))
    return
  saving.value = true
  error.value = ''
  statement.value = undefined
  try {
    statement.value = await fetchDealerStatement(current.id, from.value, to.value)
    await nextTick()
    uni.pageScrollTo({ selector: '#dealer-statement', duration: 0 })
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    saving.value = false
  }
}

async function load(next = 1) {
  const current = channel.value
  if (!current)
    return
  saving.value = true
  error.value = ''
  if (next === 1)
    statement.value = undefined
  try {
    const period = next > 1 ? report.value : undefined
    const [summary, payments] = await Promise.all([
      current.abilities.includes('bill') ? fetchDealerReport(current.id, next, period?.from ?? from.value, period?.to ?? to.value, 1) : undefined,
      next === 1 && current.abilities.includes('payment') ? fetchDealerVouchers(current.id) : undefined,
    ])
    if (summary) {
      if (next > 1 && report.value)
        summary.bills = [...report.value.bills, ...summary.bills]
      if (next === 1) {
        from.value = summary.from
        to.value = summary.to
      }
    }
    report.value = summary
    if (next === 1) {
      vouchers.value = payments?.records ?? []
      voucherPage.value = 1
      voucherTotal.value = payments?.total ?? 0
      unallocated.value = payments?.unallocated
      pendingAmount.value = payments?.pending_amount
      receiptAccount.value = payments?.receipt_account ?? null
    }
    page.value = next
  }
  catch {
    error.value = '账务数据读取失败，请重试。'
  }
  finally {
    saving.value = false
  }
}

async function loadMoreVouchers() {
  saving.value = true
  error.value = ''
  try {
    const result = await fetchDealerVouchers(channel.value!.id, voucherPage.value + 1)
    vouchers.value.push(...result.records)
    voucherPage.value++
    voucherTotal.value = result.total
    unallocated.value = result.unallocated
    pendingAmount.value = result.pending_amount
  }
  catch {
    error.value = '付款记录读取失败，请重试。'
  }
  finally {
    saving.value = false
  }
}

function resetPayment() {
  paymentNotice.value = ''
  correction.value = undefined
  attachment.value = undefined
  Object.assign(form, { amount: '', payment_date: todayDate(), reference: '' })
}

async function correctPayment(voucher: DealerVoucher) {
  if (form.amount || form.reference || attachment.value) {
    const result = await uni.showModal({ title: '更正付款凭证', content: '将替换当前未提交的付款内容，继续更正吗？' })
    if (!result.confirm)
      return
  }
  paymentNotice.value = ''
  correction.value = voucher
  attachment.value = undefined
  form.amount = voucher.amount
  form.payment_date = voucher.payment_date
  form.reference = voucher.reference
  await nextTick()
  uni.pageScrollTo({ selector: '#payment-form', duration: 0 })
}

async function register() {
  if (saving.value || !channel.value)
    return
  paymentNotice.value = ''
  error.value = ''
  saving.value = true
  try {
    const result = await registerDealerVoucher(channel.value.id, {
      ...form,
      replaces_id: correction.value?.id,
      attachment: attachment.value,
      receipt_account_key: receiptAccount.value?.key,
    })
    resetPayment()
    await load()
    paymentNotice.value = result.status === 'CONFIRMED' ? '该笔付款已确认到账' : '付款已登记，等待财务核实'
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    saving.value = false
  }
}

let loadedStoreId: number | undefined
async function openBilling() {
  error.value = ''
  try {
    profile.value = await user.fetchUserInfo()
    if (loadedStoreId !== channel.value?.id) {
      report.value = undefined
      statement.value = undefined
      vouchers.value = []
      voucherTotal.value = 0
      unallocated.value = undefined
      pendingAmount.value = undefined
      receiptAccount.value = null
      resetPayment()
      loadedStoreId = channel.value?.id
    }
    if (!canReadBills.value)
      section.value = 'payment'
    else if (!canReadPayments.value && section.value === 'payment')
      section.value = 'balances'
    await load()
  }
  catch {
    error.value = '业务账户读取失败，请重试。'
  }
}

onLoad((options) => {
  if (options?.store_id !== undefined)
    requestedStore.value = Number(options.store_id)
  if (options?.section === 'stats' || options?.section === 'payment')
    section.value = options.section
})

onShow(openBilling)
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          账款中心
        </h1>
      </header>
      <view v-if="!error && (!profile || (saving && !report))" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取账务数据">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="profile && !channel" class="dealer-empty">
        当前账号暂未开放账单或付款
      </view>
      <view v-if="channel" class="billing-tabs" role="group" aria-label="账单功能">
        <button v-if="canReadBills" class="dealer-button" :class="{ 'dealer-button--primary': section === 'balances' }" :aria-pressed="section === 'balances'" @click="section = 'balances'">
          应付账款
        </button>
        <button v-if="canReadBills" class="dealer-button" :class="{ 'dealer-button--primary': section === 'stats' }" :aria-pressed="section === 'stats'" @click="section = 'stats'">
          订货统计
        </button>
        <button v-if="canReadPayments" class="dealer-button" :class="{ 'dealer-button--primary': section === 'payment' }" :aria-pressed="section === 'payment'" @click="section = 'payment'">
          付款记录
        </button>
      </view>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button class="dealer-button" :disabled="saving" @click="openBilling()">
          重新加载
        </button>
      </view>
      <template v-if="report && section !== 'payment'">
        <view class="dealer-block flex flex-wrap items-center gap-2">
          <picker mode="date" :value="from" :disabled="saving" @change="from = String($event.detail.value)">
            <view class="dealer-button">
              自 {{ from }}
            </view>
          </picker>
          <picker mode="date" :value="to" :disabled="saving" @change="to = String($event.detail.value)">
            <view class="dealer-button">
              至 {{ to }}
            </view>
          </picker>
          <button class="dealer-button" :disabled="saving" @click="load()">
            查询
          </button>
        </view>
        <template v-if="section === 'stats'">
          <view class="dealer-paper dealer-block dealer-figure">
            <h2 class="dealer-heading mb-4">
              期间订货
            </h2>
            <view v-if="periodSummary" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>提交订单</text><text>{{ periodSummary.submitted_orders }} 单</text>
              </view>
              <view class="dealer-summary-line">
                <text>提交金额</text><text>¥{{ formatDealerMoney(periodSummary.submitted_amount.toFixed(2)) }}</text>
              </view>
              <view class="dealer-summary-line">
                <text>确认订单</text><text>{{ periodSummary.confirmed_orders }} 单</text>
              </view>
              <view class="dealer-summary-line">
                <text>确认金额</text><text>¥{{ formatDealerMoney(periodSummary.confirmed_amount.toFixed(2)) }}</text>
              </view>
              <view class="dealer-summary-line">
                <text>整单取消</text><text>{{ periodSummary.cancelled_orders }} 单</text>
              </view>
              <navigator v-if="channel?.abilities.includes('orders')" class="dealer-button dealer-button--plain" :url="`/pages/dealer/orders?from=${report.from}&to=${report.to}`">
                查看期间订单
              </navigator>
            </view>
            <view v-for="item in report.shipments" :key="item.accounting_store_id" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>发货批次</text><text>{{ item.shipments }} 批</text>
              </view>
              <view class="dealer-summary-line">
                <text>发货商品金额</text><text>¥{{ formatDealerMoney(item.gross_shipped_amount) }}</text>
              </view>
            </view>
            <view v-if="!report.channels.length && !report.shipments.length">
              期间内无订货或发货记录
            </view>
            <view class="dealer-micro mt-2">
              更新于 {{ report.updated_at }}
            </view>
          </view>
          <view v-if="report.after_sales.length" class="dealer-paper dealer-block dealer-figure">
            <h2 class="dealer-heading mb-4">
              期间售后
            </h2>
            <view v-for="item in report.after_sales" :key="item.dealer_store_id" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>已受理售后</text><text>{{ item.accepted_returns }} 单</text>
              </view>
              <view class="dealer-summary-line">
                <text>验收金额</text><text>¥{{ formatDealerMoney(item.credited_amount) }}</text>
              </view>
              <view class="dealer-summary-line">
                <text>实际退款</text><text>¥{{ formatDealerMoney(item.refunded_amount) }}</text>
              </view>
            </view>
            <view v-for="item in report.affected_quantities.filter(row => row.returned_quantity > 0)" :key="`${item.product_id}-${item.unit_code}`" class="dealer-summary-line dealer-rule-row">
              <navigator v-if="channel?.abilities.includes('orders')" class="dealer-button dealer-button--plain" :url="`/pages/dealer/orders?store_id=${channel.id}&product_id=${item.product_id}&from=${report.from}&to=${report.to}`">
                {{ item.name }}
              </navigator><text v-else>{{ item.name }}</text>
              <text>退货 {{ item.returned_quantity }} {{ item.unit_code }}</text>
            </view>
          </view>
          <view v-if="report.quantities.length" class="dealer-paper dealer-block">
            <h2 class="dealer-heading mb-4">
              订货数量
            </h2>
            <view v-for="item in report.quantities" :key="`${item.product_id}-${item.unit_code}`" class="dealer-summary-line dealer-rule-row">
              <navigator v-if="channel?.abilities.includes('orders')" class="dealer-button dealer-button--plain" :url="`/pages/dealer/orders?store_id=${channel.id}&product_id=${item.product_id}&from=${report.from}&to=${report.to}`">
                {{ item.name }}
              </navigator>
              <text v-else>{{ item.name }}</text>
              <text class="dealer-figure">{{ item.quantity }} {{ item.unit_code }}</text>
            </view>
            <view v-for="item in report.quantities" :key="`amount-${item.product_id}-${item.unit_code}`" class="dealer-summary-line dealer-rule-row dealer-micro">
              <text>{{ item.name }}</text><text>订货金额 ¥{{ formatDealerMoney(item.subtotal) }}</text>
            </view>
          </view>
          <view v-if="report.affected_quantities.some(row => row.cancelled_quantity > 0)" class="dealer-paper dealer-block">
            <h2 class="dealer-heading">
              本期订单取消数量
            </h2>
            <view v-for="item in report.affected_quantities.filter(row => row.cancelled_quantity > 0)" :key="`${item.product_id}-${item.unit_code}`" class="dealer-summary-line dealer-rule-row">
              <navigator v-if="channel?.abilities.includes('orders')" class="dealer-button dealer-button--plain" :url="`/pages/dealer/orders?store_id=${channel.id}&product_id=${item.product_id}&from=${report.from}&to=${report.to}`">
                {{ item.name }}
              </navigator><text v-else>{{ item.name }}</text>
              <text class="dealer-figure">{{ item.cancelled_quantity }} {{ item.unit_code }}</text>
            </view>
          </view>
          <view v-if="report.shipped_quantities.length" class="dealer-paper dealer-block">
            <h2 class="dealer-heading">
              期间商品发货
            </h2>
            <view v-for="item in report.shipped_quantities" :key="`${item.product_id}-${item.unit_code}`" class="dealer-rule-row">
              <view class="dealer-summary-line">
                <text>{{ item.name }}</text><text class="dealer-figure">{{ Number(item.quantity) }} {{ item.unit_code }}</text>
              </view>
              <view v-if="Number(item.replaced_quantity)" class="dealer-micro dealer-figure">
                另补发 {{ Number(item.replaced_quantity) }} {{ item.unit_code }}
              </view>
            </view>
          </view>
        </template>
        <view v-else id="dealer-bill-balances" class="dealer-paper dealer-block dealer-figure">
          <view class="dealer-section-head mb-4">
            <view>
              <h2 class="dealer-heading">
                应付账款
              </h2>
              <text class="dealer-micro">应收与核销汇总</text>
            </view>
            <button class="dealer-button" :disabled="saving" @click="openStatement">
              查看对账单
            </button>
          </view>
          <view v-for="item in report.balances" :key="item.accounting_store_id" class="dealer-rule-row">
            <view class="dealer-summary-line">
              <text>应付</text><text>¥{{ formatDealerMoney(item.receivable) }}</text>
            </view>
            <view class="dealer-summary-line">
              <text>已核销</text><text>¥{{ formatDealerMoney(item.received) }}</text>
            </view>
            <view class="dealer-summary-line">
              <text>未结</text><text>¥{{ formatDealerMoney(item.outstanding) }}</text>
            </view>
            <view class="dealer-summary-line">
              <text>逾期</text><text>¥{{ formatDealerMoney(item.overdue) }}</text>
            </view>
            <details class="billing-aging">
              <summary>未结账龄</summary>
              <view class="dealer-micro">
                截至 {{ report.updated_at.slice(0, 10) }}，按账单的到期日计算
              </view>
              <view v-for="(label, key) in agingLabels" :key="key" class="dealer-summary-line dealer-rule-row">
                <text>{{ label }}</text><text class="dealer-figure">¥{{ formatDealerMoney(item[key]) }}</text>
              </view>
            </details>
          </view>
          <view v-for="bill in report.bills" :key="bill.id" class="dealer-rule-row">
            <view class="dealer-summary-line">
              <text>{{ bill.receivable_no }}</text><text class="dealer-micro">{{ bill.due_date ? `到期 ${bill.due_date}` : '未设到期日' }}</text>
            </view>
            <view class="dealer-summary-line dealer-micro">
              <text>应付 ¥{{ formatDealerMoney(bill.total_amount) }}</text><text>已核销 ¥{{ formatDealerMoney(bill.received_amount) }}</text>
            </view>
            <navigator
              v-if="profile?.channels.some(c => (c.id === bill.dealer_store_id || c.id === 0) && c.abilities.includes('orders'))"
              class="dealer-button dealer-button--plain" :url="`/pages/dealer/orders?id=${bill.order_id}`"
            >
              查看关联订单 <text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
            </navigator>
          </view>
          <view v-if="!report.bills.length" class="dealer-micro">
            暂无应付账单
          </view>
          <button v-if="report.bills.length < report.bill_count" class="dealer-button" :disabled="saving" @click="load(page + 1)">
            更多账单
          </button>
        </view>
      </template>
      <view v-if="statement && section === 'balances'" id="dealer-statement" class="dealer-paper dealer-block dealer-print billing-statement">
        <view class="dealer-section-head">
          <h2 class="dealer-heading">
            经销商对账单
          </h2>
          <!-- #ifdef H5 -->
          <button class="dealer-button statement-action" role="button" tabindex="0" @click="printStatement" @keydown.enter.space.prevent="printStatement">
            打印 / 保存 PDF
          </button>
          <!-- #endif -->
        </view>
        <view class="dealer-micro">
          {{ profile?.customerName }}
        </view>
        <view class="dealer-micro">
          {{ statement.from }} 至 {{ statement.to }} · 生成于 {{ statement.updated_at }}
        </view>
        <view class="dealer-rule-row dealer-figure">
          <view class="dealer-summary-line">
            <text>期初未结</text><text>¥{{ formatDealerMoney(statement.opening_balance) }}</text>
          </view>
          <view v-for="(label, kind) in statementKinds" :key="kind" class="dealer-summary-line">
            <text>{{ label }}</text><text>¥{{ formatDealerMoney(statement.totals[kind]) }}</text>
          </view>
          <view class="dealer-summary-line statement-closing">
            <text>期末未结</text><text>¥{{ formatDealerMoney(statement.closing_balance) }}</text>
          </view>
        </view>
        <view v-if="Number(statement.totals.REFUND)" class="dealer-micro">
          实际退款同时冲减应付与已付金额。
        </view>
        <view v-if="!statement.entries.length" class="dealer-rule-row dealer-micro">
          期间内没有往来记录
        </view>
        <view v-for="entry in statement.entries" :key="`${entry.kind}-${entry.entry_id}`" class="dealer-rule-row">
          <view class="dealer-summary-line">
            <text>{{ statementKinds[entry.kind] }}</text><text class="dealer-figure">¥{{ formatDealerMoney(entry.amount) }}</text>
          </view>
          <view class="dealer-micro">
            {{ entry.occurred_at }} · {{ entry.receivable_no }} · 批次 {{ entry.shipment_id }}
          </view>
          <view class="dealer-micro">
            订货单 {{ entry.sales_no }} · 流水 {{ entry.entry_id }}
          </view>
        </view>
      </view>
      <view v-if="section === 'payment' && canReadPayments" id="dealer-bill-payment" class="dealer-paper dealer-block">
        <view id="payment-form" class="dealer-summary-line">
          <h2 class="dealer-heading">
            {{ correction ? '更正付款凭证' : '线下付款登记' }}
          </h2>
          <button class="dealer-button dealer-button--plain" :disabled="saving" @click="paymentNotice = ''; load()">
            刷新记录
          </button>
        </view>
        <view v-if="correction" class="dealer-banner dealer-block break-all">
          退回原因：{{ correction.reason }}
          <view v-if="correction.has_attachment">
            原图保留在历史记录中，请重新上传付款凭证。
          </view>
        </view>
        <view v-if="receiptAccount" class="receipt-account dealer-rule-row dealer-block" aria-label="收款账户">
          <view class="dealer-summary-line">
            <text class="dealer-micro">收款账户</text>
            <button class="dealer-button dealer-button--plain receipt-copy" @click="copyReceiptAccount">
              复制账户信息
            </button>
          </view>
          <strong>{{ receiptAccount.name }}</strong>
          <view>{{ receiptAccount.bank }}</view>
          <view class="dealer-figure">
            {{ receiptAccount.number }}
          </view>
        </view>
        <view v-else-if="!saving" class="dealer-micro dealer-rule-row dealer-block">
          暂无公布的收款账户，转账前请联系专属业务员核实收款信息。
        </view>
        <view v-if="unallocated !== undefined" class="dealer-summary-line dealer-rule-row dealer-block">
          <text>已确认可核销余额</text><strong class="dealer-figure">¥{{ formatDealerMoney(unallocated) }}</strong>
        </view>
        <view v-if="pendingAmount !== undefined" class="dealer-summary-line dealer-rule-row">
          <text>待核实付款</text><strong class="dealer-figure">¥{{ formatDealerMoney(pendingAmount) }}</strong>
        </view>
        <!-- #ifdef H5 -->
        <label class="dealer-field">
          <text>付款金额（元）</text>
          <component
            :is="browserInput" class="dealer-input" inputmode="decimal" aria-label="付款金额" :value="form.amount" :disabled="saving"
            @input="form.amount = ($event.target as HTMLInputElement).value.trim()"
          />
        </label>
        <label class="dealer-field">
          <text>银行流水号</text>
          <component
            :is="browserInput" class="dealer-input" maxlength="120" aria-label="银行流水号" :value="form.reference" :disabled="saving || !!correction"
            @input="form.reference = ($event.target as HTMLInputElement).value.trim()"
          />
        </label>
        <label class="dealer-field">
          <text>付款日期</text>
          <component
            :is="browserInput" class="dealer-input" type="date" aria-label="付款日期" :value="form.payment_date" :disabled="saving"
            @input="form.payment_date = ($event.target as HTMLInputElement).value"
          />
        </label>
        <!-- #endif -->
        <!-- #ifndef H5 -->
        <label class="dealer-field"><text>付款金额（元）</text><input v-model="form.amount" type="digit" class="dealer-input" :disabled="saving"></label>
        <label class="dealer-field"><text>银行流水号</text><input v-model="form.reference" :maxlength="120" class="dealer-input" :disabled="saving || !!correction"></label>
        <picker class="dealer-block" mode="date" :value="form.payment_date" :disabled="saving" @change="form.payment_date = String($event.detail.value)">
          <view class="dealer-button">
            {{ form.payment_date || '选择付款日期' }}
          </view>
        </picker>
        <!-- #endif -->
        <!-- #ifdef H5 -->
        <DealerEvidencePicker v-model="attachment" v-model:reading="readingAttachment" label="付款凭证图片" :disabled="saving" />
        <!-- #endif -->
        <button class="dealer-button dealer-button--primary dealer-block mb-4" :disabled="saving || readingAttachment || !form.amount || !form.reference || !form.payment_date" @click="register">
          {{ correction ? '更正并重新提交' : '提交付款登记' }}
        </button>
        <button v-if="correction" class="dealer-button dealer-button--plain dealer-block" :disabled="saving || readingAttachment" @click="resetPayment">
          取消更正
        </button>
        <view v-if="paymentNotice" class="dealer-banner dealer-banner--success dealer-block" role="status">
          {{ paymentNotice }}
        </view>
        <view v-if="!vouchers.length && !saving" class="dealer-empty dealer-rule-row">
          暂无付款登记记录
        </view>
        <view v-for="voucher in vouchers" :key="voucher.id" class="dealer-rule-row dealer-figure">
          <view class="dealer-summary-line">
            <strong>¥{{ formatDealerMoney(voucher.amount) }}</strong><text class="dealer-pill" :class="stateTone[voucher.status]">{{ states[voucher.status] }}</text>
          </view>
          <view class="dealer-summary-line dealer-micro">
            <text>{{ voucher.payment_date }}</text><text>已核销 ¥{{ formatDealerMoney(voucher.allocated) }}</text>
          </view>
          <view v-if="voucher.unallocated !== null" class="dealer-micro dealer-figure">
            可核销 ¥{{ formatDealerMoney(voucher.unallocated) }}
          </view>
          <view class="dealer-micro break-all">
            {{ voucher.reference }}
          </view>
          <view v-if="voucher.status === 'REJECTED'" class="dealer-micro break-all">
            退回原因：{{ voucher.reason }}
            <text v-if="!voucher.can_correct">（已重新提交）</text>
            <button v-else-if="voucher.store_id === channel?.id && correction?.id !== voucher.id" class="dealer-button dealer-button--plain" :disabled="saving || readingAttachment" @click="correctPayment(voucher)">
              更正凭证
            </button>
          </view>
          <view v-if="voucher.receipt_account" class="dealer-micro">
            收款户名 {{ voucher.receipt_account.name }} · 尾号 {{ voucher.receipt_account.number.slice(-4) }}
          </view>
          <!-- #ifdef H5 -->
          <button v-if="voucher.has_attachment" class="dealer-button dealer-button--plain" @click="showAttachment(voucher)">
            查看凭证图片
          </button>
          <!-- #endif -->
        </view>
        <button v-if="vouchers.length < voucherTotal" class="dealer-button" :disabled="saving" @click="loadMoreVouchers">
          查看更多付款记录
        </button>
      </view>
    </view>
    <DealerNavigation active="billing" />
  </view>
</template>

<style scoped>
.billing-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 12px;
}

.billing-tabs .dealer-button {
  padding-inline: 12px;
  font-size: 13px;
}

.billing-aging {
  margin-top: var(--space-3);
  padding-inline: var(--space-3);
  border-radius: var(--dealer-control-radius);
  background: var(--dealer-raised);
}

.billing-aging summary {
  min-height: var(--dealer-control-height);
  padding-block: 11px;
  box-sizing: border-box;
  color: var(--dealer-accent);
  font-weight: 650;
  cursor: pointer;
}

.billing-aging .dealer-micro {
  padding-bottom: var(--space-2);
}

.receipt-account {
  overflow-wrap: anywhere;
}

.receipt-copy {
  min-height: 36px;
  padding-inline: 8px;
  color: var(--dealer-accent);
  font-size: 13px;
}

.billing-statement {
  display: block;
  overflow-wrap: anywhere;
}

.statement-closing {
  margin-top: var(--space-2);
  padding-top: var(--space-2);
  border-top: 1px solid var(--dealer-rule);
  color: var(--dealer-accent);
  font-weight: 700;
}

@media print {
  .billing-statement {
    border: 0;
    box-shadow: none;
  }

  .statement-action {
    display: none;
  }
}
</style>
