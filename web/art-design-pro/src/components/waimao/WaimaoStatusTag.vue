<template>
  <ElTag class="waimao-status-tag" :type="resolvedType" :effect="effect">
    {{ displayValue }}
  </ElTag>
</template>

<script setup lang="ts">
  defineOptions({ name: 'WaimaoStatusTag' })

  type TagType = 'primary' | 'success' | 'info' | 'warning' | 'danger'
  type TagEffect = 'light' | 'dark' | 'plain'

  const props = withDefaults(
    defineProps<{
      value?: string | number | null
      type?: TagType
      effect?: TagEffect
      emptyText?: string
    }>(),
    {
      effect: 'plain',
      emptyText: '-'
    }
  )

  const displayValue = computed(() => {
    if (props.value === undefined || props.value === null || props.value === '') {
      return props.emptyText
    }

    return String(props.value)
  })

  const resolvedType = computed<TagType>(() => props.type || inferType(displayValue.value))

  const inferType = (value: string): TagType => {
    if (value === props.emptyText) return 'info'
    if (/失败|异常|作废|删除|禁用|退回|否/.test(value)) return 'danger'
    if (/成功|正常|启用|完成|通过|是|已收|已付|已出|已入|已确认/.test(value)) return 'success'
    if (/待|未|部分|进行中|审核/.test(value)) return 'warning'
    return 'info'
  }
</script>

<style lang="scss" scoped>
  .waimao-status-tag {
    max-width: 100%;
    vertical-align: middle;
  }
</style>
