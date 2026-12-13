<script setup lang="ts">
import type { DealerMember, DealerProfile } from '@/api/dealer'
import { fetchDealerMembers, saveDealerMember } from '@/api/dealer'
import DealerNavigation from '@/components/dealer-navigation.vue'
import { useTokenStore } from '@/store/token'
import { useUserStore } from '@/store/user'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '我的' } })

const user = useUserStore()
const profile = ref<DealerProfile>()
const addressChannel = computed(() => user.dealerChannel?.abilities.includes('address') ? user.dealerChannel : undefined)
const members = ref<DealerMember[]>([])
const editing = ref(false)
const saving = ref(false)
const id = ref(0)
const username = ref('')
const name = ref('')
const invitation = ref('')
const error = ref('')
const grants = ref<Record<number, string[]>>({})
const titles: Record<string, string> = {
  catalog: '查看商品',
  order: '提交订单',
  orders: '查看订单',
  bill: '查看账单',
  payment: '上传付款凭证',
  address: '维护地址',
  receipt: '确认收货',
  quotation: '查看及接受报价',
  after_sales: '申请售后',
}
const orderLinks = [
  { label: '待审核', status: 'DEALER_PENDING', icon: 'i-carbon-time' },
  { label: '已确认', status: 'DEALER_CONFIRMED', icon: 'i-carbon-delivery' },
  { label: '已完成', status: 'DEALER_COMPLETED', icon: 'i-carbon-checkmark-outline' },
]

onShow(async () => {
  error.value = ''
  try {
    profile.value = await user.fetchUserInfo()
    if (profile.value.isMain)
      members.value = (await fetchDealerMembers()).items
  }
  catch (failure) {
    error.value = (failure as Error).message || '账户信息读取失败，请重试。'
  }
})

function open(member?: DealerMember) {
  id.value = member?.id ?? 0
  username.value = member?.username ?? ''
  name.value = member?.name ?? ''
  const defaultId = user.dealerChannel?.id ?? 0
  grants.value = { [defaultId]: member?.grants[defaultId] ?? [] }
  invitation.value = ''
  error.value = ''
  editing.value = true
}

function copyInvitation() {
  if (!invitation.value)
    return
  uni.setClipboardData({
    data: invitation.value,
    success: () => uni.showToast({ title: '已复制开通口令', icon: 'success' }),
  })
}

async function save(action: Parameters<typeof saveDealerMember>[0]['action'], member?: DealerMember) {
  if (action === 'reset' && member) {
    if (!(await uni.showModal({ title: '重置开通口令', content: `确定为「${member.name}」生成新的开通口令？原密码将失效。` })).confirm)
      return
  }
  if (action === 'disable' && member) {
    if (!(await uni.showModal({ title: '停用员工账号', content: `停用后「${member.name}」将无法继续登录订货。` })).confirm)
      return
  }
  saving.value = true
  error.value = ''
  try {
    const result = await saveDealerMember({ id: member?.id ?? id.value, action, username: username.value, name: name.value, grants: grants.value })
    invitation.value = result.invitation ?? ''
    editing.value = false
    members.value = (await fetchDealerMembers()).items
    const message = {
      invite: '已生成员工开通口令',
      grant: '权限已保存',
      reset: '已重置开通口令',
      disable: '账号已停用',
      enable: '账号已启用',
    }[action]
    uni.showToast({ title: message, icon: 'success' })
  }
  catch (failure) {
    error.value = (failure as Error).message || '操作失败，请重试。'
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    saving.value = false
  }
}

