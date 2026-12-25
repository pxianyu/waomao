<script setup lang="ts">
import type { CartLine, DealerOrder, DealerProduct, DealerProfile, DealerPurchaseStatistics, DealerReport } from '@/api/dealer'
import { dealerMinimumOrder, dealerQuantityAllowed, dealerQuantityPrice, dealerQuantityRange, fetchDealerCart, fetchDealerCatalog, fetchDealerOrders, fetchDealerPurchaseStatistics, fetchDealerReport, formatDealerMoney, saveDealerCart } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import type { HttpError } from '@/http/types'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import { getEnvBaseUrl } from '@/utils'

const props = defineProps<{ ordering?: boolean, showCount: number }>()

const user = useUserStore()
const profile = ref<DealerProfile>()
const channel = computed(() => user.dealerChannel)
const canCatalog = computed(() => channel.value?.abilities.includes('catalog'))
const canOrder = computed(() => channel.value?.abilities.includes('order') ?? false)
const canViewQuotes = computed(() => profile.value?.channels.some(item => item.abilities.includes('quotation')))
const keyword = ref('')
const searchTerm = ref('')
const categoryId = ref(0)
const brandId = ref(0)
const brands = ref<Array<{ id: number, name: string }>>([])
const categories = ref<Array<{ id: number, name: string }>>([])
const categoryOptions = computed(() => [{ id: 0, name: '全部分类' }, ...categories.value])
const activeCategory = computed(() => categoryOptions.value.find(item => item.id === categoryId.value))
const products = ref<DealerProduct[]>([])
const featuredProducts = ref<DealerProduct[]>([])
const slideIndex = ref(0)
const recentOrders = ref<DealerOrder[]>([])
const pendingOrders = ref<number>()
const purchase = ref<DealerPurchaseStatistics>()
const report = ref<DealerReport>()
const billUrl = computed(() => `/pages/dealer/billing?store_id=${channel.value?.id}`)
const cart = ref<CartLine[]>([])
const page = ref(1)
const total = ref(0)
const loading = ref(false)
const unavailable = ref(false)
const updating = ref(0)
const refreshing = ref(false)
const cartReady = ref(false)
const cartNotice = ref('')
const cartError = ref('')
const unavailableImages = ref<number[]>([])
const accountError = ref(false)
const quantityByProduct = computed(() => new Map(cart.value.filter(item => !item.unit_code).map(item => [item.product_id, item.quantity])))
const cartPackages = computed(() => {
  const counts = new Map<number, string[]>()
  for (const item of cart.value) {
    if (!item.unit_code)
      continue
    const units = counts.get(item.product_id) ?? []
    units.push(`${String(item.quantity)} ${item.unit_code}`)
    counts.set(item.product_id, units)
  }
  return counts
})
const imageBase = getEnvBaseUrl().replace(/\/$/, '')
const browserInput = 'input'
const quantityDrafts = reactive<Record<number, string>>({})
let loadedChannelId: number | undefined

async function changeQuantity(product: DealerProduct, change?: number) {
  if (!channel.value || !canOrder.value || !cartReady.value || updating.value)
    return
  const id = channel.value.id
  const currentQuantity = quantityByProduct.value.get(product.id) ?? 0
  const minimum = dealerMinimumOrder(product)
  const multiple = product.dealer_order_multiple ?? 1
  if (change === undefined && quantityDrafts[product.id]?.trim() === '') {
    delete quantityDrafts[product.id]
    uni.showToast({ title: '请输入订货数量，填 0 可移除', icon: 'none' })
    return
  }
  const nextQuantity = change === undefined
    ? Number(quantityDrafts[product.id] ?? (currentQuantity || minimum))
    : change > 0 ? Math.max(minimum, currentQuantity + multiple) : Math.max(0, currentQuantity - multiple)
  const quantity = change === -1 && nextQuantity < minimum ? 0 : nextQuantity
  if (quantity !== 0 && !dealerQuantityAllowed(product, quantity)) {
    cartError.value = `订货数量须在 ${minimum} 至 ${product.dealer_max_quantity ?? 999999} 之间，并为 ${multiple} 的倍数`
    uni.showToast({ title: cartError.value, icon: 'none' })
    return
  }
  const items = cart.value.filter(item => item.product_id !== product.id || item.unit_code)
  if (quantity > 0)
    items.push({ product_id: product.id, quantity })
  updating.value = product.id
  cartNotice.value = ''
  cartError.value = ''
  try {
    await saveDealerCart(id, items, cart.value)
    cart.value = items
    delete quantityDrafts[product.id]
    cartNotice.value = quantity ? `${product.name_zh}，已加购 ${quantity} ${product.unit_code}` : `已从订货车移除 ${product.name_zh}`
    uni.showToast({ title: quantity ? `已加入订货车（${quantity} ${product.unit_code}）` : '已从订货车移除', icon: 'none' })
  }
  catch (failure) {
    if ((failure as HttpError).code === 409) {
      delete quantityDrafts[product.id]
      await refreshChannel()
    }
    cartError.value = (failure as HttpError).message || '修改订货数量失败，请重试'
    uni.showToast({ title: cartError.value, icon: 'none' })
  }
  finally {
    updating.value = 0
  }
}

