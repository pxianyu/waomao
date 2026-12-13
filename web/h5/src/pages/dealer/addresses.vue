<script setup lang="ts">
import type { DealerAddress } from '@/api/dealer'
import { deleteDealerAddress, fetchDealerAddresses, saveDealerAddress } from '@/api/dealer'
import DealerAddressField from '@/components/dealer-address-field.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '收货地址' } })

const user = useUserStore()
const storeId = ref(0)
const addresses = ref<DealerAddress[]>([])
const loading = ref(true)
const editing = ref(false)
const saving = ref(false)
const error = ref('')
const form = reactive({ id: 0, recipient: '', phone: '', address: '' })

async function load() {
  addresses.value = (await fetchDealerAddresses(storeId.value)).items
}

function edit(address?: DealerAddress) {
  error.value = ''
  Object.assign(form, address ?? { id: 0, recipient: '', phone: '', address: '' })
  editing.value = true
}

async function save() {
  saving.value = true
  error.value = ''
  try {
    await saveDealerAddress(storeId.value, form)
    await load()
    editing.value = false
    uni.showToast({ title: '收货地址已保存', icon: 'success' })
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    saving.value = false
  }
}

async function remove(address: DealerAddress) {
  if (!(await uni.showModal({ title: '删除收货地址', content: address.address })).confirm)
    return
  saving.value = true
  error.value = ''
  try {
    await deleteDealerAddress(storeId.value, address.id)
    await load()
    uni.showToast({ title: '已删除地址', icon: 'success' })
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
    uni.reLaunch({ url: '/pages/dealer/members' })
}

onLoad(async (options) => {
  const parsed = options?.store_id !== undefined ? Number(options.store_id) : Number.NaN
  storeId.value = Number.isFinite(parsed) ? parsed : (user.dealerChannel?.id ?? 0)
  loading.value = true
  try {
    await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
})
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          收货地址
        </h1>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </view>
      <view v-if="loading && !editing" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取收货地址">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="editing" class="dealer-paper dealer-block">
        <h2 class="dealer-heading">
          {{ form.id ? '编辑地址' : '新增地址' }}
        </h2>
        <label class="dealer-field"><text>联系人</text><input v-model.trim="form.recipient" class="dealer-input" aria-label="联系人" placeholder="填写收货人姓名" :maxlength="80" :disabled="saving"></label>
        <label class="dealer-field"><text>联系电话</text><input v-model.trim="form.phone" class="dealer-input" aria-label="联系电话" placeholder="填写收货人电话" :maxlength="24" :disabled="saving"></label>
        <DealerAddressField v-model="form.address" :disabled="saving" />
        <view class="dealer-block flex gap-2">
          <button class="dealer-button dealer-button--primary" :loading="saving" :disabled="saving || !form.recipient || !form.phone || !form.address" @click="save">
            保存地址
          </button>
          <button class="dealer-button" :disabled="saving" @click="editing = false">
            取消
          </button>
        </view>
      </view>
      <template v-else>
        <view v-if="!addresses.length" class="dealer-empty">
          暂无收货地址
        </view>
        <view v-for="address in addresses" :key="address.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <text class="font-semibold">{{ address.recipient }}</text><text class="dealer-figure">{{ address.phone }}</text>
          </view>
          <view class="dealer-micro mt-2 break-words">
            {{ address.address }}
          </view>
          <view class="dealer-block flex gap-2">
            <button class="dealer-button" :disabled="saving" @click="edit(address)">
              编辑
            </button>
            <button class="dealer-button dealer-button--plain" :disabled="saving" @click="remove(address)">
              删除
            </button>
          </view>
        </view>
        <button class="dealer-button dealer-button--primary dealer-block" :disabled="saving" @click="edit()">
          <text class="dealer-icon i-carbon-add" aria-hidden="true" />新增地址
        </button>
      </template>
    </view>
  </view>
</template>
