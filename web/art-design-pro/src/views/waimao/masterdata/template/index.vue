<template>
  <section class="waimao-template-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('view')"
            :icon="Document"
            :disabled="!meta"
            @click="openDictionary"
            >模板字典</ElButton
          >
          <ElButton v-if="hasAuth('view')" :icon="Reading" :disabled="!meta" @click="openGuide"
            >制作说明</ElButton
          >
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

      <WaimaoFilterBar
        v-model="filters"
        :fields="meta?.searchFields || []"
        :disabled="!meta"
        @search="reload"
        @reset="reset"
      />

      <ElTable v-loading="loading" :data="rows" height="560" @sort-change="handleSortChange">
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          :sortable="isSortable(column.key) ? 'custom' : false"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <span>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn
          v-if="hasAuth('view') || hasAuth('update') || hasAuth('delete')"
          label="操作"
          width="260"
          fixed="right"
        >
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('view')"
              link
              type="primary"
              :icon="View"
              @click="openPreview(row.id)"
              >查看</ElButton
            >
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openForm(row)"
              >编辑</ElButton
            >
            <WaimaoFileActions
              v-if="hasAuth('view')"
              inline
              :actions="downloadActions(row.id)"
              @action="handleFileAction"
            />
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
      width="680px"
    >
      <ElForm v-loading="detailLoading" label-width="116px" :model="form">
        <ElFormItem label="模板类型" required>
          <ElSelect
            v-model="form.template_label"
            allow-create
            default-first-option
            filterable
            placeholder="输入或选择模板类型"
          >
            <ElOption
              v-for="option in meta?.typeOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="导出文件命名" required>
          <ElInput v-model="form.template_type" />
        </ElFormItem>
        <ElFormItem label="模板文件" required>
          <div class="upload-row">
            <ArtMaterialUpload
              accept=".xls,.xlsx"
              :auto-upload="false"
              :show-file-list="false"
              :on-change="uploadFile"
            >
              <ElButton v-if="canSave" :icon="Upload" :loading="uploading">选择文件</ElButton>
            </ArtMaterialUpload>
            <WaimaoAttachmentText :name="form.template_name" empty-text="未上传文件" />
          </div>
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="form.remark" type="textarea" :rows="4" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton v-if="canSave" type="primary" :loading="saving" @click="saveRow">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="previewVisible" title="模板浏览" width="min(1180px, 94vw)">
      <ElDescriptions v-loading="previewLoading" :column="1" border>
        <ElDescriptionsItem label="模板类型">{{
          previewData?.template_label || '-'
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="模板名称">{{
          previewData?.template_name || '-'
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="导出文件命名">{{
          previewData?.template_type || '-'
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="文件大小">
          <WaimaoAttachmentText
            :name="previewData?.template_name"
            :size="previewData?.file_size"
            :show-name="false"
            show-size
          />
        </ElDescriptionsItem>
        <ElDescriptionsItem label="文件状态">
          <WaimaoAttachmentText
            :name="previewData?.template_name"
            :exists="previewData?.file_exists"
            :show-name="false"
            show-status
          />
        </ElDescriptionsItem>
        <ElDescriptionsItem label="备注">{{ previewData?.remark || '-' }}</ElDescriptionsItem>
      </ElDescriptions>
      <section v-loading="workbookLoading" class="workbook-preview">
        <div class="workbook-preview__head">
          <strong>模板内容</strong>
          <span v-if="workbookTruncated" class="workbook-preview__hint">
            文件较大，仅展示前 {{ workbookMaxRows }} 行、{{ workbookMaxColumns }} 列
          </span>
        </div>
        <ElTabs v-if="workbookSheets.length" v-model="activeSheetName">
          <ElTabPane
            v-for="sheet in workbookSheets"
            :key="sheet.name"
            :label="sheet.name"
            :name="sheet.name"
          >
            <div class="workbook-grid-wrap">
              <table v-if="sheet.rows.length" class="workbook-grid">
                <thead>
                  <tr>
                    <th class="workbook-grid__row-number"></th>
                    <th v-for="column in sheet.columnCount" :key="column">
                      {{ excelColumnName(column - 1) }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, rowIndex) in sheet.rows" :key="rowIndex">
                    <th class="workbook-grid__row-number">{{ rowIndex + 1 }}</th>
                    <td v-for="column in sheet.columnCount" :key="column">
                      {{ row[column - 1] || '' }}
                    </td>
                  </tr>
                </tbody>
              </table>
              <ElEmpty v-else description="该工作表没有可预览内容" :image-size="72" />
            </div>
          </ElTabPane>
        </ElTabs>
        <ElEmpty
          v-else-if="!workbookLoading"
          description="模板内容无法解析，可下载原文件查看"
          :image-size="72"
        />
      </section>
      <template #footer>
        <ElButton @click="previewVisible = false">关闭</ElButton>
        <WaimaoFileActions
          v-if="previewData?.id && hasAuth('view')"
          inline
          :actions="downloadActions(previewData.id, true)"
          @action="handleFileAction"
        />
      </template>
    </ElDialog>

    <ElDialog
      v-model="dictionaryVisible"
      :title="dictionaryData?.title || '模板字典'"
      width="960px"
    >
      <div v-loading="dictionaryLoading" class="help-content">
        <ElTabs v-if="dictionaryData?.sections?.length">
          <ElTabPane
            v-for="section in dictionaryData.sections"
            :key="section.title"
            :label="section.title"
          >
            <div class="dictionary-grid">
              <section v-for="card in section.cards" :key="card.title" class="dictionary-card">
                <h3>{{ card.title }}</h3>
                <div class="entry-list">
                  <ElTag v-for="entry in card.entries" :key="entry" effect="plain">{{
                    entry
                  }}</ElTag>
                </div>
              </section>
            </div>
          </ElTabPane>
        </ElTabs>
      </div>
    </ElDialog>

    <ElDialog v-model="guideVisible" :title="guideData?.title || '制作说明'" width="760px">
      <div v-loading="guideLoading" class="help-content">
        <p class="guide-lead">{{ guideData?.lead }}</p>
        <p class="guide-intro">{{ guideData?.intro }}</p>
        <ElTimeline>
          <ElTimelineItem v-for="step in guideData?.steps || []" :key="step.headline">
            <h3>{{ step.headline }}</h3>
            <ul>
              <li v-for="tip in step.tips" :key="tip">{{ tip }}</li>
            </ul>
          </ElTimelineItem>
        </ElTimeline>
      </div>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Document, Edit, Plus, Reading, Upload, View } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import type { UploadFile } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    TemplateDictionary,
    TemplateDetail,
    TemplateGuide,
    TemplateItem,
    TemplateMeta,
    TemplatePayload,
    fetchDeleteTemplate,
    fetchDownloadTemplate,
    fetchSaveTemplate,
    fetchTemplateDictionary,
    fetchTemplateGuide,
    fetchTemplateList,
    fetchTemplateMeta,
    fetchTemplatePreview,
    fetchUploadTemplate
  } from '@/api/waimao/template'
  import WaimaoAttachmentText from '@/components/waimao/WaimaoAttachmentText.vue'
  import WaimaoFilterBar from '@/components/waimao/WaimaoFilterBar.vue'
  import WaimaoFileActions from '@/components/waimao/WaimaoFileActions.vue'
  import type { WaimaoFileAction } from '@/components/waimao/WaimaoFileActions.vue'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoTemplate' })

  const { hasAuth } = useAuth()
  const page = reactive({
    page: 1,
    limit: 15,
    sort_by: '',
    sort_order: 'desc' as 'asc' | 'desc'
  })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<TemplateItem[]>([])
  const total = ref(0)
  const meta = ref<TemplateMeta | null>(null)
  const previewData = ref<TemplateDetail | null>(null)
  const dictionaryData = ref<TemplateDictionary | null>(null)
  const guideData = ref<TemplateGuide | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const previewLoading = ref(false)
  const dictionaryLoading = ref(false)
  const guideLoading = ref(false)
  const saving = ref(false)
  const uploading = ref(false)
  const downloadingId = ref(0)
  const workbookLoading = ref(false)
  const workbookTruncated = ref(false)
  const activeSheetName = ref('')
  const workbookMaxRows = 200
  const workbookMaxColumns = 50
  interface WorkbookPreviewSheet {
    name: string
    rows: string[][]
    columnCount: number
  }
  const workbookSheets = ref<WorkbookPreviewSheet[]>([])
  const dialogVisible = ref(false)
  const previewVisible = ref(false)
  const dictionaryVisible = ref(false)
  const guideVisible = ref(false)
  const form = reactive<TemplatePayload>({
    id: 0,
    template_label: '',
    template_name: '',
    template_type: '',
    remark: '',
    storage_path: '',
    mime_type: '',
    file_size: 0
  })

  const pageTitle = computed(() => meta.value?.title || '模板管理')
  const canSave = computed(() => (Number(form.id || 0) > 0 ? hasAuth('update') : hasAuth('create')))
  const sortableColumns = new Set([
    'template_label',
    'template_name',
    'remark',
    'created_by_name',
    'created_at'
  ])

  const isSortable = (key: string) => sortableColumns.has(key)

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      template_label: 180,
      template_name: 220,
      template_type: 170,
      remark: 220,
      created_by_name: 120,
      created_at: 170
    }
    return widths[key] || 130
  }

  const downloadActions = (id: number, primary = false): WaimaoFileAction[] => [
    {
      key: `download:${id}`,
      label: '下载',
      kind: 'download',
      type: primary ? 'primary' : undefined,
      link: !primary,
      loading: downloadingId.value === id
    }
  ]

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = () => {
    form.id = 0
    form.template_label = ''
    form.template_name = ''
    form.template_type = ''
    form.remark = ''
    form.storage_path = ''
    form.mime_type = ''
    form.file_size = 0
  }

  const fillForm = (detail: TemplateDetail) => {
    form.id = detail.id
    form.template_label = detail.template_label
    form.template_name = detail.template_name
    form.template_type = detail.template_type
    form.remark = detail.remark || ''
    form.storage_path = detail.storage_path
    form.mime_type = detail.mime_type
    form.file_size = detail.file_size
  }

  const formatCell = (row: TemplateItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchTemplateMeta()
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
      const result = await fetchTemplateList({ ...page, ...filters })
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

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    page.sort_by = order ? prop : ''
    page.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const openForm = async (row?: TemplateItem) => {
    if (row?.id && !hasAuth('update')) {
      ElMessage.warning('暂无编辑权限')
      return
    }
    if (!row?.id && !hasAuth('create')) {
      ElMessage.warning('暂无新增权限')
      return
    }

    resetForm()
    dialogVisible.value = true
    if (!row?.id) {
      return
    }

    detailLoading.value = true
    try {
      fillForm(await fetchTemplatePreview(row.id))
    } finally {
      detailLoading.value = false
    }
  }

  const openPreview = async (id: number) => {
    if (!hasAuth('view')) {
      ElMessage.warning('暂无查看权限')
      return
    }

    previewData.value = null
    workbookSheets.value = []
    activeSheetName.value = ''
    workbookTruncated.value = false
    previewVisible.value = true
    previewLoading.value = true
    workbookLoading.value = true
    try {
      const [detail] = await Promise.all([
        fetchTemplatePreview(id),
        loadWorkbookPreview(id).catch((error) => {
          ElMessage.warning(error instanceof Error ? error.message : '模板内容解析失败')
        })
      ])
      previewData.value = detail
    } finally {
      previewLoading.value = false
      workbookLoading.value = false
    }
  }

  const excelColumnName = (index: number) => {
    let value = index + 1
    let name = ''
    while (value > 0) {
      value -= 1
      name = String.fromCharCode(65 + (value % 26)) + name
      value = Math.floor(value / 26)
    }
    return name
  }

  const loadWorkbookPreview = async (id: number) => {
    const result = await fetchDownloadTemplate(id)
    const buffer = await result.blob.arrayBuffer()
    const textSheet = parseTextWorkbook(buffer)
    if (textSheet) {
      workbookSheets.value = [textSheet]
      activeSheetName.value = textSheet.name
      return
    }

    const XLSX = await import('xlsx')
    const workbook = XLSX.read(buffer, {
      type: 'array',
      cellDates: true
    })

    workbookSheets.value = workbook.SheetNames.map((name) => {
      const rawRows = XLSX.utils.sheet_to_json<unknown[]>(workbook.Sheets[name], {
        header: 1,
        raw: false,
        defval: ''
      })
      const originalColumnCount = rawRows.reduce(
        (max, row) => Math.max(max, Array.isArray(row) ? row.length : 0),
        0
      )
      if (rawRows.length > workbookMaxRows || originalColumnCount > workbookMaxColumns) {
        workbookTruncated.value = true
      }
      const rows = rawRows
        .slice(0, workbookMaxRows)
        .map((row) =>
          (Array.isArray(row) ? row : [])
            .slice(0, workbookMaxColumns)
            .map((cell) => String(cell ?? ''))
        )
      return {
        name,
        rows,
        columnCount: Math.min(originalColumnCount, workbookMaxColumns)
      }
    })
    activeSheetName.value = workbookSheets.value[0]?.name || ''
  }

  const parseTextWorkbook = (buffer: ArrayBuffer): WorkbookPreviewSheet | null => {
    const bytes = new Uint8Array(buffer)
    if (bytes.some((byte) => byte === 0)) {
      return null
    }

    let content = ''
    try {
      content = new TextDecoder('utf-8', { fatal: true }).decode(bytes).replace(/^\uFEFF/, '')
    } catch {
      return null
    }
    if (!content.includes('\t') || !/[\r\n]/.test(content)) {
      return null
    }

    const originalRows = content
      .split(/\r?\n/)
      .filter((line, index, lines) => line !== '' || index < lines.length - 1)
      .map((line) => line.split('\t'))
    const originalColumnCount = originalRows.reduce((max, row) => Math.max(max, row.length), 0)
    if (originalRows.length > workbookMaxRows || originalColumnCount > workbookMaxColumns) {
      workbookTruncated.value = true
    }

    return {
      name: 'Sheet1',
      rows: originalRows.slice(0, workbookMaxRows).map((row) => row.slice(0, workbookMaxColumns)),
      columnCount: Math.min(originalColumnCount, workbookMaxColumns)
    }
  }

  const uploadFile = async (uploadFile: UploadFile) => {
    if (!canSave.value) {
      ElMessage.warning('暂无上传权限')
      return
    }

    const rawFile = uploadFile.raw
    if (!rawFile) {
      return
    }

    const extension = rawFile.name.split('.').pop()?.toLowerCase()
    if (!['xls', 'xlsx'].includes(extension || '')) {
      ElMessage.warning('仅支持 xls/xlsx 模板文件')
      return
    }

    uploading.value = true
    try {
      const result = await fetchUploadTemplate(rawFile)
      form.template_name = result.template_name
      form.storage_path = result.storage_path
      form.mime_type = result.mime_type
      form.file_size = result.file_size
      ElMessage.success('模板文件已上传')
    } finally {
      uploading.value = false
    }
  }

  const saveRow = async () => {
    if (!canSave.value) {
      ElMessage.warning('暂无保存权限')
      return
    }

    if (!form.template_label) {
      ElMessage.warning('请选择模板类型')
      return
    }
    if (!form.template_type.trim()) {
      ElMessage.warning('导出文件命名不能为空')
      return
    }
    if (!form.template_name || !form.storage_path) {
      ElMessage.warning('请先上传模板文件')
      return
    }

    saving.value = true
    try {
      await fetchSaveTemplate({ ...form })
      ElMessage.success('模板已保存')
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
      await ElMessageBox.confirm('确认删除这个模板？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteTemplate(String(id))
    ElMessage.success('模板已删除')
    loadRows()
  }

  const downloadRow = async (id: number) => {
    if (!hasAuth('view')) {
      ElMessage.warning('暂无下载权限')
      return
    }

    downloadingId.value = id
    try {
      const result = await fetchDownloadTemplate(id)
      saveBlobFile(result.blob, result.filename)
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '模板下载失败')
    } finally {
      downloadingId.value = 0
    }
  }

  const handleFileAction = (key: string) => {
    const [action, id] = key.split(':')
    if (action === 'download') {
      downloadRow(Number(id || 0))
    }
  }

  const openDictionary = async () => {
    if (!hasAuth('view')) {
      ElMessage.warning('暂无查看权限')
      return
    }

    dictionaryVisible.value = true
    if (dictionaryData.value) {
      return
    }

    dictionaryLoading.value = true
    try {
      dictionaryData.value = await fetchTemplateDictionary()
    } finally {
      dictionaryLoading.value = false
    }
  }

  const openGuide = async () => {
    if (!hasAuth('view')) {
      ElMessage.warning('暂无查看权限')
      return
    }

    guideVisible.value = true
    if (guideData.value) {
      return
    }

    guideLoading.value = true
    try {
      guideData.value = await fetchTemplateGuide()
    } finally {
      guideLoading.value = false
    }
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-template-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .workbook-preview {
    min-height: 180px;
    margin-top: 16px;
    padding: 14px;
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
  }

  .workbook-preview__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 4px;
  }

  .workbook-preview__hint {
    color: var(--el-text-color-secondary);
    font-size: 12px;
  }

  .workbook-grid-wrap {
    max-height: 480px;
    overflow: auto;
    border: 1px solid var(--art-border-color);
  }

  .workbook-grid {
    min-width: 100%;
    border-collapse: collapse;
    table-layout: auto;

    th,
    td {
      min-width: 108px;
      padding: 7px 10px;
      border-right: 1px solid var(--art-border-color);
      border-bottom: 1px solid var(--art-border-color);
      color: var(--el-text-color-primary);
      font-size: 13px;
      text-align: left;
      white-space: pre-wrap;
    }

    thead th,
    .workbook-grid__row-number {
      min-width: 48px;
      background: var(--el-fill-color-light);
      color: var(--el-text-color-secondary);
      font-weight: 500;
      text-align: center;
    }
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

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .upload-row {
    display: flex;
    gap: 12px;
    align-items: center;
    min-width: 0;
  }

  .help-content {
    min-height: 160px;
  }

  .dictionary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 12px;
  }

  .dictionary-card {
    padding: 12px;
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .dictionary-card h3,
  .help-content h3 {
    margin: 0 0 10px;
    font-size: 14px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .entry-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }

  .guide-lead,
  .guide-intro {
    margin: 0 0 10px;
    color: var(--art-text-gray-700);
    letter-spacing: 0;
  }

  .help-content ul {
    padding-left: 18px;
    margin: 0;
    color: var(--art-text-gray-700);
    line-height: 1.7;
  }

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .head-actions {
      justify-content: flex-start;
    }

    .upload-row {
      flex-direction: column;
      align-items: flex-start;
    }
  }
</style>