async function loadCatalog(next = 1) {
  if (!channel.value || !canCatalog.value || loading.value)
    return
  const id = channel.value.id
  if (next === 1) {
    searchTerm.value = keyword.value.trim()
    products.value = []
    unavailableImages.value = []
    total.value = 0
    page.value = 1
  }
  unavailable.value = false
  loading.value = true
  try {
    const result = await fetchDealerCatalog(id, searchTerm.value, next, categoryId.value, undefined, brandId.value, true)
    products.value = next === 1 ? result.records : [...products.value, ...result.records]
    if (!props.ordering && next === 1 && !searchTerm.value && categoryId.value === 0 && brandId.value === 0) {
      featuredProducts.value = [...result.records.filter(product => product.image_url), ...result.records.filter(product => !product.image_url)].slice(0, 4)
      slideIndex.value = Math.min(slideIndex.value, Math.max(0, featuredProducts.value.length - 1))
    }
    categories.value = result.categories
    brands.value = result.brands
    page.value = result.current
    total.value = result.total
  }
  catch {
    unavailable.value = true
  }
  finally {
    loading.value = false
  }
}

async function refreshChannel() {
  refreshing.value = true
  cart.value = []
  cartReady.value = false
  cartNotice.value = ''
  cartError.value = ''
  recentOrders.value = []
  pendingOrders.value = undefined
  purchase.value = undefined
  report.value = undefined
  const currentChannel = channel.value
  await Promise.allSettled([
    loadCatalog(),
    canOrder.value && channel.value
      ? fetchDealerCart(channel.value.id).then((result) => {
          cart.value = result.items
          cartReady.value = true
        }).catch(() => {
          cartError.value = '读取订货车失败'
        })
      : undefined,
    !props.ordering && currentChannel?.abilities.includes('orders')
      ? fetchDealerOrders(1, { limit: 2 }).then((result) => {
          recentOrders.value = result.records
        })
      : undefined,
    !props.ordering && currentChannel?.abilities.includes('orders')
      ? fetchDealerOrders(1, { limit: 1, status: 'DEALER_PENDING' }).then((result) => {
          pendingOrders.value = result.total
        })
      : undefined,
    !props.ordering && currentChannel?.abilities.includes('bill')
      ? fetchDealerReport(currentChannel.id, 1).then((result) => {
          report.value = result
        })
      : undefined,
    !props.ordering && currentChannel?.abilities.includes('orders')
      ? fetchDealerPurchaseStatistics(currentChannel.id, 1, undefined, undefined, 1).then((result) => {
          purchase.value = result
        })
      : undefined,
  ])
  refreshing.value = false
}

async function openHome() {
  if (refreshing.value)
    return
  if (!useTokenStore().updateNowTime().hasLogin) {
    uni.reLaunch({ url: '/pages/login/index' })
    return
  }
  accountError.value = false
  refreshing.value = true
  try {
    profile.value = await user.fetchUserInfo()
    if (loadedChannelId !== channel.value?.id || !canCatalog.value) {
      keyword.value = ''
      categoryId.value = 0
      brandId.value = 0
      brands.value = []
      categories.value = []
      products.value = []
      featuredProducts.value = []
      slideIndex.value = 0
      total.value = 0
      Object.keys(quantityDrafts).forEach(id => delete quantityDrafts[Number(id)])
    }
    loadedChannelId = channel.value?.id
    await refreshChannel()
  }
  catch {
    accountError.value = true
  }
  finally {
    refreshing.value = false
  }
}

function search() {
  categoryId.value = 0
  void loadCatalog()
  if (!props.ordering)
    uni.pageScrollTo({ selector: '#market-products', duration: 0 })
}

watch(() => props.showCount, openHome, { immediate: true })
</script>

