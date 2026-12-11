<template>
  <section class="waimao-export-task-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>导出任务</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <ElButton :icon="Refresh" :loading="loading" @click="loadRows">刷新</ElButton>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem label="数据集">
          <ElSelect v-model="filters.dataset" clearable filterable placeholder="选择数据集">
            <ElOption
              v-for="item in datasetOptions"
              :key="item.value"
              :label="item.label"
              :value="item.value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="状态">
          <ElSelect v-model="filters.status" clearable placeholder="选择状态">
            <ElOption
              v-for="item in statusOptions"
              :key="item.value"
              :label="item.label"
              :value="item.value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable v-loading="loading" :data="rows" row-key="id" height="590">
        <template #empty>
          <WaimaoPageState
            :type="errorMessage ? 'error' : 'empty'"
            :description="errorMessage"
            @retry="loadRows"
          />
        </template>
        <ElTableColumn prop="id" label="任务ID" width="90" />
        <ElTableColumn prop="dataset" label="数据集" min-width="150">
          <template #default="{ row }">{{ datasetText(row.dataset) }}</template>
        </ElTableColumn>
        <ElTableColumn prop="status" label="状态" width="110">
          <template #default="{ row }">
            <ElTag :type="statusTagType(row.status)">
              {{ statusText(row.status) }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="row_count" label="行数" width="90" />
        <ElTableColumn prop="file_name" label="文件名" min-width="220" show-overflow-tooltip />
        <ElTableColumn prop="user_name" label="创建人" width="130" show-overflow-tooltip>
          <template #default="{ row }">{{ row.user_name || '-' }}</template>
        </ElTableColumn>
        <ElTableColumn
          prop="error_message"
          label="失败原因"
          min-width="220"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_at" label="创建时间" width="170" />
        <ElTableColumn prop="finished_at" label="完成时间" width="170" />
        <ElTableColumn label="操作" width="160" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.status === 'SUCCESS' && hasAuth('download')"
              link
              type="primary"
              :loading="downloadLoadingId === row.id"
              @click="downloadRow(row)"
            >
              下载
            </ElButton>
            <ElButton
              v-if="row.status === 'FAILED' && hasAuth('export')"
              link
              type="primary"
              :loading="retryLoadingId === row.id"
              @click="retryRow(row)"
            >
              重试
            </ElButton>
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
  import { Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    downloadExportTask,
    fetchExportTasks,
    retryExportTask,
    type ExportTaskItem
  } from '@/api/waimao/export-task'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useWaimaoPage } from '@/hooks/waimao/useWaimaoPage'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoExportTaskCenter' })

  const { hasAuth } = useAuth()
  const filters = reactive<Record<string, string>>({
    dataset: '',
    status: ''
  })
  const retryLoadingId = ref(0)
  const downloadLoadingId = ref(0)

  const statusOptions = [
    { label: '等待中', value: 'PENDING' },
    { label: '执行中', value: 'RUNNING' },
    { label: '已完成', value: 'SUCCESS' },
    { label: '失败', value: 'FAILED' }
  ]

  const datasetOptions = [
    { label: '采购明细统计', value: 'purchase_stats' },
    { label: '报价单', value: 'quotation' },
    { label: '报价明细统计', value: 'quotation_stats' },
    { label: '销售订单', value: 'sales' },
    { label: '销售明细统计', value: 'sales_stats' },
    { label: '出运明细统计', value: 'shipping_stats' },
    { label: '员工业绩统计', value: 'employee_stats' }
  ]

  const { page, rows, total, loading, errorMessage, loadRows, reload, reset } = useWaimaoPage<
    ExportTaskItem,
    Record<string, string>
  >({
    filters,
    fetcher: fetchExportTasks,
    resetFilters: () => {
      filters.dataset = ''
      filters.status = ''
    }
  })

  const datasetText = (dataset?: string) => {
    return datasetOptions.find((item) => item.value === dataset)?.label || dataset || '-'
  }

  const statusText = (status?: string) => {
    return statusOptions.find((item) => item.value === status)?.label || status || '-'
  }

  const statusTagType = (status?: string) => {
    if (status === 'SUCCESS') return 'success'
    if (status === 'FAILED') return 'danger'
    if (status === 'RUNNING') return 'warning'
    return 'info'
  }

  const retryRow = async (row: ExportTaskItem) => {
    retryLoadingId.value = row.id
    try {
      await retryExportTask(row.id)
      ElMessage.success('导出任务已重新提交')
      await loadRows()
    } finally {
      retryLoadingId.value = 0
    }
  }

  const downloadRow = async (row: ExportTaskItem) => {
    downloadLoadingId.value = row.id
    try {
      const result = await downloadExportTask(row.id)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导出文件已生成')
    } finally {
      downloadLoadingId.value = 0
    }
  }

  onMounted(loadRows)
</script>

<style lang="scss" scoped>
  .waimao-export-task-page {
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

  .page-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .filters {
    margin-bottom: 14px;

    :deep(.el-select) {
      width: 190px;
    }
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .filters {
      :deep(.el-form-item),
      :deep(.el-select) {
        width: 100%;
      }
    }
  }
</style>
