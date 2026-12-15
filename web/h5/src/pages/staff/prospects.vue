<script setup lang="ts">
import CustomerCare from '@/components/customer-care.vue'
import DealerSearchInput from '@/components/dealer-search-input.vue'
import { formatDealerMoney } from '@/api/dealer'
import { staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '我的经销商' } })

interface Prospect { id: number, name_zh: string, customer_no?: string, dealer_status: 'NONE' | 'PENDING' | 'ACTIVE' | 'DISABLED' }
interface CustomerActivity extends Prospect {
  contact_name: string
  phone: string
  dealer_price_level_name: string
  owner_name: string
  dealer_last_order_date: string
  latest_follow_at: string
  dealer_month_amount: string
  dealer_unpaid_amount: string
}
interface Application {
  id: number
  status: 'INVITED' | 'PENDING' | 'APPROVED' | 'REJECTED' | 'EXPIRED'
  name: string
  username: string
  phone: string
  review_reason: string
  updated_at: string
  expires_at: string
}
interface Store { id: number, name: string, enabled: number }
type Action = 'issue' | 'approve' | 'reject'
const accounts = '/api/dealer-accounts'
const application = `${accounts}/application`
const browserInput = 'input'
const browserTextarea = 'textarea'
const labels = { INVITED: '待客户申请', PENDING: '待审核', APPROVED: '已通过', REJECTED: '已拒绝', EXPIRED: '已失效' }
const appTone = { INVITED: 'dealer-pill--accent', PENDING: 'dealer-pill--transfer', APPROVED: 'dealer-pill--success', REJECTED: 'dealer-pill--danger', EXPIRED: '' } as const
const statuses = { NONE: '待开通', PENDING: '待审核', ACTIVE: '已启用', DISABLED: '已停用' }
const dealerTone = { NONE: '', PENDING: 'dealer-pill--transfer', ACTIVE: 'dealer-pill--success', DISABLED: 'dealer-pill--danger' } as const
const permissions = ref<string[]>([])
const has = (permission: string) => permissions.value.some(item => item === permission || item === '*')
const canCreate = computed(() => has('waimao.page.custom_list.create'))
const canSeeCustomers = computed(() => has('waimao.page.custom_list.view'))
const canFollow = computed(() => has('waimao.page.custom_list.update'))
const canSeeApplications = computed(() => has('waimao.page.dealer_accounts.view'))
const canReview = computed(() => has('waimao.page.dealer_accounts.update'))
const canOrder = computed(() => has('waimao.page.dealer_orders.create'))
const canQuote = computed(() => has('waimao.page.dealer_quotes.create'))
const canAssign = computed(() => has('waimao.page.sales_stores.view') && (has('waimao.page.sales_stores.assign') || has('waimao.page.sales_stores.update')))
const tab = ref<'directory' | 'applications' | 'accounts'>('applications')
const dealerFocus = ref('')
const activity = ref({ orders: false, balances: false })
const filters = computed(() => [
  { value: '', label: '全部' },
  { value: 'follow', label: '待跟进' },
  ...(activity.value.balances ? [{ value: 'unpaid', label: '待回款' }] : []),
  ...(activity.value.orders ? [{ value: 'inactive', label: '长期未订货' }] : []),
  { value: 'pending', label: '待审核' },
  { value: 'active', label: '已启用' },
  { value: 'disabled', label: '已停用' },
])
const keyword = ref('')
let search = ''
let page = 1
const rows = ref<Prospect[]>([])
const dealers = ref<CustomerActivity[]>([])
const total = ref(0)
const current = ref<Prospect>()
const records = ref<Application[]>([])
const following = ref<CustomerActivity>()
const followMethods = ref<{ value: string, label: string }[]>([])
const followForm = reactive({ follow_method_code: '', content: '' })
const editing = ref(false)
const customer = reactive({ name_zh: '', contact_name: '', phone: '' })
const stores = ref<Store[]>([])
const storeId = ref(0)
const code = ref('')
const invitation = ref('')
const review = ref<Application>()
const reason = ref('')
const care = ref(false)
const busy = ref(false)
const error = ref('')
const notice = ref('')

