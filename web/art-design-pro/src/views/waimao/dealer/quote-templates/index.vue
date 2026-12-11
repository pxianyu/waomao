<template>
  <ElCard v-loading="loading" class="m-4">
    <template #header>
      <div class="flex items-center justify-between gap-3">
        <h1 class="text-lg font-semibold">报价单模板</h1>
        <ElButton v-if="hasAuth('update')" type="primary" :disabled="!standard" @click="edit()">
          新建模板
        </ElButton>
      </div>
    </template>
    <p class="mb-4 text-sm text-[var(--el-text-color-secondary)]">
      新报价默认使用已设为默认的模板。报价保存时保留所选版式和邮件文案。
    </p>
    <div class="mb-4 flex flex-wrap items-center gap-2">
      <ElInput
        v-model="keyword"
        aria-label="模板名称"
        placeholder="搜索模板名称"
        class="!w-64"
        clearable
        @clear="search"
        @keyup.enter="search"
      />
      <ElButton @click="search">查询</ElButton>
    </div>
    <ElTable :data="records" row-key="id" empty-text="暂无符合条件的模板">
      <ElTableColumn label="模板名称" min-width="180">
        <template #default="{ row }">
          <span class="font-medium">{{ row.name }}</span>
          <ElTag v-if="row.is_default" class="ml-2" size="small">默认</ElTag>
        </template>
      </ElTableColumn>
      <ElTableColumn label="企业抬头 / 单据标题" min-width="200">
        <template #default="{ row }">
          <div>{{ row.company }}</div>
          <div class="text-sm text-[var(--el-text-color-secondary)]">{{ row.title }}</div>
        </template>
      </ElTableColumn>
      <ElTableColumn label="邮件附件" min-width="125">
        <template #default="{ row }">
          {{ [row.pdf && 'PDF', row.xlsx && 'Excel'].filter(Boolean).join(' + ') }}
        </template>
      </ElTableColumn>
      <ElTableColumn label="状态" width="90">
        <template #default="{ row }">
          <ElTag :type="row.enabled ? 'success' : 'info'" size="small">
            {{ row.enabled ? '启用' : '停用' }}
          </ElTag>
        </template>
      </ElTableColumn>
      <ElTableColumn label="操作" min-width="240">
        <template #default="{ row }">
          <ElButton link type="primary" @click="edit(row, hasAuth('update') ? 'edit' : 'view')">
            {{ hasAuth('update') ? '编辑' : '查看' }}
          </ElButton>
          <template v-if="hasAuth('update')">
            <ElButton link @click="edit(row, 'copy')">复制</ElButton>
            <ElButton v-if="row.enabled && !row.is_default" link @click="change(row, 'default')">
              设为默认
            </ElButton>
            <ElButton v-if="row.id" link type="danger" @click="change(row, 'delete')"
              >删除</ElButton
            >
          </template>
        </template>
      </ElTableColumn>
    </ElTable>
    <ElPagination
      v-model:current-page="page"
      v-model:page-size="limit"
      class="mt-4 justify-end"
      :page-sizes="[10, 20, 50]"
      :total="total"
      layout="total, sizes, prev, pager, next"
      @current-change="load"
      @size-change="search"
    />
    <ElDialog
      v-model="editing"
      :title="dialogTitle"
      width="min(680px, 96vw)"
      align-center
      destroy-on-close
    >
      <ElForm
        v-if="form"
        :model="form"
        :disabled="readOnly || saving"
        label-position="top"
        class="max-h-[65dvh] overflow-y-auto pr-2"
      >
        <ElFormItem label="模板名称" required>
          <ElInput v-model="form.name" maxlength="60" :disabled="editingStandard" />
        </ElFormItem>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <ElFormItem label="企业抬头" required>
            <ElInput v-model="form.company" maxlength="80" />
          </ElFormItem>
          <ElFormItem label="报价单标题" required>
            <ElInput v-model="form.title" maxlength="40" />
          </ElFormItem>
        </div>
        <ElFormItem label="邮件主题" required>
          <ElInput v-model="form.subject" maxlength="180" />
        </ElFormItem>
        <ElFormItem label="邮件正文" required>
          <ElInput v-model="form.body" type="textarea" :rows="7" maxlength="12000" />
          <p class="mt-1 text-sm text-[var(--el-text-color-secondary)]">
            可用变量 {{ variables }}
          </p>
        </ElFormItem>
        <div class="flex flex-wrap justify-between gap-x-6">
          <ElFormItem label="邮件附件" required>
            <ElCheckbox v-model="form.pdf">PDF 报价单</ElCheckbox>
            <ElCheckbox v-model="form.xlsx">Excel 报价单</ElCheckbox>
          </ElFormItem>
          <ElFormItem label="状态">
            <ElSwitch
              v-model="form.enabled"
              active-text="启用"
              inactive-text="停用"
              :disabled="editingStandard"
            />
          </ElFormItem>
        </div>
      </ElForm>
      <template #footer>
        <ElButton @click="editing = false">{{ readOnly ? '关闭' : '取消' }}</ElButton>
        <ElButton v-if="!readOnly" type="primary" :loading="saving" @click="save"
          >保存模板</ElButton
        >
      </template>
    </ElDialog>
  </ElCard>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    changeDealerQuoteTemplate,
    fetchDealerQuoteTemplates,
    saveDealerQuoteTemplate,
    type DealerQuoteTemplate
  } from '@/api/waimao/dealer-quotation'

  defineOptions({ name: 'DmsQuoteTemplates' })
  const { hasAuth } = useAuth()
  const standard = ref<DealerQuoteTemplate>()
  const records = ref<DealerQuoteTemplate[]>([])
  const total = ref(0)
  const page = ref(1)
  const limit = ref(10)
  const keyword = ref('')
  const filter = ref('')
  const loading = ref(false)
  const saving = ref(false)
  const editing = ref(false)
  const editingStandard = ref(false)
  const readOnly = ref(false)
  const dialogTitle = ref('')
  const form = ref<DealerQuoteTemplate>()
  const variables =
    '{{company}}、{{customer}}、{{contact}}、{{quote_no}}、{{total}}、{{valid}}、{{seller}}'

  /** 查询列表，保留当前已应用的搜索词。 */
  async function load() {
    loading.value = true
    try {
      const result = await fetchDealerQuoteTemplates({
        page: page.value,
        limit: limit.value,
        keyword: filter.value
      })
      standard.value = result.standard
      records.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  /** 搜索或改变页长后从第一页读取。 */
  function search() {
    filter.value = keyword.value.trim()
    page.value = 1
    return load()
  }

  /** 新建沿用标准文案，复制创建新记录。 */
  function edit(row = standard.value, mode: 'new' | 'edit' | 'copy' | 'view' = 'new') {
    if (!row) return
    readOnly.value = mode === 'view'
    editingStandard.value = mode === 'edit' && row.id === 0
    dialogTitle.value = {
      new: '新建报价模板',
      edit: '编辑报价模板',
      copy: '复制报价模板',
      view: '查看报价模板'
    }[mode]
    form.value = { ...row }
    if (mode === 'new' || mode === 'copy') {
      form.value.id = 0
      form.value.name = mode === 'copy' ? row.name.slice(0, 56) + '（副本）' : ''
    }
    editing.value = true
  }

  /** 保存后重新读取实际生效的模板状态。 */
  async function save() {
    if (!form.value || saving.value) return
    saving.value = true
    try {
      await saveDealerQuoteTemplate({ ...form.value, standard: editingStandard.value })
      editing.value = false
      ElMessage.success('报价模板已保存')
      if (form.value.id) await load()
      else await search()
    } finally {
      saving.value = false
    }
  }

  /** 删除模板前明确告知已保存报价的版式仍可使用。 */
  async function change(row: DealerQuoteTemplate, action: 'default' | 'delete') {
    if (action === 'delete')
      await ElMessageBox.confirm(`删除「${row.name}」？已保存报价可继续使用原版式。`, '删除模板', {
        type: 'warning'
      })
    await changeDealerQuoteTemplate(row.id, action)
    if (action === 'delete' && page.value > 1 && records.value.length === 1) page.value--
    await load()
  }

  onMounted(load)
</script>
