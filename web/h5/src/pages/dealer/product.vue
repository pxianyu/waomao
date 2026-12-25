<script setup lang="ts">
import type { RichTextOnItemclickEvent } from '@uni-helper/uni-types'
import type { CartLine, DealerChannel, DealerProduct, DealerProfile } from '@/api/dealer'
import { dealerMinimumOrder, dealerOrderStep, dealerQuantityAllowed, dealerQuantityPrice, dealerQuantityRange, fetchDealerCart, fetchDealerCatalog, formatDealerMoney, saveDealerCart } from '@/api/dealer'
import { useUserStore } from '@/store/user'
import type { HttpError } from '@/http/types'
import { getEnvBaseUrl } from '@/utils'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '商品详情' } })

const product = ref<DealerProduct>()
const channel = ref<DealerChannel>()
const taxMode = ref<DealerProfile['tax_mode']>(null)
const cart = ref<CartLine[]>()
const loading = ref(true)
const saving = ref(false)
const imageFailed = ref(false)
const error = ref('')
const selectedUnit = ref('')
// #ifdef H5
const browserInput = 'input'
// #endif
const quantity = ref(1)
let storeId: number
let productId: number
const unitOptions = computed(() => product.value ? [{ ...product.value, factor: 1 }, ...(product.value.order_units ?? [])] : [])
const unit = computed(() => unitOptions.value.find(item => item.unit_code === selectedUnit.value))
const cartUnit = computed(() => unit.value?.unit_code === product.value?.unit_code ? undefined : unit.value?.unit_code)
const cartQuantity = computed(() => cart.value?.find(line => line.product_id === productId && line.unit_code === cartUnit.value)?.quantity ?? 0)
const quantityStep = computed(() => product.value && unit.value ? dealerOrderStep(product.value, unit.value.factor) : 1)
const minimum = computed(() => product.value && unit.value && !cartQuantity.value ? dealerMinimumOrder(product.value, unit.value.factor) : quantityStep.value)
const mergedQuantity = computed(() => cartQuantity.value + quantity.value)
const otherUnits = computed(() => {
  const factors = new Map(unitOptions.value.map(option => [option.unit_code, option.factor]))
  let total = 0
  for (const line of cart.value ?? []) {
    if (line.product_id !== productId || line.unit_code === cartUnit.value)
      continue
    total += line.quantity * (line.unit_code ? factors.get(line.unit_code) ?? 0 : 1)
  }
  return total
})
const maximum = computed(() => {
  const remaining = (product.value?.dealer_max_quantity ?? 999999) - otherUnits.value
  return Math.floor(remaining / (unit.value?.factor ?? 1) / quantityStep.value) * quantityStep.value - cartQuantity.value
})
const validQuantity = computed(() => product.value && unit.value && Number.isInteger(quantity.value)
  && quantity.value > 0 && quantity.value <= maximum.value
  && dealerQuantityAllowed(product.value, mergedQuantity.value * unit.value.factor))
