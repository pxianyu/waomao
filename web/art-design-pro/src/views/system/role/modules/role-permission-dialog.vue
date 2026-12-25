<template>
  <ElDialog
    v-model="visible"
    title="菜单权限"
    width="1080px"
    align-center
    class="el-dialog-border"
    @close="handleClose"
  >
    <div class="permission-toolbar">
      <ElInput
        v-model="permissionKeyword"
        clearable
        placeholder="搜索模块、页面或权限"
        @input="filterPermissionTree"
      />
      <div class="permission-actions">
        <ElButton @click="setPermissionTreeExpanded(true)">全部展开</ElButton>
        <ElButton @click="setPermissionTreeExpanded(false)">全部收起</ElButton>
        <ElButton @click="toggleSelectAll">
          {{ isSelectAll ? '取消全选' : '全部选择' }}
        </ElButton>
      </div>
    </div>

    <details v-if="!loading && !permissionLoadFailed" class="mb-3">
      <summary class="cursor-pointer">预览已保存角色的菜单</summary>
      <p class="my-2 text-sm"
        >按当前套餐和已保存权限显示。售后入口还受员工可见订单历史影响。修改后请保存并重新打开。</p
      >
      <p v-if="!preview.length">暂无可访问菜单</p>
      <p v-for="group in preview" :key="group.meta.title" class="mb-2">
        <strong>{{ group.meta.title }}</strong> ·
        {{ group.children.map((child) => child.meta.title).join('、') }}
      </p>
    </details>
    <ElTree
      v-if="permissionTree.length > 0"
      ref="treeRef"
      v-loading="loading"
      class="permission-tree"
      :accordion="false"
      :check-on-click-node="false"
      :data="permissionTree"
      :default-expanded-keys="defaultExpandedPermissionKeys"
      :expand-on-click-node="true"
      :filter-node-method="filterPermissionNode"
      :indent="28"
      :props="{
        label: 'label',
        children: 'children',
        class: permissionTreeNodeClass
      }"
      highlight-current
      node-key="key"
      show-checkbox
      @check="handleTreeCheck"
    >
      <template #default="{ node, data }">
        <span class="permission-node" :class="`permission-node--${data.type}`">
          <span class="permission-node__label">{{ node.label }}</span>
          <span
            v-if="data.type === 'root' || data.type === 'module'"
            class="permission-node__count"
          >
            {{ data.permissionCount || 0 }} 项
          </span>
          <span v-if="data.type === 'page'" class="permission-node__type">页面</span>
          <span v-if="data.type === 'permission'" class="permission-node__type">权限</span>
        </span>
      </template>
    </ElTree>

    <ElEmpty v-else v-loading="loading" description="暂无权限目录" />

    <template #footer>
      <ElButton @click="handleClose">取消</ElButton>
      <ElButton
        type="primary"
        :loading="submitting"
        :disabled="permissionLoadFailed || loading"
        @click="savePermission"
      >
        保存
      </ElButton>
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  import type { AppRouteRecord } from '@/types/router'
  import {
    fetchGetPermissionCatalog,
    fetchGetRolePermissions,
    fetchSaveRolePermissions
  } from '@/api/system-manage'
  import {
    allPermissionTreeKeys,
    collectPermissionNodes,
    countPermissionNodes,
    permissionTreeKeysForValues,
    permissionValuesForTreeKeys,
    type PermissionTreeNode
  } from '@/utils/permission-tree'

  type RoleListItem = Api.SystemManage.RoleListItem
  type PermissionPayload = Api.SystemManage.PermissionPayload

  interface PermissionAction {
    title?: string
    authMark?: string
    actionAuthMark?: string
  }

  interface Props {
    modelValue: boolean
    roleData?: RoleListItem
  }

  interface Emits {
    (e: 'update:modelValue', value: boolean): void
    (e: 'success'): void
  }

  const props = withDefaults(defineProps<Props>(), {
    modelValue: false,
    roleData: undefined
  })

  const emit = defineEmits<Emits>()

  const preview = ref<NonNullable<Api.SystemManage.RolePermissionResponse['preview']>>([])
  const treeRef = ref()
  const loading = ref(false)
  const submitting = ref(false)
  const isSelectAll = ref(false)
  const permissionTree = ref<PermissionTreeNode[]>([])
  const checkedPermissionKeys = ref<string[]>([])
  const defaultExpandedPermissionKeys = ref<string[]>([])
  const validPermissionValues = ref(new Set<string>())
  const permissionKeyword = ref('')
  const permissionLoadFailed = ref(false)
  const syncingPermissionChecks = ref(false)

  const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value)
  })

  watch(
    () => props.modelValue,
    async (newVal) => {
      if (newVal) {
        await loadPermissions()
      }
    }
  )

  const permissionNodeValue = (prefix: string, value: string, fallback: number) => {
    return `${prefix}:${value || fallback}`
  }

  const permissionLabel = (title?: string, fallback = '') => {
    const text = (title || fallback).trim()
    const parts = text
      .split('/')
      .map((part) => part.trim())
      .filter(Boolean)
    return parts.length > 0 ? parts[parts.length - 1] : fallback
  }

  const normalizeActionPermission = (pageAuthMark: string, action: PermissionAction) => {
    const authMark = (action.authMark || action.actionAuthMark || '').trim()
    if (!pageAuthMark || !authMark) return ''
    if (authMark.startsWith(`${pageAuthMark}.`) || authMark.startsWith('waimao.')) {
      return authMark
    }
    return `${pageAuthMark}.${authMark}`
  }

  const buildPermissionActions = (
    pageAuthMark: string,
    actions: PermissionAction[],
    validValues: Set<string>,
    parentKey: string
  ) => {
    const leaves: PermissionTreeNode[] = []
    const seen = new Set<string>()

    actions.forEach((action) => {
      const value = normalizeActionPermission(pageAuthMark, action)
      if (!value || seen.has(value)) return
      seen.add(value)
      validValues.add(value)
      leaves.push({
        label: permissionLabel(action.title, value.replace(pageAuthMark + '.', '')),
        key: `${parentKey}:permission:${value}`,
        value,
        permissionKey: value,
        type: 'permission'
      })
    })

    return leaves
  }

  const buildPermissionTree = (catalog: PermissionPayload) => {
    const validValues = new Set<string>()
    const actionMap = new Map<string, PermissionAction[]>()
    ;(catalog.actions || []).forEach((action) => {
      const pageAuthMark = action.pageAuthMark || ''
      if (!pageAuthMark) return
      const actions = actionMap.get(pageAuthMark) || []
      actions.push({
        title: action.title,
        authMark: action.authMark || action.actionAuthMark
      })
      actionMap.set(pageAuthMark, actions)
    })

    const toTreeNode = (
      menu: AppRouteRecord,
      index: number,
      depth: number,
      parentKey: string
    ): PermissionTreeNode | null => {
      const title = String(menu.meta?.title || menu.name || menu.path || `节点${index + 1}`)
      const pageAuthMark = String(menu.meta?.authMark || '')
      const nodeKey = permissionNodeValue(
        pageAuthMark ? 'page' : 'module',
        `${parentKey}:${String(menu.name || menu.path || pageAuthMark || depth)}`,
        index
      )
      const children = (menu.children || [])
        .map((child, childIndex) => toTreeNode(child, childIndex, depth + 1, nodeKey))
        .filter((child): child is PermissionTreeNode => child !== null)

      if (pageAuthMark) {
        validValues.add(pageAuthMark)
        const actionNodes = buildPermissionActions(
          pageAuthMark,
          [
            ...((menu.meta?.authList as PermissionAction[]) || []),
            ...(actionMap.get(pageAuthMark) || [])
          ],
          validValues,
          nodeKey
        )
        return {
          label: title,
          key: nodeKey,
          value: pageAuthMark,
          permissionKey: pageAuthMark,
          type: 'page',
          permissionCount: 1 + actionNodes.length,
          children: actionNodes.length > 0 ? [...actionNodes, ...children] : children
        }
      }

      if (children.length === 0) return null

      return {
        label: title,
        key: nodeKey,
        value: nodeKey,
        type: 'module',
        permissionCount: countPermissionNodes(children),
        children
      }
    }

    const modules = (catalog.menus || [])
      .map((menu, index) => toTreeNode(menu, index, 0, 'root:permissions'))
      .filter((node): node is PermissionTreeNode => node !== null)

    validPermissionValues.value = validValues
    if (modules.length === 0) {
      return []
    }

    return [
      {
        label: '权限目录',
        key: 'root:permissions',
        value: 'root:permissions',
        type: 'root',
        permissionCount: countPermissionNodes(modules),
        children: modules
      }
    ] satisfies PermissionTreeNode[]
  }

  const refreshPermissionTree = async () => {
    await nextTick()
    treeRef.value?.filter(permissionKeyword.value)
    treeRef.value?.setCheckedKeys(
      permissionTreeKeysForValues(permissionTree.value, checkedPermissionKeys.value),
      false
    )
    updateSelectAllState()
  }

  const loadPermissions = async () => {
    if (loading.value) return
    loading.value = true
    permissionLoadFailed.value = false
    checkedPermissionKeys.value = []
    permissionKeyword.value = ''
    treeRef.value?.setCheckedKeys([])

    try {
      const roleId = props.roleData?.roleId || 0
      const [catalog, rolePermissions] = await Promise.all([
        fetchGetPermissionCatalog(),
        roleId > 0
          ? fetchGetRolePermissions(roleId)
          : Promise.resolve<Api.SystemManage.RolePermissionResponse>({
              roleId: 0,
              permissions: []
            })
      ])

      preview.value = rolePermissions.preview ?? []
      permissionTree.value = buildPermissionTree(catalog)
      checkedPermissionKeys.value = (rolePermissions.permissions || []).map(String)
      defaultExpandedPermissionKeys.value = permissionTree.value[0]?.value
        ? [permissionTree.value[0].value]
        : []
      await refreshPermissionTree()
    } catch {
      permissionTree.value = []
      checkedPermissionKeys.value = []
      permissionLoadFailed.value = true
      ElMessage.error('权限加载失败，请重试')
    } finally {
      loading.value = false
    }
  }

  const handleClose = () => {
    visible.value = false
    treeRef.value?.setCheckedKeys([])
    checkedPermissionKeys.value = []
    permissionTree.value = []
    permissionKeyword.value = ''
    permissionLoadFailed.value = false
    isSelectAll.value = false
  }

  const savePermission = async () => {
    if (submitting.value) return
    const roleId = props.roleData?.roleId || 0
    if (roleId <= 0) {
      ElMessage.warning('请选择角色')
      return
    }
    if (permissionLoadFailed.value) {
      ElMessage.warning('权限加载失败，请重新打开后再保存')
      return
    }

    const tree = treeRef.value
    const checkedKeys = tree?.getCheckedKeys?.(false) || []
    const halfCheckedKeys = tree?.getHalfCheckedKeys?.() || []
    const permissions = permissionValuesForTreeKeys(
      permissionTree.value,
      [...checkedKeys, ...halfCheckedKeys],
      validPermissionValues.value
    )

    submitting.value = true
    try {
      await fetchSaveRolePermissions({ roleId, permissions })
      ElMessage.success('角色权限已保存')
      emit('success')
      handleClose()
    } finally {
      submitting.value = false
    }
  }

  const getAllPermissionKeys = (nodes: PermissionTreeNode[]) => {
    return allPermissionTreeKeys(nodes)
  }

  const toggleSelectAll = () => {
    const tree = treeRef.value
    if (!tree) return

    if (!isSelectAll.value) {
      tree.setCheckedKeys(getAllPermissionKeys(permissionTree.value))
    } else {
      tree.setCheckedKeys([])
    }

    updateSelectAllState()
  }

  const handleTreeCheck = (
    data: PermissionTreeNode,
    checkedInfo: { checkedKeys?: Array<string | number> }
  ) => {
    if (syncingPermissionChecks.value || !data.permissionKey) {
      updateSelectAllState()
      return
    }

    const checked = (checkedInfo.checkedKeys || []).map(String).includes(data.key)
    const sharedKeys = new Set(
      data.type === 'page'
        ? collectPermissionNodes([data])
            .map((node) => node.permissionKey)
            .filter((value): value is string => Boolean(value))
        : [data.permissionKey]
    )
    const duplicateNodes = collectPermissionNodes(permissionTree.value).filter(
      (node) => node.permissionKey && sharedKeys.has(node.permissionKey)
    )

    if (duplicateNodes.length > 1) {
      syncingPermissionChecks.value = true
      try {
        duplicateNodes.forEach((node) => {
          treeRef.value?.setChecked(node.key, checked, false)
        })
      } finally {
        syncingPermissionChecks.value = false
      }
    }

    updateSelectAllState()
  }

  const updateSelectAllState = () => {
    const tree = treeRef.value
    if (!tree) {
      isSelectAll.value = false
      return
    }

    const checkedKeys = (tree.getCheckedKeys() || []).map(String)
    const allKeys = getAllPermissionKeys(permissionTree.value)
    isSelectAll.value = allKeys.length > 0 && allKeys.every((key) => checkedKeys.includes(key))
  }

  const filterPermissionNode = (keyword: string, data: Record<string, any>) => {
    const value = keyword.trim().toLowerCase()
    if (!value) return true
    return `${data.label} ${data.value}`.toLowerCase().includes(value)
  }

  const filterPermissionTree = () => {
    treeRef.value?.filter(permissionKeyword.value)
  }

  const permissionTreeNodeClass = (data: Record<string, any>) => {
    return `permission-tree-node--${data.type || 'unknown'}`
  }

  const setPermissionTreeExpanded = (expanded: boolean) => {
    const nodes = treeRef.value?.store?.nodesMap || {}
    Object.values(nodes).forEach((node: any) => {
      node.expanded = expanded
    })
  }
