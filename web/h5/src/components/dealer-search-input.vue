<script setup lang="ts">
defineProps<{ label: string, placeholder?: string, disabled?: boolean }>()
const emit = defineEmits<{ confirm: [] }>()
const keyword = defineModel<string>({ required: true })
// #ifdef H5
const browserInput = 'input'
// #endif
</script>

<template>
  <!-- #ifdef H5 -->
  <component
    :is="browserInput" class="dealer-search-input" type="search" enterkeyhint="search" :aria-label="label" :placeholder="placeholder"
    :value="keyword" :disabled="disabled" maxlength="140"
    @input="keyword = ($event.target as HTMLInputElement).value"
    @keydown.enter="!$event.isComposing && emit('confirm')"
  />
  <!-- #endif -->
  <!-- #ifndef H5 -->
  <input v-model="keyword" class="dealer-search-input" confirm-type="search" :aria-label="label" :placeholder="placeholder" :disabled="disabled" @confirm="emit('confirm')">
  <!-- #endif -->
</template>

<style scoped>
.dealer-search-input:not(.dealer-input) {
  flex: 1;
  min-width: 0;
  min-height: var(--dealer-control-height, 44px);
  margin: 0;
  padding: 0;
  border: 0;
  outline: none;
  box-shadow: none;
  appearance: none;
  background: transparent;
  color: var(--dealer-ink);
  font: inherit;
  font-size: 15px;
}

.dealer-search-input:not(.dealer-input):focus {
  outline: none;
}

.dealer-search-input::-webkit-search-cancel-button {
  appearance: none;
}
</style>
