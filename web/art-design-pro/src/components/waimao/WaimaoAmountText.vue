<template>
  <strong class="waimao-amount-text" :class="{ 'is-empty': isEmpty }">
    <span v-if="currency && !isEmpty">{{ currency }}</span>
    {{ displayValue }}
  </strong>
</template>

<script setup lang="ts">
  defineOptions({ name: 'WaimaoAmountText' })

  const props = withDefaults(
    defineProps<{
      value?: string | number | null
      currency?: string
      precision?: number
      emptyText?: string
    }>(),
    {
      precision: 2,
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

    const text = String(props.value).trim()
    if (!/^-?\d+(\.\d+)?$/.test(text)) {
      return text
    }

    return Number(text).toFixed(props.precision)
  })
</script>

<style lang="scss" scoped>
  .waimao-amount-text {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: var(--art-text-gray-900);
    white-space: nowrap;

    &.is-empty {
      font-weight: 400;
      color: var(--art-gray-500);
    }
  }
</style>
