<template>
  <div class="waimao-page-state" :class="`is-${type}`">
    <ElIcon class="state-icon">
      <CircleClose v-if="type === 'error'" />
      <Document v-else />
    </ElIcon>
    <div class="state-title">{{ title }}</div>
    <div v-if="description" class="state-description">{{ description }}</div>
    <ElButton v-if="type === 'error'" type="primary" link @click="emit('retry')">重试</ElButton>
  </div>
</template>

<script setup lang="ts">
  import { CircleClose, Document } from '@element-plus/icons-vue'

  defineOptions({ name: 'WaimaoPageState' })

  const props = withDefaults(
    defineProps<{
      type?: 'empty' | 'error'
      title?: string
      description?: string
    }>(),
    {
      type: 'empty'
    }
  )

  const emit = defineEmits<{
    retry: []
  }>()

  const title = computed(() => props.title || (props.type === 'error' ? '加载失败' : '暂无数据'))
</script>

<style lang="scss" scoped>
  .waimao-page-state {
    display: flex;
    flex-direction: column;
    gap: 8px;
    align-items: center;
    justify-content: center;
    min-height: 156px;
    padding: 24px;
    color: var(--art-gray-500);
    text-align: center;
  }

  .state-icon {
    font-size: 30px;
    color: var(--art-gray-400);
  }

  .state-title {
    font-size: 14px;
    font-weight: 600;
    color: var(--art-text-gray-800);
    letter-spacing: 0;
  }

  .state-description {
    max-width: 360px;
    font-size: 13px;
    line-height: 1.6;
  }

  .is-error .state-icon {
    color: var(--el-color-danger);
  }
</style>
