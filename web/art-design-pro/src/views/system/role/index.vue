<!-- 角色管理页面 -->
<template>
  <div class="art-full-height">
    <h1 class="mb-3 text-xl font-semibold">{{ route.meta.title }}</h1>
    <RoleSearch
      v-show="showSearchBar"
      v-model="searchForm"
      @search="handleSearch"
      @reset="resetSearchParams"
    ></RoleSearch>

    <ElCard class="art-table-card" :style="{ 'margin-top': showSearchBar ? '12px' : '0' }">
      <ArtTableHeader
        v-model:columns="columnChecks"
        v-model:showSearchBar="showSearchBar"
        :loading="loading"
        @refresh="refreshData"
      >
        <template #left>
          <ElSpace wrap>
            <ElButton v-if="!scopePage && hasAuth('create')" @click="showDialog('add')" v-ripple>
              新增角色
            </ElButton>
          </ElSpace>
        </template>
      </ArtTableHeader>

      <!-- 表格 -->
      <ArtTable
        :loading="loading"
        :data="data"
        :columns="columns"
        :pagination="pagination"
        @pagination:size-change="handleSizeChange"
        @pagination:current-change="handleCurrentChange"
      >
      </ArtTable>
    </ElCard>

    <!-- 角色编辑弹窗 -->
    <RoleEditDialog
      v-model="dialogVisible"
      :dialog-type="dialogType"
      :role-data="currentRoleData"
      :scope-only="scopePage"
      @success="refreshData"
    />

    <!-- 菜单权限弹窗 -->
    <RolePermissionDialog
      v-model="permissionDialog"
      :role-data="currentRoleData"
      @success="refreshData"
    />
  </div>
</template>

<script setup lang="ts">
  import { useTable } from '@/hooks/core/useTable'
  import { fetchDeleteRole, fetchGetRoleList } from '@/api/system-manage'
  import RoleSearch from './modules/role-search.vue'
  import RoleEditDialog from './modules/role-edit-dialog.vue'
  import RolePermissionDialog from './modules/role-permission-dialog.vue'
  import { ElButton, ElTag, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'

  defineOptions({ name: 'Role' })

  const route = useRoute()
  const scopePage = route.meta.dmsSection === 'data-permissions'
  const scopeLabels = {
    SELF: '仅本人',
    DEPT: '本部门',
    DEPT_AND_CHILD: '本部门及下级',
    ALL: '全部数据'
  }
  type RoleListItem = Api.SystemManage.RoleListItem
  const protectedRoleTip = '租户超级管理员角色不可更改'
  type RoleSearchFormParams = Api.SystemManage.RoleSearchParams & {
    daterange?: string[]
  }

  // 搜索表单
  const searchForm = ref<RoleSearchFormParams>({
    roleName: undefined,
    roleCode: undefined,
    description: undefined,
    enabled: undefined,
    daterange: undefined
  })

  const showSearchBar = ref(false)

  const dialogVisible = ref(false)
  const permissionDialog = ref(false)
  const currentRoleData = ref<RoleListItem | undefined>(undefined)
  const { hasAuth } = useAuth()

  const {
    columns,
    columnChecks,
    data,
    loading,
    pagination,
    getData,
    replaceSearchParams,
    resetSearchParams,
    handleSizeChange,
    handleCurrentChange,
    refreshData
  } = useTable({
    // 核心配置
    core: {
      apiFn: fetchGetRoleList,
      apiParams: {
        page: 1,
        limit: 20
      },
      paginationKey: {
        current: 'page',
        size: 'limit'
      },
      // 排除 apiParams 中的属性
      excludeParams: ['daterange'],
      columnsFactory: () => [
        {
          prop: 'roleId',
          label: '角色ID',
          width: 100
        },
        {
          prop: 'roleName',
          label: '角色名称',
          minWidth: 120
        },
        {
          prop: 'roleCode',
          label: '角色编码',
          minWidth: 120
        },
        {
          prop: 'description',
          label: '角色描述',
          minWidth: 150,
          showOverflowTooltip: true
        },
        {
          prop: 'enabled',
          label: '角色状态',
          width: 100,
          formatter: (row) => {
            const statusConfig = row.enabled
              ? { type: 'success', text: '启用' }
              : { type: 'warning', text: '禁用' }
            return h(
              ElTag,
              { type: statusConfig.type as 'success' | 'warning' },
              () => statusConfig.text
            )
          }
        },
        {
          prop: 'dataScope',
          label: '数据范围',
          minWidth: 140,
          formatter: (row: RoleListItem) => scopeLabels[row.dataScope as keyof typeof scopeLabels]
        },
        {
          prop: 'createTime',
          label: '创建日期',
          width: 180,
          sortable: true
        },
        {
          prop: 'operation',
          label: '操作',
          width: 190,
          fixed: 'right',
          formatter: (row) => {
            if (scopePage) {
              return hasAuth('update')
                ? h(
                    ElButton,
                    {
                      link: true,
                      type: 'primary',
                      disabled: row.protectedRole,
                      title: row.protectedRole ? protectedRoleTip : undefined,
                      onClick: () => showDialog('edit', row)
                    },
                    () => '设置范围'
                  )
                : ''
            }
            const actions = []
            if (hasAuth('update')) {
              actions.push(
                h(
                  ElButton,
                  {
                    link: true,
                    type: 'primary',
                    disabled: row.protectedRole,
                    title: row.protectedRole ? protectedRoleTip : undefined,
                    onClick: () => showPermissionDialog(row)
                  },
                  () => '权限'
                ),
                h(
                  ElButton,
                  {
                    link: true,
                    type: 'primary',
                    disabled: row.protectedRole,
                    title: row.protectedRole ? protectedRoleTip : undefined,
                    onClick: () => showDialog('edit', row)
                  },
                  () => '编辑'
                )
              )
            }
            if (hasAuth('delete')) {
              actions.push(
                h(
                  ElButton,
                  {
                    link: true,
                    type: 'danger',
                    disabled: row.protectedRole,
                    title: row.protectedRole ? protectedRoleTip : undefined,
                    onClick: () => deleteRole(row)
                  },
                  () => '删除'
                )
              )
            }
            return h('div', actions)
          }
        }
      ]
    }
  })

  const dialogType = ref<'add' | 'edit'>('add')

  const showDialog = (type: 'add' | 'edit', row?: RoleListItem) => {
    dialogVisible.value = true
    dialogType.value = type
    currentRoleData.value = row
  }

  /**
   * 搜索处理
   * @param params 搜索参数
   */
  const handleSearch = (params: RoleSearchFormParams) => {
    // 处理日期区间参数，把 daterange 转换为 startTime 和 endTime
    const { daterange, ...filtersParams } = params
    const [startTime, endTime] = Array.isArray(daterange) ? daterange : [null, null]

    replaceSearchParams({ ...filtersParams, startTime, endTime })
    getData()
  }

  const showPermissionDialog = (row?: RoleListItem) => {
    permissionDialog.value = true
    currentRoleData.value = row
  }

  const deleteRole = async (row: RoleListItem) => {
    try {
      await ElMessageBox.confirm(`确定删除角色"${row.roleName}"吗？此操作不可恢复！`, '删除确认', {
        confirmButtonText: '确定',
        cancelButtonText: '取消',
        type: 'warning'
      })
    } catch {
      ElMessage.info('已取消删除')
      return
    }

    await fetchDeleteRole(String(row.roleId))
    ElMessage.success('角色已删除')
    refreshData()
  }
</script>
