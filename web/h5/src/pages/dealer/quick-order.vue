<script setup lang="ts">
import type { DealerCartImport } from '@/api/dealer'
import { addDealerCartImport, dealerCartKey, formatDealerMoney, previewDealerCartImport } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '快速订货' } })

const user = useUserStore()
const channel = computed(() => user.dealerChannel)
const canOrder = computed(() => channel.value?.abilities.includes('order'))
const text = ref('')
const file = shallowRef<File>()
const result = ref<DealerCartImport>()
const error = ref('')
const loading = ref(true)
const saving = ref(false)
const browserInput = 'input'
const browserButton = 'button'
const browserTextarea = 'textarea'
const fileInput = ref<HTMLInputElement>()
const reviewHeading = ref<HTMLElement>()

async function choose(event: Event) {
  const input = event.target as HTMLInputElement
  const selected = input.files?.[0]
  input.value = ''
  if (!selected)
    return
  file.value = selected
  await preview()
}

/** 预览只读取当前渠道价格和购物车。 */
async function preview() {
  if (!channel.value || saving.value)
    return
  saving.value = true
  error.value = ''
  try {
    result.value = await previewDealerCartImport(channel.value.id, text.value, file.value)
    await nextTick()
    reviewHeading.value?.focus()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    saving.value = false
  }
}

/** 提交核对过的增量，由后端检查预览期间是否有变化。 */
async function add() {
  if (!channel.value || !result.value?.preview_key || saving.value)
    return
  saving.value = true
  error.value = ''
  try {
    const { items, preview_key } = result.value
    await addDealerCartImport(channel.value.id, items.map(({ product_id, quantity, unit_code }) => ({ product_id, quantity, unit_code })), preview_key)
    uni.showToast({ title: '已加入订货车', icon: 'success' })
    uni.redirectTo({ url: '/pages/dealer/cart' })
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    saving.value = false
  }
}

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/index/index' })
}

