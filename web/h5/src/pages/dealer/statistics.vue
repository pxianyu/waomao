<script setup lang="ts">
import type { DealerPurchaseStatistics } from '@/api/dealer'
import { fetchDealerPurchaseStatistics, formatDealerMoney } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '采购统计' } })

const user = useUserStore()
const channels = computed(() => user.userInfo.channels?.filter(channel => channel.abilities.includes('orders')) ?? [])
const storeId = ref<number>()
const from = ref('')
const to = ref('')
const page = ref(1)
const statistics = ref<DealerPurchaseStatistics>()
const loading = ref(true)
const error = ref('')
const moreError = ref('')
const invalidDates = computed(() => Boolean(from.value && to.value && to.value < from.value))
const incompleteDates = computed(() => !from.value || !to.value)
const filtersChanged = computed(() => statistics.value && (statistics.value.from !== from.value || statistics.value.to !== to.value))
const quantityFormat = new Intl.NumberFormat('zh-CN', { maximumFractionDigits: 4 })
// #ifdef H5
const browserInput = 'input'
// #endif

/** 日期编辑只改变查询条件，分页和下钻始终对应已查询的区间。 */
async function load(next = 1) {
  if (storeId.value === undefined || invalidDates.value)
    return
  loading.value = true
  error.value = ''
  moreError.value = ''
  if (next === 1)
    statistics.value = undefined
  try {
    const result = await fetchDealerPurchaseStatistics(storeId.value, next, from.value, to.value)
    if (next > 1 && statistics.value) {
      result.records = [...statistics.value.records, ...result.records]
    }
    else {
      from.value = result.from
      to.value = result.to
    }
    statistics.value = result
    page.value = next
  }
  catch {
    if (next > 1)
      moreError.value = '更多商品读取失败，请重试。'
    else
      error.value = '采购统计读取失败，请重试。'
  }
  finally {
    loading.value = false
  }
}

async function initialize() {
  loading.value = true
  error.value = ''
  try {
    await user.fetchUserInfo()
    const requested = storeId.value ?? user.dealerChannel?.id
    storeId.value = channels.value.find(channel => channel.id === requested)?.id ?? channels.value[0]?.id
    if (storeId.value !== undefined)
      await load()
  }
  catch {
    error.value = '账号信息读取失败，请重试。'
  }
  finally {
    loading.value = false
  }
}

function selectChannel(id: number) {
  storeId.value = id
  if (invalidDates.value || incompleteDates.value) {
    from.value = statistics.value?.from ?? ''
    to.value = statistics.value?.to ?? ''
  }
  load()
}

function ordersUrl(result: DealerPurchaseStatistics, item?: DealerPurchaseStatistics['records'][number]) {
  const url = `/pages/dealer/orders?store_id=${storeId.value}&from=${result.from}&to=${result.to}&confirmed=1`
  return item ? `${url}&product_id=${item.product_id}&unit_code=${encodeURIComponent(item.unit_code ?? '')}` : url
}

