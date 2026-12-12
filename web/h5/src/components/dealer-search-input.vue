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
  <input v-model="keyword" confirm-type="search" :aria-label="label" :placeholder="placeholder" :disabled="disabled" @confirm="emit('confirm')">
  <!-- #endif -->
</template>
