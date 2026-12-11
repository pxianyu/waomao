<script setup lang="ts">
const props = defineProps<{ disabled: boolean, label: string }>()
const attachment = defineModel<string>()
const reading = defineModel<boolean>('reading', { required: true })
// #ifdef H5
const browserInput = 'input'
const error = ref('')

function choose(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file)
    return
  error.value = ''
  if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 1048576) {
    error.value = '请选择不超过 1 MB 的 JPG 或 PNG 图片。'
    return
  }
  reading.value = true
  attachment.value = undefined
  const reader = new FileReader()
  reader.onload = () => {
    attachment.value = String(reader.result)
    reading.value = false
  }
  reader.onerror = () => {
    error.value = '图片无法读取，请重新选择。'
    reading.value = false
  }
  reader.readAsDataURL(file)
}
// #endif
</script>

<template>
  <!-- #ifdef H5 -->
  <view class="dealer-field">
    <text>{{ props.label }}（选填）</text>
    <view class="dealer-summary-line">
      <label class="dealer-button dealer-file-trigger" :aria-disabled="props.disabled || reading">
        {{ reading ? '正在读取…' : attachment ? '更换图片' : '选择 JPG 或 PNG' }}
        <component :is="browserInput" class="dealer-file-input" type="file" accept="image/jpeg,image/png" :aria-label="props.label" :disabled="props.disabled || reading" @change="choose" />
      </label>
      <button v-if="attachment" class="dealer-button dealer-button--plain" :disabled="props.disabled || reading" @click="attachment = undefined">
        移除
      </button>
    </view>
    <text v-if="error" class="dealer-error" role="alert">{{ error }}</text>
    <text v-else-if="attachment" class="dealer-micro" role="status">已选图片</text>
  </view>
  <!-- #endif -->
</template>