onLoad((query) => {
  if (query?.store_id !== undefined)
    storeId.value = Number(query.store_id)
  initialize()
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell">
      <header class="market-page-head">
        <h1 class="dealer-title">
          采购统计
        </h1>
        <navigator class="dealer-button" url="/pages/dealer/members" open-type="redirect">
          我的账户
        </navigator>
      </header>

      <section v-if="channels.length && storeId !== undefined" class="dealer-paper dealer-block stats-filters" aria-label="统计筛选">
        <label class="dealer-field">
          <text>接单渠道</text>
          <!-- #ifdef H5 -->
          <select :value="storeId" aria-label="订货渠道" :disabled="loading || channels.length === 1" @change="selectChannel(Number(($event.target as HTMLSelectElement).value))">
            <option v-for="channel in channels" :key="channel.id" :value="channel.id">
              {{ channel.name }}
            </option>
          </select>
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <picker
            :range="channels" range-key="name" :value="channels.findIndex(channel => channel.id === storeId)"
            :disabled="loading || channels.length === 1" @change="selectChannel(channels[Number($event.detail.value)].id)"
          >
            <view class="dealer-button stats-value">
              {{ channels.find(channel => channel.id === storeId)?.name }}
              <text v-if="channels.length > 1" class="dealer-icon i-carbon-chevron-down" aria-hidden="true" />
            </view>
          </picker>
          <!-- #endif -->
        </label>
        <label class="dealer-field">
          <text>开始日期</text>
          <!-- #ifdef H5 -->
          <component :is="browserInput" :value="from" aria-label="开始日期" class="dealer-input" type="date" required :disabled="loading" @change="from = ($event.target as HTMLInputElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <picker mode="date" :value="from" :disabled="loading" @change="from = String($event.detail.value)">
            <view class="dealer-button stats-value">
              {{ from || '选择日期' }}
            </view>
          </picker>
          <!-- #endif -->
        </label>
        <label class="dealer-field">
          <text>结束日期</text>
          <!-- #ifdef H5 -->
          <component :is="browserInput" :value="to" aria-label="结束日期" class="dealer-input" type="date" required :disabled="loading" @change="to = ($event.target as HTMLInputElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <picker mode="date" :value="to" :disabled="loading" @change="to = String($event.detail.value)">
            <view class="dealer-button stats-value">
              {{ to || '选择日期' }}
            </view>
          </picker>
          <!-- #endif -->
        </label>
        <button class="dealer-button dealer-button--primary stats-query" :disabled="loading || invalidDates || incompleteDates" @click="load()">
          查询
        </button>
        <text v-if="invalidDates" class="dealer-error stats-date-note" role="alert">结束日期需晚于或等于开始日期。</text>
        <text v-else-if="statistics && incompleteDates" class="dealer-error stats-date-note" role="alert">请选择开始和结束日期。</text>
        <text v-else-if="filtersChanged" class="dealer-micro stats-date-note" role="status">点击查询应用新的日期。</text>
      </section>

      <view v-if="loading && !statistics" class="dealer-empty" role="status">
        正在读取采购统计…
      </view>
      <view v-else-if="error" class="dealer-paper dealer-block" role="alert">
        <p class="dealer-error">
          {{ error }}
        </p>
        <button class="dealer-button" @click="initialize">
          重新读取
        </button>
      </view>
      <view v-else-if="!statistics" class="dealer-empty" role="status">
        当前账号没有可查看订单的渠道。
      </view>
      <template v-else>
        <section class="dealer-paper dealer-block" aria-label="采购概览">
          <view class="dealer-section-head stats-summary-heading">
            <h2 class="dealer-heading">
              采购概览
            </h2>
            <text class="dealer-micro">{{ statistics.from }} 至 {{ statistics.to }}</text>
          </view>
          <dl class="stats-metrics">
            <div>
              <dt>有效订货商品金额</dt>
              <dd>¥{{ formatDealerMoney(statistics.order_amount) }}</dd>
            </div>
            <div>
              <dt>发货金额</dt>
              <dd>¥{{ formatDealerMoney(statistics.shipped_amount) }}</dd>
            </div>
            <div>
              <dt>有效订单</dt>
              <dd>{{ statistics.order_count }} 笔</dd>
            </div>
          </dl>
          <view class="dealer-summary-line stats-caption">
            <text class="dealer-micro">订货商品金额按订货日和成交单价统计，扣除取消数量。发货金额按原单发货日统计。</text>
            <navigator class="dealer-button" :url="ordersUrl(statistics)">
              查看有效订单
            </navigator>
          </view>
        </section>

        <section class="dealer-paper dealer-block" aria-label="按商品和单位汇总">
          <view class="dealer-section-head">
            <h2 class="dealer-heading">
              按商品 / 单位
            </h2>
            <text class="dealer-micro">{{ statistics.total }} 组</text>
          </view>
          <view v-if="!statistics.records.length" class="dealer-empty" role="status">
            所选区间暂无有效订货商品。
          </view>
          <navigator
            v-for="item in statistics.records" :key="`${item.product_id}-${item.unit_code}`"
            :url="ordersUrl(statistics, item)"
          >
            <view class="dealer-rule-row stats-product">
              <strong>{{ item.name || `商品 #${item.product_id}` }}</strong>
              <text>{{ quantityFormat.format(Number(item.quantity)) }} {{ item.unit_code }}</text>
              <text class="dealer-figure">¥{{ formatDealerMoney(item.subtotal) }}</text>
              <text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
            </view>
          </navigator>
          <p v-if="moreError" class="dealer-error dealer-block" role="alert">
            {{ moreError }}
          </p>
          <button v-if="statistics.records.length < statistics.total" class="dealer-button dealer-block" :disabled="loading || filtersChanged" @click="load(page + 1)">
            {{ loading ? '读取中…' : '加载更多商品' }}
          </button>
        </section>
      </template>
    </main>
    <DealerNavigation active="mine" />
  </view>
</template>

<style scoped>
.stats-filters {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: end;
  gap: 12px;
}

.stats-filters > :first-child,
.stats-query,
.stats-date-note {
  grid-column: 1 / -1;
}

.stats-summary-heading {
  flex-wrap: wrap;
  gap: 4px 12px;
}

.stats-value {
  width: 100%;
  justify-content: space-between;
}

.stats-metrics {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  margin: 16px 0;
}

.stats-metrics > :first-child {
  grid-column: 1 / -1;
}

.stats-metrics dd {
  margin: 2px 0 0;
  font-size: 1.25rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  overflow-wrap: anywhere;
}

.stats-metrics > :first-child dd {
  font-size: 1.75rem;
}

.stats-caption {
  flex-wrap: wrap;
}

.stats-product {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto 24px;
  align-items: center;
  gap: 4px 10px;
}

.stats-product strong {
  grid-column: 1 / -1;
  overflow-wrap: anywhere;
}

@media (max-width: 360px) {
  .stats-filters {
    grid-template-columns: minmax(0, 1fr);
  }

  .stats-filters .dealer-field {
    display: grid;
    grid-template-columns: 5em minmax(0, 1fr);
    align-items: center;
    gap: 8px;
    margin: 0;
  }

  .stats-filters .dealer-input,
  .stats-filters select {
    min-width: 0;
    margin: 0;
  }
}

@media (min-width: 720px) {
  .stats-filters {
    grid-template-columns: minmax(160px, 1fr) repeat(2, minmax(140px, auto)) auto;
  }

  .stats-filters > :first-child,
  .stats-query,
  .stats-metrics > :first-child,
  .stats-product strong {
    grid-column: auto;
  }

  .stats-metrics {
    grid-template-columns: 1.3fr 1fr 1fr;
    align-items: end;
  }

  .stats-product {
    grid-template-columns: minmax(0, 1fr) minmax(100px, auto) minmax(110px, auto) 24px;
  }
}
</style>
