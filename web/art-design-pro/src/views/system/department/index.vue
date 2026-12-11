<!-- 组织机构页面 -->
<template>
  <div class="art-full-height">
    <ElCard class="art-table-card">
      <ArtTableHeader v-model:columns="columnChecks" :loading="loading" @refresh="refreshData">
        <template #left>
          <ElButton v-auth="'create'" @click="showDialog('add')" v-ripple>创建组织机构</ElButton>
        </template>
      </ArtTableHeader>

      <ArtTable
        :loading="loading"
        :data="treeData"
        :columns="columns"
        row-key="id"
        :tree-props="{ children: 'children' }"
        :show-pagination="false"
      >
      </ArtTable>
    </ElCard>

    <DepartmentDialog
      v-model="dialogVisible"
      :dialog-type="dialogType"
      :department-data="currentDepartmentData"
      @success="refreshData"
    />
  </div>
</template>

<script setup lang="ts">
  import { useTable } from '@/hooks/core/useTable'
  import {
    fetchDeleteDepartment,
    fetchGetDepartmentDetail,
    fetchGetDepartmentList
  } from '@/api/system-manage'
  import DepartmentDialog from './modules/department-dialog.vue'
  import { ElButton, ElMessageBox, ElTag } from 'element-plus'

  defineOptions({ name: 'Department' })

  type DepartmentListItem = Api.SystemManage.DepartmentListItem
  type DepartmentTreeItem = DepartmentListItem & { children?: DepartmentTreeItem[] }

  const dialogType = ref<'add' | 'edit'>('add')
  const dialogVisible = ref(false)
  const currentDepartmentData = ref<Api.SystemManage.DepartmentForm | undefined>(undefined)

  const { columns, columnChecks, data, loading, refreshData } = useTable({
    core: {
      apiFn: fetchGetDepartmentList,
      apiParams: {
        page: 1,
        limit: 20,
        all: 1
      },
      paginationKey: {
        current: 'page',
        size: 'limit'
      },
      columnsFactory: () => [
        { prop: 'id', label: 'ID', width: 80 },
        { prop: 'title', label: '组织机构名称', minWidth: 160, showOverflowTooltip: true },
        {
          prop: 'type',
          label: '类型',
          width: 90,
          formatter: (row) =>
            h(
              ElTag,
              { type: row.type === '公司' ? 'primary' : 'success' },
              () => row.type || '部门'
            )
        },
        { prop: 'pbumen_name', label: '上级机构', minWidth: 140, showOverflowTooltip: true },
        { prop: 'fuzerenname', label: '负责人', minWidth: 120, showOverflowTooltip: true },
        { prop: 'tel', label: '电话', minWidth: 130, showOverflowTooltip: true },
        { prop: 'beizhu', label: '备注', minWidth: 160, showOverflowTooltip: true },
        { prop: 'update_user', label: '更新人', minWidth: 100, showOverflowTooltip: true },
        { prop: 'update_time', label: '更新时间', width: 170, sortable: true },
        {
          prop: 'operation',
          label: '操作',
          width: 150,
          fixed: 'right',
          formatter: (row) =>
            h('div', { class: 'row-actions' }, [
              h(
                ElButton,
                { link: true, type: 'primary', onClick: () => showDialog('edit', row) },
                () => '编辑'
              ),
              h(
                ElButton,
                { link: true, type: 'danger', onClick: () => deleteDepartment(row) },
                () => '删除'
              )
            ])
        }
      ]
    }
  })

  const treeData = computed<DepartmentTreeItem[]>(() => {
    const nodes = new Map<number, DepartmentTreeItem>()
    data.value.forEach((row) => nodes.set(row.id, { ...row, children: [] }))

    const roots: DepartmentTreeItem[] = []
    nodes.forEach((node) => {
      const parent = nodes.get(node.pid)
      if (node.pid > 0 && parent) {
        parent.children?.push(node)
      } else {
        roots.push(node)
      }
    })

    nodes.forEach((node) => {
      if (node.children?.length === 0) delete node.children
    })
    return roots
  })

  const showDialog = async (type: 'add' | 'edit', row?: DepartmentListItem) => {
    dialogType.value = type
    currentDepartmentData.value = undefined
    if (type === 'edit' && row) {
      currentDepartmentData.value = await fetchGetDepartmentDetail(row.id)
    }
    dialogVisible.value = true
  }

  const deleteDepartment = async (row: DepartmentListItem) => {
    try {
      await ElMessageBox.confirm(`确定删除组织机构"${row.title}"吗？`, '删除确认', {
        confirmButtonText: '确定',
        cancelButtonText: '取消',
        type: 'warning'
      })
    } catch {
      ElMessage.info('已取消删除')
      return
    }

    await fetchDeleteDepartment(String(row.id))
    ElMessage.success('组织机构已删除')
    refreshData()
  }
</script>
