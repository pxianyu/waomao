<script setup lang="ts">
import type { CartLine, DealerAddress, DealerOrderPreview, DealerProfile } from '@/api/dealer'
import { dealerCartKey, dealerPaidQuantity, dealerTaxLabel, fetchDealerAddresses, fetchDealerCart, fetchDealerOrders, formatDealerMoney, previewDealerOrder, submitDealerOrder } from '@/api/dealer'
import DealerAddressField from '@/components/dealer-address-field.vue'
import type { HttpError } from '@/http/types'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '订货确认' } })

const storeId = ref(-1)
const quoteId = ref(0)
const reorderId = ref(0)
const formerPrices = ref<Record<string, string>>({})
const browserInput = 'input'
const browserTextarea = 'textarea'
const items = ref<CartLine[]>([])
const preview = ref<DealerOrderPreview>()
const stalePreview = ref<DealerOrderPreview>()
const changesHeading = ref<HTMLElement>()
const priceChanges = computed(() => {
  if (!stalePreview.value || !preview.value)
    return []
  const prices = new Map(stalePreview.value.items.map(item => [item.id, item.amount]))
  return preview.value.items.flatMap((item) => {
    const before = prices.get(item.id)
    return before === undefined || before === item.amount ? [] : [{ ...item, before }]
  })
})
const names = ref<Record<number, string>>({})
const prices = computed(() => {
  const rows = new Map<string, { price: string, unit: string, amount: string, factor: number, base: string }>()
  for (const item of preview.value?.items ?? []) {
    for (const part of item.order_lines ?? [{ unit_code: item.order_unit ?? item.unit_code, order_price: item.order_price ?? item.price, amount: item.amount, unit_factor: item.unit_factor ?? 1 }]) {
      const key = dealerCartKey({ product_id: item.id, unit_code: part.unit_code === item.unit_code ? undefined : part.unit_code })
      rows.set(key, { price: part.order_price, unit: part.unit_code, amount: part.amount, factor: part.unit_factor, base: item.unit_code })
    }
  }
  return rows
})
const addresses = ref<DealerAddress[]>([])
const selectedAddressId = ref(0)
const addressLoading = ref(false)
const addressNotice = ref('')
const initializing = ref(true)
const saving = ref(false)
const orderId = ref(0)
const orderNo = ref('')
const approved = ref(false)
const error = ref('')
const cartChanged = ref(false)
const form = reactive({ recipient: '', phone: '', address: '', remark: '', requested_date: '', customer_po_no: '', delivery: 'DELIVERY' as 'DELIVERY' | 'PICKUP' })
const channel = computed(() => (useUserStore().userInfo as DealerProfile).channels?.find(item => item.id === storeId.value))
const input = computed(() => ({ store_id: storeId.value, quote_id: quoteId.value, reorder_id: reorderId.value, items: items.value }))
const ready = computed(() => form.recipient.trim() && /^\+?[0-9() -]{5,24}$/.test(form.phone.trim()) && (form.delivery === 'PICKUP' || (!addressLoading.value && form.address.trim())))
let previousAttempt = ''
let requestId = ''

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.redirectTo({ url: `/pages/dealer/cart?store_id=${storeId.value}` })
}

function selectAddress(id: number) {
  selectedAddressId.value = id
  addressNotice.value = ''
  const entry = addresses.value.find(item => item.id === id)
  if (!entry)
    return
  const { recipient, phone, address } = entry
  Object.assign(form, { recipient, phone, address })
}

async function refreshAddresses() {
  if (storeId.value < 0 || orderNo.value)
    return
  addressLoading.value = true
  try {
    addresses.value = (await fetchDealerAddresses(storeId.value, true)).items
    if (!selectedAddressId.value || form.delivery === 'PICKUP')
      return
    const selected = addresses.value.find(item => item.id === selectedAddressId.value)
    if (!selected) {
      selectedAddressId.value = 0
      Object.assign(form, { recipient: '', phone: '', address: '' })
      addressNotice.value = '原收货地址已删除，请重新选择或手动填写。'
      return
    }
    if (selected.recipient !== form.recipient || selected.phone !== form.phone || selected.address !== form.address) {
      selectAddress(selected.id)
      addressNotice.value = '收货地址已更新，请核对新的收货信息。'
    }
  }
  catch {
    addresses.value = []
    if (selectedAddressId.value && form.delivery === 'DELIVERY') {
      selectedAddressId.value = 0
      Object.assign(form, { recipient: '', phone: '', address: '' })
    }
    addressNotice.value = '常用地址读取失败，可手动填写。'
  }
  finally {
    addressLoading.value = false
  }
}

