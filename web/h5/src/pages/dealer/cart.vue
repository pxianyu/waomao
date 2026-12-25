<script setup lang="ts">
import type { DealerCart, DealerProfile } from '@/api/dealer'
import { dealerCartKey, dealerMinimumOrder, dealerOrderStep, dealerQuantityAllowed, fetchDealerCartDetails, formatDealerMoney, saveDealerCart } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import type { HttpError } from '@/http/types'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'
import { getEnvBaseUrl } from '@/utils'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '订货车' } })

const user = useUserStore()
const profile = computed(() => user.userInfo as DealerProfile)
const requestedStore = ref<number>()
const channel = computed(() => {
  const current = requestedStore.value === undefined ? user.dealerChannel : profile.value.channels?.find(item => item.id === requestedStore.value)
  return current?.abilities.includes('order') ? current : undefined
})
const cart = ref<DealerCart>()
const available = computed(() => cart.value?.items.filter(line => line.product && dealerQuantityAllowed(line.product, line.quantity * (line.unit_factor ?? 1))) ?? [])
const checkedIds = ref<string[] | null>(null)
let selectionOwner = ''
const checked = computed(() => available.value.filter(line => !checkedIds.value || checkedIds.value.includes(dealerCartKey(line))))
const exceeded = computed(() => {
  const totals = new Map<number, number>()
  for (const line of checked.value) {
    const total = (totals.get(line.product_id) ?? 0) + line.quantity * (line.unit_factor ?? 1)
    const max = line.product!.dealer_max_quantity ?? 999999
    if (total > max)
      return `${line.product!.name_zh} 合计限购 ${max} ${line.product!.unit_code}，请调整数量或取消勾选。`
    totals.set(line.product_id, total)
  }
  return ''
})
const checkedTotal = computed(() => {
  const value = checked.value.reduce((sum, line) => sum + BigInt(line.amount!.replace('.', '')), BigInt(0))
  const digits = value.toString().padStart(5, '0')
  return formatDealerMoney(`${digits.slice(0, -4)}.${digits.slice(-4)}`)
})
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const imageBase = getEnvBaseUrl().replace(/\/$/, '')
const brokenImages = ref<number[]>([])
const browserInput = 'input'

function checkout() {
  if (channel.value && checked.value.length && !exceeded.value)
    uni.navigateTo({ url: `/pages/dealer/checkout?store_id=${channel.value.id}&lines=${encodeURIComponent(JSON.stringify(checked.value.map(dealerCartKey)))}` })
}

function include(key: string) {
  const ids = checked.value.map(dealerCartKey)
  checkedIds.value = ids.includes(key) ? ids.filter(id => id !== key) : [...ids, key]
}

async function load() {
  cart.value = undefined
  error.value = ''
  if (!channel.value)
    return
  loading.value = true
  try {
    cart.value = await fetchDealerCartDetails(channel.value.id)
    brokenImages.value = []
  }
  catch {
    error.value = '订货车读取失败，请重试。'
  }
  finally {
    loading.value = false
  }
}

async function update(line: DealerCart['items'][number], quantity: number) {
  if (!cart.value || !channel.value || saving.value || loading.value)
    return
  if (quantity === line.quantity)
    return
  const factor = line.unit_factor ?? 1
  if (line.product && quantity !== 0 && (!Number.isInteger(quantity) || !dealerQuantityAllowed(line.product, quantity * factor))) {
    error.value = `数量须从 ${dealerMinimumOrder(line.product, factor)} ${line.unit_code ?? line.product.unit_code}起订，按 ${dealerOrderStep(line.product, factor)} 递增，最多 ${line.product.dealer_max_quantity ?? 999999} ${line.product.unit_code}`
    return
  }
  saving.value = true
  error.value = ''
  try {
    const items = cart.value.items.map(item => ({
      product_id: item.product_id,
      unit_code: item.unit_code,
      quantity: dealerCartKey(item) === dealerCartKey(line) ? quantity : item.quantity,
    })).filter(item => item.quantity > 0)
    await saveDealerCart(channel.value.id, items, cart.value.items)
    await load()
    if (quantity === 0)
      uni.showToast({ title: '已移除商品', icon: 'none' })
  }
  catch (failure) {
    if ((failure as HttpError).code === 409)
      await load()
    error.value = (failure as HttpError).message || '订货车修改失败，请重试。'
    uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  }
  finally {
    saving.value = false
  }
}

