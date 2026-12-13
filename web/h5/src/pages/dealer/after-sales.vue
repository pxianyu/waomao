<script setup lang="ts">
import DealerSearchInput from '@/components/dealer-search-input.vue'
import type { DealerProfile } from '@/api/dealer'
import { fetchDealerReturnList, formatDealerMoney, dealerReturnKinds as kinds, dealerReturnStatuses as statuses } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '售后记录' } })

const user = useUserStore()
const canApply = computed(() => {
  const profile = user.userInfo as DealerProfile
  return profile.afterSalesEnabled && profile.channels.some(channel =>
    channel.abilities.includes('orders') && channel.abilities.includes('after_sales'))
})
const filters = [{ code: '', label: '全部' }, { code: 'PROCESSING', label: '处理中' }, ...Object.entries(statuses).map(([code, label]) => ({ code, label }))]
const status = ref('')
const keyword = ref('')
const appliedKeyword = ref('')
const month = ref('')
const page = ref(1)
const detail = ref<Awaited<ReturnType<typeof fetchDealerReturnList>>['records'][number]>()
const result = ref<Awaited<ReturnType<typeof fetchDealerReturnList>>>()
const loading = ref(false)
const error = ref('')

/** 回到售后列表时刷新状态，便于核对验收、退款及补发进度。 */
async function load(next = page.value) {
  loading.value = true
  error.value = ''
  try {
    result.value = await fetchDealerReturnList({
      page: next,
      keyword: appliedKeyword.value || undefined,
      status: status.value || undefined,
      month: month.value || undefined,
    })
    page.value = next
  }
  catch {
    error.value = '读取售后记录失败，请重试。'
  }
  finally {
    loading.value = false
  }
}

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
    uni.reLaunch({ url: '/pages/dealer/members' })
}

function search() {
  appliedKeyword.value = keyword.value.trim()
  load(1)
}

