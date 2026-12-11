<template>
  <section class="waimao-recycle-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ config.title }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="page-actions">
          <ElButton
            v-if="config.selectionRestore"
            type="primary"
            :icon="RefreshLeft"
            :loading="restoringSelection"
            @click="restoreSelection"
          >
            恢复还原
          </ElButton>
          <ElButton v-if="config.showRefresh !== false" :icon="Refresh" @click="loadRows">
            刷新
          </ElButton>
        </div>
      </div>

      <ElForm v-if="filterFields.length > 0" class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in filterFields" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            filterable
            :placeholder="`选择${field.label}`"
          >
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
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
          <ElButton type="primary" :icon="Search" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        row-key="id"
        @selection-change="selectedRows = $event"
        @sort-change="handleSortChange"
      >
        <ElTableColumn
          v-if="config.showIndex"
          type="index"
          label="No."
          width="70"
          :index="indexMethod"
        />
        <ElTableColumn v-if="config.selectionRestore" type="selection" width="48" />
        <ElTableColumn
          v-for="column in config.columns"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="column.minWidth || 140"
          :sortable="column.sortable ? 'custom' : false"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElImage
              v-if="column.type === 'image' && row[column.key]"
              class="product-image"
              :src="imageUrl(row[column.key])"
              :preview-src-list="[imageUrl(row[column.key])]"
              preview-teleported
              fit="cover"
            />
            <WaimaoStatusTag v-else-if="isStatusColumn(column.key)" :value="row[column.key]" />
            <WaimaoAmountText v-else-if="isAmountColumn(column.key)" :value="row[column.key]" />
            <WaimaoDateText
              v-else-if="isDateColumn(column.key)"
              :value="row[column.key]"
              :mode="dateMode(column.key)"
            />
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="!config.selectionRestore" label="操作" width="100" fixed="right">
          <template #default="{ row }">
            <WaimaoAuthButton
              auth="restore"
              link
              type="primary"
              :icon="RefreshLeft"
              :loading="restoringId === row.id"
              @click="restoreRow(row)"
            >
              恢复
            </WaimaoAuthButton>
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
  import { Refresh, RefreshLeft, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import type { RecycleFilter, RecycleItem, RecycleTableConfig } from '@/api/waimao/recycle'
  import { fetchRecycleList, fetchRestoreRecycleItem } from '@/api/waimao/recycle'
  import WaimaoAuthButton from '@/components/waimao/WaimaoAuthButton.vue'
  import WaimaoAmountText from '@/components/waimao/WaimaoAmountText.vue'
  import WaimaoDateText from '@/components/waimao/WaimaoDateText.vue'
  import WaimaoStatusTag from '@/components/waimao/WaimaoStatusTag.vue'

  const props = defineProps<{
    config: RecycleTableConfig
  }>()

  const page = reactive({
    page: 1,
    limit: 15,
    sort_by: '',
    sort_order: 'desc' as 'asc' | 'desc'
  })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<RecycleItem[]>([])
  const total = ref(0)
  const loading = ref(false)
  const restoringId = ref<number | null>(null)
  const restoringSelection = ref(false)
  const selectedRows = ref<RecycleItem[]>([])

  const filterFields = computed<RecycleFilter[]>(() => props.config.filters || [])

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    filterFields.value.forEach((field) => {
      filters[field.key] = ''
    })
  }

  const formatCell = (row: RecycleItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const imageUrl = (value: string | number | null | undefined) => {
    const path = String(value || '').trim()
    if (path === '' || path.startsWith('http://') || path.startsWith('https://')) {
      return path
    }
    return `/${path.replace(/^\/+/, '')}`
  }

  const isStatusColumn = (key: string) => key.includes('status')

  const isAmountColumn = (key: string) => /(^|_)(amount|price|fee|cost)$/.test(key)

  const isDateColumn = (key: string) =>
    key.endsWith('_at') || key.endsWith('_time') || key.endsWith('_date') || key === 'date'

  const dateMode = (key: string) =>
    key.endsWith('_at') || key.endsWith('_time') ? 'datetime' : 'date'

  const rowLabel = (row: RecycleItem) => {
    for (const key of props.config.labelKeys) {
      const value = row[key]
      if (value !== undefined && value !== null && String(value).trim() !== '') {
        return String(value)
      }
    }
    return String(row.id)
  }

  const indexMethod = (index: number) => (page.page - 1) * page.limit + index + 1

  const loadRows = async () => {
    loading.value = true
    try {
      const result = await fetchRecycleList(props.config.endpoint, { ...page, ...filters })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const restoreRow = async (row: RecycleItem) => {
    try {
      await ElMessageBox.confirm(`确认恢复「${rowLabel(row)}」？`, '恢复确认', { type: 'warning' })
    } catch {
      return
    }

    restoringId.value = row.id
    try {
      await fetchRestoreRecycleItem({ entityType: props.config.entityType, id: row.id })
      ElMessage.success('记录已恢复')
      loadRows()
    } finally {
      restoringId.value = null
    }
  }

  const restoreSelection = async () => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请先点击选择 !')
      return
    }

    try {
      await ElMessageBox.confirm(
        `确认恢复选中的 ${selectedRows.value.length} 条记录？`,
        '恢复确认',
        { type: 'warning' }
      )
    } catch {
      return
    }

    restoringSelection.value = true
    try {
      for (const row of selectedRows.value) {
        await fetchRestoreRecycleItem({ entityType: props.config.entityType, id: row.id })
      }
      ElMessage.success('记录已恢复')
      selectedRows.value = []
      loadRows()
    } finally {
      restoringSelection.value = false
    }
  }

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    page.sort_by = order ? prop : ''
    page.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  watch(
    () => props.config.endpoint,
    () => {
      resetFilters()
      page.page = 1
      page.sort_by = ''
      page.sort_order = 'desc'
      loadRows()
    },
    { immediate: true }
  )
</script>

<style lang="scss" scoped>
  .waimao-recycle-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .page-head {
    display: flex;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
  }

  .page-head h1 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .page-actions {
    display: flex;
    gap: 8px;
  }

  .page-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .product-image {
    width: 48px;
    height: 48px;
    border-radius: 4px;
  }

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }
  }
</style>
