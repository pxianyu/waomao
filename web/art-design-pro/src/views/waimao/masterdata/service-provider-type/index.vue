<template>
  <section class="waimao-service-provider-type-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <ElButton
          v-if="hasAuth('create')"
          type="primary"
          :icon="Plus"
          :disabled="!meta"
          @click="openForm()"
        >
          新增
        </ElButton>
      </div>

      <WaimaoFilterBar
        v-model="filters"
        :fields="meta?.searchFields || []"
        :disabled="!meta"
        @search="reload"
        @reset="reset"
      />

      <ElTable v-loading="loading" :data="rows" height="560">
        <template #empty>
          <WaimaoPageState
            :type="errorMessage ? 'error' : 'empty'"
            :description="errorMessage"
            @retry="loadRows"
          />
        </template>
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">{{ formatCell(row, column.key) }}</template>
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
            >
              编辑
            </ElButton>
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              @click="deleteRow(row.id)"
            >
              删除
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

    <WaimaoFormDialog
      v-model="dialogVisible"
      :title="`${form.id ? '编辑' : '新增'}${pageTitle}`"
      width="560px"
      :saving="saving"
      @confirm="saveRow"
    >
      <ElForm label-width="96px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.key === 'name'"
        >
          <ElInput
            v-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="4"
          />
          <ElInputNumber
            v-else-if="field.key === 'sortnumber'"
            v-model="form.sortnumber"
            :min="0"
            :step="1"
            controls-position="right"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>
    </WaimaoFormDialog>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Edit, Plus } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    ServiceProviderTypeItem,
    ServiceProviderTypeMeta,
    ServiceProviderTypePayload,
    fetchDeleteServiceProviderType,
    fetchSaveServiceProviderType,
    fetchServiceProviderTypeList,
    fetchServiceProviderTypeMeta
  } from '@/api/waimao/service-provider-type'
  import WaimaoFilterBar from '@/components/waimao/WaimaoFilterBar.vue'
  import WaimaoFormDialog from '@/components/waimao/WaimaoFormDialog.vue'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useWaimaoPage } from '@/hooks/waimao/useWaimaoPage'

  defineOptions({ name: 'WaimaoServiceProviderType' })

  const { hasAuth } = useAuth()
  const filters = reactive<Record<string, string>>({})
  const form = reactive<ServiceProviderTypePayload>({})
  const meta = ref<ServiceProviderTypeMeta | null>(null)
  const metaLoading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)

  const pageTitle = computed(() => meta.value?.title || '服务商类型')

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      name: 180,
      beizhu: 240,
      create_user: 120,
      create_time: 170,
      update_user: 120,
      update_time: 170
    }
    return widths[key] || 120
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = (row?: ServiceProviderTypeItem) => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = row?.id ?? 0
    ;(meta.value?.formFields || []).forEach((field) => {
      if (field.key === 'sortnumber') {
        form.sortnumber = Number(row?.sort ?? row?.sortnumber ?? 0)
        return
      }
      form[field.key] = row?.[field.key] ?? ''
    })
  }

  const formatCell = (row: ServiceProviderTypeItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchServiceProviderTypeMeta()
      resetFilters()
      resetForm()
    } finally {
      metaLoading.value = false
    }
  }

  const { page, rows, total, loading, errorMessage, loadRows, reload, reset } = useWaimaoPage<
    ServiceProviderTypeItem,
    Record<string, string>
  >({
    filters,
    fetcher: fetchServiceProviderTypeList,
    beforeLoad: () => Boolean(meta.value),
    resetFilters
  })

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
  }

  const openForm = (row?: ServiceProviderTypeItem) => {
    resetForm(row)
    dialogVisible.value = true
  }

  const saveRow = async () => {
    if (saving.value) {
      return
    }
    if (!String(form.name || '').trim()) {
      ElMessage.warning('服务商类型名称不能为空')
      return
    }

    saving.value = true
    try {
      await fetchSaveServiceProviderType({
        ...form,
        name: String(form.name || '').trim(),
        beizhu: String(form.beizhu || '').trim(),
        sortnumber: Number(form.sortnumber || 0)
      })
      ElMessage.success('服务商类型已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个服务商类型？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteServiceProviderType(String(id))
    ElMessage.success('服务商类型已删除')
    loadRows()
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-service-provider-type-page {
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
  }
</style>