async function run(work: () => Promise<void>) {
  if (busy.value)
    return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await work()
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

async function load(next = 1) {
  await run(async () => {
    const term = next === 1 ? keyword.value.trim() : search
    const pagination = { page: next, limit: 20, keyword: term }
    if (tab.value === 'directory') {
      const result = await staffRequest<{ records: CustomerActivity[], total: number }>('/api/customers', {
        query: { ...pagination, dealer_view: 1, dealer_focus: dealerFocus.value },
      })
      dealers.value = next === 1 ? result.records : [...dealers.value, ...result.records]
      total.value = result.total
    }
    else {
      const result = await staffRequest<{ records: Prospect[], total: number }>(accounts, {
        query: { ...pagination, ...(tab.value === 'applications' ? { applications: 1 } : {}) },
      })
      rows.value = next === 1 ? result.records : [...rows.value, ...result.records]
      total.value = result.total
    }
    search = term
    page = next
  })
}

async function refresh() {
  const { records: data } = await staffRequest<{ records: Application[] }>(application, { query: { customer_id: current.value!.id } })
  records.value = data
  if (data[0]?.status === 'APPROVED')
    current.value!.dealer_status = 'ACTIVE'
}

/** 切换工作列表时保留搜索词，从第一页读取。 */
function switchTab(next: typeof tab.value) {
  tab.value = next
  void load()
}

/** 经营筛选保留当前输入的客户关键字。 */
function selectDealerFocus(value: string) {
  dealerFocus.value = value
  void load()
}

/** 保存后刷新经营列表，让已跟进的客户及时退出待跟进筛选。 */
async function saveFollow() {
  const customerId = following.value?.id
  await run(async () => {
    await staffRequest('/api/customers/follow/save', { method: 'POST', data: { customer_id: customerId, ...followForm } })
    following.value = undefined
  })
  if (!error.value) {
    await load()
    notice.value = '跟进已记录'
  }
}

async function open(row: Prospect) {
  await run(async () => {
    records.value = []
    code.value = ''
    invitation.value = ''
    storeId.value = 0
    review.value = undefined
    current.value = row
    await refresh()
  })
}

async function create() {
  await run(async () => {
    const result = await staffRequest<{ id: number }>('/api/customers/save', { method: 'POST', data: customer })
    current.value = { id: result.id, name_zh: customer.name_zh.trim(), dealer_status: 'NONE' }
    records.value = []
    code.value = ''
    invitation.value = ''
    review.value = undefined
    editing.value = false
    Object.assign(customer, { name_zh: '', contact_name: '', phone: '' })
    notice.value = '客户档案已建立'
  })
}

async function change(action: Action) {
  await run(async () => {
    const result = await staffRequest<{ code?: string, invitation?: string }>(application, { method: 'POST', data: { customer_id: current.value!.id, action, id: review.value?.id, reason: reason.value.trim() || (action === 'approve' ? '审核通过' : '') } })
    code.value = result.code ?? ''
    invitation.value = result.invitation ?? ''
    if (action === 'approve')
      current.value!.dealer_status = 'ACTIVE'
    review.value = undefined
    reason.value = ''
    notice.value = action === 'issue' ? '申请口令已生成' : action === 'approve' ? '申请已通过' : '申请已拒绝'
    await refresh()
  })
}

async function assign() {
  await run(async () => {
    await staffRequest('/api/channel-customers/save', { method: 'POST', data: { store_id: storeId.value, customer_id: current.value!.id, reason: '移动端拓客加入门店', attach_only: true } })
    notice.value = `已加入${stores.value.find(store => store.id === storeId.value)?.name}`
    storeId.value = 0
  })
}

function copyCode(value: string) {
  uni.setClipboardData({
    data: value,
    success: () => uni.showToast({ title: '已复制到剪贴板', icon: 'success' }),
  })
}

function goBack() {
  if (care.value) {
    care.value = false
    return
  }
  if (following.value) {
    following.value = undefined
    return
  }
  if (editing.value) {
    editing.value = false
    return
  }
  if (current.value) {
    current.value = undefined
    void load()
    return
  }
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/staff/index' })
}

let initialized = false
onShow(async () => {
  if (!initialized) {
    await run(async () => {
      permissions.value = (await staffRequest<{ permissions: string[] }>('/api/user/info')).permissions
      if (canSeeCustomers.value) {
        const meta = await staffRequest<{ dealerActivity: typeof activity.value, followMethodOptions: typeof followMethods.value }>('/api/customers/meta')
        activity.value = meta.dealerActivity
        followMethods.value = meta.followMethodOptions
        tab.value = 'directory'
      }
      if (canAssign.value) {
        const all: Store[] = []
        for (let next = 1; ; next++) {
          const result = await staffRequest<{ records: Store[], total: number }>('/api/stores', { query: { page: next, limit: 100 } })
          all.push(...result.records)
          if (all.length >= result.total)
            break
        }
        stores.value = all.filter(store => store.enabled)
      }
      initialized = true
    })
  }
  if (staffSession() && !error.value && !following.value && !editing.value && !current.value && (canSeeCustomers.value || canSeeApplications.value))
    await load()
})
</script>

<template>
  <view class="dealer-screen">
    <main class="dealer-shell prospects-shell">
      <header class="market-page-head">
        <view class="dealer-nav-head">
          <button class="dealer-nav-back" @click="goBack">
            <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />{{ care || following || editing || current ? '返回' : '工作台' }}
          </button>
          <h1 class="dealer-title">
            {{ care ? '客户经营' : '我的经销商' }}
          </h1>
        </view>
        <button v-if="!care && canCreate && !following && !editing && !current" class="dealer-button dealer-button--primary" :disabled="busy" @click="editing = true">
          <text class="dealer-icon i-carbon-add" aria-hidden="true" />登记经销商
        </button>
      </header>
      <CustomerCare v-if="care && canSeeCustomers" :methods="followMethods" :editable="canFollow" @saved="load()" />
      <button v-else-if="canSeeCustomers && !following && !editing && !current" class="dealer-button dealer-block" @click="care = true">
        客户经营
      </button>
      <p v-if="!care && error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </p>
      <view v-if="busy && !dealers.length && !rows.length" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在加载经销商">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <p v-else-if="busy" class="dealer-micro dealer-block" role="status">
        正在处理…
      </p>
      <p v-if="!care && notice" class="dealer-banner dealer-banner--success dealer-block" role="status">
        {{ notice }}
      </p>

      <section v-if="following" class="dealer-paper dealer-block">
        <h2 class="dealer-heading">
          跟进 {{ following.name_zh }}
        </h2>
        <label class="dealer-field">
          跟进方式
          <select v-model="followForm.follow_method_code" class="dealer-input" :disabled="busy">
            <option disabled value="">请选择</option>
            <option v-for="item in followMethods" :key="item.value" :value="item.value">{{ item.label }}</option>
          </select>
        </label>
        <label class="dealer-field">
          跟进内容
          <!-- #ifdef H5 -->
          <component :is="browserTextarea" :value="followForm.content" class="dealer-input" aria-label="跟进内容" maxlength="3000" :disabled="busy" @input="followForm.content = ($event.target as HTMLTextAreaElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <textarea v-model="followForm.content" class="dealer-input" aria-label="跟进内容" :maxlength="3000" :disabled="busy" />
          <!-- #endif -->
        </label>
        <div class="prospect-actions dealer-block">
          <button class="dealer-button" :disabled="busy" @click="following = undefined">
            返回
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="busy || !followForm.follow_method_code || !followForm.content.trim()" @click="saveFollow">
            保存跟进
          </button>
        </div>
      </section>

      <section v-else-if="editing" class="dealer-paper dealer-block">
        <h2 class="dealer-heading">
          登记新客户
        </h2>
        <label class="dealer-field">经销商名称
          <!-- #ifdef H5 -->
          <component :is="browserInput" :value="customer.name_zh" aria-label="经销商名称" maxlength="255" :disabled="busy" required @input="customer.name_zh = ($event.target as HTMLInputElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <input v-model="customer.name_zh" aria-label="经销商名称" class="dealer-input" :maxlength="255" :disabled="busy" required>
          <!-- #endif -->
        </label>
        <label class="dealer-field">联系人（选填）<input v-model="customer.contact_name" aria-label="联系人" class="dealer-input" :maxlength="80" :disabled="busy"></label>
        <label class="dealer-field">联系电话（选填）<input v-model="customer.phone" aria-label="联系电话" class="dealer-input" type="tel" :maxlength="24" :disabled="busy"></label>
        <div class="prospect-actions dealer-block">
          <button class="dealer-button" :disabled="busy" @click="editing = false">
            返回
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="busy || !customer.name_zh.trim()" @click="create">
            保存客户
          </button>
        </div>
      </section>

      <template v-else-if="current">
        <section class="dealer-paper dealer-block">
          <div class="dealer-section-head">
            <h2 class="dealer-heading">
              {{ current.name_zh }}
            </h2>
            <button class="dealer-button" :disabled="busy" @click="current = undefined; load()">
              返回列表
            </button>
          </div>
          <p class="dealer-micro">
            {{ current.customer_no }} {{ current.dealer_status === 'ACTIVE' ? '已启用' : '开户申请' }}
          </p>
          <div class="prospect-actions dealer-block">
            <button class="dealer-button" :disabled="busy" @click="run(refresh)">
              刷新申请
            </button>
            <button v-if="canReview && current.dealer_status !== 'ACTIVE' && !records.some(item => item.status === 'PENDING')" class="dealer-button dealer-button--primary" :disabled="busy" @click="change('issue')">
              {{ records[0]?.status === 'INVITED' ? '重发申请口令' : '生成申请口令' }}
            </button>
          </div>
          <div v-if="code" class="dealer-rule-row dealer-block">
            <p class="prospect-code dealer-figure">
              {{ code }}
            </p>
            <p class="dealer-micro">
              经销商可在登录页凭口令申请，7 天内有效。
            </p>
            <button class="dealer-button" @click="copyCode(code)">
              复制申请口令
            </button>
          </div>
          <div v-if="invitation" class="dealer-rule-row dealer-block">
            <p class="prospect-code dealer-figure">
              {{ invitation }}
            </p>
            <p class="dealer-micro">
              将开通口令交给经销商设置账号密码。
            </p>
            <button class="dealer-button" @click="copyCode(invitation)">
              复制开通口令
            </button>
          </div>
          <div v-for="item in records" :key="item.id" class="dealer-rule-row dealer-block">
            <div class="dealer-summary-line">
              <span class="dealer-pill" :class="appTone[item.status]">{{ labels[item.status] }}</span><span class="dealer-micro dealer-figure">{{ item.updated_at }}</span>
            </div>
            <p v-if="item.name">
              {{ item.name }} · {{ item.username }} · {{ item.phone }}
            </p>
            <p v-if="item.status === 'INVITED'" class="dealer-micro">
              有效期至 {{ item.expires_at }}
            </p>
            <p v-if="item.review_reason" class="dealer-micro">
              审核说明 {{ item.review_reason }}
            </p>
            <button v-if="canReview && item.status === 'PENDING' && review?.id !== item.id" class="dealer-button dealer-block" :disabled="busy" @click="review = item; reason = ''">
              审核申请
            </button>
            <div v-if="review?.id === item.id">
              <label class="dealer-field">审核说明
                <!-- #ifdef H5 -->
                <component :is="browserTextarea" :value="reason" aria-label="审核说明" maxlength="500" :disabled="busy" @input="reason = ($event.target as HTMLTextAreaElement).value" />
                <!-- #endif -->
                <!-- #ifndef H5 -->
                <textarea v-model="reason" aria-label="审核说明" :maxlength="500" :disabled="busy" />
                <!-- #endif -->
              </label>
              <div class="prospect-actions dealer-block">
                <button class="dealer-button dealer-button--danger" :disabled="busy || !reason.trim()" @click="change('reject')">
                  拒绝申请
                </button>
                <button class="dealer-button dealer-button--primary" :disabled="busy" @click="change('approve')">
                  通过申请
                </button>
              </div>
            </div>
          </div>
        </section>
        <section v-if="current.dealer_status === 'ACTIVE' && stores.length" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            门店接单
          </h2>
          <label class="dealer-field">接单门店
            <select v-model.number="storeId" aria-label="接单门店" :disabled="busy">
              <option :value="0" disabled>选择门店</option>
              <option v-for="store in stores" :key="store.id" :value="store.id">{{ store.name }}</option>
            </select>
          </label>
          <button class="dealer-button dealer-button--primary dealer-block" :disabled="busy || !storeId" @click="assign">
            加入门店
          </button>
        </section>
      </template>

      <template v-else-if="!care">
        <div class="prospect-actions dealer-block">
          <button v-if="canSeeCustomers" class="dealer-button" :class="{ 'dealer-button--primary': tab === 'directory' }" :disabled="busy" :aria-pressed="tab === 'directory'" @click="switchTab('directory')">
            经销商经营
          </button>
          <button v-if="canSeeApplications" class="dealer-button" :class="{ 'dealer-button--primary': tab === 'applications' }" :disabled="busy" :aria-pressed="tab === 'applications'" @click="switchTab('applications')">
            开户申请
          </button>
          <button v-if="canSeeApplications && !canSeeCustomers" class="dealer-button" :class="{ 'dealer-button--primary': tab === 'accounts' }" :disabled="busy" :aria-pressed="tab === 'accounts'" @click="switchTab('accounts')">
            已启用
          </button>
        </div>
        <div class="dealer-search dealer-block">
          <text class="dealer-icon i-carbon-search" aria-hidden="true" />
          <DealerSearchInput v-model="keyword" label="查询经销商" :placeholder="tab === 'directory' ? '名称 / 联系人 / 电话' : '经销商名称或编号'" :disabled="busy" @confirm="load()" />
          <button class="dealer-button" :disabled="busy" @click="load()">
            查询
          </button>
        </div>
        <template v-if="tab === 'directory'">
          <div class="prospect-filters dealer-block" aria-label="经销商经营状态">
            <button v-for="item in filters" :key="item.value" class="dealer-button prospect-filter-chip" :class="{ 'dealer-button--primary': dealerFocus === item.value }" :aria-pressed="dealerFocus === item.value" :disabled="busy" @click="selectDealerFocus(item.value)">
              {{ item.label }}
            </button>
          </div>
          <article v-for="row in dealers" :key="row.id" class="dealer-paper dealer-block prospect-card">
            <div class="dealer-summary-line">
              <strong>{{ row.name_zh }}</strong>
              <span class="dealer-pill" :class="dealerTone[row.dealer_status]">{{ statuses[row.dealer_status] }}</span>
            </div>
            <p class="dealer-micro">
              {{ row.customer_no }} · {{ row.dealer_price_level_name || '标准价' }} · {{ row.owner_name }}
            </p>
            <p v-if="row.phone" class="dealer-micro">
              {{ row.contact_name }} ·
              <!-- #ifdef H5 -->
              <a class="prospect-tel" :href="`tel:${row.phone.replace(/[() -]/g, '')}`">{{ row.phone }}</a>
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <text>{{ row.phone }}</text>
              <!-- #endif -->
            </p>
            <div v-if="activity.orders || activity.balances" class="prospect-amounts dealer-rule-row">
              <div v-if="activity.orders">
                <span class="dealer-micro">本月订货</span>
                <strong class="dealer-figure">¥{{ formatDealerMoney(row.dealer_month_amount) }}</strong>
              </div>
              <div v-if="activity.balances">
                <span class="dealer-micro">未结应收</span>
                <strong class="dealer-figure">¥{{ formatDealerMoney(row.dealer_unpaid_amount) }}</strong>
              </div>
            </div>
            <div class="dealer-micro prospect-history">
              <span v-if="activity.orders">最近订货 {{ row.dealer_last_order_date || '暂无' }}</span>
              <span>最近跟进 {{ row.latest_follow_at?.slice(0, 10) || '暂无' }}</span>
            </div>
            <div class="prospect-actions dealer-block">
              <button v-if="canFollow" class="dealer-button" :disabled="busy" @click="following = row; followForm.follow_method_code = ''; followForm.content = ''">
                添加跟进
              </button>
              <button v-if="canSeeApplications && row.dealer_status !== 'DISABLED'" class="dealer-button" :disabled="busy" @click="open(row)">
                查看开户
              </button>
              <navigator v-if="canQuote && row.dealer_status === 'ACTIVE' && row.customer_no" class="dealer-button" :url="`/pages/staff/assisted?mode=quote&customer_no=${encodeURIComponent(row.customer_no)}`">
                报价
              </navigator>
              <navigator v-if="canOrder && row.dealer_status === 'ACTIVE' && row.customer_no" class="dealer-button" :url="`/pages/staff/assisted?customer_no=${encodeURIComponent(row.customer_no)}`">
                代客下单
              </navigator>
            </div>
          </article>
        </template>
        <template v-else>
          <button v-for="row in rows" :key="row.id" class="dealer-paper dealer-block dealer-record" :disabled="busy" @click="open(row)">
            <span class="dealer-summary-line"><strong>{{ row.name_zh }}</strong><span class="dealer-micro">{{ row.customer_no }}</span></span>
          </button>
        </template>
        <p v-if="!busy && !total && !error" class="dealer-empty">
          当前搜索范围内没有经销商。
        </p>
        <button v-if="(tab === 'directory' ? dealers.length : rows.length) < total" class="dealer-button dealer-block" :disabled="busy" @click="load(page + 1)">
          加载更多
        </button>
      </template>
    </main>
  </view>
</template>

<style scoped>
.prospects-shell {
  --dealer-measure: var(--staff-measure);
}
.prospect-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.prospect-code {
  overflow-wrap: anywhere;
  font-weight: 650;
}
.prospect-filters {
  display: flex;
  flex-wrap: nowrap;
  gap: var(--space-2);
  overflow-x: auto;
  padding-bottom: 4px;
}
.prospect-filter-chip {
  min-height: 36px;
  padding-inline: 12px;
  font-size: 13px;
}
.prospect-history,
.prospect-amounts {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.prospect-amounts > div {
  display: grid;
  flex: 1 1 112px;
}
.prospect-card .dealer-pill,
.dealer-record .dealer-pill {
  flex-shrink: 0;
}
.prospect-card strong,
.dealer-record strong {
  overflow-wrap: anywhere;
}
.prospect-tel {
  color: var(--dealer-accent);
  text-decoration: underline;
}
.dealer-record {
  padding: var(--space-3) var(--space-4);
}
</style>