async function logout() {
  if (!(await uni.showModal({ title: '退出登录', content: '确定退出当前经销商账号？' })).confirm)
    return
  await useTokenStore().logout()
  uni.reLaunch({ url: '/pages/login/index' })
}
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell member-shell">
      <header class="dealer-paper member-hero">
        <view class="member-avatar" aria-hidden="true">
          <text>{{ (profile?.customerName || profile?.nickname || '经').slice(0, 1) }}</text>
        </view>
        <view class="member-hero-body">
          <view class="member-hero-top">
            <h1 class="dealer-title member-hero-title">
              {{ profile?.customerName || '我的账户' }}
            </h1>
            <text v-if="profile" class="dealer-pill">{{ profile.isMain ? '主账号' : '成员账号' }}</text>
          </view>
          <view v-if="profile?.nickname || profile?.username" class="dealer-micro">
            {{ profile.nickname || profile.username }}
          </view>
        </view>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </view>
      <section v-if="profile?.channels.some(channel => channel.abilities.includes('orders'))" class="dealer-paper dealer-block" aria-labelledby="member-orders">
        <view class="dealer-section-head">
          <h2 id="member-orders" class="dealer-heading">
            我的订单
          </h2>
          <navigator class="market-link" url="/pages/dealer/orders">
            全部订单
          </navigator>
        </view>
        <view class="member-orders">
          <navigator v-for="item in orderLinks" :key="item.status" :url="`/pages/dealer/orders?status=${item.status}`">
            <text class="dealer-icon" :class="item.icon" aria-hidden="true" />{{ item.label }}
          </navigator>
          <navigator v-if="profile.afterSalesVisible" url="/pages/dealer/after-sales">
            <text class="dealer-icon i-carbon-renew" aria-hidden="true" />售后记录
          </navigator>
        </view>
      </section>
      <view v-if="profile" class="dealer-paper dealer-account-list dealer-block">
        <navigator v-if="profile.channels.some(channel => channel.abilities.includes('orders'))" class="dealer-account-row" url="/pages/dealer/statistics">
          <text class="dealer-icon i-carbon-chart-bar" aria-hidden="true" /><text>采购统计</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator class="dealer-account-row" url="/pages/dealer/notices">
          <text class="dealer-icon i-carbon-notification" aria-hidden="true" /><text>消息公告</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="user.dealerChannel?.abilities.includes('order')" class="dealer-account-row" url="/pages/dealer/purchase-lists">
          <text class="dealer-icon i-carbon-list" aria-hidden="true" /><text>采购清单</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="profile.channels.some(channel => channel.abilities.includes('quotation'))" class="dealer-account-row" url="/pages/dealer/quotes">
          <text class="dealer-icon i-carbon-document-signed" aria-hidden="true" /><text>我的报价</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="profile.channels.some(channel => channel.abilities.includes('order'))" class="dealer-account-row" url="/pages/dealer/rfqs">
          <text class="dealer-icon i-carbon-chat" aria-hidden="true" /><text>我的询价</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="profile.channels.some(channel => channel.abilities.includes('orders'))" class="dealer-account-row" url="/pages/dealer/trade-documents">
          <text class="dealer-icon i-carbon-document" aria-hidden="true" /><text>商务单据</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="profile.channels.some(channel => channel.abilities.includes('catalog'))" class="dealer-account-row" url="/pages/dealer/digital-catalogs">
          <text class="dealer-icon i-carbon-catalog" aria-hidden="true" /><text>商品目录</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="addressChannel" :url="`/pages/dealer/addresses?store_id=${addressChannel.id}`" class="dealer-account-row">
          <text class="dealer-icon i-carbon-location" aria-hidden="true" /><text>收货地址</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="user.dealerChannel?.abilities.some(ability => ability === 'bill' || ability === 'payment')" class="dealer-account-row" url="/pages/dealer/billing">
          <text class="dealer-icon i-carbon-receipt" aria-hidden="true" /><text>账款中心</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <navigator v-if="user.dealerChannel" class="dealer-account-row" url="/pages/dealer/contact">
          <text class="dealer-icon i-carbon-phone" aria-hidden="true" /><text>联系业务员</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
        </navigator>
        <button class="dealer-account-row dealer-error" @click="logout">
          <text class="dealer-icon i-carbon-logout" aria-hidden="true" /><text>退出登录</text>
        </button>
      </view>
      <view v-if="profile?.isMain" class="dealer-block">
        <view class="dealer-section-head">
          <h2 class="dealer-heading">
            员工账号
          </h2>
          <button v-if="!editing" class="dealer-button dealer-button--primary" @click="open()">
            邀请员工
          </button>
        </view>
        <view v-if="invitation" class="dealer-banner dealer-banner--success dealer-block">
          <view>
            <view class="mb-1 font-semibold">
              开通口令（24 小时内有效）
            </view>
            <text selectable class="dealer-figure">{{ invitation }}</text>
          </view>
          <button class="dealer-button" @click="copyInvitation">
            复制口令
          </button>
        </view>
        <view v-if="editing" class="dealer-paper dealer-block">
          <view class="mb-3 font-semibold">
            {{ id ? `编辑 ${name} 的权限` : '邀请员工账号' }}
          </view>
          <template v-if="!id">
            <label class="dealer-field"><text>姓名</text><input v-model="name" aria-label="姓名" :maxlength="80" class="dealer-input"></label>
            <label class="dealer-field mb-4"><text>登录名</text><input v-model="username" aria-label="登录名" :maxlength="64" class="dealer-input"></label>
          </template>
          <view v-if="user.dealerChannel" class="dealer-rule-row">
            <view class="mb-2 font-medium">
              功能权限
            </view>
            <checkbox-group class="member-grants" @change="grants[user.dealerChannel.id] = $event.detail.value">
              <label v-for="ability in user.dealerChannel.abilities" :key="ability" class="member-grant-item">
                <checkbox :value="ability" :checked="grants[user.dealerChannel.id]?.includes(ability)" />{{ titles[ability] }}
              </label>
            </checkbox-group>
          </view>
          <button class="dealer-button dealer-button--primary" :loading="saving" :disabled="saving || (!id && (!name || !username))" @click="save(id ? 'grant' : 'invite')">
            保存
          </button>
          <button class="dealer-button ml-2" @click="editing = false">
            取消
          </button>
        </view>
        <view v-for="member in members.filter(row => !row.is_main)" :key="member.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <view><view>{{ member.name }}</view><text class="dealer-micro">{{ member.username }}</text></view>
            <text class="dealer-pill" :class="!member.enabled ? 'dealer-pill--danger' : member.invitation_expires_at ? 'dealer-pill--transfer' : 'dealer-pill--success'">
              {{ !member.enabled ? '停用' : member.invitation_expires_at ? '待开通' : '启用' }}
            </text>
          </view>
          <view class="mt-2 flex flex-wrap gap-2">
            <button class="dealer-button" :disabled="saving" @click="open(member)">
              权限
            </button>
            <button class="dealer-button" :disabled="saving" @click="save('reset', member)">
              重置口令
            </button>
            <button class="dealer-button" :class="{ 'dealer-button--danger': member.enabled }" :disabled="saving" @click="save(member.enabled ? 'disable' : 'enable', member)">
              {{ member.enabled ? '停用' : '启用' }}
            </button>
          </view>
        </view>
      </view>
    </view>
    <DealerNavigation active="mine" />
  </view>
</template>

<style scoped>
.member-shell {
  max-width: 760px;
}

.member-hero {
  display: flex;
  align-items: center;
  gap: 14px;
}

.member-avatar {
  display: grid;
  flex: none;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 16px;
  background: var(--dealer-accent);
  color: var(--dealer-on-accent);
  font-size: 20px;
  font-weight: 700;
}

.member-hero-body {
  min-width: 0;
  flex: 1;
}

.member-hero-top {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}

.member-hero-title {
  font-size: 20px;
}

.member-orders {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  gap: 8px;
  margin-top: 12px;
}

@media (max-width: 359px) {
  .member-orders {
    grid-auto-flow: row;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.member-grants {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
}

.member-grant-item {
  display: inline-flex;
  align-items: center;
  min-height: 40px;
  gap: 4px;
  font-size: 14px;
}

.member-orders navigator {
  display: grid;
  min-height: 60px;
  gap: 4px;
  place-content: center;
  justify-items: center;
  text-align: center;
  color: var(--dealer-ink);
  background: var(--dealer-raised);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 550;
}

.member-orders .dealer-icon {
  color: var(--dealer-accent);
}
</style>