const imageUrl = computed(() => {
  const url = product.value?.image_url
  return url?.startsWith('/') ? getEnvBaseUrl().replace(/\/$/, '') + url : url
})
const description = computed(() => {
  const html = product.value?.detail_html?.trim()
  if (!html || html === '<p><br></p>')
    return ''
  const base = getEnvBaseUrl().replace(/\/$/, '')
  // 商品图片保存在 Webman 的公共资源路径，H5 和后台可能使用不同域名。
  return html.replace(/(\bsrc=["'])\/(data\/imgs\/)/gi, (_, attribute, path) => `${attribute}${base}/${path}`)
})

// uni-app 的富文本不直接导航，H5 只打开明确填写的 HTTP(S) 链接。
function openDescriptionLink(event: RichTextOnItemclickEvent) {
  // #ifdef H5
  const node = event.detail.node
  if (!node || !('name' in node) || node.name !== 'a')
    return
  const href = node.attrs?.href
  if (typeof href === 'string' && /^https?:\/\//i.test(href)) {
    window.open(href, '_blank', 'noopener,noreferrer')
  }
  // #endif
}

async function load() {
  error.value = ''
  loading.value = true
  cart.value = undefined
  product.value = undefined
  try {
    const profile = await useUserStore().fetchUserInfo()
    taxMode.value = profile.tax_mode
    channel.value = profile.channels.find(item => item.id === storeId && item.abilities.includes('catalog'))
    if (!channel.value)
      return
    const result = await fetchDealerCatalog(storeId, '', 1, 0, productId)
    product.value = result.records.find(item => item.id === productId)
    if (product.value && channel.value.abilities.includes('order'))
      cart.value = (await fetchDealerCart(storeId)).items
    if (product.value)
      chooseUnit(unit.value?.unit_code ?? product.value.unit_code)
  }
  catch {
    error.value = '读取商品或订货车失败，请重试。'
  }
  finally {
    loading.value = false
  }
}

onLoad((options) => {
  storeId = Number(options?.store_id)
  productId = Number(options?.product_id)
})

onShow(() => {
  if (Number.isInteger(storeId) && storeId >= 0 && Number.isInteger(productId) && productId > 0)
    load()
  else
    loading.value = false
})

function backToCatalog() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/index/index' })
}

function chooseUnit(code: string) {
  selectedUnit.value = code
  quantity.value = minimum.value
}

function stepQuantity(direction: -1 | 1) {
  if (!product.value || !unit.value)
    return
  const current = Number.isFinite(quantity.value) ? quantity.value : minimum.value
  const next = direction > 0 ? Math.max(minimum.value, current + quantityStep.value) : Math.max(minimum.value, current - quantityStep.value)
  quantity.value = Math.min(Math.max(minimum.value, next), Math.max(minimum.value, maximum.value))
}

async function add() {
  if (!product.value || !cart.value || saving.value || !validQuantity.value)
    return
  const items = cart.value.filter(line => line.product_id !== productId || line.unit_code !== cartUnit.value)
  items.push({ product_id: productId, quantity: mergedQuantity.value, unit_code: cartUnit.value })
  saving.value = true
  error.value = ''
  try {
    await saveDealerCart(storeId, items, cart.value)
    cart.value = items
    quantity.value = minimum.value
    uni.showToast({ title: '已加入订货车', icon: 'success' })
  }
  catch (failure) {
    if ((failure as HttpError).code === 409)
      await load()
    error.value = (failure as HttpError).message || '加入订货车失败，请重试。'
    uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell">
      <view class="dealer-topbar">
        <button class="dealer-nav-back" role="button" tabindex="0" @click="backToCatalog" @keydown.enter.space.prevent="backToCatalog">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />商品目录
        </button>
      </view>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button v-if="!cart" class="dealer-button" @click="load">
          重试
        </button>
      </view>
      <view v-if="loading" class="dealer-empty" role="status">
        正在读取商品…
      </view>
      <view v-else-if="product" class="dealer-paper product-detail">
        <view v-if="imageUrl && !imageFailed" class="product-media">
          <image :src="imageUrl" :alt="product.name_zh" mode="aspectFit" @error="imageFailed = true" />
        </view>
        <view class="product-info">
          <h1 class="dealer-title">
            {{ product.name_zh || product.product_no }}
          </h1>
          <view class="dealer-block dealer-micro">
            货号 {{ product.sku_no || product.product_no }}
          </view>
          <view v-if="product.spec_zh" class="dealer-micro">
            规格 {{ product.spec_zh }}
          </view>
          <view v-if="product.dealer_barcode" class="dealer-micro">
            条码 {{ product.dealer_barcode }}
          </view>
          <view v-if="(product.dealer_min_quantity ?? 1) > 1" class="dealer-micro">
            起订 {{ product.dealer_min_quantity }} {{ product.unit_code }}
          </view>
          <view v-if="unitOptions.length > 1" class="dealer-block">
            <h2 class="dealer-heading">
              订货单位
            </h2>
            <view class="product-units" role="group" aria-label="订货单位">
              <button v-for="option in unitOptions" :key="option.unit_code" class="dealer-button" :class="{ 'product-unit--selected': option.unit_code === selectedUnit }" :aria-pressed="option.unit_code === selectedUnit" @click="chooseUnit(option.unit_code)">
                {{ option.unit_code }}<text v-if="option.factor > 1" class="dealer-micro">（{{ option.factor }}{{ product.unit_code }}）</text>
              </button>
            </view>
          </view>
          <view v-if="unit" class="dealer-block dealer-figure">
            <text class="dealer-micro">采购价{{ taxMode === 'INCLUSIVE' ? '（含税）' : taxMode === 'EXCLUSIVE' ? '（未税）' : '' }}{{ unit.unit_code ? ` / ${unit.unit_code}` : '' }}</text>
            <view class="product-price">
              ¥{{ formatDealerMoney(dealerQuantityPrice(unit, validQuantity ? mergedQuantity : cartQuantity || minimum)) }}
            </view>
          </view>
          <view v-if="unit?.quantity_tiers?.length" class="dealer-block">
            <h2 class="dealer-heading">
              数量阶梯价
            </h2>
            <view v-for="tier in unit.quantity_tiers" :key="tier.min_quantity" class="dealer-summary-line dealer-rule-row dealer-figure">
              <text>{{ dealerQuantityRange(tier, unit.unit_code) }}</text>
              <strong>¥{{ formatDealerMoney(tier.price) }} / {{ unit.unit_code }}</strong>
            </view>
          </view>
          <view v-if="unit?.suggested_retail_price" class="dealer-micro dealer-figure">
            建议零售价 ¥{{ formatDealerMoney(unit.suggested_retail_price) }}
          </view>
          <view v-if="unit && channel?.abilities.includes('order')" class="dealer-block">
            <view class="dealer-section-head">
              <text class="product-qty-label">订货数量（{{ unit.unit_code }}）</text>
              <text v-if="cartQuantity > 0" class="dealer-pill dealer-pill--accent dealer-figure">
                订货车已有 {{ cartQuantity }} {{ unit.unit_code }}
              </text>
            </view>
            <view class="product-stepper">
              <button
                class="dealer-button dealer-button--icon" aria-label="减少订货数量"
                :disabled="saving || quantity <= minimum" @click="stepQuantity(-1)"
              >
                −
              </button>
              <!-- #ifdef H5 -->
              <component :is="browserInput" :aria-label="`订货数量（${unit.unit_code}）`" class="dealer-input product-stepper-input dealer-figure" type="number" inputmode="numeric" :min="minimum" :step="quantityStep" :value="String(quantity)" @input="quantity = Number(($event.target as HTMLInputElement).value)" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <input class="dealer-input product-stepper-input dealer-figure" type="number" inputmode="numeric" :min="minimum" :step="quantityStep" :value="String(quantity)" @input="(event) => { quantity = Number(event.detail.value) }">
              <!-- #endif -->
              <button
                class="dealer-button dealer-button--icon" aria-label="增加订货数量"
                :disabled="saving || quantity + quantityStep > maximum"
                @click="stepQuantity(1)"
              >
                +
              </button>
            </view>
            <view v-if="validQuantity" class="dealer-micro dealer-figure">
              加购后 {{ mergedQuantity }} {{ unit.unit_code }}
              <text v-if="unit.factor > 1 || otherUnits"> · 同款共 {{ mergedQuantity * unit.factor + otherUnits }} {{ product.unit_code }}</text>
            </view>
            <view v-else-if="maximum < minimum" class="dealer-error" role="status">
              当前单位已达限购上限，请在订货车调整同款数量。
            </view>
            <view v-else class="dealer-error" role="status">
              {{ minimum }} {{ unit.unit_code }}起订，以 {{ quantityStep }} {{ unit.unit_code }}递增{{ product.dealer_max_quantity ? `，最多 ${product.dealer_max_quantity} ${product.unit_code}` : '' }}
            </view>
          </view>
          <view v-if="product.attributes?.length" class="dealer-block">
            <h2 class="dealer-heading">
              商品参数
            </h2>
            <view v-for="attribute in product.attributes" :key="attribute.id" class="dealer-summary-line dealer-rule-row">
              <text>{{ attribute.name }}</text>
              <strong>{{ attribute.value }}</strong>
            </view>
          </view>
        </view>
        <view v-if="description" class="product-description">
          <h2 class="dealer-heading">
            商品描述
          </h2>
          <rich-text :nodes="description" @itemclick="openDescriptionLink" />
        </view>
      </view>
      <view v-else-if="!error" class="dealer-empty">
        商品当前不可订或账号没有查看权限
      </view>
    </view>
    <view v-if="product && cart" class="dealer-dock">
      <view class="dealer-action-row">
        <navigator class="dealer-button" :url="`/pages/dealer/cart?store_id=${storeId}`">
          订货车 <text class="dealer-figure">{{ cart.length }}</text>
        </navigator>
        <button class="dealer-button dealer-button--primary" :disabled="!validQuantity || saving" @click="add">
          加入订货车
        </button>
      </view>
    </view>
  </view>
</template>

<style scoped>
.product-detail {
  display: grid;
  gap: 24px;
}

.product-media {
  display: grid;
  width: 100%;
  aspect-ratio: 4 / 3;
  place-items: center;
  overflow: clip;
  border-radius: 12px;
  background: var(--dealer-raised);
}

.product-media image {
  width: 100%;
  height: 100%;
}

.product-price {
  color: var(--dealer-accent);
  font-size: 32px;
  font-weight: 750;
}

.product-units {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.product-unit--selected {
  color: var(--dealer-accent);
  background: var(--dealer-accent-light);
  border-color: currentColor;
}

.product-qty-label {
  font-size: 14px;
  font-weight: 500;
}

.product-stepper {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
  max-width: 220px;
}

.product-stepper-input {
  flex: 1;
  min-width: 0;
  min-height: var(--dealer-control-height);
  margin-top: 0;
  padding: 0 10px;
  border: 1px solid var(--dealer-rule);
  border-radius: var(--dealer-control-radius);
  background: var(--dealer-control-fill);
  color: var(--dealer-ink);
  font-size: 16px;
  text-align: center;
}

.product-description {
  grid-column: 1 / -1;
  min-width: 0;
  overflow-wrap: anywhere;
}

.product-description :deep(ul),
.product-description :deep(ol) {
  padding-inline-start: 1.5em;
}

.product-description :deep(ul) {
  list-style-type: disc;
}

.product-description :deep(ol) {
  list-style-type: decimal;
}

.product-description :deep(a) {
  color: var(--dealer-accent);
  text-decoration: underline;
  cursor: pointer;
}

.product-description :deep(img) {
  max-width: 100%;
  height: auto;
}

@media (min-width: 680px) {
  .product-detail:has(.product-media) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .product-info {
    padding-block: 16px;
  }
}
</style>