<template>
  <view class="dealer-screen dealer-screen--dock market-home" :class="{ 'market-ordering': ordering }">
    <header class="market-brand-band">
      <view class="dealer-shell market-brand-inner">
        <view class="market-brand-row">
          <view class="market-brand">
            <view class="market-brand-mark">
              <text class="dealer-icon" :class="ordering ? 'i-carbon-catalog' : 'i-carbon-shopping-bag'" aria-hidden="true" />
            </view>
            <view>
              <h1>{{ ordering ? '商品订货' : '订货商城' }}</h1>
              <text v-if="profile" class="market-customer">{{ profile.customerName }}</text>
            </view>
          </view>
          <navigator v-if="!ordering && channel" class="market-contact-pill" url="/pages/dealer/contact">
            <text class="dealer-icon i-carbon-phone" aria-hidden="true" /><text>联系业务员</text>
          </navigator>
        </view>
        <view v-if="canCatalog" class="market-search">
          <text class="dealer-icon i-carbon-search" aria-hidden="true" />
          <!-- #ifdef H5 -->
          <component :is="browserInput" class="market-search-field" type="search" :value="keyword" aria-label="搜索商品" placeholder="商品名 / 货号 / 条码" @input="keyword = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="search" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <input v-model="keyword" class="market-search-field" aria-label="搜索商品" placeholder="商品名 / 货号 / 条码" confirm-type="search" @confirm="search">
          <!-- #endif -->
          <button v-if="keyword" class="dealer-button dealer-button--plain dealer-button--icon" aria-label="清空搜索" :disabled="loading" @click="keyword = ''; search()">
            <text class="dealer-icon i-carbon-close" aria-hidden="true" />
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="loading" @click="search">
            搜索
          </button>
        </view>
      </view>
    </header>

    <main class="dealer-shell market-home-main">
      <view v-if="accountError" class="dealer-paper dealer-error" role="alert">
        商城信息读取失败。 <button class="dealer-button" @click="openHome">
          重试
        </button>
      </view>
      <view v-else-if="!profile" class="dealer-paper dealer-skeleton-card" role="status" aria-label="正在读取订货商城">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <template v-else>
        <view v-if="canOrder || (!ordering && canViewQuotes)" class="market-channel-row dealer-paper">
          <navigator v-if="canOrder" class="market-link" url="/pages/dealer/quick-order">
            <text class="market-quick-badge market-quick-badge--blue"><text class="dealer-icon i-carbon-list-numbered" aria-hidden="true" /></text>
            <text>快速订货</text>
          </navigator>
          <navigator v-if="canOrder" class="market-link" url="/pages/dealer/purchase-lists">
            <text class="market-quick-badge market-quick-badge--green"><text class="dealer-icon i-carbon-list" aria-hidden="true" /></text>
            <text>采购清单</text>
          </navigator>
          <navigator v-if="!ordering && canViewQuotes" class="market-link" url="/pages/dealer/quotes">
            <text class="market-quick-badge market-quick-badge--amber"><text class="dealer-icon i-carbon-document-signed" aria-hidden="true" /></text>
            <text>我的报价</text>
          </navigator>
          <navigator v-if="!ordering && channel?.abilities.some(ability => ability === 'bill' || ability === 'payment')" class="market-link" url="/pages/dealer/billing">
            <text class="market-quick-badge market-quick-badge--slate"><text class="dealer-icon i-carbon-wallet" aria-hidden="true" /></text>
            <text>账款中心</text>
          </navigator>
        </view>

        <view v-if="!ordering" class="market-dashboard">
          <section v-if="channel" class="market-activity dealer-paper" aria-labelledby="overview-title">
            <view class="dealer-section-head">
              <h2 id="overview-title" class="dealer-heading">
                订货概览
              </h2>
              <text v-if="purchase" class="dealer-micro">{{ purchase.from.slice(0, 7).replace('-', ' 年 ') }} 月</text>
            </view>
            <view v-if="pendingOrders !== undefined || purchase || report" class="market-metrics">
              <navigator v-if="pendingOrders !== undefined" class="market-metric" :class="{ 'market-pending': pendingOrders > 0 }" url="/pages/dealer/orders?status=DEALER_PENDING">
                <text>待审核</text><strong class="dealer-figure">{{ pendingOrders }}<small> 笔</small></strong>
              </navigator>
              <navigator v-if="purchase" class="market-metric" :url="`/pages/dealer/statistics?store_id=${channel?.id}`">
                <text>本月有效订货</text><strong class="dealer-figure">¥{{ formatDealerMoney(purchase.order_amount) }}</strong>
              </navigator>
              <navigator v-if="report" class="market-metric" :url="`${billUrl}&section=balances`">
                <text>未结金额</text><strong class="dealer-figure">¥{{ formatDealerMoney(report.balances[0]?.outstanding ?? '0') }}</strong>
              </navigator>
            </view>
            <view v-else class="dealer-micro market-dashboard-message">
              {{ refreshing ? '正在读取交易数据…' : channel.abilities.some(ability => ability === 'orders' || ability === 'bill') ? '交易数据暂不可用' : '当前账号未开放交易统计' }}
            </view>
            <view v-if="channel.abilities.includes('orders')" class="market-recent">
              <view class="dealer-section-head">
                <h2 class="dealer-heading">
                  {{ recentOrders.length ? '最近订货' : '订单服务' }}
                </h2>
                <view class="market-recent-links">
                  <navigator v-if="profile.afterSalesVisible" class="market-link" url="/pages/dealer/after-sales">
                    售后记录
                  </navigator>
                  <navigator class="market-link" url="/pages/dealer/orders">
                    全部订单<text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
                  </navigator>
                </view>
              </view>
              <view v-for="order in recentOrders" :key="order.id" class="market-recent-row">
                <navigator class="market-recent-order" :url="`/pages/dealer/orders?id=${order.id}`">
                  <text class="dealer-figure">{{ order.sales_no }}</text>
                  <text class="dealer-micro dealer-figure">{{ order.order_date }} · ¥{{ formatDealerMoney(order.total) }}</text>
                </navigator>
                <navigator v-if="canOrder" class="market-reorder" :url="`/pages/dealer/checkout?store_id=${order.is_temporary_transfer ? 0 : order.dealer_store_id}&reorder_id=${order.id}`">
                  <text class="dealer-icon i-carbon-renew" aria-hidden="true" /> 再订一次
                </navigator>
              </view>
            </view>
          </section>

          <navigator v-if="profile.announcement" class="market-announcement" url="/pages/dealer/notices">
            <view class="market-announcement-link">
              <text class="dealer-icon i-carbon-notification" aria-hidden="true" />
              <strong>厂家公告</strong>
              <text class="market-announcement-preview">{{ profile.announcement.split('\n')[0] }}</text>
              <text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
            </view>
          </navigator>

          <section v-if="featuredProducts.length > 1 && featuredProducts.some(item => item.image_url)" class="market-feature" aria-label="商品推荐">
            <swiper class="market-carousel" :current="slideIndex" :circular="featuredProducts.length > 1" @change="slideIndex = Number($event.detail.current)">
              <swiper-item v-for="(product, index) in featuredProducts" :key="product.id">
                <navigator class="market-slide" :class="{ 'market-slide--alternate': index % 2 }" :url="`/pages/dealer/product?store_id=${channel?.id}&product_id=${product.id}`" :tabindex="slideIndex === index ? 0 : -1" :aria-hidden="slideIndex !== index">
                  <view class="market-slide-copy">
                    <h2 class="dealer-heading">
                      {{ product.name_zh || product.product_no }}
                    </h2>
                    <text class="market-slide-price dealer-figure">¥{{ formatDealerMoney(product.price) }}<small v-if="product.unit_code"> / {{ product.unit_code }}</small></text>
                    <text class="market-slide-link">查看商品 <text class="dealer-icon i-carbon-arrow-right" aria-hidden="true" /></text>
                  </view>
                  <view class="market-slide-photo">
                    <image v-if="product.image_url && !unavailableImages.includes(product.id)" :src="product.image_url.startsWith('/') ? imageBase + product.image_url : product.image_url" class="market-feature-image" mode="aspectFit" :alt="product.name_zh" @error="unavailableImages.push(product.id)" />
                    <text v-else class="dealer-icon i-carbon-catalog" aria-hidden="true" />
                  </view>
                </navigator>
              </swiper-item>
            </swiper>
            <view v-if="featuredProducts.length > 1" class="market-carousel-controls" role="group" aria-label="切换推荐商品">
              <button v-for="(product, index) in featuredProducts" :key="product.id" class="market-carousel-dot" :class="{ 'market-carousel-dot--active': slideIndex === index }" :aria-label="`查看推荐商品 ${product.name_zh}`" :aria-pressed="slideIndex === index" @click="slideIndex = index">
                <text />
              </button>
            </view>
          </section>
        </view>

        <section id="market-products" class="market-products" aria-labelledby="market-products-title">
          <view v-if="canCatalog" class="dealer-section-head">
            <h2 id="market-products-title" class="dealer-heading">
              {{ searchTerm ? '搜索结果' : categoryId ? activeCategory?.name : '全部商品' }}
            </h2>
            <text v-if="!loading && !unavailable" class="dealer-micro">{{ total }} 种商品</text>
          </view>
          <select v-if="canCatalog && brands.length" v-model.number="brandId" class="dealer-control market-brand-filter" aria-label="筛选商品品牌" :disabled="loading" @change="loadCatalog()">
            <option :value="0">
              全部品牌
            </option>
            <option v-for="brand in brands" :key="brand.id" :value="brand.id">
              {{ brand.name }}
            </option>
          </select>
          <view class="market-selection">
            <view v-if="canCatalog && categories.length" class="market-categories" role="group" aria-label="商品分类">
              <button v-for="category in categoryOptions" :key="category.id" class="dealer-button market-category" :class="{ 'market-category--active': categoryId === category.id }" :aria-pressed="categoryId === category.id" :disabled="loading" @click="categoryId = category.id; loadCatalog()">
                {{ category.name }}
              </button>
            </view>
            <view class="market-results">
              <view v-if="products.length" class="catalog-list" :class="{ 'catalog-single': products.length === 1 }" :aria-busy="loading">
                <view v-for="(product, index) in products" :key="product.id" class="catalog-product">
                  <navigator class="catalog-thumb" :url="`/pages/dealer/product?store_id=${channel?.id}&product_id=${product.id}`">
                    <text class="market-sr-only">查看 {{ product.name_zh }}</text>
                    <image
                      v-if="product.image_url && !unavailableImages.includes(product.id)"
                      :src="product.image_url.startsWith('/') ? imageBase + product.image_url : product.image_url"
                      :alt="product.name_zh"
                      class="catalog-image"
                      mode="aspectFit"
                      :lazy-load="index > 2"
                      @error="unavailableImages.push(product.id)"
                    />
                    <text v-else class="dealer-icon i-carbon-package" aria-hidden="true" />
                  </navigator>
                  <view class="catalog-product-body">
                    <navigator class="catalog-product-name" :url="`/pages/dealer/product?store_id=${channel?.id}&product_id=${product.id}`">
                      {{ product.name_zh || product.product_no }}
                    </navigator>
                    <view class="dealer-micro catalog-meta">
                      <text>{{ product.sku_no || product.product_no }}</text><text v-if="product.spec_zh">{{ product.spec_zh }}</text>
                    </view>
                  </view>
                  <view class="catalog-product-price">
                    <view class="catalog-price dealer-figure">
                      <text class="catalog-price-value">¥{{ formatDealerMoney(dealerQuantityPrice(product, Number(quantityDrafts[product.id] ?? quantityByProduct.get(product.id) ?? 0))) }}</text>
                      <text class="catalog-price-unit">采购价{{ profile?.tax_mode === 'INCLUSIVE' ? '（含税）' : profile?.tax_mode === 'EXCLUSIVE' ? '（未税）' : '' }}{{ product.unit_code ? ` / ${product.unit_code}` : '' }}</text>
                    </view>
                    <view v-if="product.quantity_tiers?.length" class="catalog-tiers dealer-figure">
                      <text v-for="tier in product.quantity_tiers" :key="tier.min_quantity" class="catalog-tier-chip">
                        {{ dealerQuantityRange(tier, product.unit_code) }} ¥{{ formatDealerMoney(tier.price) }}
                      </text>
                    </view>
                    <view v-if="product.order_units?.length" class="catalog-tiers">
                      <navigator class="catalog-unit-chip" :url="`/pages/dealer/product?store_id=${channel?.id}&product_id=${product.id}`">
                        多单位可选（{{ product.order_units.map(item => item.unit_code).join('/') }}）
                      </navigator>
                      <text v-for="pack in cartPackages.get(product.id)" :key="pack" class="dealer-pill dealer-pill--accent">
                        已选 {{ pack }}
                      </text>
                    </view>
                    <view v-if="product.suggested_retail_price || (product.dealer_min_quantity ?? 1) > 1 || (product.dealer_order_multiple ?? 1) > 1 || product.dealer_max_quantity" class="catalog-rules dealer-micro dealer-figure">
                      <text v-if="product.suggested_retail_price">建议零售价 ¥{{ formatDealerMoney(product.suggested_retail_price) }}</text>
                      <text v-if="(product.dealer_min_quantity ?? 1) > 1">起订 {{ product.dealer_min_quantity }} {{ product.unit_code }}</text>
                      <text v-if="(product.dealer_order_multiple ?? 1) > 1">{{ product.dealer_order_multiple }} 的倍数</text>
                      <text v-if="product.dealer_max_quantity">限购 {{ product.dealer_max_quantity }} {{ product.unit_code }}</text>
                    </view>
                  </view>
                  <view v-if="canOrder && ordering" class="catalog-quantity catalog-quantity--entry">
                    <text v-if="quantityByProduct.has(product.id)" class="catalog-in-cart">
                      已选 {{ quantityByProduct.get(product.id) }} {{ product.unit_code }}
                    </text>
                    <!-- #ifdef H5 -->
                    <component
                      :is="browserInput" class="dealer-control dealer-figure" type="text" inputmode="numeric" maxlength="6"
                      :aria-label="`订货数量 ${product.name_zh}`" :placeholder="`${product.dealer_min_quantity ?? 1} 起`"
                      :value="quantityDrafts[product.id] ?? String(quantityByProduct.get(product.id) ?? '')"
                      :disabled="!cartReady || !!updating"
                      @input="quantityDrafts[product.id] = ($event.target as HTMLInputElement).value"
                      @keydown.enter.prevent="changeQuantity(product)"
                    />
                    <!-- #endif -->
                    <!-- #ifndef H5 -->
                    <input
                      class="dealer-control dealer-figure" type="number" :aria-label="`订货数量 ${product.name_zh}`"
                      :placeholder="`${product.dealer_min_quantity ?? 1} 起`"
                      :value="quantityDrafts[product.id] ?? String(quantityByProduct.get(product.id) ?? '')"
                      :disabled="!cartReady || !!updating"
                      confirm-type="done"
                      @input="quantityDrafts[product.id] = String($event.detail.value)"
                      @confirm="changeQuantity(product)"
                    >
                    <!-- #endif -->
                    <button
                      class="dealer-button dealer-button--primary" :disabled="!cartReady || !!updating" :aria-label="`保存 ${product.name_zh} 订货数量`"
                      @click="changeQuantity(product)"
                    >
                      {{ quantityByProduct.has(product.id) ? '更新' : '加购' }}
                    </button>
                  </view>
                  <view v-else-if="canOrder" class="catalog-quantity" role="group" :aria-label="`订货数量 ${product.name_zh || product.product_no}`">
                    <button
                      v-if="quantityByProduct.has(product.id)" class="dealer-button dealer-button--icon"
                      :aria-label="`减少 ${product.name_zh || product.product_no}`" :disabled="!cartReady || !!updating"
                      role="button" :tabindex="cartReady && !updating ? 0 : -1"
                      @click="changeQuantity(product, -1)" @keydown.enter.space.prevent="changeQuantity(product, -1)"
                    >
                      −
                    </button>
                    <text v-if="quantityByProduct.has(product.id)" class="dealer-figure">{{ quantityByProduct.get(product.id) }}</text>
                    <button
                      class="dealer-button dealer-button--primary catalog-add" :class="{ 'dealer-button--icon': quantityByProduct.has(product.id) }"
                      :aria-label="`${quantityByProduct.has(product.id) ? '增加' : '加入订货车'} ${product.name_zh || product.product_no}`"
                      :disabled="!cartReady || !!updating" role="button" :tabindex="cartReady && !updating ? 0 : -1"
                      @click="changeQuantity(product, 1)" @keydown.enter.space.prevent="changeQuantity(product, 1)"
                    >
                      <template v-if="quantityByProduct.has(product.id)">
                        +
                      </template>
                      <template v-else>
                        <text class="dealer-icon i-carbon-shopping-cart-plus" aria-hidden="true" /> 加购
                      </template>
                    </button>
                  </view>
                </view>
              </view>

              <view v-if="unavailable" class="dealer-empty dealer-error" role="alert">
                商品加载失败 <button class="dealer-button" @click="loadCatalog()">
                  重新加载
                </button>
              </view>
              <view v-else-if="loading && !products.length" class="catalog-list" role="status" aria-label="正在加载商品">
                <view v-for="index in 2" :key="index" class="catalog-product catalog-skeleton" aria-hidden="true">
                  <view class="catalog-thumb" />
                  <view class="catalog-product-body">
                    <view /><view />
                  </view>
                </view>
              </view>
              <view v-else-if="canCatalog && !products.length" class="dealer-empty">
                <text>{{ searchTerm || categoryId || brandId ? '没有符合条件的商品' : '暂无可订商品' }}</text>
                <button v-if="searchTerm || categoryId || brandId" class="dealer-button catalog-more" @click="keyword = ''; categoryId = 0; brandId = 0; loadCatalog()">
                  查看全部商品
                </button>
              </view>
              <view v-else-if="!canCatalog" class="dealer-empty">
                当前账号未开放商品目录
                <navigator class="dealer-button catalog-more" url="/pages/dealer/members">
                  前往我的账户
                </navigator>
              </view>
              <button v-if="products.length < total && !loading && !unavailable" class="dealer-button catalog-more" @click="loadCatalog(page + 1)">
                加载更多
              </button>
              <view v-if="cartError" class="catalog-notice" role="alert">
                {{ cartError }}
                <button v-if="!cartReady && !refreshing" class="dealer-button dealer-button--plain" @click="refreshChannel">
                  重试
                </button>
              </view>
              <view class="market-sr-only" role="status">
                {{ cartNotice }}
              </view>
            </view>
          </view>
        </section>
      </template>
    </main>
    <DealerNavigation :active="ordering ? 'ordering' : 'home'" :cart-count="cart.length" />
  </view>