function editQuantity(line: DealerCart['items'][number], event: FocusEvent) {
  const input = event.target as HTMLInputElement
  const quantity = Number(input.value)
  input.value = String(line.quantity)
  if (quantity > 0)
    void update(line, quantity)
  else
    error.value = '请输入正整数，移除商品请使用删除按钮。'
}

onLoad((options) => {
  if (options?.store_id !== undefined)
    requestedStore.value = Number(options.store_id)
})

onShow(async () => {
  if (!useTokenStore().updateNowTime().hasLogin) {
    uni.reLaunch({ url: '/pages/login/index' })
    return
  }
  loading.value = true
  try {
    await user.fetchUserInfo()
    const owner = [profile.value.userId, channel.value?.id].join(':')
    if (owner !== selectionOwner) {
      checkedIds.value = null
      selectionOwner = owner
    }
    await load()
    if (cart.value && checkedIds.value)
      checkedIds.value = checked.value.map(dealerCartKey)
  }
  catch {
    error.value = '订货车读取失败，请重新打开页面。'
  }
  finally {
    loading.value = false
  }
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock market-cart-screen">
    <view class="dealer-shell">
      <header class="market-page-head">
        <h1 class="dealer-title">
          订货车
        </h1>
        <text v-if="cart?.items.length" class="dealer-micro">共 {{ cart.items.length }} 项</text>
      </header>

      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button v-if="channel && !cart" class="dealer-button" :disabled="loading" @click="load()">
          重试
        </button>
      </view>
      <view v-if="loading && !cart" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取订货车">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="!channel && !error" class="dealer-empty">
        当前账号暂未开放订货。
      </view>
      <view v-else-if="cart && !cart.items.length" class="market-cart-empty dealer-paper dealer-block">
        <text class="dealer-icon i-carbon-shopping-cart" aria-hidden="true" />
        <h2 class="dealer-heading">
          订货车还是空的
        </h2>
        <navigator class="dealer-button dealer-button--primary" url="/pages/dealer/ordering" open-type="redirect">
          去选商品
        </navigator>
      </view>
      <view v-else-if="cart?.items.length" class="market-cart-layout dealer-block" :aria-busy="saving">
        <p v-if="exceeded" class="dealer-error market-cart-limit" role="status">
          {{ exceeded }}
        </p>
        <section class="dealer-paper market-cart-items" aria-label="已加购商品">
          <view v-for="line in cart.items" :key="dealerCartKey(line)" class="market-cart-line">
            <button
              role="button" class="dealer-button dealer-button--plain dealer-button--icon market-cart-check"
              :aria-label="`结算 ${line.product?.name_zh || line.product_id} ${line.unit_code ?? line.product?.unit_code ?? ''}`"
              :aria-pressed="checked.includes(line)"
              :disabled="saving || !available.includes(line)"
              @click="include(dealerCartKey(line))"
            >
              <text class="dealer-icon" :class="checked.includes(line) ? 'i-carbon-checkmark-filled' : 'i-carbon-circle-dash'" aria-hidden="true" />
            </button>
            <view class="market-cart-image" aria-hidden="true">
              <image
                v-if="line.product?.image_url && !brokenImages.includes(line.product_id)"
                :src="line.product.image_url.startsWith('/') ? imageBase + line.product.image_url : line.product.image_url"
                class="market-cart-photo" mode="aspectFit" @error="brokenImages.push(line.product_id)"
              />
              <text v-else class="dealer-icon i-carbon-package" />
            </view>
            <view class="market-cart-product">
              <navigator v-if="line.product && channel?.abilities.includes('catalog')" :url="`/pages/dealer/product?store_id=${channel!.id}&product_id=${line.product_id}`">
                {{ line.product.name_zh }}
              </navigator>
              <text v-else>{{ line.product?.name_zh || `商品 ${line.product_id}` }}</text>
              <view v-if="line.product" class="dealer-micro">
                {{ line.product.sku_no || line.product.product_no }}<template v-if="line.product.spec_zh">
                  · {{ line.product.spec_zh }}
                </template>
              </view>
              <view v-if="line.product" class="dealer-micro dealer-figure">
                ¥{{ formatDealerMoney(line.product.price) }} / {{ line.unit_code ?? line.product.unit_code }}
                <text v-if="line.unit_code"> · 1 {{ line.unit_code }} = {{ line.unit_factor }} {{ line.product.unit_code }}</text>
              </view>
              <view v-else class="dealer-micro dealer-error">
                {{ line.unit_code ? `${line.unit_code} 当前不可订购，请移除` : '商品当前不可订购，请移除' }}
              </view>
              <view v-if="line.product && !available.includes(line)" class="dealer-micro dealer-error">
                请调整数量 · {{ dealerMinimumOrder(line.product, line.unit_factor ?? 1) }} {{ line.unit_code ?? line.product.unit_code }}起
                <text v-if="line.product.dealer_max_quantity"> · 限购 {{ line.product.dealer_max_quantity }} {{ line.product.unit_code }}</text>
              </view>
              <view v-else-if="line.product?.price_tier_min_quantity" class="dealer-micro">
                已享 {{ line.product.price_tier_min_quantity }} {{ line.unit_code ?? line.product.unit_code }}起阶梯价
              </view>
            </view>
            <view class="market-cart-actions">
              <strong v-if="line.amount" class="dealer-figure">¥{{ formatDealerMoney(line.amount) }}</strong>
              <view class="market-cart-stepper">
                <button
                  v-if="line.product" class="dealer-button dealer-button--icon"
                  :aria-label="`减少 ${line.product.name_zh} ${line.unit_code ?? line.product.unit_code}`" :disabled="saving || line.quantity <= dealerMinimumOrder(line.product, line.unit_factor ?? 1)"
                  @click="update(line, line.quantity - dealerOrderStep(line.product, line.unit_factor ?? 1))"
                >
                  −
                </button>
                <!-- #ifdef H5 -->
                <component
                  :is="browserInput" v-if="line.product" class="market-cart-quantity dealer-figure"
                  type="text" inputmode="numeric" :value="String(line.quantity)" :disabled="saving" :aria-label="`订货数量 ${line.product.name_zh} ${line.unit_code ?? line.product.unit_code}`"
                  @blur="editQuantity(line, $event)" @keydown.enter.prevent="($event.target as HTMLInputElement).blur()"
                />
                <!-- #endif -->
                <!-- #ifndef H5 -->
                <input
                  v-if="line.product" :key="`${line.product_id}-${line.quantity}`" class="market-cart-quantity dealer-figure"
                  type="number" :value="String(line.quantity)" :disabled="saving" :aria-label="`订货数量 ${line.product.name_zh}`"
                  @blur="Number($event.detail.value) > 0 && update(line, Number($event.detail.value))"
                >
                <!-- #endif -->
                <button
                  v-if="line.product" class="dealer-button dealer-button--icon"
                  :aria-label="`增加 ${line.product.name_zh} ${line.unit_code ?? line.product.unit_code}`" :disabled="saving || (line.quantity + dealerOrderStep(line.product, line.unit_factor ?? 1)) * (line.unit_factor ?? 1) > (line.product.dealer_max_quantity ?? 999999)"
                  @click="update(line, Math.max(dealerMinimumOrder(line.product, line.unit_factor ?? 1), line.quantity + dealerOrderStep(line.product, line.unit_factor ?? 1)))"
                >
                  +
                </button>
                <button role="button" class="dealer-button dealer-button--icon dealer-button--plain" :aria-label="`移除 ${line.product?.name_zh || line.product_id} ${line.unit_code ?? line.product?.unit_code ?? ''}`" :disabled="saving" @click="update(line, 0)">
                  <text class="dealer-icon i-carbon-trash-can" aria-hidden="true" />
                </button>
              </view>
            </view>
          </view>
        </section>
        <section class="dealer-paper market-cart-summary" aria-label="订货车小计">
          <view>
            <button role="button" class="market-cart-all dealer-button dealer-button--plain" :disabled="saving || !available.length" :aria-pressed="available.length > 0 && checked.length === available.length" @click="checkedIds = checked.length === available.length ? [] : null">
              <text class="dealer-icon" :class="available.length && checked.length === available.length ? 'i-carbon-checkmark-filled' : 'i-carbon-circle-dash'" aria-hidden="true" />
              全选
            </button>
            <view class="market-cart-sum">
              <text class="dealer-micro">已选 {{ checked.length }} 项</text>
              <view class="market-cart-total dealer-figure">
                ¥{{ checkedTotal }}
              </view>
            </view>
          </view>
          <button
            class="dealer-button dealer-button--primary" :disabled="saving || !checked.length || !!exceeded"
            @click="checkout"
          >
            去结算
          </button>
        </section>
      </view>
    </view>
    <DealerNavigation active="cart" :cart-count="cart?.items.length" />
  </view>
</template>

<style scoped>
.market-cart-limit {
  grid-column: 1 / -1;
  margin: 0;
}

.market-cart-layout {
  display: grid;
  gap: 14px;
}

.market-cart-items {
  padding-block: 0;
}

.market-cart-line {
  display: grid;
  grid-template-columns: 44px 56px minmax(0, 1fr);
  gap: 8px;
  padding-block: 14px;
}

.market-cart-line + .market-cart-line {
  border-top: 1px solid var(--dealer-rule);
}

.market-cart-check {
  color: var(--dealer-muted);
}

.market-cart-check[aria-pressed='true'] {
  color: var(--dealer-accent);
}

.market-cart-image {
  display: grid;
  width: 100%;
  aspect-ratio: 1;
  place-items: center;
  color: var(--dealer-muted);
  background: var(--dealer-raised);
  border-radius: var(--dealer-control-radius);
  overflow: hidden;
}

.market-cart-image .dealer-icon {
  width: 36%;
  height: 36%;
}

.market-cart-photo {
  width: 100%;
  height: 100%;
}

.market-cart-product {
  min-width: 0;
  overflow-wrap: anywhere;
  font-weight: 650;
}

.market-cart-product .dealer-micro {
  font-weight: 400;
}

.market-cart-actions,
.market-cart-summary {
  display: flex;
  align-items: center;
  gap: 8px;
  justify-content: space-between;
  flex-wrap: wrap;
}

.market-cart-actions {
  grid-column: 1 / -1;
}

.market-cart-actions strong,
.market-cart-total {
  color: var(--dealer-accent);
  font-weight: 750;
}

.market-cart-summary > :is(view, uni-view) {
  display: flex;
  align-items: center;
  min-width: 0;
  gap: 8px;
}

.market-cart-all {
  gap: 4px;
  padding-inline: 0;
  color: var(--dealer-muted);
  font-size: 13px;
}

.market-cart-all[aria-pressed='true'] {
  color: var(--dealer-accent);
}

.market-cart-sum {
  min-width: 0;
  overflow-wrap: anywhere;
}

.market-cart-total {
  font-size: 20px;
}

.market-cart-stepper {
  display: flex;
  align-items: center;
  margin-inline-start: auto;
}

.market-cart-stepper .dealer-button:not(.dealer-button--plain) {
  background: var(--dealer-raised);
  border: none;
  font-size: 20px;
  border-radius: 0 12px 12px 0;
}

.market-cart-stepper .dealer-button:first-child {
  border-radius: 12px 0 0 12px;
}

.market-cart-quantity {
  width: 56px;
  height: var(--dealer-control-height);
  padding: 0;
  border: 0;
  text-align: center;
  background: var(--dealer-raised);
}

.market-cart-empty {
  display: grid;
  justify-items: center;
  gap: 12px;
  padding-block: 48px;
}

.market-cart-empty > .dealer-icon {
  width: 40px;
  height: 40px;
  color: var(--dealer-accent);
}

@media (max-width: 759px) {
  .market-cart-screen .dealer-shell:has(.market-cart-summary) {
    padding-bottom: calc(var(--dealer-dock-space) + 76px + env(safe-area-inset-bottom));
  }

  .market-cart-summary {
    position: fixed;
    z-index: 8;
    inset: auto 0 calc(var(--market-nav-height) + env(safe-area-inset-bottom));
    padding: 12px var(--dealer-gap);
    border-top: 1px solid var(--dealer-rule);
    border-radius: 0;
  }
}

@media (min-width: 760px) {
  .market-cart-layout {
    grid-template-columns: minmax(0, 1fr) 264px;
    align-items: start;
  }

  .market-cart-summary {
    position: sticky;
    top: 16px;
    display: grid;
  }
}

@media (min-width: 1024px) {
  .market-cart-line {
    grid-template-columns: 44px 64px minmax(0, 1fr) minmax(188px, auto);
    align-items: center;
  }

  .market-cart-actions {
    grid-column: auto;
    justify-content: flex-end;
  }
}
</style>
