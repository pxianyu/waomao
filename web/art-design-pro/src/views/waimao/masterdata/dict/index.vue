<template>
  <section class="waimao-masterdata-dict-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="toolbar">
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
          <ElButton :icon="Search" :disabled="!meta" @click="filtersVisible = !filtersVisible"
            >查询</ElButton
          >
          <ElButton v-if="hasAuth('update')" :icon="Edit" :disabled="!meta" @click="editSelected"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            type="danger"
            plain
            :icon="Delete"
            :disabled="!meta"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElTooltip content="刷新" placement="top">
            <ElButton :icon="Refresh" circle :disabled="!meta" @click="loadRows" />
          </ElTooltip>
        </div>
      </div>

      <ElForm v-if="filtersVisible" class="filters" :inline="true" :model="filters">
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
          <ElButton @click="filtersVisible = false">关闭</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        @selection-change="selectedRows = $event"
        @sort-change="handleSortChange"
      >
        <ElTableColumn type="index" label="No." width="70" :index="rowIndex" />
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="column.width || defaultColumnWidth(column.key)"
          sortable="custom"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <div v-if="column.key === 'color'" class="color-cell">
              <span
                class="color-swatch"
                :style="{ backgroundColor: String(row.color || 'transparent') }"
              ></span>
              <span>{{ formatCell(row, column.key) }}</span>
            </div>
            <span v-else>{{ formatCell(row, column.key) }}</span>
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
      width="560px"
    >
      <ElForm label-width="104px" :model="form">
        <ElFormItem v-for="field in meta?.formFields || []" :key="field.key" :label="field.label">
          <ElColorPicker
            v-if="field.key === 'color' || field.type === 'color'"
            v-model="stringForm[field.key]"
          />
          <ElInputNumber
            v-else-if="
              field.key === 'sort' || field.key === 'sortnumber' || field.type === 'number'
            "
            v-model="numberForm[field.key]"
            :min="0"
            controls-position="right"
          />
          <ElSelect v-else-if="isSelectField(field)" v-model="form[field.key]" filterable>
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
        <ElButton v-if="canSave" type="primary" :loading="saving" @click="saveRow">{{
          form.id ? '编辑保存' : '立即提交'
        }}</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Edit, Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    MasterDataDictField,
    MasterDataDictItem,
    MasterDataDictMeta,
    MasterDataDictPayload,
    MasterDataDictScene,
    fetchDeleteMasterDataDict,
    fetchMasterDataDictList,
    fetchMasterDataDictMeta,
    fetchSaveMasterDataDict
  } from '@/api/waimao/masterdata-dict'

  defineOptions({ name: 'WaimaoMasterDataDict' })

  const route = useRoute()
  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<Record<string, string | number | undefined>>({ id: 0, name: '' })
  const rows = ref<MasterDataDictItem[]>([])
  const total = ref(0)
  const meta = ref<MasterDataDictMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)
  const filtersVisible = ref(false)
  const selectedRows = ref<MasterDataDictItem[]>([])
  const sort = reactive<{ sort_by?: string; sort_order?: 'asc' | 'desc' }>({})

  const sceneMap: Record<string, MasterDataDictScene> = {
    'waimao.page.yw_zbase_zhuangyungangkou_list': 'loading-port',
    'waimao.page.yw_zbase_mudigangkou_list': 'destination-port',
    'waimao.page.yw_zbase_shouhuifangshi_list': 'receipt-method',
    'waimao.page.yw_zbase_jiagetiaokuan_list': 'trade-term',
    'waimao.page.yw_zbase_bizhong_list': 'currency',
    'waimao.page.yw_xiaoshoudingdan_flg_list': 'sales-status',
    'waimao.page.yw_caigoudingdan_flg_list': 'purchase-status',
    'waimao.source.kc_chuku_flg': 'outbound-status',
    'waimao.source.kc_pandian_flg': 'inventory-audit-status',
    'waimao.page.yw_zbase_fukuan_type_list': 'payment-type',
    'waimao.page.yw_zbase_shoukuan_type_list': 'receipt-type',
    'waimao.page.yw_zbase_yunshufangshi_list': 'transport-mode'
  }

  const scene = computed(() => sceneMap[String(route.meta.authMark || '')] || 'loading-port')
  const pageTitle = computed(() => meta.value?.listTitle || meta.value?.title || '基础数据')
  const canSave = computed(() => (Number(form.id || 0) > 0 ? hasAuth('update') : hasAuth('create')))
  const stringForm = form as Record<string, string>
  const numberForm = form as Record<string, number>

  const isSelectField = (field: MasterDataDictField) =>
    ['select', 'choice'].includes(String(field.type))

  const defaultColumnWidth = (key: string) => {
    if (key.includes('time')) {
      return 170
    }
    if (key === 'beizhu') {
      return 240
    }
    if (key === 'name' || key === 'ename') {
      return 180
    }
    return 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = (row?: MasterDataDictItem) => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = row?.id ?? 0
    ;(meta.value?.formFields || []).forEach((field) => {
      const defaultValue = meta.value?.formDefaults?.[field.key]
      const rowValue = row?.[field.key] ?? (field.key === 'sortnumber' ? row?.sort : undefined)
      if (field.key === 'sort' || field.key === 'sortnumber' || field.type === 'number') {
        form[field.key] = Number(rowValue ?? defaultValue ?? 0)
        return
      }
      form[field.key] = rowValue ?? defaultValue ?? ''
    })
  }

  const formatCell = (row: MasterDataDictItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchMasterDataDictMeta(scene.value)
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
      const result = await fetchMasterDataDictList(scene.value, { ...page, ...filters, ...sort })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    page.page = 1
    rows.value = []
    total.value = 0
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

  const rowIndex = (index: number) => (page.page - 1) * page.limit + index + 1

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    sort.sort_by = order ? prop : undefined
    sort.sort_order = order === 'ascending' ? 'asc' : order === 'descending' ? 'desc' : undefined
    reload()
  }

  const editSelected = () => {
    if (selectedRows.value.length !== 1) {
      ElMessage.warning(selectedRows.value.length ? '编辑时只能选择一条记录' : '请先选择一条记录')
      return
    }
    openForm(selectedRows.value[0])
  }

  const openForm = (row?: MasterDataDictItem) => {
    resetForm(row)
    dialogVisible.value = true
  }

  const saveRow = async () => {
    if (!canSave.value) {
      ElMessage.warning('当前账号无权保存')
      return
    }
    if (!String(form.name || '').trim()) {
      ElMessage.warning(`${pageTitle.value}不能为空`)
      return
    }

    const payload: MasterDataDictPayload = {
      id: Number(form.id || 0),
      name: String(form.name || '').trim()
    }
    ;(meta.value?.formFields || []).forEach((field) => {
      const value = form[field.key]
      payload[field.key] = typeof value === 'number' ? value : String(value || '').trim()
    })

    saving.value = true
    try {
      await fetchSaveMasterDataDict(scene.value, payload)
      ElMessage.success(`${pageTitle.value}已保存`)
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteSelected = async () => {
    if (!hasAuth('delete')) {
      ElMessage.warning('当前账号无权删除')
      return
    }
    if (!selectedRows.value.length) {
      ElMessage.warning('请先选择要删除的记录')
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认删除选中的 ${selectedRows.value.length} 条记录？`,
        '删除确认',
        {
          type: 'warning'
        }
      )
    } catch {
      return
    }
    try {
      await fetchDeleteMasterDataDict(
        scene.value,
        selectedRows.value.map((row) => row.id).join(',')
      )
      ElMessage.success(`${pageTitle.value}已删除`)
      selectedRows.value = []
      loadRows()
    } catch {
      // HTTP wrapper has already shown the backend business message.
    }
  }

  watch(
    () => route.meta.authMark,
    () => {
      loadPage()
    }
  )

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-masterdata-dict-page {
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

  .toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
  }

  .filters {
    margin-bottom: 8px;
  }

  .color-cell {
    display: flex;
    gap: 8px;
    align-items: center;
  }

  .color-swatch {
    width: 16px;
    height: 16px;
    border: 1px solid var(--art-border-color);
    border-radius: 4px;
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
