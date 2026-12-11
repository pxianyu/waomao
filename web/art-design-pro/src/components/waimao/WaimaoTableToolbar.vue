<template>
  <div class="waimao-table-toolbar">
    <span v-if="summary" class="toolbar-summary">{{ summary }}</span>
    <div class="toolbar-actions">
      <slot />
    </div>
  </div>
</template>

<script setup lang="ts">
  defineOptions({ name: 'WaimaoTableToolbar' })

  defineProps<{
    summary?: string
  }>()
</script>

<style lang="scss" scoped>
  .waimao-table-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    justify-content: flex-end;
    min-width: 0;
  }

  .toolbar-summary {
    flex: 0 0 auto;
    margin-right: 4px;
    font-size: 13px;
    color: var(--art-gray-500);
    white-space: nowrap;
  }

  .toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    justify-content: flex-end;
    min-width: 0;
  }

  @media (width <= 900px) {
    .waimao-table-toolbar,
    .toolbar-actions {
      justify-content: flex-start;
    }
  }
</style>
