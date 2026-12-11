<template>
  <section class="waimao-competitor-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('update')"
            :icon="Edit"
            :disabled="selectedRows.length !== 1"
            @click="editSelected"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            :icon="Delete"
            :disabled="selectedRows.length === 0"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElButton :icon="Refresh" :disabled="!meta" @click="loadRows">刷新</ElButton>
          <ElButton
            v-if="hasAuth('main_column_config')"
            :icon="Setting"
            :disabled="!meta"
            @click="openFieldConfig"
            >配置</ElButton
          >
          <ElButton
            v-if="hasAuth('import') || hasAuth('update') || hasAuth('main_column_config')"
            :icon="Upload"
            :disabled="!meta"
            @click="openImport"
            >导入</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exporting"
            @click="exportCurrentRows"
            >导出当前页</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingSelected"
            :disabled="selectedRows.length === 0"
            @click="exportSelectedRows"
            >导出选中</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exportingAll"
            @click="exportAllRows"
            >导出全部</ElButton
          >
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
          <ElButton :icon="Tickets" :disabled="!meta" @click="openGlobalSummary">产品汇总</ElButton>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElInput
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
        row-key="id"
        height="560"
        @selection-change="selectRows"
      >
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElButton
              v-if="column.key === 'product_info'"
              link
              type="primary"
              aria-label="产品汇总"
              @click="openSummary(row)"
              >{{ formatCell(row, column.key) }}</ElButton
            >
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="210" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openForm(row)"
              >编辑</ElButton
            >
            <ElButton link type="primary" :icon="Tickets" @click="openSummary(row)">汇总</ElButton>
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

    <ElDialog v-model="dialogVisible" :title="`${form.id ? '编辑' : '新增'}同行`" width="760px">
      <ElForm v-loading="detailLoading" class="competitor-form" label-width="112px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect v-if="field.type === 'select'" v-model="form[field.key]" filterable clearable>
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
            :rows="3"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth(Number(form.id || 0) > 0 ? 'update' : 'create')"
          type="primary"
          :loading="saving"
          @click="saveRow"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog
      v-model="summaryVisible"
      :title="summaryDetail?.title || '同行产品汇总'"
      width="820px"
    >
      <div v-loading="summaryLoading">
        <div class="summary-head">
          <strong>{{ summaryDetail?.subject || '-' }}</strong>
          <span>{{ summaryDetail?.note || '' }}</span>
        </div>
        <ElTable :data="summaryRows" height="420">
          <ElTableColumn
            v-for="header in summaryDetail?.headers || []"
            :key="header"
            :prop="header"
            :label="header"
            min-width="140"
            show-overflow-tooltip
          />
        </ElTable>
      </div>
    </ElDialog>

    <ElDialog v-model="importVisible" title="导入同行" width="520px">
      <ElForm label-width="92px">
        <ElFormItem label="CSV 文件">
          <div class="upload-row">
            <ArtMaterialUpload
              accept=".csv"
              :auto-upload="false"
              :show-file-list="false"
              :on-change="pickImportFile"
            >
              <ElButton :icon="Upload">选择文件</ElButton>
            </ArtMaterialUpload>
            <span class="file-name">{{ importFile?.name || '未选择文件' }}</span>
          </div>
        </ElFormItem>
      </ElForm>
      <p v-if="importMessage" class="import-message">{{ importMessage }}</p>
      <template #footer>
        <ElButton @click="importVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="importing" @click="importRows">导入</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="fieldConfigVisible"
      :title="fieldConfig?.title || '同行字段设置'"
      width="920px"
    >
      <p class="field-config-note">{{ fieldConfig?.note || '' }}</p>
      <ElTable
        v-loading="fieldConfigLoading"
        :data="fieldConfig?.rows || []"
        row-key="id"
        height="460"
      >
        <ElTableColumn prop="field_label_zh" label="字段" min-width="150" />
        <ElTableColumn prop="field_type" label="类型" min-width="130" />
        <ElTableColumn label="宽度" width="150">
          <template #default="{ row }"
            ><ElInputNumber v-model="row.width" :min="40" :max="800"
          /></template>
        </ElTableColumn>
        <ElTableColumn label="列表" width="90"
          ><template #default="{ row }"
            ><ElSwitch v-model="row.list_visible" :active-value="1" :inactive-value="0" /></template
        ></ElTableColumn>
        <ElTableColumn label="搜索" width="90"
          ><template #default="{ row }"
            ><ElSwitch
              v-model="row.search_visible"
              :active-value="1"
              :inactive-value="0" /></template
        ></ElTableColumn>
        <ElTableColumn label="操作" width="180">
          <template #default="{ row, $index }">
            <ElButton link type="primary" :disabled="$index === 0" @click="moveField(row.id, 'up')"
              >上移</ElButton
            >
            <ElButton
              link
              type="primary"
              :disabled="$index === (fieldConfig?.rows.length || 1) - 1"
              @click="moveField(row.id, 'down')"
              >下移</ElButton
            >
            <ElButton link type="primary" @click="saveField(row)">保存</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer><ElButton @click="fieldConfigVisible = false">关闭</ElButton></template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    Delete,
    Download,
    Edit,
    Plus,
    Refresh,
    Search,
    Setting,
    Tickets,
    Upload
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import type { UploadFile } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    CompetitorField,
    CompetitorFieldConfig,
    CompetitorFieldConfigPayload,
    CompetitorItem,
    CompetitorMeta,
    CompetitorPayload,
    CompetitorSummaryDetail,
    fetchCompetitorDetail,
    fetchCompetitorFieldConfigs,
    fetchCompetitorList,
    fetchCompetitorMeta,
    fetchCompetitorSummaryDetail,
    fetchDeleteCompetitor,
    fetchExportAllCompetitors,
    fetchExportCurrentCompetitors,
    fetchExportSelectedCompetitors,
    fetchImportCompetitors,
    fetchMoveCompetitorFieldConfig,
    fetchSaveCompetitorFieldConfig,
    fetchSaveCompetitor
  } from '@/api/waimao/competitor'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoProductCompetitor' })

  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<CompetitorPayload>({})
  const rows = ref<CompetitorItem[]>([])
  const selectedRows = ref<CompetitorItem[]>([])
  const total = ref(0)
  const meta = ref<CompetitorMeta | null>(null)
  const summaryDetail = ref<CompetitorSummaryDetail | null>(null)
  const importFile = ref<File | null>(null)
  const importMessage = ref('')
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const summaryLoading = ref(false)
  const saving = ref(false)
  const importing = ref(false)
  const exporting = ref(false)
  const exportingSelected = ref(false)
  const exportingAll = ref(false)
  const dialogVisible = ref(false)
  const summaryVisible = ref(false)
  const importVisible = ref(false)
  const fieldConfigVisible = ref(false)
  const fieldConfigLoading = ref(false)
  const fieldConfig = ref<CompetitorFieldConfigPayload | null>(null)

  const pageTitle = computed(() => meta.value?.title || '同行管理')
  const summaryRows = computed(() => {
    const headers = summaryDetail.value?.headers || []
    return (summaryDetail.value?.rows || []).map((row) => {
      const item: Record<string, string> = {}
      headers.forEach((header, index) => {
        item[header] = row[index] || ''
      })
      return item
    })
  })

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      competitor_no: 130,
      name: 190,
      company_type: 120,
      main_products: 180,
      company_address: 220,
      business_platform: 150,
      website: 180,
      updated_at: 170
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = () => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    const defaults = meta.value?.formDefaults || {}
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, defaults[field.key])
          : String(defaults[field.key] || '')
    })
  }

  const fillForm = (detail: CompetitorPayload) => {
    resetForm()
    form.id = Number(detail.id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, detail[field.key])
          : String(detail[field.key] || '')
    })
  }

  const optionValue = (field: CompetitorField, value: string | number | undefined) => {
    const text = String(value ?? '')
    const option = (field.options || []).find(
      (item) => String(item.value) === text || item.label === text
    )
    return option ? String(option.value) : text
  }

  const formatCell = (row: CompetitorItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchCompetitorMeta()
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
      const result = await fetchCompetitorList({ ...page, ...filters })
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

  const selectRows = (items: CompetitorItem[]) => {
    selectedRows.value = items
  }

  const editSelected = () => {
    if (selectedRows.value.length === 1) {
      openForm(selectedRows.value[0])
    }
  }

  const deleteSelected = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择同行')
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认删除选中的 ${selectedRows.value.length} 个同行？`,
        '删除确认',
        { type: 'warning' }
      )
    } catch {
      return
    }
    await fetchDeleteCompetitor(ids)
    selectedRows.value = []
    ElMessage.success('同行资料已删除')
    loadRows()
  }

  const selectedIds = () => selectedRows.value.map((row) => row.id).join(',')

  const openForm = async (row?: CompetitorItem) => {
    resetForm()
    dialogVisible.value = true
    if (!row?.id) {
      return
    }

    detailLoading.value = true
    try {
      const result = await fetchCompetitorDetail(row.id)
      fillForm(result.detail)
    } finally {
      detailLoading.value = false
    }
  }

  const saveRow = async () => {
    if (!String(form.name || '').trim()) {
      ElMessage.warning('同行公司名称不能为空')
      return
    }

    saving.value = true
    try {
      await fetchSaveCompetitor({ ...form })
      ElMessage.success('同行资料已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const openSummary = async (row: CompetitorItem | null) => {
    summaryVisible.value = true
    summaryLoading.value = true
    try {
      const result = await fetchCompetitorSummaryDetail(row?.id || 0)
      summaryDetail.value = result.detail
    } finally {
      summaryLoading.value = false
    }
  }

  const openGlobalSummary = () => openSummary(null)

  const openFieldConfig = async () => {
    fieldConfigVisible.value = true
    fieldConfigLoading.value = true
    try {
      fieldConfig.value = await fetchCompetitorFieldConfigs()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const saveField = async (row: CompetitorFieldConfig) => {
    fieldConfigLoading.value = true
    try {
      fieldConfig.value = await fetchSaveCompetitorFieldConfig({ ...row })
      ElMessage.success('同行字段配置已保存')
      await loadMeta()
      await loadRows()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const moveField = async (id: number, direction: 'up' | 'down') => {
    fieldConfigLoading.value = true
    try {
      fieldConfig.value = await fetchMoveCompetitorFieldConfig(id, direction)
      ElMessage.success('同行字段顺序已更新')
      await loadMeta()
      await loadRows()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const openImport = () => {
    importFile.value = null
    importMessage.value = ''
    importVisible.value = true
  }

  const pickImportFile = (uploadFile: UploadFile) => {
    importFile.value = uploadFile.raw || null
  }

  const importRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    importing.value = true
    try {
      const result = await fetchImportCompetitors(importFile.value)
      importMessage.value = `导入完成：新增 ${result.inserted || 0} 条，更新 ${result.updated || 0} 条`
      ElMessage.success(importMessage.value)
      importVisible.value = false
      loadRows()
    } finally {
      importing.value = false
    }
  }

  const exportCurrentRows = async () => {
    exporting.value = true
    try {
      const result = await fetchExportCurrentCompetitors({ ...page, ...filters })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('同行当前页导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '同行当前页导出失败')
    } finally {
      exporting.value = false
    }
  }

  const exportAllRows = async () => {
    exportingAll.value = true
    try {
      const result = await fetchExportAllCompetitors({ ...filters })
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('同行全部导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '同行全部导出失败')
    } finally {
      exportingAll.value = false
    }
  }

  const exportSelectedRows = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择同行')
      return
    }

    exportingSelected.value = true
    try {
      const result = await fetchExportSelectedCompetitors(ids)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('选中同行导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '选中同行导出失败')
    } finally {
      exportingSelected.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个同行？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteCompetitor(String(id))
    ElMessage.success('同行资料已删除')
    loadRows()
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-competitor-page {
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

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .competitor-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .competitor-form :deep(.el-form-item:nth-last-child(1)) {
    grid-column: 1 / -1;
  }

  .summary-head {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
    color: var(--art-text-gray-900);
  }

  .summary-head span {
    color: var(--art-gray-500);
  }

  @media (max-width: 768px) {
    .page-head {
      align-items: flex-start;
      flex-direction: column;
    }

    .competitor-form {
      grid-template-columns: 1fr;
    }

    .competitor-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }
  }
</style>
