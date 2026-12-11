<template>
  <section class="waimao-dict-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ config.title }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="page-actions">
          <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openForm()"
            >新增</ElButton
          >
          <ElButton v-if="hasAuth('update')" :icon="Edit" @click="editSelected">编辑</ElButton>
          <ElButton v-if="hasAuth('delete')" :icon="Delete" @click="deleteSelected">删除</ElButton>
          <ElTooltip v-if="config.showRefresh" content="刷新" placement="top">
            <ElButton :icon="Refresh" circle aria-label="刷新" @click="loadRows" />
          </ElTooltip>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in config.searchFields" :key="field.key" :label="field.label">
          <ElInput
            v-model="filters[field.key]"
            clearable
            :placeholder="`输入${field.label}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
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
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn
          v-for="column in config.columns"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="column.width || 130"
          :sortable="column.sortable ? 'custom' : false"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <div v-if="column.key === 'color'" class="color-cell">
              <span
                class="color-swatch"
                :style="{ backgroundColor: row.color || 'transparent' }"
              ></span>
              <span>{{ row.color || '-' }}</span>
            </div>
            <span v-else>{{ row[column.key] || '-' }}</span>
          </template>
        </ElTableColumn>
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
              @click="openForm(row)"
              >编辑</ElButton
            >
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
      :title="`${form.id ? '编辑' : '新增'}${config.title}`"
      width="560px"
    >
      <ElForm label-width="96px" :model="form">
        <ElFormItem v-for="field in config.formFields" :key="field.key" :label="field.label">
          <div v-if="field.key === 'color'" class="color-field">
            <ElInput v-model="form.color" :maxlength="field.maxLength" placeholder="#RRGGBB" />
            <ElColorPicker v-model="form.color" />
          </div>
          <ElInputNumber
            v-else-if="field.key === 'sort'"
            v-model="form.sort"
            :min="field.min ?? 0"
            :max="field.max"
            controls-position="right"
          />
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="4"
            :maxlength="field.maxLength"
            :show-word-limit="Boolean(field.maxLength)"
          />
          <ElInput
            v-else
            v-model="form[field.key]"
            :type="field.inputType === 'number' ? 'number' : 'text'"
            :maxlength="field.maxLength"
            :show-word-limit="Boolean(field.maxLength)"
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton v-if="canSave" type="primary" :loading="saving" @click="saveRow">保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Edit, Plus, Refresh, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    CustomerDictItem,
    CustomerDictPayload,
    CustomerDictScene,
    fetchCustomerDictList,
    fetchDeleteCustomerDict,
    fetchSaveCustomerDict
  } from '@/api/waimao/customer-dict'

  defineOptions({ name: 'WaimaoCustomerDict' })

  interface DictField {
    key: string
    label: string
    type?: 'text' | 'textarea'
    width?: number
    sortable?: boolean
    maxLength?: number
    min?: number
    max?: number
    required?: boolean
    inputType?: 'text' | 'number' | 'signed-decimal'
  }

  interface DictConfig {
    scene: CustomerDictScene
    title: string
    searchFields: DictField[]
    columns: DictField[]
    formFields: DictField[]
    showRefresh?: boolean
  }

  const route = useRoute()
  const { hasAuth } = useAuth()
  const page = reactive({
    page: 1,
    limit: 10,
    sort_by: '',
    sort_order: 'desc' as 'asc' | 'desc'
  })
  const filters = reactive<Record<string, string>>({})
  const rows = ref<CustomerDictItem[]>([])
  const selectedRows = ref<CustomerDictItem[]>([])
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)
  const form = reactive<CustomerDictPayload>({
    id: 0,
    name: '',
    sort: 0,
    color: '',
    ename: '',
    tel: '',
    time: '',
    beizhu: ''
  })

  const configs: Record<string, DictConfig> = {
    'waimao.page.custom_laiyuan_list': {
      scene: 'source',
      title: '客户来源',
      searchFields: [
        { key: 'name', label: '客户来源' },
        { key: 'beizhu', label: '备注' }
      ],
      columns: [
        { key: 'name', label: '客户来源', width: 180, sortable: true },
        { key: 'beizhu', label: '备注', width: 220, sortable: true },
        { key: 'create_user', label: '创建人', sortable: true },
        { key: 'create_time', label: '创建时间', width: 170, sortable: true },
        { key: 'update_user', label: '更新人', sortable: true },
        { key: 'update_time', label: '更新时间', width: 170, sortable: true }
      ],
      formFields: [
        { key: 'name', label: '客户来源' },
        { key: 'beizhu', label: '类型描述', type: 'textarea' }
      ]
    },
    'waimao.page.custom_jindu_list': {
      scene: 'progress',
      title: '跟进进度',
      searchFields: [
        { key: 'name', label: '跟进进度' },
        { key: 'beizhu', label: '备注' }
      ],
      columns: [
        { key: 'name', label: '跟进进度', width: 180, sortable: true },
        { key: 'sort', label: '顺序', sortable: true },
        { key: 'color', label: '颜色标识', width: 150, sortable: true },
        { key: 'beizhu', label: '备注', width: 220, sortable: true },
        { key: 'create_user', label: '创建人', sortable: true },
        { key: 'create_time', label: '创建时间', width: 170, sortable: true },
        { key: 'update_user', label: '更新人', sortable: true },
        { key: 'update_time', label: '更新时间', width: 170, sortable: true }
      ],
      formFields: [
        { key: 'name', label: '跟进进度', maxLength: 500 },
        { key: 'sort', label: '顺序', min: 1, max: 999 },
        { key: 'color', label: '颜色标识', maxLength: 7 },
        { key: 'beizhu', label: '备注', type: 'textarea', maxLength: 500 }
      ]
    },
    'waimao.page.custom_genzongfangshi_list': {
      scene: 'follow-method',
      title: '跟踪方式',
      showRefresh: true,
      searchFields: [
        { key: 'name', label: '方式名称' },
        { key: 'beizhu', label: '备注' }
      ],
      columns: [
        { key: 'name', label: '方式名称', width: 180, sortable: true },
        { key: 'beizhu', label: '备注', width: 260, sortable: true },
        { key: 'create_user', label: '创建人', sortable: true },
        { key: 'create_time', label: '创建时间', width: 170, sortable: true },
        { key: 'update_user', label: '更新人', sortable: true },
        { key: 'update_time', label: '更新时间', width: 170, sortable: true }
      ],
      formFields: [
        { key: 'name', label: '方式名称', maxLength: 500 },
        { key: 'beizhu', label: '备注', type: 'textarea' }
      ]
    },
    'waimao.page.country_list': {
      scene: 'country',
      title: '国家设置',
      searchFields: [
        { key: 'name', label: '中文名称' },
        { key: 'ename', label: '英文名称' },
        { key: 'tel', label: '区号' },
        { key: 'time', label: '时差' }
      ],
      columns: [
        { key: 'name', label: '中文名称', width: 160, sortable: true },
        { key: 'ename', label: '英文名称', width: 180, sortable: true },
        { key: 'tel', label: '区号', sortable: true },
        { key: 'time', label: '时差', sortable: true },
        { key: 'beizhu', label: '备注', width: 220, sortable: true },
        { key: 'update_time', label: '更新时间', width: 170, sortable: true }
      ],
      formFields: [
        { key: 'name', label: '中文名称', maxLength: 500, required: true },
        { key: 'ename', label: '英文名称', maxLength: 500, required: true },
        { key: 'tel', label: '区号', maxLength: 500, required: true, inputType: 'number' },
        {
          key: 'time',
          label: '时差',
          maxLength: 500,
          required: true,
          inputType: 'signed-decimal'
        },
        { key: 'beizhu', label: '备注', type: 'textarea', maxLength: 500 }
      ]
    }
  }

  const config = computed(
    () => configs[String(route.meta.authMark || '')] || configs['waimao.page.custom_laiyuan_list']
  )
  const canSave = computed(() => (form.id ? hasAuth('update') : hasAuth('create')))

  const loadRows = async () => {
    loading.value = true
    try {
      const result = await fetchCustomerDictList(config.value.scene, { ...page, ...filters })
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

  const handleSelectionChange = (selection: CustomerDictItem[]) => {
    selectedRows.value = selection
  }

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    page.sort_by = order ? prop : ''
    page.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  const reset = () => {
    Object.keys(filters).forEach((key) => {
      filters[key] = ''
    })
    reload()
  }

  const openForm = (row?: CustomerDictItem) => {
    form.id = row?.id ?? 0
    form.name = row?.name ?? ''
    form.sort = row?.sort ?? 0
    form.color = row?.color ?? ''
    form.ename = row?.ename ?? ''
    form.tel = row?.tel ?? ''
    form.time = row?.time ?? ''
    form.beizhu = row?.beizhu ?? ''
    dialogVisible.value = true
  }

  const saveRow = async () => {
    if (!canSave.value) {
      ElMessage.warning('当前账号没有保存权限')
      return
    }
    if (!String(form.name || '').trim()) {
      ElMessage.warning(`${config.value.title}不能为空`)
      return
    }
    for (const field of config.value.formFields) {
      if (field.required && !String(form[field.key] ?? '').trim()) {
        ElMessage.warning(`${field.label}不能为空`)
        return
      }
      if (
        field.inputType === 'signed-decimal' &&
        !/^[+-]?\d+(?:\.\d)?$/.test(String(form[field.key] ?? '').trim())
      ) {
        ElMessage.warning(`${field.label}需要输入正确的数字`)
        return
      }
    }
    const sortField = config.value.formFields.find((field) => field.key === 'sort')
    if (
      sortField &&
      (!Number.isInteger(Number(form.sort)) ||
        Number(form.sort) < (sortField.min ?? 0) ||
        (sortField.max !== undefined && Number(form.sort) > sortField.max))
    ) {
      ElMessage.warning(`顺序必须是 ${sortField.min ?? 0}-${sortField.max ?? '不限'} 的整数`)
      return
    }
    const colorField = config.value.formFields.find((field) => field.key === 'color')
    if (colorField && !/^#[0-9a-f]{6}$/i.test(String(form.color || '').trim())) {
      ElMessage.warning('颜色标识必须是 #RRGGBB 格式')
      return
    }
    saving.value = true
    try {
      await fetchSaveCustomerDict(config.value.scene, form)
      ElMessage.success(`${config.value.title}已保存`)
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const editSelected = () => {
    const row = selectedRows.value[0]
    if (!row) {
      ElMessage.warning('请先点击选择 !')
      return
    }
    openForm(row)
  }

  const deleteSelected = async () => {
    if (!selectedRows.value.length) {
      ElMessage.warning('请先点击选择 !')
      return
    }
    await deleteRows(
      selectedRows.value.map((row) => row.id).join(','),
      `确认删除选中的 ${selectedRows.value.length} 条${config.value.title}？`
    )
  }

  const deleteRow = async (id: number) => {
    if (!hasAuth('delete')) {
      ElMessage.warning('当前账号没有删除权限')
      return
    }
    await deleteRows(String(id), `确认删除这条${config.value.title}？`)
  }

  const deleteRows = async (ids: string, message: string) => {
    try {
      await ElMessageBox.confirm(message, '删除确认', {
        type: 'warning'
      })
    } catch {
      return
    }
    await fetchDeleteCustomerDict(config.value.scene, ids)
    ElMessage.success(`${config.value.title}已删除`)
    loadRows()
  }

  watch(
    () => route.meta.authMark,
    () => {
      page.page = 1
      reset()
    }
  )

  onMounted(loadRows)
</script>

<style lang="scss" scoped>
  .waimao-dict-page {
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

  .page-actions {
    display: flex;
    gap: 8px;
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
