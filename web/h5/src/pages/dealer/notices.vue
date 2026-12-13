<script setup lang="ts">
import { useUserStore } from '@/store/user'
import DealerNavigation from '@/components/dealer-navigation.vue'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '消息公告' } })

const user = useUserStore()
const announcement = ref('')
const loading = ref(true)
const error = ref(false)

/** 读取当前厂家公告，重新进入时刷新发布内容。 */
async function load() {
  loading.value = true
  error.value = false
  try {
    announcement.value = (await user.fetchUserInfo()).announcement
  }
  catch {
    error.value = true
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
          消息公告
        </h1>
      </header>
      <view v-if="loading" class="dealer-empty" role="status">
        正在读取公告…
      </view>
      <view v-else-if="error" class="dealer-paper dealer-block" role="alert">
        <text class="dealer-error">公告读取失败。</text>
        <button class="dealer-button dealer-block" @click="load">
          重试
        </button>
      </view>
      <article v-else-if="announcement" class="dealer-paper dealer-block">
        <h2 class="dealer-heading">
          厂家公告
        </h2>
        <p class="notice-body">
          {{ announcement }}
        </p>
      </article>
      <view v-else class="dealer-paper dealer-block dealer-empty" role="status">
        暂无厂家公告。
      </view>
    </main>
    <DealerNavigation active="mine" />
  </view>
</template>

<style scoped>
.notice-body {
  margin: 12px 0 0;
  line-height: 1.7;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
</style>
