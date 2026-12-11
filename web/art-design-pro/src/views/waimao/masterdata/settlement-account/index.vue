<template>
  <section class="waimao-settlement-account-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="page-actions">
          <ElButton :icon="Refresh" :disabled="!meta" @click="loadRows">刷新</ElButton>
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="isSelectField(field)"
            v-model="filters[field.key]"
            clearable
            filterable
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

      <ElTable v-loading="loading" :data="rows" height="560" @sort-change="handleSortChange">
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          sortable="custom"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElTag
              v-if="column.key === 'moren_flg'"
              :type="row.moren_flg === '是' ? 'success' : 'info'"
              effect="plain"
            >
              {{ formatCell(row, column.key) }}
            </ElTag>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn
          v-if="hasAuth('update') || hasAuth('delete')"
          label="操作"
          width="150"
          fixed="right"
        >
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openForm(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              @click="deleteRow(row.id)"
              >删除</ElButton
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

    <ElDialog
      v-model="dialogVisible"
      :title="`${form.id ? '编辑' : '新增'}${pageTitle}`"
      width="640px"
    >
      <ElForm label-width="126px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.key === 'name'"
        >
          <ElSelect v-if="isSelectField(field)" v-model="form[field.key]" filterable>
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="4"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton v-if="canSave" type="primary" :loading="saving" @click="saveRow">保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Edit, Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    SettlementAccountField,
    SettlementAccountItem,
    SettlementAccountMeta,
    SettlementAccountPayload,
    fetchDeleteSettlementAccount,
    fetchSaveSettlementAccount,
    fetchSettlementAccountList,
    fetchSettlementAccountMeta
  } from '@/api/waimao/settlement-account'

  defineOptions({ name: 'WaimaoSettlementAccount' })

  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<Record<string, string | number | undefined>>({ id: 0, name: '' })
  const rows = ref<SettlementAccountItem[]>([])
  const total = ref(0)
  const meta = ref<SettlementAccountMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)
  const sort = reactive<{ sort_by?: string; sort_order?: 'asc' | 'desc' }>({})

  const pageTitle = computed(() => meta.value?.title || '结算账户')
  const isSelectField = (field: SettlementAccountField) =>
    ['select', 'choice'].includes(String(field.type))
  const canSave = computed(() => (Number(form.id || 0) > 0 ? hasAuth('update') : hasAuth('create')))

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      name: 180,
      zhanghu: 190,
      bankname: 190,
      wangdian: 160,
      swiftcode: 150,
      address: 220,
      beizhu: 220,
      update_time: 170
    }
    return widths[key] || 130
  }

  const optionValue = (field: SettlementAccountField, value: string | number | undefined) => {
    const text = String(value ?? '')
    const option = (field.options || []).find(
      (item) => String(item.value) === text || item.label === text
    )
    return option ? String(option.value) : text
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = (row?: SettlementAccountItem) => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = row?.id ?? 0
    ;(meta.value?.formFields || []).forEach((field) => {
      const rawValue = row?.[field.key] ?? meta.value?.formDefaults?.[field.key] ?? ''
      form[field.key] = isSelectField(field) ? optionValue(field, rawValue) : rawValue
    })
  }

  const formatCell = (row: SettlementAccountItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchSettlementAccountMeta()
      resetFilters()
      resetForm()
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
      const result = await fetchSettlementAccountList({ ...page, ...filters, ...sort })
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

  const handleSortChange = ({ prop, order }: { prop?: string; order?: string | null }) => {
    sort.sort_by = prop || undefined
    sort.sort_order = order === 'descending' ? 'desc' : order === 'ascending' ? 'asc' : undefined
    reload()
  }

  const openForm = (row?: SettlementAccountItem) => {
    resetForm(row)
    dialogVisible.value = true
  }

  const saveRow = async () => {
    if (!canSave.value) {
      ElMessage.warning('暂无保存权限')
      return
    }

    if (!String(form.name || '').trim()) {
      ElMessage.warning('账户名不能为空')
      return
    }

    const payload: SettlementAccountPayload = {
      id: Number(form.id || 0),
      name: String(form.name || '').trim()
    }
    ;(meta.value?.formFields || []).forEach((field) => {
      payload[field.key] = String(form[field.key] || '').trim()
    })

    saving.value = true
    try {
      await fetchSaveSettlementAccount(payload)
      ElMessage.success('结算账户已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    if (!hasAuth('delete')) {
      ElMessage.warning('暂无删除权限')
      return
    }

    try {
      await ElMessageBox.confirm('确认删除这个结算账户？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteSettlementAccount(String(id))
    ElMessage.success('结算账户已删除')
    loadRows()
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-settlement-account-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
    background: var(--art-main-bg-color);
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

  .page-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .page-actions {
    display: flex;
    gap: 8px;
  }

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (max-width: 768px) {
    .page-head {
      align-items: flex-start;
      flex-direction: column;
    }
  }
</style>
