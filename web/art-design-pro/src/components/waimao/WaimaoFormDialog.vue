<template>
  <ElDialog
    v-bind="$attrs"
    :model-value="modelValue"
    :title="title"
    :width="width"
    class="waimao-form-dialog"
    @update:model-value="emit('update:modelValue', $event)"
    @closed="emit('closed')"
  >
    <div v-loading="loading" class="form-dialog-body">
      <slot />
    </div>
    <template #footer>
      <slot name="footer">
        <ElButton :disabled="saving" @click="closeDialog">{{ cancelText }}</ElButton>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="saving || confirmDisabled"
          @click="confirm"
        >
          {{ confirmText }}
        </ElButton>
      </slot>
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  defineOptions({ name: 'WaimaoFormDialog', inheritAttrs: false })

  const props = withDefaults(
    defineProps<{
      modelValue: boolean
      title: string
      width?: string | number
      loading?: boolean
      saving?: boolean
      confirmText?: string
      cancelText?: string
      confirmDisabled?: boolean
    }>(),
    {
      width: '640px',
      loading: false,
      saving: false,
      confirmText: '保存',
      cancelText: '取消'
    }
  )

  const emit = defineEmits<{
    'update:modelValue': [value: boolean]
    confirm: []
    cancel: []
    closed: []
  }>()

  const closeDialog = () => {
    emit('cancel')
    emit('update:modelValue', false)
  }

  const confirm = () => {
    if (props.saving || props.confirmDisabled) {
      return
    }

    emit('confirm')
  }
</script>

<style lang="scss" scoped>
  .form-dialog-body {
    min-height: 80px;
  }
</style>