onShow(refreshAddresses)

async function review() {
  if (saving.value)
    return
  saving.value = true
  preview.value = undefined
  error.value = ''
  try {
    if (quoteId.value || items.value.length) {
      const result = await previewDealerOrder(input.value)
      names.value = Object.fromEntries(result.items.map(item => [item.id, item.name_zh]))
      preview.value = result
      // #ifdef H5
      if (stalePreview.value) {
        await nextTick()
        changesHeading.value?.focus()
      }
      // #endif
    }
  }
  catch (failure) {
    error.value = (failure as HttpError).message
  }
  finally {
    saving.value = false
  }
}

async function submit() {
  if (!preview.value || !ready.value || preview.value.credit?.can_submit === false || saving.value)
    return
  const data = {
    ...input.value,
    ...form,
    from_cart: !quoteId.value && !reorderId.value,
    address_id: form.delivery === 'DELIVERY' && selectedAddressId.value ? selectedAddressId.value : undefined,
    address: form.delivery === 'DELIVERY' ? form.address : '',
    preview_key: preview.value.preview_key,
  }
  const payload = JSON.stringify(data)
  if (payload !== previousAttempt) {
    requestId = `${String(Date.now())}-${Math.random().toString(36).slice(2)}`
    previousAttempt = payload
  }
  saving.value = true
  error.value = ''
  try {
    const order = await submitDealerOrder({ ...data, request_id: requestId })
    orderId.value = order.id
    orderNo.value = order.sales_no
    approved.value = order.status === 'DEALER_CONFIRMED'
  }
  catch (failure) {
    const conflict = failure as HttpError
    if (conflict.code === 409) {
      if (data.address_id)
        await refreshAddresses()
      stalePreview.value = preview.value
      preview.value = undefined
      if (data.from_cart) {
        const cart = await fetchDealerCart(storeId.value).catch(() => null)
        const current = new Map(cart?.items.map(line => [dealerCartKey(line), line.quantity]))
        cartChanged.value = items.value.some(line => current.get(dealerCartKey(line)) !== line.quantity)
      }
    }
    error.value = conflict.message
    uni.pageScrollTo({ scrollTop: 0, duration: 0 })
  }
  finally {
    saving.value = false
  }
}

