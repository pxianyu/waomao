<template>
  <section class="m-4">
    <ElCard v-loading="loading">
      <template #header>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h1 class="text-lg font-semibold">商品目录模板</h1>
          <ElButton v-if="hasAuth('create')" type="primary" @click="open()">新增模板</ElButton>
        </div>
      </template>
      <div class="mb-4 flex flex-wrap gap-2">
        <ElInput
          v-model="keyword"
          clearable
          class="!w-64"
          placeholder="搜索模板名称或企业抬头"
          aria-label="模板名称或企业抬头"
          @keyup.enter="search"
          @clear="search"
        />
        <ElButton type="primary" @click="search">查询</ElButton>
      </div>
      <ElTable :data="pageRows" row-key="id" empty-text="暂无符合条件的模板">
        <ElTableColumn label="模板名称" min-width="180">
          <template #default="{ row }"
            >{{ row.name }} <ElTag v-if="row.is_default" size="small">默认</ElTag></template
          >
        </ElTableColumn>
        <ElTableColumn prop="company" label="企业抬头" min-width="160" />
        <ElTableColumn label="版式" width="110">
          <template #default="{ row }">{{ layouts[row.layout as Layout] }}</template>
        </ElTableColumn>
        <ElTableColumn label="状态" width="95">
          <template #default="{ row }"
            ><ElTag :type="row.enabled ? 'success' : 'info'" size="small">{{
              row.enabled ? '启用' : '停用'
            }}</ElTag></template
          >
        </ElTableColumn>
        <ElTableColumn label="操作" width="218" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="open(row, true)">查看</ElButton>
            <ElButton v-if="!row.system && hasAuth('update')" link type="primary" @click="open(row)"
              >编辑</ElButton
            >
            <ElButton v-if="hasAuth('create')" link type="primary" @click="copy(row)"
              >复制</ElButton
            >
            <ElButton
              v-if="row.enabled && !row.is_default && hasAuth('update')"
              link
              type="primary"
              @click="setDefault(row)"
              >设为默认</ElButton
            >
            <ElButton
              v-if="!row.system && !row.is_default && hasAuth('delete')"
              link
              type="danger"
              @click="remove(row)"
              >删除</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="page"
        class="mt-4 justify-end"
        layout="total, prev, pager, next"
        :page-size="15"
        :total="rows.length"
      />
    </ElCard>

    <ElDialog
      v-model="visible"
      :title="readOnly ? '查看目录模板' : form.id ? '编辑目录模板' : '新增目录模板'"
      width="min(660px, 96vw)"
    >
      <ElForm label-position="top" :disabled="readOnly || saving" @submit.prevent="save">
        <div class="grid gap-x-4 sm:grid-cols-2">
          <ElFormItem label="模板名称" required
            ><ElInput v-model="form.name" maxlength="120"
          /></ElFormItem>
          <ElFormItem label="企业抬头" required
            ><ElInput v-model="form.company" maxlength="180"
          /></ElFormItem>
          <ElFormItem label="版式"
            ><ElSelect v-model="form.layout">
              <ElOption
                v-for="(label, layout) in layouts"
                :key="layout"
                :label="label"
                :value="layout"
              /> </ElSelect
          ></ElFormItem>
          <ElFormItem label="显示商品图片"><ElSwitch v-model="form.show_image" /></ElFormItem>
        </div>
        <ElFormItem label="邮件主题" required
          ><ElInput v-model="form.subject" maxlength="250"
        /></ElFormItem>
        <ElFormItem label="邮件正文" required
          ><ElInput v-model="form.body" type="textarea" :rows="5" maxlength="10000"
        /></ElFormItem>
        <p v-if="!readOnly" class="mb-3 text-sm text-[var(--el-text-color-secondary)]" v-pre
          >邮件变量 {{ company }}、{{ catalog }}、{{ valid }} 对应企业抬头、目录名称和有效期。</p
        >
        <ElFormItem label="启用"
          ><ElSwitch v-model="form.enabled" :disabled="form.is_default"
        /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton :disabled="saving" @click="visible = false">{{
          readOnly ? '关闭' : '取消'
        }}</ElButton>
        <ElButton
          v-if="!readOnly"
          type="primary"
          :loading="saving"
          :disabled="
            !form.name.trim() || !form.company.trim() || !form.subject.trim() || !form.body.trim()
          "
          @click="save"
          >保存模板</ElButton
        >
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import request from '@/utils/http'

  defineOptions({ name: 'WaimaoProductCatalogTemplates' })

  type Layout = 'CARD' | 'LIST' | 'ALBUM'
  interface CatalogTemplate {
    id: number
    name: string
    company: string
    layout: Layout
    show_image: boolean
    enabled: boolean
    subject: string
    body: string
    is_default: boolean
    system: boolean
  }

  const layouts: Record<Layout, string> = { CARD: '商品卡片', LIST: '商品列表', ALBUM: '产品图册' }
  const { hasAuth } = useAuth()
  const rows = ref<CatalogTemplate[]>([])
  const keyword = ref('')
  const page = ref(1)
  const pageRows = computed(() => rows.value.slice((page.value - 1) * 15, page.value * 15))
  const loading = ref(false)
  const visible = ref(false)
  const readOnly = ref(false)
  const saving = ref(false)
  const form = reactive<CatalogTemplate>({
    id: 0,
    name: '',
    company: '',
    layout: 'CARD',
    show_image: true,
    enabled: true,
    subject: '{{company}} · {{catalog}}',
    body: '您好，附件为{{catalog}}，请查收。',
    is_default: false,
    system: false
  })

  /** 从第一页读取当前商户的目录模板。 */
  async function search() {
    loading.value = true
    page.value = 1
    try {
      rows.value = (
        await request.get<{ items: CatalogTemplate[] }>({
          url: '/api/product/catalog-templates',
          params: { keyword: keyword.value.trim() }
        })
      ).items
    } finally {
      loading.value = false
    }
  }

  /** 将选中模板带入查看、编辑或新建表单。 */
  function open(row?: CatalogTemplate, readonly = false) {
    const standard = rows.value.find((item) => item.id === 0)
    Object.assign(
      form,
      row ?? {
        id: 0,
        name: '',
        company: standard?.company ?? '',
        layout: 'CARD',
        show_image: true,
        enabled: true,
        subject: '{{company}} · {{catalog}}',
        body: '您好，附件为{{catalog}}，请查收。',
        is_default: false,
        system: false
      }
    )
    readOnly.value = readonly
    visible.value = true
  }

  /** 从现有版式复制一个待保存的自定义模板。 */
  function copy(row: CatalogTemplate) {
    open({ ...row, id: 0, name: `${row.name} 副本`, is_default: false, system: false })
  }

  /** 保存可选模板并回读列表。 */
  async function save() {
    if (readOnly.value || saving.value) return
    saving.value = true
    try {
      await request.post({
        url: '/api/product/catalog-templates/save',
        headers: { 'Content-Type': 'application/json' },
        data: {
          id: form.id,
          name: form.name.trim(),
          company: form.company.trim(),
          layout: form.layout,
          show_image: form.show_image,
          enabled: form.enabled,
          subject: form.subject.trim(),
          body: form.body.trim()
        }
      })
      visible.value = false
      ElMessage.success('模板已保存')
      await search()
    } finally {
      saving.value = false
    }
  }

  /** 更新新建目录使用的默认模板。 */
  async function setDefault(row: CatalogTemplate) {
    await request.post({ url: '/api/product/catalog-templates/default', data: { id: row.id } })
    ElMessage.success('已设为默认模板')
    await search()
  }

  /** 确认后移除自定义模板，已有目录保留快照。 */
  async function remove(row: CatalogTemplate) {
    const confirmed = await ElMessageBox.confirm(
      `删除「${row.name}」？已保存的目录仍保留原版式。`,
      '删除模板',
      { type: 'warning', confirmButtonText: '确认删除', cancelButtonText: '取消' }
    ).then(
      () => true,
      () => false
    )
    if (!confirmed) return
    await request.post({ url: '/api/product/catalog-templates/delete', data: { id: row.id } })
    ElMessage.success('模板已删除')
    await search()
  }

  onMounted(search)
</script>
