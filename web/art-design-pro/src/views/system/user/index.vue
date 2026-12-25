<!-- 用户管理页面 -->
<template>
  <div class="art-full-height">
    <UserSearch
      v-show="showSearchBar"
      v-model="searchForm"
      @search="handleSearch"
      @reset="resetSearchParams"
    ></UserSearch>

    <ElCard class="art-table-card" :style="{ 'margin-top': showSearchBar ? '12px' : '0' }">
      <ArtTableHeader
        v-model:columns="columnChecks"
        v-model:showSearchBar="showSearchBar"
        :loading="loading"
        @refresh="refreshData"
      >
        <template #left>
          <ElSpace wrap>
            <ElButton v-auth="'create'" @click="showDialog('add')" v-ripple>新增用户</ElButton>
            <ElButton v-auth="'log'" @click="showLogDialog" v-ripple>登录日志</ElButton>
          </ElSpace>
        </template>
      </ArtTableHeader>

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

    <UserDialog
      v-model="dialogVisible"
      :dialog-type="dialogType"
      :user-data="currentUserData"
      @success="refreshData"
    />

    <ElDialog
      v-model="logDialogVisible"
      title="用户登录日志"
      width="min(900px, calc(100vw - 32px))"
    >
      <ArtTable
        :loading="logLoading"
        :data="logData"
        :columns="logColumns"
        :pagination="logPagination"
        @pagination:size-change="handleLogSizeChange"
        @pagination:current-change="handleLogCurrentChange"
      />
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { useTable } from '@/hooks/core/useTable'
  import {
    fetchDeleteUser,
    fetchGetUserDetail,
    fetchGetUserList,
    fetchGetUserLogs
  } from '@/api/system-manage'
  import UserSearch from './modules/user-search.vue'
  import UserDialog from './modules/user-dialog.vue'
  import { ElAvatar, ElButton, ElMessageBox, ElTag } from 'element-plus'

  defineOptions({ name: 'User' })

  const router = useRouter()
  type UserListItem = Api.SystemManage.UserListItem

  const searchForm = ref<Api.SystemManage.UserSearchParams>({
    username: undefined,
    name: undefined
  })

  const showSearchBar = ref(false)
  const dialogType = ref<'add' | 'edit'>('add')
  const dialogVisible = ref(false)
  const currentUserData = ref<Api.SystemManage.UserForm | undefined>(undefined)
  const logDialogVisible = ref(false)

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
    core: {
      apiFn: fetchGetUserList,
      apiParams: {
        page: 1,
        limit: 20
      },
      paginationKey: {
        current: 'page',
        size: 'limit'
      },
      columnsFactory: () => [
        { prop: 'id', label: 'ID', width: 80 },
        {
          prop: 'head',
          label: '头像',
          width: 76,
          formatter: (row) => h(ElAvatar, { size: 34, shape: 'square', src: row.head || undefined })
        },
        { prop: 'username', label: '账号', minWidth: 130 },
        { prop: 'name', label: '姓名', minWidth: 120 },
        { prop: 'tel', label: '手机号', minWidth: 130 },
        { prop: 'email', label: '邮箱', minWidth: 180, showOverflowTooltip: true },
        { prop: 'bumen_id', label: '部门', minWidth: 130, showOverflowTooltip: true },
        { prop: 'juese_id', label: '角色', minWidth: 130, showOverflowTooltip: true },
        {
          prop: 'flg',
          label: '启用',
          width: 90,
          formatter: (row) =>
            h(ElTag, { type: row.flg === '是' ? 'success' : 'warning' }, () => row.flg || '否')
        },
        { prop: 'beizhu', label: '备注', minWidth: 150, showOverflowTooltip: true },
        { prop: 'create_user', label: '创建人', minWidth: 110 },
        { prop: 'create_time', label: '创建时间', width: 170, sortable: true },
        { prop: 'update_user', label: '更新人', minWidth: 110 },
        { prop: 'update_time', label: '更新时间', width: 170, sortable: true },
        {
          prop: 'operation',
          label: '操作',
          width: router.hasRoute('DmsDealers') ? 230 : 150,
          fixed: 'right',
          formatter: (row) =>
            h('div', { class: 'row-actions' }, [
              router.hasRoute('DmsDealers')
                ? h(
                    ElButton,
                    {
                      link: true,
                      type: 'primary',
                      onClick: () =>
                        router.push({ name: 'DmsDealers', query: { handover: String(row.id) } })
                    },
                    () => '客户交接'
                  )
                : null,
              h(
                ElButton,
                { link: true, type: 'primary', onClick: () => showDialog('edit', row) },
                () => '编辑'
              ),
              h(
                ElButton,
                {
                  link: true,
                  type: 'danger',
                  disabled: row.protectedUser,
                  title: row.protectedUser ? '当前登录用户不能删除' : undefined,
                  onClick: () => deleteUser(row)
                },
                () => '删除'
              )
            ])
        }
      ]
    }
  })

  const {
    columns: logColumns,
    data: logData,
    loading: logLoading,
    pagination: logPagination,
    getData: getLogData,
    handleSizeChange: handleLogSizeChange,
    handleCurrentChange: handleLogCurrentChange
  } = useTable({
    core: {
      apiFn: fetchGetUserLogs,
      apiParams: {
        page: 1,
        limit: 20
      },
      immediate: false,
      paginationKey: {
        current: 'page',
        size: 'limit'
      },
      columnsFactory: () => [
        { prop: 'id', label: 'ID', width: 80 },
        { prop: 'username', label: '账号', minWidth: 140 },
        { prop: 'name', label: '姓名', minWidth: 120 },
        { prop: 'login_ip', label: '登录 IP', minWidth: 140 },
        { prop: 'login_time', label: '登录时间', width: 180 }
      ]
    }
  })

  const handleSearch = (params: Api.SystemManage.UserSearchParams) => {
    replaceSearchParams(params)
    getData()
  }

  const showDialog = async (type: 'add' | 'edit', row?: UserListItem) => {
    dialogType.value = type
    currentUserData.value = undefined
    if (type === 'edit' && row) {
      currentUserData.value = await fetchGetUserDetail(row.id)
    }
    dialogVisible.value = true
  }

  const deleteUser = async (row: UserListItem) => {
    try {
      await ElMessageBox.confirm(
        `请先核对客户交接、未结订单与待办。确定删除用户"${row.username}"吗？`,
        '删除确认',
        {
          confirmButtonText: '确定',
          cancelButtonText: '取消',
          type: 'warning'
        }
      )
    } catch {
      ElMessage.info('已取消删除')
      return
    }

    await fetchDeleteUser(String(row.id))
    ElMessage.success('用户已删除')
    refreshData()
  }

  const showLogDialog = () => {
    logDialogVisible.value = true
    getLogData()
  }
</script>
