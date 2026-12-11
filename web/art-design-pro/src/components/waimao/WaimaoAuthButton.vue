<template>
  <ElButton v-if="isAllowed" v-bind="$attrs" @click="emit('click', $event)">
    <slot />
  </ElButton>
</template>

<script setup lang="ts">
  import { useAuth } from '@/hooks/core/useAuth'

  defineOptions({ name: 'WaimaoAuthButton', inheritAttrs: false })

  const props = withDefaults(
    defineProps<{
      auth?: string | string[]
      mode?: 'some' | 'every'
    }>(),
    {
      mode: 'some'
    }
  )

  const emit = defineEmits<{
    (event: 'click', payload: MouseEvent): void
  }>()

  const { hasAuth } = useAuth()

  const isAllowed = computed(() => {
    if (!props.auth) {
      return true
    }

    const authList = Array.isArray(props.auth) ? props.auth : [props.auth]
    return props.mode === 'every' ? authList.every(hasAuth) : authList.some(hasAuth)
  })
</script>
