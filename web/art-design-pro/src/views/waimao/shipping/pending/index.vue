<template>
  <section class="waimao-shipping-pending-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            :placeholder="`选择${field.label}`"
            @change="reload"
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
            v-model="filters[field.key]"
            type="date"
            value-format="YYYY-MM-DD"
            :placeholder="`选择${field.label}`"
            @change="reload"
          />
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            :placeholder="`输入${field.label}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" :disabled="!meta" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable v-loading="loading" :data="rows" height="560" row-key="id">
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElTag v-if="statusColumns.includes(column.key)" effect="plain" type="info">
              {{ formatCell(row, column.key) }}
            </ElTag>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="140" fixed="right">
          <template #default="{ row }">
            <WaimaoAuthButton
              v-if="canCreateShippingOrder"
              link
              type="primary"
              :icon="Plus"
              :loading="openingId === row.id"
              @click="openShippingOrderForm(row)"
              >新增出运单</WaimaoAuthButton
            >
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="pager">
        <ElPagination
          v-model:current-page="page.page"
          v-model:page-size="page.limit"
          background
          layout="prev, pager, next, total"
          :total="total"
          @current-change="loadRows"
        />
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
  import { Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import { useRouter } from 'vue-router'
  import { fetchShippingPendingList, fetchShippingPendingMeta } from '@/api/waimao/shipping'
  import type {
    ShippingField,
    ShippingPendingItem,
    ShippingPendingMeta
  } from '@/api/waimao/shipping'
  import WaimaoAuthButton from '@/components/waimao/WaimaoAuthButton.vue'
  import { useUserStore } from '@/store/modules/user'

  defineOptions({ name: 'WaimaoShippingPending' })

  const userStore = useUserStore()
  const router = useRouter()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<ShippingPendingItem[]>([])
  const total = ref(0)
  const meta = ref<ShippingPendingMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const openingId = ref<number>()
  const statusColumns = ['shipping_status_text', 'sales_status_text']
  const canCreateShippingOrder = computed(() =>
    (userStore.getUserInfo.permissions || []).includes('waimao.page.yw_chuyun_list.create')
  )

  const pageTitle = computed(() => meta.value?.title || '待出运销售订单')

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      sales_no: 150,
      shipping_status_text: 120,
      product_total_qty: 110,
      shipped_total_qty: 120,
      pending_total_qty: 120,
      customer_name: 200,
      sales_status_text: 120,
      order_date: 120,
      delivery_date: 120,
      loading_port_code: 130,
      destination_port_code: 130,
      maitou: 160,
      created_by_name: 120
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: ShippingField) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: ShippingPendingItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchShippingPendingMeta()
      resetFilters()
    } finally {
      metaLoading.value = false
    }
  }

  const loadRows = async () => {
    if (!meta.value) {
      return
    }
    loading.value = true
    try {
      const result = await fetchShippingPendingList({ ...page, ...filters })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const openShippingOrderForm = (row: ShippingPendingItem) => {
    const salesOrderId = Number(row.id)
    if (salesOrderId <= 0) {
      ElMessage.warning('销售订单无效')
      return
    }

    openingId.value = salesOrderId
    const target = router.resolve({
      path: '/waimao/shipping/orders',
      query: { sales_order_id: String(salesOrderId) }
    })
    window.location.hash = target.href.slice(1)
    window.location.reload()
  }

  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-shipping-pending-page {
    padding: 16px;
  }

  .page-panel {
    padding: 18px;
    background: var(--el-bg-color);
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;
  }

  .page-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;

    h1 {
      margin: 0;
      font-size: 20px;
      font-weight: 650;
      color: var(--el-text-color-primary);
    }

    p {
      margin: 6px 0 0;
      color: var(--art-text-gray-600);
    }
  }

  .filters {
    margin-bottom: 14px;

    :deep(.el-select),
    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (width <= 900px) {
    .page-head {
      flex-direction: column;
      gap: 12px;
      align-items: stretch;
    }

    .filters {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-select),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }
  }
</style>
