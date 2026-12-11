<template>
  <section class="waimao-unit-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('update')"
            :disabled="selectedRows.length !== 1"
            :icon="Edit"
            @click="editSelected"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            type="danger"
            plain
            :disabled="selectedRows.length === 0"
            :icon="Delete"
            @click="deleteSelected"
            >删除</ElButton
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

      <ElTable
        v-loading="loading"
        :data="rows"
        row-key="id"
        height="560"
        @selection-change="selectRows"
      >
        <template #empty>
          <WaimaoPageState
            :type="errorMessage ? 'error' : 'empty'"
            :description="errorMessage"
            @retry="loadRows"
          />
        </template>
        <ElTableColumn type="selection" width="48" />
        <ElTableColumn type="index" label="No." width="64" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="column.key === 'remark' ? 220 : 140"
          show-overflow-tooltip
        >
          <template #default="{ row }">{{ formatCell(row, column.key) }}</template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="150" fixed="right">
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

    <WaimaoFormDialog
      v-model="dialogVisible"
      :title="`${form.id ? '编辑' : '新增'}单位`"
      width="560px"
      :loading="detailLoading"
      :saving="saving"
      @confirm="saveRow"
    >
      <ElForm label-width="96px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElInput
            v-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="4"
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
    ProductUnitItem,
    ProductUnitMeta,
    ProductUnitPayload,
    fetchDeleteProductUnit,
    fetchProductUnitDetail,
    fetchProductUnitList,
    fetchProductUnitMeta,
    fetchSaveProductUnit
  } from '@/api/waimao/product-unit'
  import WaimaoFilterBar from '@/components/waimao/WaimaoFilterBar.vue'
  import WaimaoFormDialog from '@/components/waimao/WaimaoFormDialog.vue'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useWaimaoPage } from '@/hooks/waimao/useWaimaoPage'

  defineOptions({ name: 'WaimaoProductUnit' })

  const { hasAuth } = useAuth()

  const filters = reactive<Record<string, string>>({})
  const form = reactive<ProductUnitPayload>({})
  const meta = ref<ProductUnitMeta | null>(null)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)
  const selectedRows = ref<ProductUnitItem[]>([])

  const pageTitle = computed(() => meta.value?.title || '单位')

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = () => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] = ''
    })
  }

  const fillForm = (detail: ProductUnitPayload) => {
    resetForm()
    form.id = Number(detail.id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] = String(detail[field.key] || '')
    })
  }

  const formatCell = (row: ProductUnitItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchProductUnitMeta()
      resetFilters()
      resetForm()
    } finally {
      metaLoading.value = false
    }
  }

  const { page, rows, total, loading, errorMessage, loadRows, reload, reset } = useWaimaoPage<
    ProductUnitItem,
    Record<string, string>
  >({
    filters,
    fetcher: fetchProductUnitList,
    beforeLoad: () => Boolean(meta.value),
    resetFilters
  })

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
  }

  const openForm = async (row?: ProductUnitItem) => {
    resetForm()
    dialogVisible.value = true
    if (!row?.id) {
      return
    }

    detailLoading.value = true
    try {
      const result = await fetchProductUnitDetail(row.id)
      fillForm(result.detail)
    } finally {
      detailLoading.value = false
    }
  }

  const saveRow = async () => {
    if (saving.value) {
      return
    }
    if (!String(form.unit_name || '').trim() || !String(form.unit_code || '').trim()) {
      ElMessage.warning('中文名称和英文名称不能为空')
      return
    }

    saving.value = true
    try {
      await fetchSaveProductUnit({ ...form })
      ElMessage.success('单位已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个单位？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteProductUnit(String(id))
    ElMessage.success('单位已删除')
    loadRows()
  }

  const selectRows = (rows: ProductUnitItem[]) => {
    selectedRows.value = rows
  }

  const editSelected = () => {
    if (selectedRows.value.length === 1) {
      openForm(selectedRows.value[0])
    }
  }

  const deleteSelected = async () => {
    if (selectedRows.value.length === 0) {
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认删除选中的 ${selectedRows.value.length} 个单位？`,
        '删除确认',
        { type: 'warning' }
      )
    } catch {
      return
    }
    await fetchDeleteProductUnit(selectedRows.value.map((row) => row.id).join(','))
    ElMessage.success('单位已删除')
    selectedRows.value = []
    loadRows()
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-unit-page {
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
