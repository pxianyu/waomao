<script setup lang="ts">
import type { DealerProfile } from '@/api/dealer'
import { useUserStore } from '@/store/user'

defineProps<{
  active: 'home' | 'ordering' | 'orders' | 'cart' | 'mine' | 'quotes' | 'billing' | 'quick' | 'rfqs' | 'catalogs' | 'documents'
  cartCount?: number
  desktopOnly?: boolean
}>()

const user = useUserStore()
const profile = computed(() => user.userInfo as DealerProfile)
const links = [
  { id: 'home', label: '首页', desktop: '采购首页', url: '/pages/index/index', icon: 'i-carbon-home' },
  { id: 'ordering', label: '订货', desktop: '商品订货', url: '/pages/dealer/ordering', icon: 'i-carbon-catalog' },
  { id: 'orders', label: '订单', desktop: '我的订单', url: '/pages/dealer/orders', icon: 'i-carbon-document' },
  { id: 'quotes', label: '', desktop: '我的报价', url: '/pages/dealer/quotes', icon: 'i-carbon-document-signed' },
  { id: 'rfqs', label: '', desktop: '我的询价', url: '/pages/dealer/rfqs', icon: 'i-carbon-chat' },
  { id: 'catalogs', label: '', desktop: '商品目录', url: '/pages/dealer/digital-catalogs', icon: 'i-carbon-catalog' },
  { id: 'documents', label: '', desktop: '商务单据', url: '/pages/dealer/trade-documents', icon: 'i-carbon-document' },
  { id: 'billing', label: '', desktop: '账款中心', url: '/pages/dealer/billing', icon: 'i-carbon-wallet' },
  { id: 'quick', label: '', desktop: '快速订货', url: '/pages/dealer/quick-order', icon: 'i-carbon-list-numbered' },
  { id: 'cart', label: '订货车', desktop: '订货车', url: '/pages/dealer/cart', icon: 'i-carbon-shopping-cart' },
  { id: 'mine', label: '我的', desktop: '我的账户', url: '/pages/dealer/members', icon: 'i-carbon-user-avatar' },
] as const
const availableLinks = computed(() => {
  const channel = user.dealerChannel
  const channels = profile.value.channels
  return links.filter(({ id }) => {
    if (id === 'ordering')
      return channel?.abilities.includes('catalog')
    if (id === 'cart' || id === 'quick')
      return channel?.abilities.includes('order')
    if (id === 'orders' || id === 'documents')
      return channels?.some(item => item.abilities.includes('orders'))
    if (id === 'quotes')
      return channels?.some(item => item.abilities.includes('quotation'))
    if (id === 'rfqs')
      return channels?.some(item => item.abilities.includes('order'))
    if (id === 'catalogs')
      return channels?.some(item => item.abilities.includes('catalog'))
    if (id === 'billing')
      return channel?.abilities.some(ability => ability === 'bill' || ability === 'payment')
    return true
  })
})
</script>

<template>
  <nav class="market-nav dealer-portal-nav" :class="{ 'dealer-portal-nav--desktop': desktopOnly }" aria-label="订货商城">
    <view class="market-nav-inner dealer-portal-bar">
      <navigator class="dealer-portal-brand" url="/pages/index/index" open-type="redirect">
        <text class="dealer-icon i-carbon-store" aria-hidden="true" />
        企业采购
      </navigator>
      <navigator
        v-for="link in availableLinks" :key="link.id"
        class="market-nav-item"
        :class="{
          'market-nav-active': active === link.id,
          'dealer-portal-current-account': ((active === 'billing' || active === 'rfqs' || active === 'catalogs' || active === 'quotes' || active === 'documents') && link.id === 'mine') || (active === 'quick' && link.id === 'ordering'),
          'dealer-portal-desktop-link': !link.label,
          'dealer-portal-account': link.id === 'mine',
        }"
        :aria-current="active === link.id ? 'page' : undefined"
        :url="link.url" open-type="redirect"
      >
        <text class="market-nav-icon">
          <text class="dealer-icon" :class="link.icon" aria-hidden="true" />
          <text v-if="link.id === 'cart' && cartCount" class="market-nav-count" :aria-label="`${cartCount} 种商品`">{{ cartCount }}</text>
        </text>
        <text v-if="link.label" class="dealer-portal-mobile-label">{{ link.label }}</text>
        <text class="dealer-portal-desktop-label">{{ link.id === 'mine' ? profile.customerName || link.desktop : link.desktop }}</text>
      </navigator>
    </view>
  </nav>
</template>
