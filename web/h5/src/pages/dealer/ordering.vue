<script setup lang="ts">
import DealerCatalog from '@/components/dealer-catalog.vue'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '订货' } })

const showCount = ref(0)
onShow(() => showCount.value++)
</script>

<template>
  <DealerCatalog ordering :show-count="showCount" />
</template>
