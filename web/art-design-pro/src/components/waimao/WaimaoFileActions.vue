<template>
  <div class="waimao-file-actions" :class="{ 'is-inline': inline }">
    <WaimaoAuthButton
      v-for="action in actions"
      :key="action.key"
      :auth="action.auth"
      :icon="actionIcon(action)"
      :type="action.type || actionType(action)"
      :loading="action.loading"
      :disabled="action.disabled"
      :link="action.link"
      @click="emit('action', action.key)"
    >
      {{ action.label }}
    </WaimaoAuthButton>
  </div>
</template>

<script setup lang="ts">
  import type { Component } from 'vue'
  import { Download, Upload } from '@element-plus/icons-vue'
  import WaimaoAuthButton from './WaimaoAuthButton.vue'

  defineOptions({ name: 'WaimaoFileActions' })

  export type WaimaoFileActionKind = 'import' | 'export' | 'download' | 'template'
  export type WaimaoFileButtonType = 'primary' | 'success' | 'warning' | 'danger' | 'info' | ''

  export interface WaimaoFileAction {
    key: string
    label: string
    kind?: WaimaoFileActionKind
    auth?: string | string[]
    type?: WaimaoFileButtonType
    loading?: boolean
    disabled?: boolean
    link?: boolean
  }

  withDefaults(
    defineProps<{
      actions?: WaimaoFileAction[]
      inline?: boolean
    }>(),
    {
      actions: () => []
    }
  )

  const emit = defineEmits<{
    action: [key: string]
  }>()

  const actionIcon = (action: WaimaoFileAction): Component => {
    return action.kind === 'import' ? Upload : Download
  }

  const actionType = (action: WaimaoFileAction): WaimaoFileButtonType | undefined => {
    return action.kind === 'import' ? 'primary' : undefined
  }
</script>

<style lang="scss" scoped>
  .waimao-file-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    min-width: 0;
  }

  .is-inline {
    display: inline-flex;
    flex-wrap: nowrap;
    gap: 0;
  }
</style>
