<template>
  <section class="waimao-list-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>工作任务管理</h1>
          <p>{{ total }} 个结果</p>
        </div>
        <div class="page-actions">
          <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openTask()">
            添加
          </ElButton>
          <ElButton
            v-if="hasAuth('delete')"
            type="danger"
            :icon="Delete"
            :disabled="selectedIds.length === 0"
            @click="deleteSelectedTasks"
          >
            删除
          </ElButton>
          <ElButton
            v-if="hasAuth('update')"
            :icon="UserFilled"
            :disabled="selectedIds.length !== 1"
            @click="openAssignDialog"
          >
            分配任务
          </ElButton>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem label="任务内容">
          <ElInput
            v-model="filters.rwnr"
            clearable
            placeholder="输入任务内容"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem label="所属人员">
          <ElSelect
            v-model="filters.assign_user_id"
            clearable
            filterable
            placeholder="全部"
            style="width: 180px"
          >
            <ElOption
              v-for="user in userOptions"
              :key="user.id"
              :label="user.name"
              :value="user.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="是否完成">
          <ElSelect v-model="filters.sfwc" clearable placeholder="全部" style="width: 140px">
            <ElOption label="未完成（含进行中）" value="open" /><ElOption label="是" value="done" />
            <ElOption label="进行中" value="doing" />
            <ElOption label="否" value="todo" />
          </ElSelect>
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
        @selection-change="handleSelectionChange"
        @sort-change="handleSortChange"
      >
        <template #empty>
          <WaimaoPageState
            :type="pageError ? 'error' : 'empty'"
            :description="pageError"
            @retry="loadRows"
          />
        </template>
        <ElTableColumn type="index" label="No." width="70" :index="rowIndex" />
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn prop="riqi" label="要求完成日期" width="150" sortable="custom">
          <template #default="{ row }">
            <WaimaoDateText :value="row.riqi" />
          </template>
        </ElTableColumn>
        <ElTableColumn
          prop="rwnr"
          label="任务内容"
          min-width="300"
          show-overflow-tooltip
          sortable="custom"
        />
        <ElTableColumn prop="sfwc" label="是否完成" width="120" sortable="custom">
          <template #default="{ row }">
            <WaimaoStatusTag :value="row.sfwc_text" />
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="hasAuth('update')" label="操作" width="90">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Edit" @click="openTask(row)">跟进</ElButton>
          </template>
        </ElTableColumn>
        <ElTableColumn
          prop="user_id"
          label="所属人"
          width="140"
          show-overflow-tooltip
          sortable="custom"
        />
        <ElTableColumn
          prop="create_user"
          label="创建人"
          width="140"
          show-overflow-tooltip
          sortable="custom"
        />
        <ElTableColumn prop="create_time" label="创建时间" width="180" sortable="custom">
          <template #default="{ row }">
            <WaimaoDateText :value="row.create_time" mode="datetime" />
          </template>
        </ElTableColumn>
        <ElTableColumn
          prop="update_user"
          label="更新人"
          width="140"
          show-overflow-tooltip
          sortable="custom"
        />
        <ElTableColumn prop="update_time" label="更新时间" width="180" sortable="custom">
          <template #default="{ row }">
            <WaimaoDateText :value="row.update_time" mode="datetime" />
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="pager">
        <ElPagination
          v-model:current-page="page.page"
          v-model:page-size="page.limit"
          background
          layout="sizes, prev, pager, next, total"
          :page-sizes="[10, 20, 30, 50]"
          :total="total"
          @current-change="loadRows"
          @size-change="reload"
        />
      </div>
    </div>

    <WaimaoFormDialog
      v-model="dialogVisible"
      :title="form.id ? '跟进工作任务' : '添加工作任务'"
      width="560px"
      :saving="saving"
      :confirm-text="form.id ? '编辑保存' : '立即提交'"
      @confirm="saveTask"
    >
      <ElForm label-width="110px" :model="form">
        <ElFormItem label="要求完成日期" required>
          <ElDatePicker v-model="form.riqi" value-format="YYYY-MM-DD" type="date" />
        </ElFormItem>
        <ElFormItem v-if="form.id" label="是否完成" required>
          <ElSelect v-model="form.sfwc" style="width: 100%">
            <ElOption label="未完成（含进行中）" value="open" /><ElOption label="是" value="done" />
            <ElOption label="进行中" value="doing" />
            <ElOption label="否" value="todo" />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="任务内容" required>
          <ElInput v-model="form.rwnr" type="textarea" :rows="5" maxlength="2000" show-word-limit />
        </ElFormItem>
      </ElForm>
    </WaimaoFormDialog>

    <WaimaoFormDialog
      v-model="assignDialogVisible"
      title="分配任务"
      width="480px"
      :saving="assigning"
      confirm-text="确认分配"
      @confirm="assignTask"
    >
      <ElForm label-width="90px">
        <ElFormItem label="所属人员" required>
          <ElSelect v-model="assignUserId" filterable placeholder="请选择" style="width: 100%">
            <ElOption
              v-for="user in userOptions"
              :key="user.id"
              :label="user.assignment_label"
              :value="user.id"
            />
          </ElSelect>
        </ElFormItem>
      </ElForm>
    </WaimaoFormDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Edit, Plus, Refresh, Search, UserFilled } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    WorkbenchTask,
    WorkbenchTaskUserOption,
    fetchAssignWorkbenchTask,
    fetchDeleteWorkbenchTask,
    fetchSaveWorkbenchTask,
    fetchWorkbenchTaskMeta,
    fetchWorkbenchTasks
  } from '@/api/waimao/workbench'
  import WaimaoDateText from '@/components/waimao/WaimaoDateText.vue'
  import WaimaoFormDialog from '@/components/waimao/WaimaoFormDialog.vue'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import WaimaoStatusTag from '@/components/waimao/WaimaoStatusTag.vue'

  defineOptions({ name: 'WaimaoWorkbenchTasks' })

  const { hasAuth } = useAuth()

  const route = useRoute()
  const filters = reactive({ rwnr: '', assign_user_id: undefined as number | undefined, sfwc: '' })
  const page = reactive({ page: 1, limit: 10, sort_by: '', sort_order: 'desc' as 'asc' | 'desc' })
  const rows = ref<WorkbenchTask[]>([])
  const userOptions = ref<WorkbenchTaskUserOption[]>([])
  const selectedIds = ref<number[]>([])
  const total = ref(0)
  const loading = ref(false)
  const pageError = ref('')
  const saving = ref(false)
  const dialogVisible = ref(false)
  const assignDialogVisible = ref(false)
  const assigning = ref(false)
  const assignUserId = ref<number>()
  const form = reactive({ id: 0, riqi: '', rwnr: '', sfwc: 'doing' })

  const canSaveTask = computed(() => (form.id ? hasAuth('update') : hasAuth('create')))

  const statusValue = (row: WorkbenchTask) => {
    if (row.sfwc_text === '是') return 'done'
    if (row.sfwc_text === '否') return 'todo'
    return 'doing'
  }

  const loadMeta = async () => {
    const result = await fetchWorkbenchTaskMeta()
    userOptions.value = result.users
  }

  const loadRows = async () => {
    loading.value = true
    pageError.value = ''
    try {
      const result = await fetchWorkbenchTasks({
        ...page,
        rwnr: filters.rwnr,
        sfwc: filters.sfwc,
        ...(filters.assign_user_id ? { assign_user_id: filters.assign_user_id } : {})
      })
      rows.value = result.records
      total.value = result.total
      selectedIds.value = []
    } catch (error) {
      pageError.value = error instanceof Error ? error.message : '列表加载失败'
      rows.value = []
      total.value = 0
    } finally {
      loading.value = false
    }
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    filters.rwnr = ''
    filters.assign_user_id = undefined
    filters.sfwc = ''
    reload()
  }

  const rowIndex = (index: number) => (page.page - 1) * page.limit + index + 1

  const handleSelectionChange = (selection: WorkbenchTask[]) => {
    selectedIds.value = selection.map((row) => row.id)
  }

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    page.sort_by = order ? prop : ''
    page.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  const openTask = (row?: WorkbenchTask) => {
    form.id = row?.id ?? 0
    form.riqi = row?.riqi || new Date().toISOString().slice(0, 10)
    form.rwnr = row?.rwnr ?? ''
    form.sfwc = row ? statusValue(row) : 'doing'
    dialogVisible.value = true
  }

  const saveTask = async () => {
    if (!canSaveTask.value) {
      ElMessage.warning('当前账号没有保存权限')
      return
    }
    if (!form.riqi || !form.rwnr.trim()) {
      ElMessage.warning('请填写要求完成日期和任务内容')
      return
    }
    if (saving.value) return
    saving.value = true
    try {
      await fetchSaveWorkbenchTask(form)
      ElMessage.success('任务已保存')
      dialogVisible.value = false
      await loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteSelectedTasks = async () => {
    if (!hasAuth('delete') || selectedIds.value.length === 0) return
    try {
      await ElMessageBox.confirm('真的删除选中的工作任务吗？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteWorkbenchTask(selectedIds.value.join(','))
    ElMessage.success('任务已删除')
    await loadRows()
  }

  const openAssignDialog = () => {
    if (selectedIds.value.length !== 1) {
      ElMessage.warning('请选择一条工作任务')
      return
    }
    const selected = rows.value.find((row) => row.id === selectedIds.value[0])
    assignUserId.value = route.query.handover
      ? undefined
      : userOptions.value.find((user) => user.id === selected?.assign_user_id)?.id
    assignDialogVisible.value = true
  }

  const assignTask = async () => {
    if (selectedIds.value.length !== 1 || !assignUserId.value || assigning.value) {
      if (!assignUserId.value) ElMessage.warning('请选择所属人员')
      return
    }
    assigning.value = true
    try {
      await fetchAssignWorkbenchTask(selectedIds.value[0], assignUserId.value)
      ElMessage.success('任务已分配')
      assignDialogVisible.value = false
      await loadRows()
    } finally {
      assigning.value = false
    }
  }

  function applyHandover() {
    const id = Number(route.query.handover)
    filters.assign_user_id = Number.isSafeInteger(id) && id > 0 ? id : undefined
    filters.sfwc = filters.assign_user_id ? 'open' : ''
    filters.rwnr = ''
  }
  watch(
    () => route.query.handover,
    () => {
      if (route.name === 'DmsTasks') {
        applyHandover()
        reload()
      }
    }
  )
  onMounted(() => {
    applyHandover()
    loadMeta()
    loadRows()
  })
</script>

<style lang="scss" scoped>
  .waimao-list-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .page-head,
  .page-actions {
    display: flex;
    gap: 12px;
    align-items: center;
  }

  .page-head {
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

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .page-actions {
      flex-wrap: wrap;
    }
  }
</style>
