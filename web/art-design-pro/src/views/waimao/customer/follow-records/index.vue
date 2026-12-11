<template>
  <section class="follow-record-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ meta?.title || '客户跟踪记录' }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton :icon="Download" :loading="exportingAll" :disabled="!meta" @click="exportAll">
            全部导出
          </ElButton>
          <ElButton
            :icon="Download"
            :loading="exportingSelected"
            :disabled="selectedRows.length === 0"
            @click="exportSelected"
          >
            选中导出
          </ElButton>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem label="客户编号">
          <ElInput
            v-model="filters.customer_no"
            clearable
            placeholder="输入客户编号"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem label="客户名称">
          <ElInput
            v-model="filters.customer_name"
            clearable
            placeholder="输入客户名称"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem label="跟踪方式">
          <ElSelect
            v-model="filters.follow_method_code"
            clearable
            filterable
            placeholder="选择跟踪方式"
          >
            <ElOption
              v-for="option in meta?.followMethodOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" :disabled="!meta" @click="reload">
            查询
          </ElButton>
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        @selection-change="selectedRows = $event"
      >
        <ElTableColumn type="selection" width="46" />
        <ElTableColumn prop="customer_no" label="客户编号" min-width="130" />
        <ElTableColumn
          prop="customer_name"
          label="客户名称"
          min-width="190"
          show-overflow-tooltip
        />
        <ElTableColumn prop="follow_method_name" label="跟踪方式" min-width="120" />
        <ElTableColumn prop="follow_at" label="实际跟踪日期" min-width="170" />
        <ElTableColumn prop="content" label="跟踪详情" min-width="260" show-overflow-tooltip />
        <ElTableColumn prop="created_by_name" label="创建人" min-width="110" />
        <ElTableColumn prop="created_at" label="创建时间" min-width="170" />
        <ElTableColumn prop="updated_by_name" label="更新人" min-width="110" />
        <ElTableColumn prop="updated_at" label="更新时间" min-width="170" />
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
              @click="openEdit(row)"
            >
              编辑
            </ElButton>
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              @click="deleteRows([row.id])"
            >
              删除
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="table-footer">
        <ElButton
          v-if="hasAuth('delete')"
          type="danger"
          plain
          :icon="Delete"
          :disabled="selectedRows.length === 0"
          @click="deleteRows(selectedRows.map((row) => row.id))"
        >
          删除选中
        </ElButton>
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

    <ElDialog v-model="dialogVisible" title="编辑跟踪记录" width="620px">
      <ElForm v-loading="detailLoading" :model="form" label-width="112px">
        <ElFormItem label="客户">
          <ElInput
            :model-value="`${activeRecord?.customer_no || ''} ${activeRecord?.customer_name || ''}`"
            disabled
          />
        </ElFormItem>
        <ElFormItem label="跟踪方式" required>
          <ElSelect v-model="form.follow_method_code" filterable>
            <ElOption
              v-for="option in meta?.followMethodOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="实际跟踪日期" required>
          <ElDatePicker
            v-model="form.follow_at"
            type="date"
            value-format="YYYY-MM-DD"
            placeholder="选择日期"
          />
        </ElFormItem>
        <ElFormItem label="跟踪详情" required>
          <ElInput
            v-model="form.content"
            type="textarea"
            :rows="5"
            maxlength="2000"
            show-word-limit
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="saveRecord">保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Download, Edit, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'
  import {
    CustomerFollowRecord,
    CustomerFollowRecordMeta,
    CustomerFollowRecordPayload,
    downloadAllCustomerFollowRecords,
    downloadSelectedCustomerFollowRecords,
    fetchCustomerFollowRecordDetail,
    fetchCustomerFollowRecordMeta,
    fetchCustomerFollowRecords,
    fetchDeleteCustomerFollowRecords,
    fetchUpdateCustomerFollowRecord
  } from '@/api/waimao/customer-follow-record'

  defineOptions({ name: 'WaimaoCustomerFollowRecords' })

  const { hasAuth } = useAuth()
  const meta = ref<CustomerFollowRecordMeta | null>(null)
  const rows = ref<CustomerFollowRecord[]>([])
  const selectedRows = ref<CustomerFollowRecord[]>([])
  const activeRecord = ref<CustomerFollowRecord | null>(null)
  const total = ref(0)
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive({
    customer_no: '',
    customer_name: '',
    follow_method_code: ''
  })
  const form = reactive<CustomerFollowRecordPayload>({
    id: 0,
    follow_method_code: '',
    follow_at: '',
    content: ''
  })
  const loading = ref(false)
  const detailLoading = ref(false)
  const dialogVisible = ref(false)
  const saving = ref(false)
  const exportingAll = ref(false)
  const exportingSelected = ref(false)

  const queryParams = () => ({ ...filters, page: page.page, limit: page.limit })

  const loadRows = async () => {
    loading.value = true
    try {
      const result = await fetchCustomerFollowRecords(queryParams())
      rows.value = result.records
      total.value = result.total
      selectedRows.value = []
    } finally {
      loading.value = false
    }
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    filters.customer_no = ''
    filters.customer_name = ''
    filters.follow_method_code = ''
    reload()
  }

  const openEdit = async (row: CustomerFollowRecord) => {
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchCustomerFollowRecordDetail(row.id)
      activeRecord.value = result.detail
      form.id = result.detail.id
      form.follow_method_code = result.detail.follow_method_code
      form.follow_at = result.detail.follow_at.slice(0, 10)
      form.content = result.detail.content
    } finally {
      detailLoading.value = false
    }
  }

  const saveRecord = async () => {
    if (!form.follow_method_code || !form.follow_at || !form.content.trim()) {
      ElMessage.warning('请完整填写跟踪方式、实际跟踪日期和跟踪详情')
      return
    }
    saving.value = true
    try {
      await fetchUpdateCustomerFollowRecord({ ...form, content: form.content.trim() })
      ElMessage.success('跟踪记录已保存')
      dialogVisible.value = false
      await loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRows = async (ids: number[]) => {
    await ElMessageBox.confirm(`确定删除选中的 ${ids.length} 条跟踪记录吗？`, '删除确认', {
      type: 'warning'
    })
    await fetchDeleteCustomerFollowRecords(ids)
    ElMessage.success('跟踪记录已删除')
    await loadRows()
  }

  const exportAll = async () => {
    exportingAll.value = true
    try {
      const result = await downloadAllCustomerFollowRecords(queryParams())
      saveBlobFile(result.blob, result.filename)
    } finally {
      exportingAll.value = false
    }
  }

  const exportSelected = async () => {
    exportingSelected.value = true
    try {
      const result = await downloadSelectedCustomerFollowRecords(
        selectedRows.value.map((row) => row.id)
      )
      saveBlobFile(result.blob, result.filename)
    } finally {
      exportingSelected.value = false
    }
  }

  onMounted(async () => {
    const [metaResult] = await Promise.all([fetchCustomerFollowRecordMeta(), loadRows()])
    meta.value = metaResult
  })
</script>

<style scoped lang="scss">
  .follow-record-page {
    padding: 20px;
  }

  .page-panel {
    min-width: 0;
    padding: 20px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
  }

  .page-head,
  .head-actions,
  .table-footer {
    display: flex;
    align-items: center;
  }

  .page-head {
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 18px;
  }

  .page-head h1 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
  }

  .page-head p {
    margin: 6px 0 0;
    color: var(--art-gray-600);
  }

  .head-actions {
    flex-wrap: wrap;
    gap: 8px;
  }

  .filters {
    margin-bottom: 8px;
  }

  .filters :deep(.el-input),
  .filters :deep(.el-select) {
    width: 190px;
  }

  .table-footer {
    justify-content: space-between;
    gap: 16px;
    margin-top: 18px;
  }

  @media (max-width: 900px) {
    .follow-record-page {
      padding: 12px;
    }

    .page-head,
    .table-footer {
      align-items: flex-start;
      flex-direction: column;
    }
  }
</style>
