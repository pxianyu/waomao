<template>
  <section class="follow-record-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ meta?.title || '订单跟踪记录' }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem :label="meta?.orderLabel || '订单编号'">
          <ElInput
            v-model="filters.order_no"
            clearable
            :placeholder="`输入${meta?.orderLabel || '订单编号'}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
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
        <ElTableColumn prop="order_no" :label="meta?.orderLabel || '订单编号'" min-width="150" />
        <ElTableColumn prop="follow_at" label="实际跟踪日期" min-width="170" />
        <ElTableColumn prop="content" label="跟踪详情" min-width="280" show-overflow-tooltip />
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
        <ElFormItem :label="meta?.orderLabel || '订单编号'">
          <ElInput :model-value="activeRecord?.order_no || ''" disabled />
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
            :rows="6"
            maxlength="4000"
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
  import { Delete, Edit, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    OrderFollowRecord,
    OrderFollowRecordDomain,
    OrderFollowRecordMeta,
    OrderFollowRecordPayload,
    fetchDeleteOrderFollowRecords,
    fetchOrderFollowRecordDetail,
    fetchOrderFollowRecordMeta,
    fetchOrderFollowRecords,
    fetchUpdateOrderFollowRecord
  } from '@/api/waimao/order-follow-record'
  import { useAuth } from '@/hooks/core/useAuth'

  const props = defineProps<{ domain: OrderFollowRecordDomain }>()
  const { hasAuth } = useAuth()
  const meta = ref<OrderFollowRecordMeta | null>(null)
  const rows = ref<OrderFollowRecord[]>([])
  const selectedRows = ref<OrderFollowRecord[]>([])
  const activeRecord = ref<OrderFollowRecord | null>(null)
  const total = ref(0)
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive({ order_no: '' })
  const form = reactive<OrderFollowRecordPayload>({ id: 0, follow_at: '', content: '' })
  const loading = ref(false)
  const detailLoading = ref(false)
  const dialogVisible = ref(false)
  const saving = ref(false)

  const loadRows = async () => {
    loading.value = true
    try {
      const result = await fetchOrderFollowRecords(props.domain, {
        ...filters,
        page: page.page,
        limit: page.limit
      })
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
    filters.order_no = ''
    reload()
  }

  const openEdit = async (row: OrderFollowRecord) => {
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchOrderFollowRecordDetail(props.domain, row.id)
      activeRecord.value = result.detail
      form.id = result.detail.id
      form.follow_at = result.detail.follow_at.slice(0, 10)
      form.content = result.detail.content
    } finally {
      detailLoading.value = false
    }
  }

  const saveRecord = async () => {
    if (!form.follow_at || !form.content.trim()) {
      ElMessage.warning('请完整填写实际跟踪日期和跟踪详情')
      return
    }
    saving.value = true
    try {
      await fetchUpdateOrderFollowRecord(props.domain, { ...form, content: form.content.trim() })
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
    await fetchDeleteOrderFollowRecords(props.domain, ids)
    ElMessage.success('跟踪记录已删除')
    await loadRows()
  }

  onMounted(async () => {
    const [metaResult] = await Promise.all([fetchOrderFollowRecordMeta(props.domain), loadRows()])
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
  .table-footer {
    display: flex;
    align-items: center;
  }

  .page-head {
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

  .filters {
    margin-bottom: 8px;
  }

  .filters :deep(.el-input) {
    width: 220px;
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

    .table-footer {
      align-items: flex-start;
      flex-direction: column;
    }
  }
</style>