</template>

<style scoped>
.market-brand-band {
  color: var(--dealer-ink);
  background: linear-gradient(
    180deg,
    color-mix(in srgb, var(--dealer-accent-light) 75%, var(--dealer-ground)),
    var(--dealer-ground) 96%
  );
}

.market-home .market-brand-inner {
  display: grid;
  gap: 12px;
  padding-block: 16px 6px;
}

.market-contact-pill {
  flex-shrink: 0;
}

.market-contact-pill :deep(.navigator-wrap) {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-height: 40px;
  padding: 0 12px;
  border: 1px solid var(--dealer-rule);
  border-radius: 999px;
  background: var(--dealer-paper);
  color: var(--dealer-accent);
  font-size: 13px;
  font-weight: 600;
}

.market-contact-pill .dealer-icon {
  width: 15px;
  height: 15px;
}

.market-brand-row,
.market-brand,
.market-search {
  display: flex;
  align-items: center;
  min-width: 0;
  gap: 8px;
}

.market-brand-row {
  justify-content: space-between;
}

.market-brand-mark {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--size-touch);
  height: var(--size-touch);
  border-radius: 14px;
  background: var(--dealer-accent);
  color: var(--dealer-on-accent);
}

.market-brand h1 {
  margin: 0;
  font-size: 24px;
  font-weight: 700;
  line-height: 1.15;
}