onLoad(async (options) => {
  storeId.value = Number(options?.store_id ?? 0)
  quoteId.value = Number(options?.quote_id ?? 0)
  reorderId.value = Number(options?.reorder_id ?? 0)
  try {
    if (reorderId.value) {
      const [order] = (await fetchDealerOrders(1, { id: reorderId.value })).records
      if (!order || (order.dealer_store_id !== storeId.value && !(storeId.value === 0 && order.is_temporary_transfer))) {
        error.value = '原订单不存在或没有复购权限。'
        return
      }
      items.value = order.items.flatMap(item => item.order_lines
        ? item.order_lines.map(part => ({
            product_id: item.id,
            quantity: part.order_quantity,
            unit_code: part.unit_code === item.unit_code ? undefined : part.unit_code,
          }))
        : [{
            product_id: item.id,
            quantity: dealerPaidQuantity(item),
            unit_code: item.order_unit,
          }])
        .filter(item => item.quantity > 0)
      formerPrices.value = Object.fromEntries(order.items.flatMap(item => item.order_lines
        ? item.order_lines.map(part => [dealerCartKey({ product_id: item.id, unit_code: part.unit_code === item.unit_code ? undefined : part.unit_code }), part.order_price])
        : [[dealerCartKey({ product_id: item.id, unit_code: item.order_unit }), item.order_price ?? item.price]]))
      names.value = Object.fromEntries(order.items.map(item => [item.id, item.name_zh]))
    }
    else if (!quoteId.value) {
      items.value = (await fetchDealerCart(storeId.value)).items
      if (typeof options?.lines === 'string') {
        const selected = new Set<string>(JSON.parse(decodeURIComponent(options.lines)))
        items.value = items.value.filter(item => selected.has(dealerCartKey(item)))
      }
    }
    await review()
  }
  catch {
    error.value = '订货明细读取失败，请返回后重试。'
  }
  finally {
    initializing.value = false
  }
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title checkout-title">
          {{ orderNo ? '订货结果' : quoteId ? '报价转订货单' : reorderId ? '复购确认' : '确认订货' }}
        </h1>
      </header>
      <view v-if="orderNo" class="dealer-paper dealer-block checkout-success" role="status">
        <text class="dealer-icon i-carbon-checkmark-outline" aria-hidden="true" />
        <h2 class="dealer-heading">
          {{ approved ? '订单已确认' : '已提交审核' }}
        </h2>
        <view class="dealer-figure">
          {{ orderNo }}
        </view>
        <view class="checkout-success-actions">
          <navigator :url="`/pages/dealer/orders?id=${orderId}`" class="dealer-button dealer-button--primary">
            查看本笔订单
          </navigator>
          <navigator url="/pages/dealer/ordering" open-type="redirect" class="dealer-button">
            继续订货
          </navigator>
        </view>
      </view>
      <template v-else>
        <view v-if="error" class="dealer-error dealer-block" role="alert">
          {{ error }}
        </view>
        <view v-if="preview && stalePreview" class="dealer-paper dealer-block checkout-changes" role="status">
          <h2 ref="changesHeading" class="dealer-heading" tabindex="-1">
            {{ priceChanges.length || stalePreview.total !== preview.total ? '价格已更新' : '已重新试算' }}
          </h2>
          <view v-if="stalePreview.promotion?.gift && !preview.promotion?.gift" class="dealer-rule-row">
            原赠品 {{ stalePreview.promotion.gift.name }} 已不再适用于本单，请确认后再提交。
          </view>
          <view v-for="item in priceChanges" :key="item.id" class="dealer-rule-row">
            <view>{{ item.name_zh }}</view>
            <view class="dealer-micro dealer-figure">
              商品小计 ¥{{ formatDealerMoney(item.before) }} → ¥{{ formatDealerMoney(item.amount) }}
            </view>
          </view>
          <view class="dealer-summary-line checkout-total">
            <text>原订单合计</text><text class="dealer-figure">¥{{ formatDealerMoney(stalePreview.total) }}</text>
          </view>
          <view class="dealer-summary-line checkout-total">
            <text>重新试算合计</text><text class="dealer-figure">¥{{ formatDealerMoney(preview.total) }}</text>
          </view>
          <view v-if="preview.tax" class="dealer-summary-line checkout-total">
            <text>{{ dealerTaxLabel(preview.tax) }}</text><text class="dealer-figure">¥{{ formatDealerMoney(preview.tax.amount) }}</text>
          </view>
        </view>
        <view class="checkout-grid">
          <view v-if="initializing && !items.length" class="dealer-empty" role="status">
            正在读取订货明细…
          </view>
          <view v-else-if="!quoteId && !items.length && !saving && !error" class="dealer-empty">
            <view>没有可提交的商品</view>
            <button class="dealer-button dealer-block" @click="goBack">
              返回
            </button>
          </view>
          <view v-if="items.length || preview?.items.length" class="dealer-paper dealer-block checkout-items">
            <view class="dealer-section-head">
              <h2 class="dealer-heading">
                商品明细
              </h2>
              <text class="dealer-micro">{{ quoteId ? preview?.items.length : items.length }} 项</text>
            </view>
            <view v-for="(line, index) in quoteId ? [] : items" :key="dealerCartKey(line)" class="checkout-line">
              <view class="checkout-product">
                <view class="checkout-line-name">
                  {{ names[line.product_id] || `商品 ${line.product_id}` }}
                </view>
                <view v-if="prices.has(dealerCartKey(line))" class="dealer-micro dealer-figure">
                  <template v-if="!reorderId">
                    {{ line.quantity }} {{ prices.get(dealerCartKey(line))!.unit }} ×
                  </template>¥{{ formatDealerMoney(prices.get(dealerCartKey(line))!.price) }}<template v-if="reorderId">
                    / {{ prices.get(dealerCartKey(line))!.unit }}
                  </template>
                </view>
                <view v-if="line.unit_code && prices.has(dealerCartKey(line))" class="dealer-micro dealer-figure">
                  1 {{ line.unit_code }} = {{ prices.get(dealerCartKey(line))!.factor }} {{ prices.get(dealerCartKey(line))!.base }}
                </view>
                <view v-if="prices.has(dealerCartKey(line)) && formerPrices[dealerCartKey(line)] && prices.get(dealerCartKey(line))!.price !== formerPrices[dealerCartKey(line)]" class="dealer-micro dealer-error">
                  原采购价 ¥{{ formatDealerMoney(formerPrices[dealerCartKey(line)]) }}
                </view>
              </view>
              <text v-if="prices.has(dealerCartKey(line))" class="checkout-amount dealer-figure">
                ¥{{ formatDealerMoney(prices.get(dealerCartKey(line))!.amount) }}
              </text>
              <view v-if="reorderId" class="checkout-line-actions">
                <label class="checkout-qty">
                  <text class="dealer-micro">数量 {{ line.unit_code }}</text>
                  <!-- #ifdef H5 -->
                  <component
                    :is="browserInput" class="checkout-quantity" type="number" min="1" step="1" inputmode="numeric"
                    :value="line.quantity" :disabled="saving" :aria-label="`订货数量 ${names[line.product_id] || line.product_id}`"
                    @input="line.quantity = Number(($event.target as HTMLInputElement).value); preview = undefined; stalePreview = undefined"
                  />
                  <!-- #endif -->
                  <!-- #ifndef H5 -->
                  <input v-model.number="line.quantity" class="checkout-quantity" type="number" :disabled="saving" :aria-label="`订货数量 ${names[line.product_id] || line.product_id}`" @input="preview = undefined; stalePreview = undefined">
                  <!-- #endif -->
                </label>
                <button
                  role="button" class="dealer-button dealer-button--icon dealer-button--plain" :disabled="saving"
                  :aria-label="`移除 ${names[line.product_id] || line.product_id}`" @click="items.splice(index, 1); preview = undefined; stalePreview = undefined"
                >
                  <text class="dealer-icon i-carbon-trash-can" aria-hidden="true" />
                </button>
              </view>
            </view>
            <view v-for="line in quoteId ? preview?.items ?? [] : []" :key="line.id" class="checkout-line">
              <view class="checkout-product">
                <view class="checkout-line-name">
                  {{ line.name_zh }}
                </view>
                <template v-if="line.order_lines">
                  <view v-for="part in line.order_lines" :key="part.unit_code" class="dealer-micro dealer-figure">
                    {{ part.order_quantity }} {{ part.unit_code }} × ¥{{ formatDealerMoney(part.order_price) }}
                    <text v-if="part.unit_factor > 1"> · 每单位 {{ part.unit_factor }} {{ line.unit_code }}</text>
                  </view>
                </template>
                <text v-else-if="dealerPaidQuantity(line)" class="dealer-micro dealer-figure">{{ dealerPaidQuantity(line) }} {{ line.order_unit ?? line.unit_code }} × ¥{{ formatDealerMoney(line.order_price ?? line.price) }}</text>
                <text v-else class="dealer-micro">赠品 {{ line.quantity }} {{ line.unit_code }}</text>
              </view>
              <text class="checkout-amount dealer-figure">¥{{ formatDealerMoney(line.amount) }}</text>
            </view>
            <view v-if="preview?.promotion?.gift" class="checkout-gift">
              <text class="checkout-gift-name">赠 {{ preview.promotion.gift.name }} × {{ preview.promotion.gift.quantity }} {{ preview.promotion.gift.unit }}</text>
              <text class="dealer-micro">{{ preview.promotion.name }}</text>
            </view>
          </view>

          <view v-if="preview || items.length" class="dealer-paper dealer-block checkout-shipping">
            <h2 class="dealer-heading">
              交货信息
            </h2>
            <view class="checkout-delivery" role="group" aria-label="交货方式">
              <button
                class="dealer-button" :class="{ 'delivery-active': form.delivery === 'DELIVERY' }"
                :aria-pressed="form.delivery === 'DELIVERY'" :disabled="saving" @click="form.delivery = 'DELIVERY'"
              >
                配送
              </button>
              <button
                class="dealer-button" :class="{ 'delivery-active': form.delivery === 'PICKUP' }"
                :aria-pressed="form.delivery === 'PICKUP'" :disabled="saving" @click="form.delivery = 'PICKUP'"
              >
                自提
              </button>
            </view>
            <view v-if="form.delivery === 'DELIVERY' && addressNotice" :class="selectedAddressId ? 'dealer-micro' : 'dealer-error'" role="status">
              {{ addressNotice }}
            </view>
            <!-- #ifdef H5 -->
            <label v-if="form.delivery === 'DELIVERY' && addresses.length" class="dealer-field">
              常用收货地址
              <select v-model.number="selectedAddressId" class="dealer-input" aria-label="常用收货地址" :disabled="saving" @change="selectAddress(selectedAddressId)">
                <option :value="0">手动填写地址</option>
                <option v-for="item in addresses" :key="item.id" :value="item.id">{{ item.recipient }} · {{ item.phone }} · {{ item.address }}</option>
              </select>
            </label>
            <!-- #endif -->
            <!-- #ifndef H5 -->
            <picker
              v-if="form.delivery === 'DELIVERY' && addresses.length"
              class="dealer-block" :range="addresses" range-key="address" :disabled="saving"
              @change="selectAddress(addresses[Number($event.detail.value)].id)"
            >
              <view class="dealer-button">
                选择常用地址 <text class="dealer-icon i-carbon-chevron-down" aria-hidden="true" />
              </view>
            </picker>
            <!-- #endif -->
            <view v-if="form.delivery === 'DELIVERY' && selectedAddressId" class="dealer-micro checkout-address-summary">
              <text>{{ form.recipient }} · {{ form.phone }}</text>
              <text>{{ form.address }}</text>
              <!-- #ifndef H5 -->
              <button class="dealer-button dealer-button--plain" :disabled="saving" @click="selectedAddressId = 0">
                手动填写地址
              </button>
              <!-- #endif -->
            </view>
            <view v-else class="checkout-contacts">
              <label class="dealer-field">
                <text>联系人</text>
                <!-- #ifdef H5 -->
                <component :is="browserInput" class="dealer-input" type="text" :value="form.recipient" aria-label="联系人" aria-required="true" placeholder="填写收货人姓名" :maxlength="80" :disabled="saving" @input="form.recipient = ($event.target as HTMLInputElement).value; selectedAddressId = 0" />
                <!-- #endif -->
                <!-- #ifndef H5 -->
                <input v-model="form.recipient" aria-label="联系人" aria-required="true" placeholder="填写收货人姓名" :maxlength="80" :disabled="saving" @input="selectedAddressId = 0">
                <!-- #endif -->
              </label>
              <label class="dealer-field">
                <text>联系电话</text>
                <!-- #ifdef H5 -->
                <component :is="browserInput" class="dealer-input" type="tel" :value="form.phone" aria-label="联系电话" aria-required="true" placeholder="填写收货人电话" :maxlength="24" :disabled="saving" @input="form.phone = ($event.target as HTMLInputElement).value; selectedAddressId = 0" />
                <!-- #endif -->
                <!-- #ifndef H5 -->
                <input v-model="form.phone" aria-label="联系电话" aria-required="true" placeholder="填写收货人电话" :maxlength="24" :disabled="saving" @input="selectedAddressId = 0">
                <!-- #endif -->
              </label>
            </view>
            <DealerAddressField v-if="form.delivery === 'DELIVERY' && !selectedAddressId" v-model="form.address" :disabled="saving" />
            <navigator v-if="form.delivery === 'DELIVERY' && channel?.abilities.includes('address')" :url="`/pages/dealer/addresses?store_id=${storeId}`" class="market-link">
              管理常用地址 <text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
            </navigator>
            <label class="dealer-field">
              <text>期望交货日期（选填）</text>
              <view class="checkout-date">
                <!-- #ifdef H5 -->
                <component :is="browserInput" :value="form.requested_date" type="date" class="dealer-control checkout-date-input" aria-label="期望交货日期" :disabled="saving" @input="form.requested_date = ($event.target as HTMLInputElement).value" />
                <!-- #endif -->
                <!-- #ifndef H5 -->
                <picker mode="date" :value="form.requested_date" :disabled="saving" @change="form.requested_date = String($event.detail.value)">
                  <view class="dealer-button checkout-date-button">
                    <text class="dealer-icon i-carbon-calendar" aria-hidden="true" /> {{ form.requested_date || '选择日期' }}
                  </view>
                </picker>
                <!-- #endif -->
                <button v-if="form.requested_date" class="dealer-button dealer-button--plain" :disabled="saving" @click="form.requested_date = ''">
                  清除
                </button>
              </view>
            </label>
            <label class="dealer-field">
              <text>客户采购单号（选填）</text>
              <component :is="browserInput" :value="form.customer_po_no" class="dealer-control" aria-label="客户采购单号" maxlength="120" :disabled="saving" @input="form.customer_po_no = ($event.target as HTMLInputElement).value" />
            </label>
            <label class="dealer-field">
              <text>订单备注</text>
              <!-- #ifdef H5 -->
              <component :is="browserTextarea" class="dealer-control" :value="form.remark" aria-label="订单备注" maxlength="1000" :disabled="saving" @input="form.remark = ($event.target as HTMLTextAreaElement).value" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <textarea v-model="form.remark" aria-label="订单备注" :maxlength="1000" :disabled="saving" />
              <!-- #endif -->
            </label>
          </view>

          <view v-if="preview" class="dealer-paper dealer-block checkout-fees">
            <h2 class="dealer-heading">
              费用明细
            </h2>
            <view class="dealer-summary-line checkout-total">
              <text>商品小计</text><text class="dealer-figure">¥{{ formatDealerMoney(preview.subtotal) }}</text>
            </view>
            <view class="dealer-summary-line checkout-total">
              <text>运费及杂费</text><text class="dealer-figure">¥{{ formatDealerMoney(preview.fees) }}</text>
            </view>
            <view v-if="Number(preview.discount)" class="dealer-summary-line checkout-total">
              <text>{{ preview.promotion?.name || '折扣' }}</text><text class="dealer-figure">{{ Number(preview.discount) ? '−' : '' }}¥{{ formatDealerMoney(preview.discount) }}</text>
            </view>
            <view v-if="preview.tax" class="dealer-summary-line checkout-total">
              <text>{{ dealerTaxLabel(preview.tax) }}</text><text class="dealer-figure">¥{{ formatDealerMoney(preview.tax.amount) }}</text>
            </view>
            <view class="dealer-summary-line checkout-total">
              <text>结算方式</text><text>{{ preview.credit?.enabled ? `账期 Net ${preview.credit.payment_terms_days}` : '线下结算' }}</text>
            </view>
            <view v-if="preview.credit?.enabled" class="dealer-summary-line checkout-total">
              <text>账期 / 可用额度</text>
              <text>Net {{ preview.credit.payment_terms_days }} · ¥{{ formatDealerMoney(preview.credit.available_amount) }}</text>
            </view>
            <view v-if="preview.credit?.enabled && preview.credit.can_submit === false" class="checkout-error" role="alert">
              {{ preview.credit.block_overdue && Number(preview.credit.overdue_amount) > 0 ? '存在逾期应收，暂不能提交账期订单' : '订单金额超出当前可用授信额度' }}
            </view>
          </view>
        </view>
      </template>
    </view>
    <view v-if="!orderNo && (items.length || quoteId)" class="dealer-dock">
      <view class="dealer-action-row">
        <view>
          <text class="dealer-micro">{{ preview ? '订单合计' : cartChanged ? '请核对订货车' : '待重新试算' }}</text>
          <view v-if="preview" class="checkout-grand dealer-figure">
            ¥{{ formatDealerMoney(preview.total) }}
          </view>
        </view>
        <button v-if="preview" class="dealer-button dealer-button--primary" :loading="saving" :disabled="saving || !ready || preview.credit?.can_submit === false" @click="submit">
          提交订货
        </button>
        <button v-else-if="cartChanged" class="dealer-button dealer-button--primary" @click="goBack">
          返回订货车
        </button>
        <button v-else class="dealer-button dealer-button--primary" :loading="saving" :disabled="saving" @click="review">
          重新试算
        </button>
      </view>
    </view>
  </view>
</template>

<style scoped>
.checkout-gift {
  display: grid;
  gap: var(--space-1);
  margin-top: var(--space-3);
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--dealer-accent-light);
  overflow-wrap: anywhere;
}

.checkout-gift-name {
  font-weight: 650;
}

.checkout-address-summary {
  display: grid;
  gap: 4px;
  margin-top: 12px;
  padding: 12px 14px;
  border: 1px solid var(--dealer-rule);
  border-radius: var(--dealer-control-radius);
  background: var(--dealer-raised);
  color: var(--dealer-ink);
  overflow-wrap: anywhere;
}

.checkout-title {
  font-size: 20px;
}

.checkout-contacts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.checkout-channel,
.checkout-line-actions,
.checkout-date {
  display: flex;
  align-items: center;
  gap: 8px;
}

.checkout-date-input {
  width: auto;
  min-width: 150px;
}

.checkout-date {
  margin-top: 4px;
}

.checkout-channel {
  min-width: 0;
  overflow-wrap: anywhere;
}

.checkout-line {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  gap: 8px 12px;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--dealer-rule);
}