</script>

<style scoped>
  .permission-toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
  }

  .permission-toolbar .el-input {
    width: 320px;
  }

  .permission-actions {
    display: flex;
    gap: 8px;
    align-items: center;
  }

  .permission-tree {
    max-height: 70vh;
    padding: 10px 12px;
    overflow: auto;
    background: var(--el-bg-color);
    border: 1px solid var(--el-border-color-light);
    border-radius: 6px;
  }

  .permission-node {
    display: inline-flex;
    gap: 8px;
    align-items: center;
    width: 100%;
    min-width: 0;
  }

  .permission-node--root,
  .permission-node--module,
  .permission-node--page {
    font-weight: 600;
  }

  .permission-node--permission {
    font-weight: 400;
    color: var(--el-text-color-regular);
  }

  .permission-node__label {
    flex: 0 1 auto;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .permission-node__type,
  .permission-node__count {
    flex: 0 0 auto;
    font-size: 12px;
    font-weight: 400;
    color: var(--el-text-color-secondary);
  }

  :deep(.permission-tree .el-tree-node__content) {
    height: auto;
    min-height: 34px;
    padding: 4px 0;
    border-radius: 4px;
  }

  :deep(.permission-tree .el-tree-node__children) {
    position: relative;
  }

  :deep(.permission-tree .el-tree-node__children::before) {
    position: absolute;
    top: 4px;
    bottom: 8px;
    left: 13px;
    width: 1px;
    content: '';
    background: var(--el-border-color-lighter);
  }

  :deep(.permission-tree .permission-tree-node--root > .el-tree-node__content),
  :deep(.permission-tree .permission-tree-node--module > .el-tree-node__content) {
    margin: 2px 0;
    font-weight: 600;
    color: var(--el-text-color-primary);
    cursor: pointer;
    background: var(--el-fill-color-lighter);
    border: 1px solid var(--el-border-color-extra-light);
  }

  :deep(.permission-tree .permission-tree-node--root > .el-tree-node__content > .el-checkbox),
  :deep(.permission-tree .permission-tree-node--module > .el-tree-node__content > .el-checkbox) {
    display: none;
  }

  :deep(.permission-tree .el-tree-node__content:has(.permission-node--root) > .el-checkbox),
  :deep(.permission-tree .el-tree-node__content:has(.permission-node--module) > .el-checkbox) {
    display: none;
  }
</style>
