<template>
  <ElDrawer
    v-bind="$attrs"
    :model-value="modelValue"
    :title="title"
    :size="size"
    :destroy-on-close="destroyOnClose"
    class="waimao-detail-drawer"
    @update:model-value="emit('update:modelValue', $event)"
    @closed="emit('closed')"
  >
    <div v-loading="loading" class="detail-drawer-body">
      <slot />
    </div>
  </ElDrawer>
</template>

<script setup lang="ts">
  defineOptions({ name: 'WaimaoDetailDrawer', inheritAttrs: false })

  withDefaults(
    defineProps<{
      modelValue: boolean
      title: string
      size?: string | number
      loading?: boolean
      destroyOnClose?: boolean
    }>(),
    {
      size: '720px',
      loading: false,
      destroyOnClose: true
    }
  )

  const emit = defineEmits<{
    'update:modelValue': [value: boolean]
    closed: []
  }>()
</script>

<style lang="scss" scoped>
  .detail-drawer-body {
    min-height: 120px;
  }
</style>
