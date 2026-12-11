<template>
  <span class="waimao-date-text" :class="{ 'is-empty': isEmpty }">{{ displayValue }}</span>
</template>

<script setup lang="ts">
  defineOptions({ name: 'WaimaoDateText' })

  type DateMode = 'date' | 'datetime' | 'raw'

  const props = withDefaults(
    defineProps<{
      value?: string | number | null
      mode?: DateMode
      emptyText?: string
    }>(),
    {
      mode: 'date',
      emptyText: '-'
    }
  )

  const isEmpty = computed(
    () => props.value === undefined || props.value === null || props.value === ''
  )

  const displayValue = computed(() => {
    if (isEmpty.value) {
      return props.emptyText
    }

    const text = String(props.value).trim().replace('T', ' ')
    if (props.mode === 'raw') return text
    return props.mode === 'datetime' ? text.slice(0, 19) : text.slice(0, 10)
  })
</script>

<style lang="scss" scoped>
  .waimao-date-text {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;

    &.is-empty {
      color: var(--art-gray-500);
    }
  }
</style>