.market-customer {
  color: var(--dealer-muted);
  font-size: 13px;
  overflow-wrap: anywhere;
}

.market-search {
  border: 1px solid color-mix(in srgb, var(--dealer-accent) 22%, var(--dealer-paper));
  padding: 4px 4px 4px 12px;
  border-radius: 13px;
  background: var(--dealer-paper);
  color: var(--dealer-muted);
}

.market-search :deep(.market-search-field) {
  flex: 1;
  min-width: 0;
  min-height: 44px;
  height: auto;
  display: grid;
  align-items: center;
  box-sizing: border-box;
  padding: 0;
  appearance: none;
  border: 0;
  background: transparent;
  color: var(--dealer-ink);
  font: inherit;
}

.market-search :deep(.market-search-field:focus) {
  outline: none;
}

.market-search:focus-within {
  outline: 2px solid var(--dealer-focus);
  outline-offset: 2px;
}

.market-search .dealer-button--icon {
  padding: 0;
}

.market-search :deep(.market-search-field::-webkit-search-cancel-button) {
  appearance: none;
}

.market-home-main {
  padding-top: 12px;
}

.market-channel-row {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  gap: 6px;
  padding: 14px 8px;
  margin-bottom: 14px;
}

.market-channel-row .market-link {
  display: flex;
  justify-content: center;
  color: var(--dealer-ink);
  font-size: 13px;
  font-weight: 600;
}

