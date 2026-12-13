<script setup lang="ts">
import type { DealerReport, DealerVoucher } from '@/api/dealer'
import { formatDealerMoney } from '@/api/dealer'
import { staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '财务工作台' } })

type Tab = 'payments' | 'receivables'
type Voucher = DealerVoucher & { accounting_store_id: number }
type Bill = Pick<DealerReport['bills'][number], 'id' | 'receivable_no' | 'due_date' | 'total_amount' | 'received_amount'>
interface Review { voucher: Voucher, action: 'confirm' | 'reject', reason: string }
interface Allocation { voucher: Voucher, bills: Bill[], billId: number, amount: string, requestId: string }

const voucherEndpoint = '/api/dealer-finance/vouchers'
const tab = ref<Tab>('payments')
const tabs = [
  { id: 'payments', title: '收款登记' },
  { id: 'receivables', title: '应收账款' },
] as const
const statuses = [
  { id: '', title: '全部' },
  { id: 'PENDING', title: '待核实' },
  { id: 'CONFIRMED', title: '已确认' },
  { id: 'REJECTED', title: '已退回' },
] as const
const status = ref('')
const allowed = ref(false)
const canReport = ref(false)
const canReadOrders = ref(false)
const vouchers = ref<Voucher[]>([])
const receivables = ref<DealerReport['bills']>([])
const balances = ref<DealerReport['balances']>([])
const names = ref<Record<number, string>>({ 0: '厂家账套' })
const page = ref(1)
const total = ref(0)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const actionError = ref('')
const notice = ref('')
const review = ref<Review>()
const allocation = ref<Allocation>()

