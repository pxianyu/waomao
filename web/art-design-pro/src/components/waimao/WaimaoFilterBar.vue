<template>
  <ElForm class="waimao-filter-bar" :inline="true" :model="modelValue">
    <ElFormItem v-for="field in fields" :key="field.key" :label="field.label">
      <ElSelect
        v-if="field.type === 'select'"
        v-model="modelValue[field.key]"
        clearable
        filterable
        :placeholder="`选择${field.label}`"
        @change="emitSearch"
      >
        <ElOption
          v-for="option in field.options || []"
          :key="String(option.value)"
          :label="option.label"
          :value="String(option.value)"
        />
      </ElSelect>
      <ElDatePicker
        v-else-if="field.type === 'date'"
        v-model="modelValue[field.key]"
        type="date"
        value-format="YYYY-MM-DD"
        :placeholder="`选择${field.label}`"
        @change="emitSearch"
      />
      <ElInput
        v-else
        v-model="modelValue[field.key]"
        clearable
        :placeholder="`输入${field.label}`"
        :prefix-icon="Search"
        @keyup.enter="emitSearch"
      />
    </ElFormItem>
    <ElFormItem>
      <ElButton type="primary" :icon="Search" :disabled="disabled" @click="emitSearch"
        >查询</ElButton
      >
      <ElButton :icon="Refresh" :disabled="disabled" @click="emitReset">重置</ElButton>
    </ElFormItem>
  </ElForm>
</template>

<script setup lang="ts">
  import { Refresh, Search } from '@element-plus/icons-vue'

  defineOptions({ name: 'WaimaoFilterBar' })

  export interface WaimaoFilterOption {
    value: string | number
    label: string
  }

  export interface WaimaoFilterField {
    key: string
    label: string
    type?: 'text' | 'textarea' | 'select' | 'date'
    options?: WaimaoFilterOption[]
  }

  withDefaults(
    defineProps<{
      fields?: WaimaoFilterField[]
      disabled?: boolean
    }>(),
    {
      fields: () => []
    }
  )

  const emit = defineEmits<{
    search: []
    reset: []
  }>()

  const modelValue = defineModel<Record<string, string>>({ required: true })

  const emitSearch = () => emit('search')
  const emitReset = () => emit('reset')
</script>

<style lang="scss" scoped>
  .waimao-filter-bar {
    margin-bottom: 14px;

    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  @media (width <= 900px) {
    .waimao-filter-bar {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-select),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }
  }
</style>
