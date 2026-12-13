<script setup lang="ts">
import type { DealerOrder, DealerProfile, DealerQuote } from '@/api/dealer'
import { changeDealerQuote, dealerTaxLabel, fetchDealerOrders, fetchDealerQuotes, fetchSharedDealerQuote, formatDealerMoney } from '@/api/dealer'
import { staffRequest, staffSession } from '@/api/staff'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '报价单' } })

type MerchantQuote = DealerQuote & { is_owner?: boolean }
const user = useUserStore()
const quotes = ref<DealerQuote[]>([])
const current = ref<MerchantQuote>()
const linkedOrder = ref<Pick<DealerOrder, 'id' | 'sales_no'>>()
const page = ref(1)
const total = ref(0)
const loading = ref(false)
const downloading = ref(false)
const error = ref('')
const orderLookupFailed = ref(false)
const staff = ref(false)
const publicView = ref(false)
const permissions = ref<string[]>([])
const keyword = ref('')
const status = ref('')
const mine = ref(false)
const shareUrl = ref('')
const period = ref<{ store_id: number, from: string, to: string }>()
const browserInput = 'input'
const states: Record<string, string> = { DRAFT: '草稿', PENDING: '待审批', PUBLISHED: '待确认', ACCEPTED: '已接受', CONVERTED: '已转单', DECLINED: '已拒绝', REVOKED: '已撤销', EXPIRED: '已过期' }
const filterStates = computed(() => Object.entries(states).filter(([code]) => staff.value || !['DRAFT', 'PENDING'].includes(code)))
const editable = computed(() => current.value?.is_owner && ['DRAFT', 'PENDING'].includes(current.value.status))
const has = (permission: string) => permissions.value.includes('*') || permissions.value.includes(permission)
const quotePermission = (action: string) => has(`waimao.page.dealer_quotes.${action}`)
const canPublish = computed(() => current.value && (
  (current.value.status === 'DRAFT' && (quotePermission('approve') || (current.value.is_owner && quotePermission('publish'))))
  || (current.value.status === 'PENDING' && quotePermission('approve') && !current.value.is_owner)
))
const canRevoke = computed(() => current.value && ['DRAFT', 'PENDING', 'PUBLISHED', 'ACCEPTED'].includes(current.value.status)
  && (quotePermission('approve') || (current.value.is_owner && quotePermission('publish'))))
const dealerChannel = computed(() => (user.userInfo as DealerProfile).channels?.find(channel => channel.id === current.value?.dealer_store_id))
const canOrder = computed(() => staff.value ? has('waimao.page.dealer_orders.create') : dealerChannel.value?.abilities.includes('order'))
const today = new Date()
const currentDate = [today.getFullYear(), String(today.getMonth() + 1).padStart(2, '0'), String(today.getDate()).padStart(2, '0')].join('-')
const validQuote = computed(() => current.value && current.value.valid_until >= currentDate)
const canDownload = computed(() => !staff.value && !publicView.value && current.value && validQuote.value
  && ['PUBLISHED', 'ACCEPTED', 'CONVERTED'].includes(current.value.status))

function goBack() {
  if (current.value && !publicView.value) {
    current.value = undefined
    error.value = ''
    void load()
  }
  else if (getCurrentPages().length > 1) {
    uni.navigateBack()
  }
  else {
    uni.reLaunch({ url: staff.value ? '/pages/staff/index' : '/pages/index/index' })
  }
}

