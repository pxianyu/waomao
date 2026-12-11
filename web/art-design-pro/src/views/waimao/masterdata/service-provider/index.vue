<template>
  <section class="waimao-service-provider-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
          <ElButton v-if="hasAuth('update')" :icon="Edit" :disabled="!meta" @click="editSelected"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            type="danger"
            :icon="Delete"
            :disabled="!meta"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElButton
            v-if="canConfigure"
            :icon="Setting"
            :disabled="!meta"
            title="属性配置"
            circle
            @click="openFieldConfig"
          />
          <ElButton :icon="Refresh" :disabled="!meta" title="刷新" circle @click="loadRows" />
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

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        @selection-change="handleSelectionChange"
        @sort-change="handleSortChange"
      >
        <ElTableColumn label="No." width="72">
          <template #default="{ $index }">{{ (page.page - 1) * page.limit + $index + 1 }}</template>
        </ElTableColumn>
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column)"
          :sortable="isSortable(column.key) ? 'custom' : false"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <span>{{ formatCell(row, column.key) }}</span>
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
      width="680px"
    >
      <ElForm label-width="104px" :model="form">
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

    <ElDialog
      v-model="fieldConfigVisible"
      :title="fieldConfig?.title || '服务商属性配置'"
      width="980px"
    >
      <p class="field-config-note">{{ fieldConfig?.note || '' }}</p>
      <ElTable
        v-loading="fieldConfigLoading"
        :data="fieldConfig?.rows || []"
        row-key="id"
        height="500"
      >
        <ElTableColumn type="index" label="No." width="64" />
        <ElTableColumn prop="field_type" label="属性类型" min-width="130" />
        <ElTableColumn label="属性名称" min-width="160">
          <template #default="{ row }">
            <ElInput v-if="row.label_editable === 1" v-model="row.field_label_zh" />
            <span v-else>{{ row.field_label_zh }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="宽度" width="150">
          <template #default="{ row }">
            <ElInputNumber v-model="row.width" :min="40" :max="800" />
          </template>
        </ElTableColumn>
        <ElTableColumn label="是否可用" width="110">
          <template #default="{ row }">
            <ElSwitch
              v-model="row.enabled"
              :active-value="1"
              :inactive-value="0"
              @change="handleFieldEnabledChange(row)"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="列表是否展示" width="130">
          <template #default="{ row }">
            <ElSwitch
              v-model="row.list_visible"
              :active-value="1"
              :inactive-value="0"
              :disabled="row.enabled !== 1"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="顺序" width="150" fixed="right">
          <template #default="{ row, $index }">
            <ElButton
              link
              type="primary"
              :icon="ArrowUp"
              :disabled="$index === 0"
              title="上移"
              @click="moveFieldConfig(row.id, 'up')"
            />
            <ElButton
              link
              type="primary"
              :icon="ArrowDown"
              :disabled="$index === (fieldConfig?.rows.length || 1) - 1"
              title="下移"
              @click="moveFieldConfig(row.id, 'down')"
            />
            <ElButton link type="primary" title="保存" @click="saveFieldConfig(row)">保存</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer><ElButton @click="fieldConfigVisible = false">关闭</ElButton></template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    ArrowDown,
    ArrowUp,
    Delete,
    Edit,
    Plus,
    Refresh,
    Search,
    Setting
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    ServiceProviderField,
    ServiceProviderFieldConfig,
    ServiceProviderFieldConfigPayload,
    ServiceProviderItem,
    ServiceProviderMeta,
    ServiceProviderPayload,
    fetchDeleteServiceProvider,
    fetchMoveServiceProviderFieldConfig,
    fetchSaveServiceProvider,
    fetchSaveServiceProviderFieldConfig,
    fetchServiceProviderFieldConfigs,
    fetchServiceProviderList,
    fetchServiceProviderMeta
  } from '@/api/waimao/service-provider'

  defineOptions({ name: 'WaimaoServiceProvider' })

  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15, sort_by: '', sort_order: 'desc' as 'asc' | 'desc' })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<Record<string, string | number | undefined>>({ id: 0, name: '' })
  const rows = ref<ServiceProviderItem[]>([])
  const selectedRows = ref<ServiceProviderItem[]>([])
  const total = ref(0)
  const meta = ref<ServiceProviderMeta | null>(null)
  const fieldConfig = ref<ServiceProviderFieldConfigPayload | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)
  const fieldConfigVisible = ref(false)
  const fieldConfigLoading = ref(false)

  const pageTitle = computed(() => meta.value?.title || '服务商')
  const isSelectField = (field: ServiceProviderField) =>
    ['select', 'choice'].includes(String(field.type))
  const canSave = computed(() => (Number(form.id || 0) > 0 ? hasAuth('update') : hasAuth('create')))
  const canConfigure = computed(() => hasAuth('main_column_config') || hasAuth('update'))
  const sortableColumns = new Set([
    'fuwushang_type_id',
    'name',
    'lianxiren',
    'tel',
    'website',
    'youbian',
    'fax',
    'address',
    'beizhu'
  ])
  const isSortable = (key: string) => sortableColumns.has(key)

  const columnWidth = (field: ServiceProviderField) => {
    const key = field.key
    const widths: Record<string, number> = {
      fuwushang_type_id: 150,
      name: 170,
      lianxiren: 120,
      tel: 140,
      website: 180,
      other2: 160,
      other3: 180,
      address: 220,
      beizhu: 220,
      update_time: 170
    }
    return Number(field.width || widths[key] || 130)
  }

  const optionValue = (field: ServiceProviderField, value: string | number | undefined) => {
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

  const resetForm = (row?: ServiceProviderItem) => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = row?.id ?? 0
    ;(meta.value?.formFields || []).forEach((field) => {
      const rawValue = row?.[field.key] ?? ''
      form[field.key] = isSelectField(field) ? optionValue(field, rawValue) : rawValue
    })
  }

  const formatCell = (row: ServiceProviderItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchServiceProviderMeta()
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
      const result = await fetchServiceProviderList({ ...page, ...filters })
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

  const handleSelectionChange = (selection: ServiceProviderItem[]) => {
    selectedRows.value = selection
  }

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    page.sort_by = order ? prop : ''
    page.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const openForm = (row?: ServiceProviderItem) => {
    resetForm(row)
    dialogVisible.value = true
  }

  const editSelected = () => {
    if (selectedRows.value.length !== 1) {
      ElMessage.warning('请选择一条要编辑的服务商')
      return
    }
    openForm(selectedRows.value[0])
  }

  const openFieldConfig = async () => {
    fieldConfigVisible.value = true
    fieldConfigLoading.value = true
    try {
      fieldConfig.value = await fetchServiceProviderFieldConfigs()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const saveFieldConfig = async (row: ServiceProviderFieldConfig) => {
    fieldConfigLoading.value = true
    try {
      fieldConfig.value = await fetchSaveServiceProviderFieldConfig({ ...row })
      ElMessage.success('服务商字段配置已保存')
      await loadMeta()
      await loadRows()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const handleFieldEnabledChange = (row: ServiceProviderFieldConfig) => {
    if (row.enabled === 0) {
      row.list_visible = 0
    }
  }

  const moveFieldConfig = async (id: number, direction: 'up' | 'down') => {
    fieldConfigLoading.value = true
    try {
      fieldConfig.value = await fetchMoveServiceProviderFieldConfig(id, direction)
      ElMessage.success('服务商字段顺序已更新')
      await loadMeta()
      await loadRows()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const saveRow = async () => {
    if (!canSave.value) {
      ElMessage.warning('暂无保存权限')
      return
    }

    if (!String(form.name || '').trim()) {
      ElMessage.warning('服务商名称不能为空')
      return
    }

    const payload: ServiceProviderPayload = {
      id: Number(form.id || 0),
      name: String(form.name || '').trim()
    }
    ;(meta.value?.formFields || []).forEach((field) => {
      payload[field.key] = String(form[field.key] || '').trim()
    })

    saving.value = true
    try {
      await fetchSaveServiceProvider(payload)
      ElMessage.success('服务商已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRows = async (ids: number[]) => {
    if (!hasAuth('delete')) {
      ElMessage.warning('暂无删除权限')
      return
    }

    try {
      await ElMessageBox.confirm('确认删除这个服务商？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    try {
      await fetchDeleteServiceProvider(ids.join(','))
      ElMessage.success('服务商已删除')
      loadRows()
    } catch {
      return
    }
  }

  const deleteSelected = () => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请选择要删除的服务商')
      return
    }
    deleteRows(selectedRows.value.map((row) => row.id))
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-service-provider-page {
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

  .head-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
  }

  .filters {
    margin-bottom: 8px;
  }

  .field-config-note {
    margin: 0 0 12px;
    color: var(--art-gray-600);
    font-size: 13px;
    letter-spacing: 0;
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