/** 读取当前账套允许查看的凭证及未清应收。 */
async function load(next = 1) {
  loading.value = true
  error.value = ''
  try {
    if (tab.value === 'payments') {
      const result = await staffRequest<{ records: Voucher[], total: number }>(voucherEndpoint, {
        query: { page: next, ...(status.value ? { status: status.value } : {}) },
      })
      vouchers.value = next === 1 ? result.records : [...vouchers.value, ...result.records]
      total.value = result.total
    }
    else {
      const result = await staffRequest<DealerReport>('/api/dealer-orders/report', {
        query: { page: next, outstanding: 1 },
      })
      receivables.value = next === 1 ? result.bills : [...receivables.value, ...result.bills]
      balances.value = result.balances
      total.value = result.bill_count
    }
    page.value = next
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

/** 财务入口和操作跟随商户当前套餐及角色授权。 */
async function open() {
  if (!staffSession()) {
    uni.redirectTo({ url: '/pages/login/index?staff=1' })
    return
  }
  error.value = ''
  loading.value = true
  try {
    const { permissions } = await staffRequest<{ permissions: string[] }>('/api/user/info')
    const has = (mark: string) => permissions.includes(mark) || permissions.includes('*')
    allowed.value = has('waimao.menu.DmsPayments') && has('waimao.page.dealer_orders.settle')
    canReport.value = has('waimao.page.dealer_orders.report')
    canReadOrders.value = has('waimao.page.dealer_orders.view')
    if (!canReport.value)
      tab.value = 'payments'
    if (allowed.value && canReport.value) {
      const { items } = await staffRequest<{ items: Array<{ id: number, name: string }> }>('/api/dealer-orders/report', { query: { options: 'channel' } })
      for (const item of items) {
        if (item.id > 0)
          names.value[item.id] = item.name
      }
    }
    if (allowed.value)
      await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

/** 凭证原图通过现有身份校验接口按需读取。 */
async function showAttachment(id: number) {
  error.value = ''
  try {
    const { attachment } = await staffRequest<{ attachment: string }>(voucherEndpoint, { query: { attachment_id: id } })
    uni.previewImage({ urls: [attachment] })
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
}

/** 核实到账只更新凭证状态，核销仍需明确选择应收。 */
async function saveReview() {
  if (!review.value || saving.value)
    return
  const { voucher, action, reason } = review.value
  saving.value = true
  actionError.value = ''
  try {
    await staffRequest(`${voucherEndpoint}/review`, { method: 'POST', data: { id: voucher.id, action, reason: reason.trim() } })
    review.value = undefined
    notice.value = action === 'confirm' ? '已确认到账，可以分配未清应收。' : '付款登记已退回。'
    await load()
  }
  catch (failure) {
    actionError.value = (failure as Error).message
  }
  finally {
    saving.value = false
  }
}

/** 由服务端按凭证客户和账套返回可核销单据。 */
async function openAllocation(voucher: Voucher) {
  saving.value = true
  error.value = ''
  actionError.value = ''
  try {
    const { items } = await staffRequest<{ items: Bill[] }>('/api/dealer-finance/receivables', { query: { voucher_id: voucher.id } })
    allocation.value = { voucher, bills: items, billId: 0, amount: '', requestId: `${Date.now()}-${Math.random().toString(36).slice(2)}` }
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    saving.value = false
  }
}

/** 同一个核销表单重试时沿用请求号。 */
async function saveAllocation() {
  if (!allocation.value || saving.value)
    return
  const { voucher, billId, amount, requestId } = allocation.value
  saving.value = true
  actionError.value = ''
  try {
    await staffRequest(`${voucherEndpoint}/allocate`, {
      method: 'POST',
      data: { id: voucher.id, receivable_id: billId, amount: amount.trim(), request_id: requestId },
    })
    allocation.value = undefined
    notice.value = '核销已记账。'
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
  if (query?.tab === 'receivables')
    tab.value = 'receivables'
})
onShow(open)
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell finance-shell">
      <header class="dealer-nav-head">
        <navigator class="dealer-nav-back" url="/pages/staff/index" open-type="redirect">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />工作台
        </navigator>
        <h1 class="dealer-title">
          财务工作台
        </h1>
      </header>

      <view v-if="error" class="dealer-error dealer-block" role="alert">
        {{ error }}
        <button class="dealer-button" @click="allowed ? load() : open()">
          重试
        </button>
      </view>
      <view v-if="loading" class="dealer-micro dealer-block" role="status">
        正在读取数据…
      </view>
      <view v-else-if="!allowed && !error" class="dealer-empty">
        当前账号未获授权使用财务工作台。
      </view>
      <template v-if="allowed">
        <view v-if="canReport && !review && !allocation" class="finance-tools dealer-block" role="group" aria-label="财务业务">
          <button v-for="item in tabs" :key="item.id" class="dealer-button" :class="{ 'dealer-button--primary': tab === item.id }" :aria-pressed="tab === item.id" :disabled="loading || saving" @click="tab = item.id; notice = ''; load()">
            {{ item.title }}
          </button>
        </view>

        <section v-if="review" class="dealer-paper dealer-block" aria-label="核实付款">
          <h2 class="dealer-heading">
            {{ review.action === 'confirm' ? '确认到账' : '退回付款登记' }}
          </h2>
          <label class="dealer-field">
            核实说明
            <textarea v-model="review.reason" aria-label="核实说明" :maxlength="500" :disabled="saving" />
          </label>
          <view v-if="actionError" class="dealer-error" role="alert">
            {{ actionError }}
          </view>
          <view class="finance-tools dealer-rule-row">
            <button class="dealer-button" :disabled="saving" @click="review = undefined">
              返回
            </button>
            <button class="dealer-button dealer-button--primary" :disabled="saving || !review.reason.trim()" @click="saveReview">
              保存核实结果
            </button>
          </view>
        </section>

        <section v-else-if="allocation" class="dealer-paper dealer-block" aria-label="分配收款">
          <h2 class="dealer-heading">
            分配至未清应收
          </h2>
          <view class="dealer-micro dealer-rule-row">
            可核销 ¥{{ formatDealerMoney(allocation.voucher.unallocated ?? '0') }}
          </view>
          <view v-if="!allocation.bills.length" class="dealer-empty">
            该客户在此账套下暂无未清应收。
          </view>
          <template v-else>
            <button v-for="bill in allocation.bills" :key="bill.id" class="dealer-account-row" :aria-pressed="allocation.billId === bill.id" :disabled="saving" @click="allocation.billId = bill.id">
              <text>
                {{ bill.receivable_no }}
                <small class="dealer-micro">应收 ¥{{ formatDealerMoney(bill.total_amount) }} · 已核销 ¥{{ formatDealerMoney(bill.received_amount) }}</small>
              </text>
              <text v-if="allocation.billId === bill.id" class="dealer-icon i-carbon-checkmark" aria-hidden="true" />
            </button>
            <label class="dealer-field">
              核销金额
              <input v-model="allocation.amount" aria-label="核销金额" type="digit" :disabled="saving">
            </label>
          </template>
          <view v-if="actionError" class="dealer-error" role="alert">
            {{ actionError }}
          </view>
          <view class="finance-tools dealer-rule-row">
            <button class="dealer-button" :disabled="saving" @click="allocation = undefined">
              返回
            </button>
            <button class="dealer-button dealer-button--primary" :disabled="saving || !allocation.billId || !/^\d{1,14}(?:\.\d{1,4})?$/.test(allocation.amount.trim()) || Number(allocation.amount) <= 0" @click="saveAllocation">
              确认核销
            </button>
          </view>
        </section>

        <template v-else>
          <view v-if="notice" class="dealer-paper dealer-block" role="status">
            {{ notice }}
          </view>
          <template v-if="tab === 'payments'">
            <view class="finance-tools dealer-block" role="group" aria-label="付款状态">
              <button v-for="item in statuses" :key="item.id" class="dealer-button" :class="{ 'dealer-button--primary': status === item.id }" :aria-pressed="status === item.id" :disabled="loading || saving" @click="status = item.id; notice = ''; load()">
                {{ item.title }}
              </button>
            </view>
            <view v-if="!loading && !error && !vouchers.length" class="dealer-empty">
              暂无收款凭证
            </view>
            <article v-for="voucher in vouchers" v-show="!loading && !error" :key="voucher.id" class="dealer-paper dealer-block">
              <view class="dealer-summary-line">
                <strong class="dealer-figure">¥{{ formatDealerMoney(voucher.amount) }}</strong>
                <text class="dealer-pill">{{ statuses.find(item => item.id === voucher.status)?.title }}</text>
              </view>
              <view class="dealer-micro dealer-rule-row">
                {{ voucher.payment_date }} · {{ voucher.receipt_account?.name || names[voucher.accounting_store_id] || `独立门店 ${voucher.accounting_store_id}` }}
              </view>
              <view class="dealer-micro">
                流水 {{ voucher.reference }}
              </view>
              <view v-if="voucher.status === 'CONFIRMED'" class="dealer-micro">
                已核销 ¥{{ formatDealerMoney(voucher.allocated) }} · 可核销 ¥{{ formatDealerMoney(voucher.unallocated ?? '0') }}
              </view>
              <view v-if="voucher.reason" class="dealer-micro">
                {{ voucher.reason }}
              </view>
              <view class="finance-tools dealer-rule-row">
                <button v-if="voucher.has_attachment" class="dealer-button" :disabled="saving" @click="showAttachment(voucher.id)">
                  查看凭证
                </button>
                <template v-if="voucher.status === 'PENDING'">
                  <button class="dealer-button" :disabled="saving" @click="actionError = ''; review = { voucher, action: 'reject', reason: '' }">
                    退回
                  </button>
                  <button class="dealer-button dealer-button--primary" :disabled="saving" @click="actionError = ''; review = { voucher, action: 'confirm', reason: '' }">
                    确认到账
                  </button>
                </template>
                <button v-else-if="Number(voucher.unallocated) > 0" class="dealer-button dealer-button--primary" :disabled="saving" @click="openAllocation(voucher)">
                  分配核销
                </button>
              </view>
            </article>
          </template>
          <template v-else>
            <view v-if="!loading && !error && !receivables.length" class="dealer-empty">
              暂无未清应收
            </view>
            <view v-for="balance in balances" v-show="!loading && !error" :key="balance.accounting_store_id" class="dealer-paper dealer-block">
              <view class="dealer-summary-line">
                <strong>{{ names[balance.accounting_store_id] || `独立门店 ${balance.accounting_store_id}` }}</strong><text>未清 ¥{{ formatDealerMoney(balance.outstanding) }}</text>
              </view>
              <view class="dealer-micro dealer-rule-row">
                已核销 ¥{{ formatDealerMoney(balance.received) }} · 逾期 ¥{{ formatDealerMoney(balance.overdue) }}
              </view>
            </view>
            <article v-for="bill in receivables" v-show="!loading && !error" :key="bill.id" class="dealer-paper dealer-block">
              <view class="dealer-summary-line">
                <strong>{{ bill.receivable_no }}</strong><text>{{ bill.due_date ? `到期 ${bill.due_date}` : '未设到期日' }}</text>
              </view>
              <view class="dealer-micro dealer-rule-row">
                应收 ¥{{ formatDealerMoney(bill.total_amount) }} · 已核销 ¥{{ formatDealerMoney(bill.received_amount) }}
              </view>
              <navigator v-if="canReadOrders" class="dealer-button dealer-button--plain" :url="`/pages/staff/index?order=${encodeURIComponent(bill.sales_no)}`">
                {{ bill.sales_no }} · 查看订单
              </navigator>
            </article>
          </template>
          <button v-if="!error && (tab === 'payments' ? vouchers.length : receivables.length) < total" class="dealer-button" :disabled="loading || saving" @click="load(page + 1)">
            加载更多
          </button>
        </template>
      </template>
    </view>
  </view>
</template>

<style scoped>
.finance-shell {
  max-width: 760px;
}
.finance-tools {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.finance-tools > .dealer-button {
  margin: 0;
}
.dealer-account-row[aria-pressed='true'] {
  color: var(--dealer-accent);
  background: var(--dealer-accent-light);
}
</style>
