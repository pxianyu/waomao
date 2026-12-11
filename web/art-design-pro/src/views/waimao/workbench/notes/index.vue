<template>
  <section class="notes-page">
    <div class="page-head">
      <div>
        <h1>常用笔记</h1>
        <p>{{ total }} 个结果</p>
      </div>
      <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openCreateDialog">
        新建笔记
      </ElButton>
    </div>

    <div v-loading="loading" class="notes-list">
      <WaimaoPageState
        v-if="!loading && rows.length === 0"
        :type="pageError ? 'error' : 'empty'"
        :description="pageError"
        @retry="loadRows"
      />
      <article v-for="note in rows" :key="note.id" class="note-card">
        <header class="note-head">
          <div class="note-title">
            <ElIcon :title="note.is_public">
              <Unlock v-if="note.is_public === '公开'" />
              <Lock v-else />
            </ElIcon>
            <strong>{{ note.title }}</strong>
          </div>
          <div class="note-meta">
            <span>{{ formatDateTime(note.create_time) }} 来自:{{ note.create_user || '-' }}</span>
            <ElButton
              v-if="hasAuth('delete') && note.can_delete"
              link
              type="danger"
              :icon="Delete"
              title="删除"
              aria-label="删除"
              @click="deleteNote(note.id)"
            />
          </div>
        </header>
        <button
          type="button"
          class="note-content"
          aria-label="查看便签"
          @click="openViewDialog(note)"
        >
          {{ plainText(note.content) }}
        </button>
      </article>
    </div>

    <div v-if="total > page.limit" class="pager">
      <ElPagination
        v-model:current-page="page.page"
        background
        layout="prev, pager, next, total"
        :page-size="page.limit"
        :total="total"
        @current-change="loadRows"
      />
    </div>

    <WaimaoFormDialog
      v-model="createDialogVisible"
      title="新建笔记"
      width="760px"
      :saving="saving"
      confirm-text="立即提交"
      @confirm="saveNote"
    >
      <ElForm label-width="84px" :model="form">
        <ElFormItem label="标题" required>
          <ElInput v-model="form.title" maxlength="180" placeholder="请输入标题" />
        </ElFormItem>
        <ElFormItem label="可见性" required>
          <ElSegmented v-model="form.pinned" :options="visibilityOptions" />
        </ElFormItem>
        <ElFormItem label="笔记内容" required>
          <ArtWangEditor v-model="form.content" height="280px" placeholder="请填写笔记内容" />
        </ElFormItem>
      </ElForm>
    </WaimaoFormDialog>

    <ElDialog v-model="viewDialogVisible" title="查看笔记" width="760px">
      <iframe
        v-if="selectedNote"
        class="note-view"
        sandbox=""
        :srcdoc="viewDocument"
        title="笔记内容"
      />
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Lock, Plus, Unlock } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    WorkbenchNote,
    fetchDeleteWorkbenchNote,
    fetchSaveWorkbenchNote,
    fetchWorkbenchNotes
  } from '@/api/waimao/workbench'
  import WaimaoFormDialog from '@/components/waimao/WaimaoFormDialog.vue'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'

  defineOptions({ name: 'WaimaoWorkbenchNotes' })

  const { hasAuth } = useAuth()

  const page = reactive({ page: 1, limit: 50 })
  const rows = ref<WorkbenchNote[]>([])
  const total = ref(0)
  const loading = ref(false)
  const pageError = ref('')
  const saving = ref(false)
  const createDialogVisible = ref(false)
  const viewDialogVisible = ref(false)
  const selectedNote = ref<WorkbenchNote>()
  const form = reactive({ title: '', content: '', pinned: 1 })
  const visibilityOptions = [
    { label: '公开', value: 1 },
    { label: '仅自己可见', value: 0 }
  ]

  const escapeHtml = (value: string) =>
    value
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;')

  const viewDocument = computed(() => {
    const content = selectedNote.value?.content || ''
    const body = /<\/?[a-z][\s\S]*>/i.test(content)
      ? content
      : `<div class="plain">${escapeHtml(content)}</div>`
    return `<!doctype html><html><head><meta charset="UTF-8"><style>body{margin:0;padding:4px 8px;color:#303133;font:14px/1.7 Arial,sans-serif;overflow-wrap:anywhere}.plain{white-space:pre-wrap}img{max-width:100%;height:auto}p{margin:0 0 10px}</style></head><body>${body}</body></html>`
  })

  const plainText = (content: string) => {
    const element = document.createElement('div')
    element.innerHTML = content
    return (element.textContent || '').trim()
  }

  const formatDateTime = (value: string) => value.replaceAll('-', '/').slice(0, 19)

  const loadRows = async () => {
    loading.value = true
    pageError.value = ''
    try {
      const result = await fetchWorkbenchNotes(page)
      rows.value = result.records
      total.value = result.total
    } catch (error) {
      pageError.value = error instanceof Error ? error.message : '笔记加载失败'
      rows.value = []
      total.value = 0
    } finally {
      loading.value = false
    }
  }

  const openCreateDialog = () => {
    form.title = ''
    form.content = ''
    form.pinned = 1
    createDialogVisible.value = true
  }

  const openViewDialog = (note: WorkbenchNote) => {
    selectedNote.value = note
    viewDialogVisible.value = true
  }

  const saveNote = async () => {
    if (!hasAuth('create')) {
      ElMessage.warning('当前账号没有新增权限')
      return
    }
    if (!form.title.trim() || !plainText(form.content)) {
      ElMessage.warning('请填写标题和笔记内容')
      return
    }
    if (saving.value) return
    saving.value = true
    try {
      await fetchSaveWorkbenchNote(form)
      ElMessage.success('笔记已保存')
      createDialogVisible.value = false
      await loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteNote = async (id: number) => {
    if (!hasAuth('delete')) return
    try {
      await ElMessageBox.confirm('真的删除这条笔记吗？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteWorkbenchNote(String(id))
    ElMessage.success('笔记已删除')
    await loadRows()
  }

  onMounted(loadRows)
</script>

<style lang="scss" scoped>
  .notes-page {
    padding: 18px;
  }

  .page-head,
  .note-head,
  .note-title,
  .note-meta {
    display: flex;
    gap: 10px;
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
    letter-spacing: 0;
  }

  .page-head p {
    margin: 5px 0 0;
    color: var(--art-gray-500);
    font-size: 13px;
  }

  .notes-list {
    min-height: 180px;
  }

  .note-card {
    margin-bottom: 14px;
    overflow: hidden;
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
    background: var(--art-main-bg-color);
  }

  .note-head {
    justify-content: space-between;
    min-height: 42px;
    padding: 6px 12px;
    border-bottom: 1px solid var(--art-border-color);
    color: var(--el-color-primary-dark-2);
    font-size: 13px;
  }

  .note-title {
    min-width: 0;
  }

  .note-title strong {
    overflow: hidden;
    letter-spacing: 0;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .note-meta {
    flex: none;
    color: var(--art-gray-500);
    font-size: 12px;
  }

  .note-content {
    display: block;
    width: 100%;
    min-height: 56px;
    padding: 12px;
    overflow: hidden;
    border: 0;
    background: transparent;
    color: var(--art-text-gray-800);
    font-size: 13px;
    letter-spacing: 0;
    line-height: 1.6;
    text-align: left;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: pointer;
  }

  .note-content:hover,
  .note-content:focus-visible {
    background: var(--art-bg-color);
    outline: none;
  }

  .note-view {
    width: 100%;
    min-height: 440px;
    border: 0;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (max-width: 768px) {
    .page-head,
    .note-head {
      align-items: flex-start;
      flex-direction: column;
    }

    .note-meta {
      width: 100%;
      justify-content: space-between;
    }
  }
</style>