.market-channel-row :deep(.navigator-wrap) {
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  gap: 7px;
  width: 100%;
}

.market-quick-badge {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
}

.market-quick-badge--blue {
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
}

.market-quick-badge--green {
  background: var(--dealer-good-light);
  color: var(--dealer-good);
}

.market-quick-badge--amber {
  background: var(--dealer-warn-light);
  color: var(--dealer-warn);
}

.market-quick-badge--slate {
  background: var(--dealer-raised);
  color: var(--dealer-ink);
}

.market-quick-badge .dealer-icon {
  width: 20px;
  height: 20px;
  color: inherit;
}

.market-reorder :deep(.navigator-wrap) {
  display: flex;
  align-items: center;
  gap: 6px;
  min-height: var(--size-touch);
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
  border-radius: var(--dealer-control-radius);
  padding-inline: 12px;
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
}

.market-recent-order {
  min-width: 0;
  overflow-wrap: anywhere;
}

.market-pending strong {
  color: var(--dealer-accent);
}

.market-recent-links,
.market-recent-links :deep(.navigator-wrap) {
  display: flex;
  align-items: center;
  gap: 8px;
}

.market-recent-links {
  flex-wrap: wrap;
  gap: 0 16px;
}

.market-recent .dealer-section-head {
  flex-wrap: wrap;
  gap: 0 8px;
}

.market-dashboard {
  display: grid;
  align-items: start;
  gap: 12px;
}

.market-activity .dealer-heading {
  font-size: 18px;
}

.market-metrics {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  gap: 8px;
  margin-top: 12px;
}

.market-metric {
  min-width: 0;
  min-height: var(--size-touch);
  padding: 10px 10px;
  border-radius: 12px;
  background: var(--dealer-raised);
  color: var(--dealer-muted);
  font-size: 12px;
  cursor: pointer;
}

.market-metric.market-pending {
  background: var(--dealer-accent-light);
}

.market-metric strong {
  display: block;
  margin-top: 4px;
  color: var(--dealer-ink);
  font-size: clamp(14px, 4vw, 17px);
  line-height: 1.25;
  font-weight: 700;
  overflow-wrap: anywhere;
}

