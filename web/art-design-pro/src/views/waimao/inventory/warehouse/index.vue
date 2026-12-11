<template>
  <section class="waimao-warehouse-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>仓库管理</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openForm()"
          >新增</ElButton
        >
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in searchFields" :key="field.key" :label="field.label">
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

      <ElTable v-loading="loading" :data="rows" height="560">
        <template #empty>
          <WaimaoPageState
            :type="errorMessage ? 'error' : 'empty'"
            :description="errorMessage"
            @retry="loadRows"
          />
        </template>
        <ElTableColumn prop="warehouse_no" label="仓库编号" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="name" label="名称" min-width="170" show-overflow-tooltip />
        <ElTableColumn prop="contact_name" label="联系人" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="phone" label="联系电话" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="zip_code" label="邮编" min-width="110" show-overflow-tooltip />
        <ElTableColumn prop="address" label="仓库地址" min-width="240" show-overflow-tooltip />
        <ElTableColumn prop="remark" label="备注" min-width="220" show-overflow-tooltip />
        <ElTableColumn
          prop="created_by_name"
          label="创建人"
          min-width="120"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_at" label="创建时间" min-width="170" show-overflow-tooltip />
        <ElTableColumn
          prop="updated_by_name"
          label="更新人"
          min-width="120"
          show-overflow-tooltip
        />
        <ElTableColumn prop="updated_at" label="更新时间" min-width="170" show-overflow-tooltip />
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

    <ElDialog v-model="dialogVisible" :title="`${form.id ? '编辑' : '新增'}仓库`" width="620px">
      <ElForm label-width="92px" :model="form">
        <ElFormItem label="仓库编号">
          <ElInput v-model="form.bianhao" placeholder="留空自动生成" />
        </ElFormItem>
        <ElFormItem label="名称" required>
          <ElInput v-model="form.name" />
        </ElFormItem>
        <ElFormItem label="联系人">
          <ElInput v-model="form.lxr" />
        </ElFormItem>
        <ElFormItem label="联系电话">
          <ElInput v-model="form.tel" />
        </ElFormItem>
        <ElFormItem label="邮编">
          <ElInput v-model="form.youbian" />
        </ElFormItem>
        <ElFormItem label="仓库地址">
          <ElInput v-model="form.address" />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="form.beizhu" type="textarea" :rows="4" />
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
  import {
    WarehouseItem,
    WarehousePayload,
    fetchDeleteWarehouse,
    fetchSaveWarehouse,
    fetchWarehouseList
  } from '@/api/waimao/inventory-warehouse'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useWaimaoPage } from '@/hooks/waimao/useWaimaoPage'

  defineOptions({ name: 'WaimaoInventoryWarehouse' })

  interface SearchField {
    key: keyof WarehousePageFilter
    label: string
  }

  interface WarehousePageFilter {
    bianhao: string
    name: string
    lxr: string
    tel: string
    youbian: string
    address: string
    beizhu: string
  }

  const filters = reactive<WarehousePageFilter>({
    bianhao: '',
    name: '',
    lxr: '',
    tel: '',
    youbian: '',
    address: '',
    beizhu: ''
  })
  const form = reactive<WarehousePayload>({
    id: 0,
    bianhao: '',
    name: '',
    lxr: '',
    tel: '',
    youbian: '',
    address: '',
    beizhu: ''
  })
  const saving = ref(false)
  const dialogVisible = ref(false)
  const { hasAuth } = useAuth()
  const canSave = computed(() => (Number(form.id || 0) > 0 ? hasAuth('update') : hasAuth('create')))

  const searchFields: SearchField[] = [
    { key: 'bianhao', label: '仓库编号' },
    { key: 'name', label: '名称' },
    { key: 'lxr', label: '联系人' },
    { key: 'tel', label: '联系电话' },
    { key: 'youbian', label: '邮编' },
    { key: 'address', label: '仓库地址' },
    { key: 'beizhu', label: '备注' }
  ]

  const { page, rows, total, loading, errorMessage, loadRows, reload, reset } = useWaimaoPage<
    WarehouseItem,
    WarehousePageFilter
  >({
    filters,
    fetcher: fetchWarehouseList,
    resetFilters: () => {
      searchFields.forEach((field) => {
        filters[field.key] = ''
      })
    }
  })

  const openForm = (row?: WarehouseItem) => {
    if (row?.id && !hasAuth('update')) {
      ElMessage.warning('暂无编辑权限')
      return
    }
    if (!row?.id && !hasAuth('create')) {
      ElMessage.warning('暂无新增权限')
      return
    }

    form.id = row?.id ?? 0
    form.bianhao = row?.warehouse_no ?? ''
    form.name = row?.name ?? ''
    form.lxr = row?.contact_name ?? ''
    form.tel = row?.phone ?? ''
    form.youbian = row?.zip_code ?? ''
    form.address = row?.address ?? ''
    form.beizhu = row?.remark ?? ''
    dialogVisible.value = true
  }

  const saveRow = async () => {
    if (!canSave.value) {
      ElMessage.warning('暂无保存权限')
      return
    }

    if (!String(form.name || '').trim()) {
      ElMessage.warning('仓库名称不能为空')
      return
    }

    saving.value = true
    try {
      await fetchSaveWarehouse({
        id: Number(form.id || 0),
        bianhao: String(form.bianhao || '').trim(),
        name: String(form.name || '').trim(),
        lxr: String(form.lxr || '').trim(),
        tel: String(form.tel || '').trim(),
        youbian: String(form.youbian || '').trim(),
        address: String(form.address || '').trim(),
        beizhu: String(form.beizhu || '').trim()
      })
      ElMessage.success('仓库已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    if (!hasAuth('delete')) {
      ElMessage.warning('暂无删除权限')
      return
    }

    try {
      await ElMessageBox.confirm('确认删除这条仓库记录？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteWarehouse(String(id))
    ElMessage.success('仓库已删除')
    loadRows()
  }

  onMounted(loadRows)
</script>

<style lang="scss" scoped>
  .waimao-warehouse-page {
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
  }
</style>
