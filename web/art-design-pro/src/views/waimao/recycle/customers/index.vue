<template>
  <RecycleTable :config="config" />
</template>

<script setup lang="ts">
  import type { CustomerMeta, CustomerOption } from '@/api/waimao/customer'
  import { fetchCustomerMeta } from '@/api/waimao/customer'
  import type { RecycleTableConfig } from '@/api/waimao/recycle'
  import RecycleTable from '../components/recycle-table.vue'

  defineOptions({ name: 'WaimaoRecycleCustomers' })

  const customerMeta = ref<CustomerMeta | null>(null)

  const fieldOptions = (key: string): CustomerOption[] =>
    customerMeta.value?.formFields.find((field) => field.key === key)?.options || []

  const searchOptions = (key: string): CustomerOption[] =>
    customerMeta.value?.searchFields.find((field) => field.key === key)?.options || []

  const config = computed<RecycleTableConfig>(() => ({
    title: '客户回收站',
    entityType: 'customer',
    endpoint: 'customers',
    labelKeys: ['customer_no', 'name_zh'],
    filters: [
      { key: 'customer_no', label: '编号' },
      { key: 'name_zh', label: '客户名称' },
      { key: 'country_keyword', label: '国家' },
      {
        key: 'source_code',
        label: '客户来源',
        type: 'select',
        options: fieldOptions('source_code')
      },
      { key: 'contact_name', label: '联系人' },
      { key: 'email', label: '邮箱' },
      { key: 'phone', label: '电话' },
      {
        key: 'follow_status_code',
        label: '跟进进度',
        type: 'select',
        options: customerMeta.value?.progressOptions || []
      },
      {
        key: 'owner_user_id',
        label: '所属人员',
        type: 'select',
        options: searchOptions('owner_user_id')
      },
      { key: 'whatsapp', label: 'WhatsApp' },
      { key: 'remark', label: '备注' }
    ],
    columns: [
      { key: 'customer_no', label: '编号', minWidth: 130 },
      { key: 'follow_status_code', label: '跟进进度', minWidth: 120 },
      { key: 'name_zh', label: '客户名称', minWidth: 180 },
      { key: 'country_code', label: '国家', minWidth: 110 },
      { key: 'current_time_text', label: '当前时间', minWidth: 110 },
      { key: 'email', label: '邮箱', minWidth: 180 },
      { key: 'latest_follow_at', label: '最新跟进时间', minWidth: 160 },
      { key: 'contact_name', label: '联系人', minWidth: 120 },
      { key: 'source_code', label: '客户来源', minWidth: 120 },
      { key: 'category_id', label: '客户类型', minWidth: 110 },
      { key: 'phone', label: '电话', minWidth: 130 },
      { key: 'whatsapp', label: 'WhatsApp', minWidth: 130 },
      { key: 'owner_user_id', label: '所属人员', minWidth: 120 },
      { key: 'remark', label: '备注', minWidth: 220 },
      { key: 'created_at', label: '创建时间', minWidth: 160 },
      { key: 'updated_by', label: '更新人', minWidth: 110 },
      { key: 'updated_at', label: '更新时间', minWidth: 160 },
      { key: 'deleted_by_at', label: '删除人/时间', minWidth: 200 }
    ]
  }))

  onMounted(async () => {
    customerMeta.value = await fetchCustomerMeta()
  })
</script>
