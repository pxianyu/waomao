<template>
  <span class="waimao-attachment-text" :class="{ 'is-empty': isEmpty }">
    <span v-if="showName" class="attachment-name">{{ displayName }}</span>
    <span v-if="sizeText" class="attachment-size">{{ sizeText }}</span>
    <WaimaoStatusTag
      v-if="statusLabel"
      class="attachment-status"
      :value="statusLabel"
      :type="statusType"
      effect="plain"
    />
  </span>
</template>

<script setup lang="ts">
  import WaimaoStatusTag from './WaimaoStatusTag.vue'

  defineOptions({ name: 'WaimaoAttachmentText' })

  type StatusType = 'success' | 'danger' | 'info'

  const props = withDefaults(
    defineProps<{
      name?: string | null
      size?: string | number | null
      exists?: boolean | null
      emptyText?: string
      showSize?: boolean
      showStatus?: boolean
      showName?: boolean
      existingText?: string
      missingText?: string
    }>(),
    {
      emptyText: '-',
      showName: true,
      existingText: '文件存在',
      missingText: '文件不存在'
    }
  )

  const isEmpty = computed(() => !props.name || props.name.trim() === '')

  const displayName = computed(() => {
    if (isEmpty.value) {
      return props.emptyText
    }

    return props.name?.trim() || props.emptyText
  })

  const showName = computed(() => props.showName)

  const numericSize = computed(() => {
    if (props.size === undefined || props.size === null || props.size === '') {
      return 0
    }

    const parsed = Number(props.size)
    return Number.isFinite(parsed) ? parsed : 0
  })

  const sizeText = computed(() => {
    if (!props.showSize) {
      return ''
    }

    if (numericSize.value <= 0) {
      return props.showName ? '' : props.emptyText
    }

    if (numericSize.value < 1024) {
      return `${numericSize.value} B`
    }

    if (numericSize.value < 1024 * 1024) {
      return `${(numericSize.value / 1024).toFixed(1)} KB`
    }

    return `${(numericSize.value / 1024 / 1024).toFixed(1)} MB`
  })

  const statusLabel = computed(() => {
    if (!props.showStatus) {
      return ''
    }

    if (props.exists === undefined || props.exists === null) {
      return props.showName ? '' : props.emptyText
    }

    return props.exists ? props.existingText : props.missingText
  })

  const statusType = computed<StatusType>(() => {
    if (props.exists === undefined || props.exists === null) {
      return 'info'
    }

    return props.exists ? 'success' : 'danger'
  })
</script>

<style lang="scss" scoped>
  .waimao-attachment-text {
    display: inline-flex;
    gap: 8px;
    align-items: center;
    min-width: 0;
    max-width: 100%;
    color: var(--art-text-gray-700);
    vertical-align: middle;
  }

  .attachment-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .attachment-size {
    flex: 0 0 auto;
    font-variant-numeric: tabular-nums;
    color: var(--art-gray-500);
    white-space: nowrap;
  }

  .attachment-status {
    flex: 0 0 auto;
  }

  .is-empty {
    color: var(--art-gray-500);
  }
</style>