@media (max-width: 379px) {
  .market-metrics {
    grid-auto-flow: row;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .market-metrics > :last-child:nth-child(odd) {
    grid-column: 1 / -1;
  }
}

.market-metric small,
.market-slide-price small {
  font-size: 13px;
  font-weight: 550;
}

.market-dashboard-message {
  padding-top: 8px;
}

.market-recent {
  margin-top: 12px;
  padding-top: 8px;
  border-top: 1px solid var(--dealer-rule);
}

.market-recent-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  border-top: 1px solid var(--dealer-rule);
}

.market-recent-order :deep(.navigator-wrap) {
  display: flex;
  min-width: 0;
  min-height: 44px;
  box-sizing: border-box;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 8px;
  padding-block: 8px;
  font-size: 13px;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.market-announcement {
  border: 1px solid var(--dealer-rule);
  border-radius: 12px;
  background: var(--dealer-paper);
  color: var(--dealer-muted);
  font-size: 13px;
}

.market-announcement-link {
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 10px 12px;
  min-height: 44px;
  box-sizing: border-box;
  cursor: pointer;
}

.market-announcement strong,
.market-announcement-link > .dealer-icon:first-child {
  color: var(--dealer-accent);
  flex: none;
}

.market-announcement-preview {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.market-feature,
.market-products {
  position: relative;
  min-width: 0;
}

.market-carousel {
  height: clamp(145px, 29vw, 255px);
  overflow: hidden;
  border-radius: var(--dealer-radius);
}

.market-slide {
  height: 100%;
  background: var(--market-banner);
  color: var(--dealer-ink);
}

.market-slide :deep(.navigator-wrap) {
  display: grid;
  height: 100%;
  grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
  align-items: center;
  gap: 12px;
  box-sizing: border-box;
  padding: clamp(12px, 3vw, 28px);
  cursor: pointer;
}

.market-slide--alternate {
  background: var(--market-banner-alternate);
}

.market-slide-copy {
  display: grid;
  align-content: center;
  justify-items: start;
  gap: 6px;
  min-width: 0;
  margin-bottom: 24px;
}

.market-slide-copy .dealer-heading,
.catalog-product-name {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  overflow-wrap: anywhere;
}

.market-slide-price {
  font-size: 15px;
  font-weight: 750;
}

.market-slide-link {
  color: var(--dealer-accent);
  font-size: 13px;
  font-weight: 700;
}

.market-slide-link .dealer-icon {
  width: 15px;
  height: 15px;
}

.market-slide-photo {
  display: grid;
  place-items: center;
  justify-self: end;
  width: min(100%, 220px);
  height: 100%;
  min-height: 0;
  border-radius: 12px;
  background: color-mix(in srgb, var(--dealer-paper) 58%, transparent);
}

.market-feature-image {
  width: 100%;
  height: 100%;
}

.market-slide-photo > .dealer-icon {
  width: 32px;
  height: 32px;
}

.market-carousel-controls {
  position: absolute;
  z-index: 1;
  inset: auto auto 0 8px;
  display: flex;
}

.market-carousel-dot {
  display: grid;
  width: 44px;
  height: 44px;
  place-items: center;
  margin: 0;
  padding: 0;
  border: 0;
  background: transparent;
  cursor: pointer;
}

.market-carousel-dot::after {
  border: 0;
}

.market-carousel-dot text {
  width: 8px;
  height: 8px;
  border-radius: 9px;
  background: var(--dealer-accent);
  opacity: 0.42;
  transition: opacity var(--motion-fast) var(--motion-ease);
}

.market-carousel-dot--active text {
  width: 18px;
  opacity: 1;
}

.market-products {
  margin-top: 20px;
  scroll-margin-top: 12px;
}

.market-brand-filter {
  display: inline-block;
  max-width: 100%;
  margin-bottom: 10px;
}

.market-categories {
  display: flex;
  gap: 7px;
  margin-block: 8px 12px;
  padding: 3px 3px 6px;
  overflow-x: auto;
}

.market-category {
  font-size: 13px;
}

.market-category--active {
  border-color: var(--dealer-accent);
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
}

.catalog-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--dealer-product-gap);
  margin-top: 12px;
}

.catalog-product {
  display: flex;
  flex-direction: column;
  min-width: 0;
  overflow: hidden;
  border: 1px solid color-mix(in srgb, var(--dealer-rule) 72%, transparent);
  border-radius: var(--dealer-radius);
  background: var(--dealer-paper);
  box-shadow: var(--dealer-card-shadow);
}

.catalog-thumb {
  display: grid;
  place-items: center;
  aspect-ratio: 1.25;
  min-height: 104px;
  background: var(--dealer-raised);
  color: var(--dealer-muted);
  overflow: hidden;
}

.catalog-thumb :deep(.navigator-wrap) {
  display: grid;
  width: 100%;
  height: 100%;
  place-items: center;
}

.catalog-thumb .catalog-image {
  display: block;
  width: 100%;
  height: 100%;
  transition: transform var(--motion-fast) var(--motion-ease);
}

.catalog-product-body,
.catalog-product-price,
.catalog-quantity {
  padding-inline: 10px;
}

.catalog-product-body {
  flex: 1 0 auto;
  padding-block: 8px 6px;
}

.catalog-product-name {
  font-weight: 700;
  cursor: pointer;
}

.catalog-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0 5px;
  overflow-wrap: anywhere;
}

.catalog-product-price {
  padding-bottom: 4px;
  overflow-wrap: anywhere;
}

