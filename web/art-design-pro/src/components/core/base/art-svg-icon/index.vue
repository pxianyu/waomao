<!-- 图标组件 -->
<template>
  <component
    v-if="localIcon"
    :is="localIcon"
    width="1em"
    height="1em"
    v-bind="bindAttrs"
    class="art-svg-icon inline shrink-0"
  />
  <Icon v-else-if="icon" :icon="icon" v-bind="bindAttrs" class="art-svg-icon inline" />
</template>

<script setup lang="ts">
  import { Icon } from '@iconify/vue'
  import {
    AlarmClock,
    ArrowRight,
    Box,
    Files,
    Grid,
    Medal,
    DataAnalysis,
    FolderOpened,
    Odometer,
    OfficeBuilding,
    Plus,
    Promotion,
    Setting,
    Shop,
    ShoppingBag,
    User,
    Van,
    Wallet,
    Tools
  } from '@element-plus/icons-vue'

  defineOptions({ name: 'ArtSvgIcon', inheritAttrs: false })

  interface Props {
    /** Iconify icon name */
    icon?: string
  }

  const props = defineProps<Props>()
  const localIcons = {
    'ri:add-line': Plus,
    'ri:alarm-warning-line': AlarmClock,
    'ri:archive-2-line': Box,
    'ri:apps-2-line': Grid,
    'ri:arrow-right-s-line': ArrowRight,
    'ri:bar-chart-box-line': DataAnalysis,
    'ri:building-2-line': OfficeBuilding,
    'ri:dashboard-line': Odometer,
    'ri:flashlight-line': Promotion,
    'ri:file-list-3-line': Files,
    'ri:folder-chart-line': FolderOpened,
    'ri:settings-3-line': Setting,
    'ri:shopping-bag-3-line': ShoppingBag,
    'ri:store-2-line': Shop,
    'ri:team-line': User,
    'ri:time-line': AlarmClock,
    'ri:tools-line': Tools,
    'ri:truck-line': Van,
    'ri:vip-crown-line': Medal,
    'ri:wallet-3-line': Wallet
  }
  const localIcon = computed(() => localIcons[props.icon as keyof typeof localIcons])

  const attrs = useAttrs()

  const bindAttrs = computed<{ class: string; style: string }>(() => ({
    class: (attrs.class as string) || '',
    style: (attrs.style as string) || ''
  }))
</script>
