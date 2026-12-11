<script setup lang="ts">
import DealerCatalog from '@/components/dealer-catalog.vue'

defineOptions({ name: 'Home' })
definePage({ type: 'home', style: { navigationStyle: 'custom', navigationBarTitleText: '经销商订货' } })

const showCount = ref(0)
onShow(() => showCount.value++)
</script>

<template>
  <DealerCatalog :show-count="showCount" />
</template>