.catalog-price {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0 4px;
}

.catalog-price-value {
  color: var(--dealer-accent);
  font-size: 22px;
  font-weight: 750;
}

.catalog-price-unit {
  color: var(--dealer-muted);
  font-size: 13px;
}

.catalog-quantity {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 4px;
  padding-bottom: 8px;
}

.catalog-quantity .dealer-button--icon {
  font-size: 22px;
  border-radius: 50%;
}

.catalog-quantity > .dealer-figure {
  min-width: 24px;
  text-align: center;
  font-weight: 650;
}

.catalog-in-cart {
  margin-right: auto;
  color: var(--dealer-accent);
  font-size: 13px;
  overflow-wrap: anywhere;
}

.catalog-add:not(.dealer-button--icon) {
  gap: 6px;
  border-radius: 24px;
}

.catalog-thumb .dealer-icon {
  width: 36%;
  height: 36%;
  color: var(--dealer-muted);
}

.catalog-tiers {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 6px;
  margin-top: 6px;
}

.catalog-tier-chip {
  display: inline-block;
  padding: 2px 7px;
  border-radius: 6px;
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.catalog-unit-chip {
  display: inline-block;
  padding: 2px 7px;
  border-radius: 6px;
  background: var(--dealer-raised);
  color: var(--dealer-accent);
  font-size: 12px;
  font-weight: 600;
}

@media (max-width: 359px) {
  .catalog-list:not(.catalog-single) {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 420px) {
  .market-ordering .catalog-product {
    grid-template-columns: 56px minmax(0, 1fr);
    gap: 8px 10px;
    padding: 10px;
  }
}

.catalog-rules {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  margin-top: 6px;
}

.market-ordering .market-selection:has(.market-categories) {
  display: grid;
  grid-template-columns: clamp(78px, 24vw, 152px) minmax(0, 1fr);
  gap: clamp(10px, 2.5vw, 20px);
  align-items: start;
}

.market-ordering .market-categories {
  display: grid;
  margin: 0;
  padding: 6px;
  gap: 4px;
  border: 1px solid color-mix(in srgb, var(--dealer-rule) 72%, transparent);
  border-radius: 14px;
  background: var(--dealer-paper);
  box-shadow: var(--dealer-card-shadow);
}

.market-ordering .market-category {
  position: relative;
  width: 100%;
  justify-content: flex-start;
  padding: 8px 8px 8px 10px;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: var(--dealer-muted);
  font-weight: 550;
  text-align: left;
  white-space: normal;
  overflow-wrap: anywhere;
}

.market-ordering .market-category--active {
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
  font-weight: 700;
}

.market-ordering .market-category--active::before {
  content: '';
  position: absolute;
  inset: 9px auto 9px 0;
  width: 3px;
  border-radius: 3px;
  background: var(--dealer-accent);
}

.catalog-list.catalog-single,
.market-ordering .catalog-list {
  grid-template-columns: minmax(0, 1fr);
}

.catalog-single .catalog-product,
.market-ordering .catalog-product {
  display: grid;
  grid-template-columns: clamp(76px, 22vw, 100px) minmax(0, 1fr);
  gap: 8px 12px;
  padding: 14px;
  align-items: start;
}

.catalog-single .catalog-thumb,
.market-ordering .catalog-thumb {
  grid-row: span 2;
  min-height: 0;
  aspect-ratio: 1;
  border-radius: 12px;
}

.catalog-single .catalog-product-body,
.catalog-single .catalog-product-price,
.market-ordering .catalog-product-body,
.market-ordering .catalog-product-price {
  padding-inline: 0;
}

.catalog-single .catalog-product-body,
.market-ordering .catalog-product-body {
  padding-block: 0;
  overflow-wrap: anywhere;
}

.catalog-single .catalog-quantity,
.market-ordering .catalog-quantity--entry {
  grid-column: 1 / -1;
  flex-wrap: wrap;
  margin-top: 4px;
  padding: 10px 0 0;
  border-top: 1px solid var(--dealer-rule);
}

.catalog-quantity--entry :deep(.dealer-control) {
  width: 76px;
  min-width: 0;
  text-align: center;
}

.catalog-quantity--entry .dealer-button {
  font-size: 13px;
}

.catalog-more,
.catalog-notice {
  margin-top: 12px;
}

.catalog-notice {
  color: var(--dealer-danger);
}

.catalog-skeleton .catalog-product-body view {
  width: 64%;
  height: 12px;
  margin-block: 8px;
  border-radius: 4px;
  background: var(--dealer-raised);
}

@media (hover: hover) {
  .catalog-thumb:hover .catalog-image {
    transform: scale(1.025);
  }
}

@media (min-width: 600px) {
  .catalog-list {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (min-width: 760px) {
  .market-home .market-brand-inner {
    grid-template-columns: minmax(250px, 1fr) minmax(0, 2fr);
    align-items: center;
    gap: 24px;
  }

  .market-dashboard:has(.market-feature) {
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  }

  .market-dashboard:has(.market-feature) .market-activity {
    grid-column: 2;
    grid-row: 1 / span 2;
  }

  .market-dashboard:has(.market-feature) .market-feature {
    grid-column: 1;
    grid-row: 1;
  }

  .market-dashboard:has(.market-feature) .market-announcement {
    grid-column: 1;
    grid-row: 2;
  }
}

@media (min-width: 960px) {
  .catalog-list {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .catalog-thumb .catalog-image,
  .market-carousel-dot text {
    transition: none;
  }
}
</style>
