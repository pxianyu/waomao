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
      error.value = '当前账号没有可用的供货渠道。'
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

onLoad((query) => {
  if (query?.store_id !== undefined)
    storeId.value = Number(query.store_id)
})
onShow(load)
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell">
      <header class="market-page-head">
        <h1 class="dealer-title">
          联系业务员
        </h1>
        <navigator class="dealer-button" url="/pages/dealer/members" open-type="redirect">
          我的账户
        </navigator>
      </header>
      <view v-if="loading" class="dealer-paper dealer-block" role="status">
        正在读取供货方联系人…
      </view>
      <view v-else-if="error" class="dealer-paper dealer-error dealer-block" role="alert">
        {{ error }}
        <button class="dealer-button" @click="load">
          重试
        </button>
      </view>
      <section v-else-if="contact" class="dealer-paper dealer-block" aria-label="供货联系人">
        <h2 class="dealer-heading">
          {{ contact.name || '待分配负责人' }}
        </h2>
        <view class="dealer-summary-line dealer-rule-row">
          <text>供货渠道</text><strong>{{ contact.channel }}</strong>
        </view>
        <view class="dealer-summary-line dealer-rule-row">
          <text>联系电话</text><strong>{{ contact.phone || '未维护' }}</strong>
        </view>
        <a v-if="/^\+?\d{5,24}$/.test(dialNumber)" class="dealer-button dealer-button--primary dealer-block" :href="`tel:${dialNumber}`">
          拨打电话
        </a>
        <p v-else class="dealer-micro dealer-block">
          请通过已有联系方式联系供货方。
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
