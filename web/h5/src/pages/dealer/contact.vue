<script setup lang="ts">
import type { DealerProfile } from '@/api/dealer'
import type { HttpError } from '@/http/types'
import { fetchDealerContact } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '联系业务员' } })

const user = useUserStore()
const profile = computed(() => user.userInfo as DealerProfile)
const contact = ref<Awaited<ReturnType<typeof fetchDealerContact>>>()
const error = ref('')
const loading = ref(true)
const storeId = ref<number>()
const canViewOrders = computed(() => profile.value.channels?.some(channel => channel.abilities.includes('orders')))
const dialNumber = computed(() => contact.value?.phone?.replace(/[() -]/g, '') ?? '')

/** 订单入口携带原单渠道，「我的」使用当前业务账户。 */
async function load() {
  loading.value = true
  error.value = ''
  try {
    await user.fetchUserInfo()
    const channelId = storeId.value ?? user.dealerChannel?.id
    if (channelId === undefined) {
      error.value = '当前账号暂无专属业务员信息。'
      return
    }
    contact.value = await fetchDealerContact(channelId)
  }
  catch (failure) {
    error.value = (failure as HttpError).message
  }
  finally {
    loading.value = false
  }
}

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/dealer/members' })
}

function copyPhone() {
  if (!contact.value?.phone)
    return
  uni.setClipboardData({
    data: contact.value.phone,
    success: () => uni.showToast({ title: '已复制联系电话', icon: 'success' }),
  })
}

function makeCall() {
  if (!dialNumber.value)
    return
  uni.makePhoneCall({ phoneNumber: dialNumber.value })
}

onLoad((query) => {
  if (query?.store_id !== undefined)
    storeId.value = Number(query.store_id)
})
onShow(load)
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          联系业务员
        </h1>
      </header>
      <view v-if="loading" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取业务员信息">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="error" class="dealer-paper dealer-error dealer-block" role="alert">
        {{ error }}
        <button class="dealer-button" @click="load">
          重试
        </button>
      </view>
      <section v-else-if="contact" class="dealer-paper dealer-block" aria-label="专属业务员">
        <view class="dealer-micro">
          专属业务员
        </view>
        <h2 class="dealer-heading mt-1">
          {{ contact.name || '待分配负责人' }}
        </h2>
        <view class="dealer-summary-line dealer-rule-row dealer-block">
          <text>联系电话</text><strong class="dealer-figure">{{ contact.phone || '未维护' }}</strong>
        </view>
        <view v-if="/^\+?\d{5,24}$/.test(dialNumber)" class="dealer-block flex flex-wrap gap-2">
          <!-- #ifdef H5 -->
          <a class="dealer-button dealer-button--primary" :href="`tel:${dialNumber}`">
            <text class="dealer-icon i-carbon-phone" aria-hidden="true" />拨打电话
          </a>
          <!-- #endif -->
          <!-- #ifndef H5 -->
          <button class="dealer-button dealer-button--primary" @click="makeCall">
            <text class="dealer-icon i-carbon-phone" aria-hidden="true" />拨打电话
          </button>
          <!-- #endif -->
          <button class="dealer-button" @click="copyPhone">
            复制电话
          </button>
        </view>
        <p v-else class="dealer-micro dealer-block">
          请通过已有联系方式联系专属业务员。
        </p>
      </section>
      <view v-if="canViewOrders || profile.afterSalesVisible" class="dealer-paper dealer-account-list dealer-block">
        <navigator v-if="canViewOrders" class="dealer-account-row" url="/pages/dealer/orders">
          <text class="dealer-icon i-carbon-document" aria-hidden="true" /><text>查询订单</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="profile.afterSalesVisible" class="dealer-account-row" url="/pages/dealer/after-sales">
          <text class="dealer-icon i-carbon-renew" aria-hidden="true" /><text>售后记录</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
      </view>
    </main>
    <DealerNavigation active="mine" />
  </view>
</template>
