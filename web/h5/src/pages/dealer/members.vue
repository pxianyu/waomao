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
  profile.value = await user.fetchUserInfo()
  if (profile.value.isMain)
    members.value = (await fetchDealerMembers()).items
})

function open(member?: DealerMember) {
  id.value = member?.id ?? 0
  username.value = member?.username ?? ''
  name.value = member?.name ?? ''
  grants.value = Object.fromEntries((profile.value?.channels ?? []).map(channel => [channel.id, member?.grants[channel.id] ?? []]))
  invitation.value = ''
  editing.value = true
}

async function save(action: Parameters<typeof saveDealerMember>[0]['action'], member?: DealerMember) {
  saving.value = true
  try {
    const result = await saveDealerMember({ id: member?.id ?? id.value, action, username: username.value, name: name.value, grants: grants.value })
    invitation.value = result.invitation ?? ''
    editing.value = false
    members.value = (await fetchDealerMembers()).items
  }
  finally {
    saving.value = false
  }
}

async function logout() {
  await useTokenStore().logout()
  uni.reLaunch({ url: '/pages/login/index' })
}
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <view class="dealer-shell member-shell">
      <header class="market-page-head">
        <view>
          <h1 class="dealer-title">
            我的
          </h1>
          <view class="dealer-micro">
            {{ profile?.customerName }}<template v-if="profile?.nickname">
              · {{ profile.nickname }}
            </template>
          </view>
        </view>
      </header>
      <section v-if="profile?.channels.length" class="dealer-paper dealer-block" aria-labelledby="dealer-channels">
        <view class="dealer-section-head">
          <h2 id="dealer-channels" class="dealer-heading">
            接单渠道
          </h2>
          <text class="dealer-micro">当前 · {{ user.dealerChannel?.name }}</text>
        </view>
        <button
          v-for="channel in profile.channels" :key="channel.id"
          class="dealer-account-row" :class="{ 'member-channel--active': user.dealerChannel?.id === channel.id }"
          :aria-pressed="user.dealerChannel?.id === channel.id" @click="user.dealerStoreId = channel.id"
        >
          <text class="dealer-icon i-carbon-store" aria-hidden="true" />
          <text>{{ channel.name }} <small class="dealer-micro">{{ channel.mode === 'INDEPENDENT' ? '独立账套' : '厂家账套' }}</small></text>
          <text v-if="user.dealerChannel?.id === channel.id" class="dealer-icon i-carbon-checkmark" aria-hidden="true" />
        </button>
      </section>
      <section v-if="profile?.channels.some(channel => channel.abilities.includes('orders'))" class="dealer-paper dealer-block" aria-labelledby="member-orders">
        <view class="dealer-section-head">
          <h2 id="member-orders" class="dealer-heading">
            我的订货单
          </h2>
          <navigator class="market-link" url="/pages/dealer/orders">
            全部订货单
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
          <text class="dealer-icon i-carbon-receipt" aria-hidden="true" /><text>我的账单</text><text class="dealer-icon i-carbon-chevron-right" aria-hidden="true" />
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
        <view v-if="invitation" class="dealer-paper dealer-block">
          <view class="mb-2">
            开通口令（24 小时内有效）
          </view>
          <text selectable>{{ invitation }}</text>
        </view>
        <view v-if="editing" class="dealer-paper dealer-block">
          <view class="mb-3 font-semibold">
            {{ id ? `编辑 ${name} 的权限` : '邀请员工账号' }}
          </view>
          <template v-if="!id">
            <label class="dealer-field"><text>姓名</text><input v-model="name" aria-label="姓名" :maxlength="80" class="dealer-input"></label>
            <label class="dealer-field mb-4"><text>登录名</text><input v-model="username" aria-label="登录名" :maxlength="64" class="dealer-input"></label>
          </template>
          <view v-for="channel in profile.channels" :key="channel.id" class="dealer-rule-row">
            <view class="mb-2 font-medium">
              {{ channel.name }}
            </view>
            <checkbox-group class="flex flex-wrap gap-2" @change="grants[channel.id] = $event.detail.value">
              <label v-for="ability in channel.abilities" :key="ability" class="text-sm">
                <checkbox :value="ability" :checked="grants[channel.id]?.includes(ability)" />{{ titles[ability] }}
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
            <text class="dealer-pill">{{ !member.enabled ? '停用' : member.invitation_expires_at ? '待开通' : '启用' }}</text>
          </view>
          <view class="mt-2 flex gap-2">
            <button class="dealer-button" :disabled="saving" @click="open(member)">
              权限
            </button>
            <button class="dealer-button" :disabled="saving" @click="save('reset', member)">
              重置凭据
            </button>
            <button class="dealer-button" :disabled="saving" @click="save(member.enabled ? 'disable' : 'enable', member)">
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

.member-orders {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
}

.member-orders navigator {
  display: grid;
  min-height: 58px;
  gap: 3px;
  place-content: center;
  justify-items: center;
  text-align: center;
  color: var(--dealer-accent);
  background: var(--dealer-accent-light);
  border-radius: var(--dealer-radius);
}

.member-channel--active {
  color: var(--dealer-accent);
  background: var(--dealer-accent-light);
  border-radius: var(--dealer-radius);
}
</style>