async function open() {
  loading.value = true
  error.value = ''
  try {
    await user.fetchUserInfo()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

onLoad(open)
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell quick-order">
      <header class="market-page-head">
        <view class="dealer-nav-head">
          <button class="dealer-nav-back" @click="goBack">
            <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
          </button>
          <h1 class="dealer-title">
            快速订货
          </h1>
        </view>
        <navigator v-if="canOrder" class="dealer-button" url="/pages/dealer/purchase-lists" open-type="redirect">
          采购清单
        </navigator>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </view>
      <view v-if="loading" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取订货信息">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="!canOrder" class="dealer-empty">
        当前账号暂未开放订货。
        <button v-if="error" class="dealer-button" @click="open">
          重试
        </button>
      </view>
      <section v-else-if="!result" class="dealer-paper dealer-block" aria-labelledby="quick-import">
        <h2 id="quick-import" class="dealer-heading">
          导入订货明细
        </h2>
        <!-- #ifdef H5 -->
        <view class="quick-upload dealer-rule-row">
          <component :is="browserButton" type="button" class="dealer-button dealer-button--primary" :disabled="saving" @click="fileInput?.click()">
            <text class="dealer-icon i-carbon-upload" aria-hidden="true" />
            {{ saving && file ? '正在核对…' : file ? '更换订货文件' : '上传订货文件' }}
          </component>
          <component :is="browserInput" ref="fileInput" type="file" hidden accept=".csv,.txt,.tsv,.xlsx" :disabled="saving" @change="choose" />
          <text v-if="!file" class="dealer-micro">CSV、TXT、TSV 或 XLSX，最大 5 MB</text>
          <strong v-else class="quick-filename" role="status">{{ file.name }}</strong>
          <button v-if="file" class="dealer-button dealer-button--plain" :disabled="saving" @click="file = undefined">
            移除文件
          </button>
        </view>
        <!-- #endif -->
        <label v-if="!file" class="dealer-field">
          粘贴订货明细
          <!-- #ifdef H5 -->
          <component :is="browserTextarea" :value="text" class="dealer-input quick-text" aria-label="粘贴订货明细" placeholder="货号(SKU) | 单位 | 数量，例如：SKU001 | 箱 | 10" :disabled="saving" @input="text = ($event.target as HTMLTextAreaElement).value" />
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <textarea v-model="text" :maxlength="-1" class="dealer-input quick-text" aria-label="粘贴订货明细" placeholder="货号(SKU) | 单位 | 数量，例如：SKU001 | 箱 | 10" :disabled="saving" />
          <!-- #endif -->
        </label>
        <view v-if="!file" class="dealer-micro dealer-rule-row">
          可直接粘贴 Excel 单元格（支持主/辅/单位条码），单位可留空，最多 1,000 行。
        </view>
        <view v-if="!file || !saving" class="quick-actions dealer-rule-row">
          <button class="dealer-button" :disabled="saving || (!file && !text.trim())" @click="preview">
            {{ saving ? '正在核对…' : file ? '重新核对当前文件' : '解析并核对' }}
          </button>
        </view>
      </section>
      <section v-else class="dealer-paper dealer-block" aria-labelledby="quick-review">
        <view class="dealer-section-head">
          <h2 id="quick-review" ref="reviewHeading" class="dealer-heading" tabindex="-1">
            核对订货明细
          </h2>
          <text class="dealer-micro">{{ result.items.length }} 项 · {{ result.errors.length }} 处错误</text>
        </view>
        <p v-if="file" class="dealer-micro quick-filename">
          {{ file.name }}
        </p>
        <ul v-if="result.errors.length" class="quick-errors dealer-error dealer-rule-row">
          <li v-for="entry in result.errors" :key="`${entry.line}-${entry.message}`">
            <strong>{{ entry.line ? `第 ${entry.line} 行` : '订货车' }} · {{ entry.message }}</strong>
            <text v-if="entry.source" class="dealer-micro">{{ entry.source }}</text>
          </li>
        </ul>
        <article v-for="item in result.items" :key="dealerCartKey(item)" class="dealer-rule-row">
          <view class="dealer-section-head">
            <view class="quick-source">
              <strong>{{ item.name }}</strong>
              <text class="dealer-micro">{{ item.sku }}</text>
            </view>
            <view class="quick-price dealer-figure">
              <strong>¥{{ formatDealerMoney(item.unit_price) }}</strong>
              <text class="dealer-micro"> / {{ item.unit }}</text>
            </view>
          </view>
          <view class="dealer-micro">
            <template v-if="item.cart_quantity">
              原有 {{ item.cart_quantity }} +
            </template>本次 {{ item.quantity }} {{ item.unit }} · 合并小计 ¥{{ formatDealerMoney(item.amount) }}
          </view>
          <view v-if="item.unit_code" class="dealer-micro">
            1 {{ item.unit }} = {{ item.unit_factor }} {{ item.base_unit }}
          </view>
        </article>
        <view class="quick-actions dealer-rule-row">
          <button class="dealer-button" :disabled="saving" @click="result = undefined; error = ''">
            返回修改
          </button>
          <button class="dealer-button dealer-button--primary" :disabled="saving || !result.preview_key" @click="add">
            {{ saving ? '正在加入…' : '确认加入订货车' }}
          </button>
        </view>
      </section>
    </main>
    <DealerNavigation active="quick" />
  </view>
</template>

<style scoped>
.quick-order {
  max-width: 860px;
}

.quick-order .quick-text {
  min-height: 168px;
}

.quick-source {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
  min-width: 0;
  overflow-wrap: anywhere;
}

.quick-price {
  flex-shrink: 0;
  max-width: 45%;
  overflow-wrap: anywhere;
  text-align: right;
}

.quick-upload {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-3);
}

.quick-filename {
  min-width: 0;
  overflow-wrap: anywhere;
}

.quick-errors {
  padding-inline-start: var(--space-6);
  overflow-wrap: anywhere;
}

.quick-errors .dealer-micro {
  display: block;
}

.quick-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: end;
  gap: var(--space-2);
}

.quick-actions .dealer-button {
  margin: 0;
}
</style>