onShow(async () => {
  await user.fetchUserInfo()
  await load()
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell">
      <header v-if="detail" class="dealer-nav-head">
        <button class="dealer-nav-back" @click="detail = undefined; load()">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />售后记录
        </button>
        <h1 class="dealer-title">
          售后详情
        </h1>
      </header>
      <header v-else class="market-page-head">
        <view class="dealer-nav-head">
          <button class="dealer-nav-back" @click="goBack">
            <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
          </button>
          <h1 class="dealer-title">
            售后记录
          </h1>
        </view>
        <navigator v-if="canApply" class="dealer-button dealer-button--primary" url="/pages/dealer/orders">
          去订单申请
        </navigator>
      </header>

      <article v-if="detail" class="dealer-paper dealer-block" aria-label="售后详情">
        <view class="dealer-summary-line">
          <strong>{{ kinds[detail.kind] }} #{{ detail.id }}</strong>
          <text class="dealer-pill" :class="statusTone(detail.status)">{{ statuses[detail.status] }}</text>
        </view>
        <view class="dealer-micro">
          {{ detail.sales_no }} · 发货批次 {{ detail.shipment_id }} · {{ detail.created_at }}
        </view>
        <view v-for="product in detail.items" :key="product.id" class="dealer-summary-line dealer-rule-row">
          <text>{{ product.name_zh }}</text>
          <text class="dealer-figure">× {{ product.quantity }} {{ product.unit_code }}</text>
        </view>
        <view class="dealer-block">
          <text>申请原因</text>
          <view class="dealer-micro">
            {{ detail.reason }}
          </view>
        </view>
        <view class="after-detail-actions dealer-rule-row dealer-block">
          <text v-if="Number(detail.refund_amount) > 0" class="dealer-figure">退款 ¥{{ formatDealerMoney(detail.refund_amount) }}</text>
          <navigator class="dealer-button dealer-button--plain" :url="`/pages/dealer/orders?id=${detail.order_id}&return_id=${detail.id}`">
            查看原订单
          </navigator>
          <navigator v-if="detail.exchange_order_id" class="dealer-button dealer-button--plain after-wrap-btn" :url="`/pages/dealer/orders?id=${detail.exchange_order_id}`">
            查看换出单 · 差额 ¥{{ formatDealerMoney(detail.exchange_difference ?? '0') }}
          </navigator>
        </view>
      </article>
      <section v-else class="dealer-paper dealer-block" aria-label="筛选售后记录">
        <view class="dealer-search" role="search">
          <text class="dealer-icon i-carbon-search" aria-hidden="true" />
          <DealerSearchInput v-model="keyword" placeholder="搜索售后单、订单或商品" label="搜索售后单" :disabled="loading" @confirm="search" />
          <button class="dealer-button" :disabled="loading" @click="search">
            查询
          </button>
        </view>
        <view class="after-filters dealer-rule-row dealer-block">
          <label class="dealer-field">
            <select v-model="status" aria-label="售后状态" :disabled="loading" @change="load(1)">
              <option v-for="filter in filters" :key="filter.code" :value="filter.code">
                {{ filter.label }}
              </option>
            </select>
          </label>
          <picker mode="date" fields="month" :value="month" :disabled="loading" @change="month = String($event.detail.value); load(1)">
            <view class="dealer-button dealer-button--plain">
              {{ month || '全部月份' }}
            </view>
          </picker>
          <button v-if="month" class="dealer-button dealer-button--plain" :disabled="loading" @click="month = ''; load(1)">
            清除月份
          </button>
        </view>
      </section>

      <template v-if="!detail">
        <view v-if="loading" class="dealer-paper dealer-block" role="status">
          正在读取售后记录…
        </view>
        <button v-else-if="error" class="dealer-button dealer-button--plain dealer-block" @click="load()">
          {{ error }}
        </button>
        <template v-else-if="result?.total">
          <article v-for="item in result.records" :key="item.id" class="dealer-paper dealer-block">
            <view class="dealer-summary-line">
              <strong>{{ kinds[item.kind] }} #{{ item.id }}</strong>
              <text class="dealer-pill" :class="statusTone(item.status)">{{ statuses[item.status] }}</text>
            </view>
            <view class="dealer-micro">
              {{ item.sales_no }} · {{ item.created_at }}
            </view>
            <view v-for="product in item.items" :key="product.id" class="dealer-summary-line">
              <text>{{ product.name_zh }}</text>
              <text class="dealer-figure">× {{ product.quantity }} {{ product.unit_code }}</text>
            </view>
            <view class="dealer-micro">
              {{ item.reason }}
            </view>
            <view class="dealer-summary-line dealer-rule-row">
              <text v-if="Number(item.refund_amount) > 0" class="dealer-figure">退款 ¥{{ formatDealerMoney(item.refund_amount) }}</text>
              <button class="dealer-button dealer-button--plain" @click="detail = item">
                查看详情
              </button>
            </view>
          </article>
          <view v-if="result.total > 10" class="dealer-summary-line dealer-block" aria-label="售后记录分页">
            <button class="dealer-button dealer-button--plain" :disabled="page === 1" @click="load(page - 1)">
              上一页
            </button>
            <text>{{ page }} / {{ Math.ceil(result.total / 10) }}</text>
            <button class="dealer-button dealer-button--plain" :disabled="page * 10 >= result.total" @click="load(page + 1)">
              下一页
            </button>
          </view>
        </template>
        <view v-else class="dealer-paper dealer-block">
          暂无符合条件的售后记录
        </view>
      </template>
    </main>
    <DealerNavigation active="orders" />
  </view>
</template>

<style scoped>
.after-filters,
.after-detail-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.after-detail-actions {
  justify-content: space-between;
}

.after-wrap-btn {
  white-space: normal;
  text-align: left;
}

.after-filters {
  padding-bottom: 0;
}

.after-filters .dealer-field,
.after-filters .dealer-field select {
  margin: 0;
}

.after-filters .dealer-button {
  margin: 0;
}
</style>