async function load(next = 1) {
  if (loading.value)
    return
  loading.value = true
  error.value = ''
  try {
    const filters = { status: status.value, keyword: keyword.value.trim() }
    const result = staff.value
      ? await staffRequest<{ records: DealerQuote[], total: number }>('/api/dealer-quotes', { query: { page: next, ...filters, ...period.value, mine: mine.value ? '1' : '0' } })
      : await fetchDealerQuotes(next, filters)
    quotes.value = next === 1 ? result.records : [...quotes.value, ...result.records]
    total.value = result.total
    page.value = next
  }
  catch (failure) {
    if (staff.value && !staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

async function openQuote(id: number) {
  loading.value = true
  error.value = ''
  orderLookupFailed.value = false
  shareUrl.value = ''
  linkedOrder.value = undefined
  try {
    current.value = staff.value
      ? (await staffRequest<{ quote: MerchantQuote }>('/api/dealer-quotes', { query: { id } })).quote
      : (await fetchDealerQuotes(1, { id })).records[0]
    if (current.value?.status === 'CONVERTED') {
      try {
        if (staff.value && has('waimao.page.dealer_orders.view'))
          linkedOrder.value = (await staffRequest<{ records: DealerOrder[] }>('/api/dealer-orders', { query: { quote_id: id, limit: 1 } })).records[0]
        else if (!staff.value && dealerChannel.value?.abilities.includes('orders'))
          linkedOrder.value = (await fetchDealerOrders(1, { quote_id: id, limit: 1 })).records[0]
      }
      catch {
        orderLookupFailed.value = true
      }
    }
    uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

const descriptions = {
  accept: '接受报价',
  decline: '拒绝报价',
  publish: '发布报价',
  revoke: '撤销报价',
}
async function change(action: keyof typeof descriptions) {
  const quote = current.value
  if (!quote || loading.value)
    return
  const dialog = await uni.showModal({ title: descriptions[action], content: quote.quotation_no })
  if (!dialog.confirm)
    return
  loading.value = true
  error.value = ''
  try {
    if (action === 'accept' || action === 'decline') {
      await changeDealerQuote(quote.id, action)
      await openQuote(quote.id)
      uni.showToast({ title: action === 'accept' ? '已接受报价' : '已拒绝报价', icon: 'success' })
    }
    else {
      const result = await staffRequest<{ share: string | null }>('/api/dealer-quotes/change', { method: 'POST', data: { id: quote.id, action } })
      await openQuote(quote.id)
      uni.showToast({ title: action === 'publish' ? '报价已发布' : '报价已撤销', icon: 'success' })
      // #ifdef H5
      if (result.share) {
        const url = new URL(window.location.href)
        url.hash = `/pages/dealer/quotes?share=${result.share}`
        shareUrl.value = url.href
      }
      // #endif
    }
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    loading.value = false
  }
}

function printQuote() {
  // #ifdef H5
  window.print()
  // #endif
}

// #ifdef H5
/** 下载当前经销商有权查看的报价原件。 */
async function downloadQuote(format: 'pdf' | 'xlsx') {
  const quote = current.value
  if (!quote || downloading.value)
    return
  downloading.value = true
  error.value = ''
  try {
    const fileType = format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    const response = await uni.request({ url: '/api/dealer/quotes', query: { id: quote.id, format }, responseType: 'arraybuffer' })
    if (response.statusCode !== 200 || !Object.entries(response.header).some(([name, value]) => name.toLowerCase() === 'content-type' && String(value).includes(fileType)))
      throw new Error('无法下载报价，请确认报价仍有效')
    const url = URL.createObjectURL(new Blob([response.data as ArrayBuffer], { type: fileType }))
    const link = document.createElement('a')
    link.href = url
    link.download = `${quote.quotation_no}.${format}`
    document.body.append(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    downloading.value = false
  }
}
// #endif

function copyShare() {
  uni.setClipboardData({
    data: shareUrl.value,
    success: () => uni.showToast({ title: '已复制分享链接', icon: 'success' }),
  })
}

onLoad(async (query) => {
  if (typeof query?.share === 'string') {
    publicView.value = true
    loading.value = true
    try {
      current.value = await fetchSharedDealerQuote(query.share)
    }
    catch (failure) {
      error.value = (failure as Error).message
    }
    finally {
      loading.value = false
    }
    return
  }
  staff.value = query?.staff === '1'
  if (typeof query?.from === 'string' && typeof query?.to === 'string')
    period.value = { store_id: Number(query.store_id ?? -1), from: query.from, to: query.to }
  try {
    if (staff.value) {
      if (!staffSession()) {
        uni.reLaunch({ url: '/pages/login/index?staff=1' })
        return
      }
      permissions.value = (await staffRequest<{ permissions: string[] }>('/api/user/info')).permissions
    }
    else {
      await user.fetchUserInfo()
    }
    if (Number(query?.id) > 0)
      await openQuote(Number(query?.id))
    else
      await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
})

onShow(() => {
  if (current.value?.status === 'ACCEPTED' && !publicView.value && !loading.value)
    void openQuote(current.value.id)
})
</script>

<template>
  <view class="dealer-screen">
    <main class="dealer-shell quote-shell">
      <header class="dealer-nav-head quote-ui">
        <button v-if="!publicView" class="dealer-nav-back" :disabled="loading" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />{{ current ? '报价列表' : '返回' }}
        </button>
        <h1 class="dealer-title">
          {{ current || publicView ? '报价单' : staff ? '报价管理' : '我的报价' }}
        </h1>
      </header>

      <view v-if="error" class="dealer-paper dealer-block dealer-error quote-ui" role="alert">
        {{ error }}
        <button v-if="!publicView && !current" class="dealer-button" @click="load()">
          重新加载
        </button>
      </view>
      <view v-if="loading" class="dealer-block dealer-micro quote-ui" role="status">
        正在读取报价…
      </view>

      <template v-if="current">
        <article class="dealer-paper dealer-block quote-document" aria-labelledby="quote-document-title">
          <header class="quote-document-head">
            <view>
              <h2 id="quote-document-title" class="dealer-heading">
                {{ current.format.title }}
              </h2>
              <view class="dealer-micro">
                {{ staff && current.channel ? `${current.format.company} · ${current.channel}` : current.format.company }}
              </view>
              <view v-if="current.format.company !== current.manufacturer" class="dealer-micro">
                {{ current.manufacturer }}
              </view>
            </view>
            <span class="dealer-pill" :class="{ 'dealer-pill--success': ['ACCEPTED', 'CONVERTED'].includes(current.status) }">{{ states[current.status] }}</span>
          </header>
          <dl class="quote-meta">
            <div>
              <dt>报价编号</dt><dd class="dealer-figure">
                {{ current.quotation_no }}
              </dd>
            </div>
            <div><dt>报价版本</dt><dd>第 {{ current.version }} 版</dd></div>
            <div><dt>报价客户</dt><dd>{{ current.customer }}</dd></div>
            <div>
              <dt>有效期至</dt><dd class="dealer-figure">
                {{ current.valid_until }}
              </dd>
            </div>
          </dl>
          <section aria-label="商品明细" class="quote-products">
            <h3>商品明细</h3>
            <view v-for="item in current.items" :key="`${item.id}:${item.unit_code}`" class="dealer-rule-row quote-product">
              <view>
                <strong>{{ item.name_zh }}</strong>
                <view v-if="item.sku_no || item.spec_zh" class="dealer-micro">
                  {{ item.sku_no }} {{ item.spec_zh }}
                </view>
                <view class="dealer-micro dealer-figure">
                  {{ item.quantity }} {{ item.unit_code }} × ¥{{ formatDealerMoney(item.price) }}
                  <text v-if="item.unit_factor && item.unit_factor > 1"> · 每单位 {{ item.unit_factor }} {{ item.base_unit }}</text>
                </view>
                <view v-if="item.suggested_retail_price" class="dealer-micro">
                  建议零售价 ¥{{ formatDealerMoney(item.suggested_retail_price) }}
                </view>
              </view>
              <strong class="dealer-figure">¥{{ formatDealerMoney(item.amount) }}</strong>
            </view>
          </section>
          <dl class="quote-totals dealer-figure">
            <div><dt>商品小计</dt><dd>¥{{ formatDealerMoney(current.total_amount) }}</dd></div>
            <div><dt>运费及杂费</dt><dd>¥{{ formatDealerMoney(current.other_fee_amount) }}</dd></div>
            <div><dt>折扣</dt><dd>¥{{ formatDealerMoney(current.discount_amount) }}</dd></div>
            <div v-if="current.tax">
              <dt>{{ dealerTaxLabel(current.tax) }}</dt><dd>¥{{ formatDealerMoney(current.tax.amount) }}</dd>
            </div>
            <div class="quote-grand">
              <dt>报价合计</dt><dd>¥{{ formatDealerMoney(current.final_amount) }}</dd>
            </div>
          </dl>
          <section v-if="current.remark" class="quote-terms">
            <h3>报价条款</h3>
            <p>{{ current.remark }}</p>
          </section>
        </article>
        <view v-if="orderLookupFailed" class="dealer-error dealer-block quote-ui" role="alert">
          关联订单暂时无法读取。<button class="dealer-button" @click="openQuote(current.id)">
            重试
          </button>
        </view>
        <view v-if="shareUrl" class="dealer-paper dealer-block quote-share quote-ui" role="status">
          <strong>报价已发布</strong>
          <view class="quote-actions">
            <button class="dealer-button" @click="copyShare">
              复制报价链接
            </button>
            <!-- #ifdef H5 -->
            <a class="dealer-button" :href="shareUrl" target="_blank" rel="noopener noreferrer">打开分享预览</a>
            <!-- #endif -->
          </view>
        </view>
        <view class="dealer-block quote-actions quote-ui" aria-label="报价操作">
          <template v-if="!staff && !publicView && current.status === 'PUBLISHED'">
            <button class="dealer-button dealer-button--primary" :disabled="loading || !validQuote" @click="change('accept')">
              接受报价
            </button>
            <button class="dealer-button" :disabled="loading || !validQuote" @click="change('decline')">
              拒绝报价
            </button>
          </template>
          <button v-if="staff && canPublish" class="dealer-button dealer-button--primary" :disabled="loading || !validQuote" @click="change('publish')">
            {{ current.status === 'PENDING' ? '通过审批并发布' : '发布报价' }}
          </button>
          <navigator v-if="staff && editable && quotePermission('update')" :url="`/pages/staff/assisted?mode=quote&id=${current.id}`" class="dealer-button">
            编辑报价
          </navigator>
          <navigator v-if="linkedOrder" :url="staff ? `/pages/staff/index?order=${linkedOrder.sales_no}` : `/pages/dealer/orders?id=${linkedOrder.id}`" class="dealer-button dealer-button--primary">
            查看已生成订单
          </navigator>
          <navigator
            v-else-if="!publicView && current.status === 'ACCEPTED' && canOrder && validQuote && !orderLookupFailed && !loading"
            :url="staff ? `/pages/staff/assisted?quote_id=${current.id}` : `/pages/dealer/checkout?store_id=${current.dealer_store_id}&quote_id=${current.id}`"
            class="dealer-button dealer-button--primary"
          >
            {{ staff ? '按报价代客下单' : '按报价订货' }}
          </navigator>
          <button v-if="staff && canRevoke && !linkedOrder" class="dealer-button" :disabled="loading" @click="change('revoke')">
            撤销报价
          </button>
          <!-- #ifdef H5 -->
          <template v-if="canDownload">
            <button class="dealer-button" :disabled="downloading" @click="downloadQuote('xlsx')">
              下载 Excel
            </button>
            <button class="dealer-button" :disabled="downloading" @click="downloadQuote('pdf')">
              下载 PDF
            </button>
          </template>
          <button class="dealer-button" @click="printQuote">
            打印
          </button>
          <!-- #endif -->
        </view>
        <p v-if="staff && current.status === 'PENDING'" class="dealer-micro dealer-block quote-ui">
          报价含折扣，须由其他有审批权限的人员审核。
        </p>
        <p v-else-if="!validQuote && !linkedOrder" class="dealer-micro dealer-block quote-ui">
          报价已超过有效期。
        </p>
      </template>

      <template v-else-if="!publicView">
        <view class="dealer-section-head quote-list-top dealer-block">
          <text class="dealer-micro">{{ total }} 张报价</text>
          <navigator v-if="staff && quotePermission('create')" url="/pages/staff/assisted?mode=quote" class="dealer-button dealer-button--primary">
            <text class="dealer-icon i-carbon-add" aria-hidden="true" />新建报价
          </navigator>
        </view>
        <view class="dealer-search dealer-block">
          <text class="dealer-icon i-carbon-search" aria-hidden="true" />
          <component :is="browserInput" type="search" aria-label="搜索报价" :placeholder="staff ? '报价单号或经销商' : '报价单号'" :value="keyword" @input="keyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="load()" />
          <button class="dealer-button" :disabled="loading" @click="load()">
            查询
          </button>
        </view>
        <view class="quote-filters dealer-block">
          <select v-model="status" class="dealer-control" aria-label="报价状态" :disabled="loading" @change="load()">
            <option value="">
              全部状态
            </option>
            <option v-for="[code, name] in filterStates" :key="code" :value="code">
              {{ name }}
            </option>
          </select>
          <label v-if="staff" class="quote-mine"><component :is="browserInput" type="checkbox" :checked="mine" :disabled="loading" @change="mine = ($event.target as HTMLInputElement).checked; load()" />只看我的</label>
        </view>
        <view v-if="period" class="dealer-section-head dealer-block">
          <text class="dealer-micro">发布于 {{ period.from }} 至 {{ period.to }}</text>
          <button class="dealer-button dealer-button--plain" :disabled="loading" @click="period = undefined; load()">
            取消期间筛选
          </button>
        </view>
        <view v-if="quotes.length" class="quote-records dealer-paper dealer-block">
          <button v-for="quote in quotes" :key="quote.id" class="dealer-account-row quote-record" :disabled="loading" @click="openQuote(quote.id)">
            <view>
              <strong class="dealer-figure">{{ quote.quotation_no }}</strong>
              <view v-if="staff" class="dealer-micro">
                {{ quote.customer }}
              </view>
              <view class="dealer-micro">
                有效期至 {{ quote.valid_until }}
              </view>
            </view>
            <view>
              <strong class="dealer-figure">¥{{ formatDealerMoney(quote.final_amount) }}</strong>
              <view><span class="dealer-pill" :class="{ 'dealer-pill--success': quote.status === 'ACCEPTED' }">{{ states[quote.status] }}</span></view>
            </view>
            <text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
          </button>
        </view>
        <view v-else-if="!loading && !error" class="dealer-empty">
          没有符合条件的报价
        </view>
        <button v-if="quotes.length < total" class="dealer-button dealer-block" :disabled="loading" @click="load(page + 1)">
          加载更多
        </button>
      </template>
    </main>
    <DealerNavigation v-if="!staff && !publicView" active="quotes" desktop-only />
  </view>
</template>

<style scoped>
.quote-shell {
  max-width: 770px;
}

.quote-document {
  border-top: 4px solid var(--dealer-accent);
}

.quote-document-head,
.quote-actions,
.quote-filters {
  display: flex;
  align-items: center;
  gap: 8px;
}

.quote-document-head {
  justify-content: space-between;
}

.quote-actions {
  flex-wrap: wrap;
}

.quote-meta,
.quote-totals {
  margin-block: 18px;
}

.quote-meta {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  padding: 12px;
  background: var(--dealer-control-fill);
  border-radius: var(--dealer-control-radius);
}

.quote-meta dt,
.quote-mine {
  color: var(--dealer-muted);
  font-size: 13px;
}

.quote-meta dd,
.quote-totals dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.quote-totals {
  margin: 0 0 0 auto;
  width: min(100%, 360px);
}

.quote-totals > div,
.quote-product {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 8px;
  align-items: baseline;
  padding-block: 6px;
}

.quote-totals .quote-grand {
  margin-top: 6px;
  color: var(--dealer-accent);
  font-size: 20px;
  font-weight: 700;
  border-top: 1px solid var(--dealer-rule);
}

.quote-products h3,
.quote-terms h3 {
  margin: 0;
  font-size: 15px;
}

.quote-product strong {
  overflow-wrap: anywhere;
}

.quote-terms p {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.quote-filters .dealer-control {
  width: auto;
  margin-top: 0;
}

.quote-mine {
  min-height: 44px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  cursor: pointer;
}

.quote-records {
  padding-block: 0;
}

.quote-record {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto 16px;
  gap: 8px;
  padding-block: 12px;
  overflow-wrap: anywhere;
}

.quote-record > :nth-child(2) {
  text-align: right;
}

.quote-record > .dealer-icon {
  width: 16px;
}

@media print {
  .quote-shell {
    padding: 0;
  }

  .quote-ui {
    display: none !important;
  }

  .quote-document {
    border: 0;
    padding: 0;
    margin: 0;
    box-shadow: none;
  }

  .quote-product,
  .quote-totals {
    break-inside: avoid;
  }
}
</style>