.checkout-product {
  min-width: 0;
  overflow-wrap: break-word;
}

.checkout-line-name,
.checkout-amount {
  font-weight: 600;
}

.checkout-line-actions {
  grid-column: 1 / -1;
  justify-content: space-between;
}

.checkout-qty {
  display: flex;
  align-items: center;
  gap: 8px;
}

.checkout-quantity {
  box-sizing: border-box;
  background: var(--dealer-paper);
  font-size: 16px;
  width: 62px;
  min-height: 44px;
  border: 1px solid var(--dealer-line);
  border-radius: 7px;
  color: var(--dealer-ink);
  font-variant-numeric: tabular-nums;
  text-align: center;
}

.checkout-delivery {
  display: flex;
  gap: 12px;
  margin-top: 12px;
}

.checkout-delivery .dealer-button {
  flex: 1;
}

.checkout-delivery .delivery-active {
  border-color: var(--dealer-focus);
  background: var(--dealer-accent-light);
  color: var(--dealer-accent);
}

.checkout-total {
  margin-top: 8px;
  color: var(--dealer-muted);
}

.checkout-changes {
  border-color: var(--dealer-focus);
  background: var(--dealer-accent-light);
}

.checkout-grand {
  font-size: 24px;
  line-height: 1.2;
  font-weight: 680;
  color: var(--dealer-accent);
}

.checkout-success {
  display: grid;
  justify-items: start;
  gap: 12px;
  padding: 32px 24px;
}

.checkout-success .dealer-icon {
  width: 32px;
  height: 32px;
  color: var(--dealer-good);
}

.checkout-success-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

@media (max-width: 360px) {
  .checkout-contacts {
    grid-template-columns: minmax(0, 1fr);
    gap: 0;
  }
}

@media (min-width: 760px) {
  .checkout-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    grid-template-rows: max-content 1fr;
    gap: 16px;
    align-items: start;
    margin-top: 16px;
  }

  .checkout-grid > .dealer-block {
    margin-top: 0;
  }

  .checkout-items {
    grid-area: 1 / 1;
  }

  .checkout-shipping {
    grid-area: 1 / 2 / span 2;
  }

  .checkout-fees {
    grid-area: 2 / 1;
  }
}
</style>
