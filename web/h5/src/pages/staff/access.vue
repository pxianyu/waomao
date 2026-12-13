<script setup lang="ts">
import type { StaffAccess, StaffDataScope } from '@/api/staff'
import { staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '我的权限' } })

const access = ref<StaffAccess>()
const loading = ref(true)
const error = ref('')
const scopeNames: Record<StaffDataScope, string> = {
  SELF: '本人负责',
  DEPT: '本部门',
  DEPT_AND_CHILD: '本部门及下级部门',
  ALL: '当前商户全部',
}
const moduleCount = computed(() => access.value?.menus.reduce((total, menu) => total + menu.children.length, 0) ?? 0)

/** 每次打开时读取当前角色及生效的套餐授权。 */
async function load() {
  if (!staffSession()) {
    uni.redirectTo({ url: '/pages/login/index?staff=1' })
    return
  }

  loading.value = true
  error.value = ''
  try {
    access.value = await staffRequest<StaffAccess>('/api/user/access')
  }
  catch (failure) {
    if (!staffSession())
      uni.redirectTo({ url: '/pages/login/index?staff=1' })
    else
      error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

/** 支持工作台内返回以及直接打开页面。 */
function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.redirectTo({ url: '/pages/staff/index' })
}

onShow(load)
</script>

<template>
  <view class="dealer-screen">
    <main class="dealer-shell staff-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          我的权限
        </h1>
      </header>
      <view v-if="loading" class="dealer-paper dealer-block" role="status">
        正在读取当前授权…
      </view>
      <view v-else-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button class="dealer-button" @click="load">
          重试
        </button>
      </view>
      <template v-else-if="access">
        <section class="dealer-paper dealer-block" aria-label="授权概览">
          <view class="dealer-section-head">
            <view class="min-w-0 break-words">
              <h2 class="dealer-heading">
                {{ access.name }}
              </h2>
              <p class="dealer-micro">
                {{ access.department || '未分配部门' }}
              </p>
            </view>
            <text class="dealer-pill dealer-pill--accent shrink-0">权限清单</text>
          </view>
          <dl class="dealer-rule-row grid grid-cols-3 m-0 mt-3 gap-2 pb-0">
            <div>
              <dt class="dealer-micro">
                授权模块
              </dt>
              <dd class="dealer-figure m-0 mt-1 text-lg">
                {{ moduleCount }}
              </dd>
            </div>
            <div>
              <dt class="dealer-micro">
                直营经销商
              </dt>
              <dd class="dealer-figure m-0 mt-1 text-lg">
                {{ access.customer_count ?? '未授权' }}
              </dd>
            </div>
            <div>
              <dt class="dealer-micro">
                可见订单
              </dt>
              <dd class="dealer-figure m-0 mt-1 text-lg">
                {{ access.order_count ?? '未授权' }}
              </dd>
            </div>
          </dl>
        </section>
        <section class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            角色与数据范围
          </h2>
          <p v-if="!access.roles.length" class="dealer-micro dealer-block">
            暂未分配角色
          </p>
          <view v-for="item in access.roles" :key="item.id" class="dealer-summary-line dealer-rule-row flex-wrap">
            <strong>{{ item.name }}</strong><text class="dealer-micro">{{ scopeNames[item.data_scope] }}</text>
          </view>
          <p v-if="access.customer_scope" class="dealer-micro mt-3">
            直营经销商按{{ scopeNames[access.customer_scope] }}查看。
          </p>
          <p v-if="access.order_count !== null" class="dealer-micro mt-1">
            {{ access.direct_order_scope ? `直营订单按${scopeNames[access.direct_order_scope]}查看。` : '直营订单未授权。' }}门店订单按授权门店查看。
          </p>
        </section>
        <section class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            功能操作权限
          </h2>
          <p v-if="!access.menus.length" class="dealer-micro dealer-block">
            暂无已授权模块
          </p>
          <section v-for="group in access.menus" :key="group.name" class="dealer-block">
            <h3 class="dealer-micro font-semibold">
              {{ group.meta.title }}
            </h3>
            <view v-for="item in group.children" :key="item.name" class="dealer-rule-row">
              <strong>{{ item.meta.title }}</strong>
              <view class="mt-2 flex flex-wrap gap-2">
                <text v-for="action in item.meta.authList.filter(entry => !entry.authMark.startsWith('data_scope_'))" :key="action.authMark" class="dealer-pill">
                  {{ action.title.split(' / ').at(-1) }}
                </text>
              </view>
            </view>
          </section>
          <p class="dealer-micro mt-3">
            权限由管理员在 PC 后台统一配置。
          </p>
        </section>
      </template>
    </main>
  </view>
</template>

<style scoped>
.staff-shell {
  max-width: var(--staff-measure);
}
</style>
