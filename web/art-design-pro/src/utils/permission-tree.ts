export interface PermissionActionLike {
  title?: string
  authMark?: string
  actionAuthMark?: string
  pageAuthMark?: string
}

export interface PermissionMenuLike {
  name?: string
  path?: string
  meta?: {
    title?: string
    authMark?: string
    authList?: PermissionActionLike[]
  }
  children?: PermissionMenuLike[]
}

export interface PermissionCatalogLike {
  menus?: PermissionMenuLike[]
  actions?: PermissionActionLike[]
}

export interface PermissionTreeNode {
  label: string
  key: string
  value: string
  permissionKey?: string
  type: 'root' | 'module' | 'page' | 'permission'
  permissionCount?: number
  children?: PermissionTreeNode[]
}

export interface PermissionTreeBuildResult {
  tree: PermissionTreeNode[]
  validPermissionValues: Set<string>
}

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

const normalizeActionPermission = (pageAuthMark: string, action: PermissionActionLike) => {
  const authMark = (action.authMark || action.actionAuthMark || '').trim()
  if (!pageAuthMark || !authMark) return ''
  if (authMark.startsWith(`${pageAuthMark}.`) || authMark.startsWith('waimao.')) {
    return authMark
  }
  return `${pageAuthMark}.${authMark}`
}

const buildPermissionActions = (
  pageAuthMark: string,
  actions: PermissionActionLike[],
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

export const collectPermissionNodes = (nodes: PermissionTreeNode[]): PermissionTreeNode[] => {
  return nodes.flatMap((node) => [
    node,
    ...(node.children ? collectPermissionNodes(node.children) : [])
  ])
}

export const countPermissionNodes = (nodes: PermissionTreeNode[]) => {
  return new Set(
    collectPermissionNodes(nodes)
      .map((node) => node.permissionKey)
      .filter((value): value is string => Boolean(value))
  ).size
}

export const buildPermissionTree = (catalog: PermissionCatalogLike): PermissionTreeBuildResult => {
  const validPermissionValues = new Set<string>()
  const actionMap = new Map<string, PermissionActionLike[]>()

  ;(catalog.actions || []).forEach((action) => {
    const pageAuthMark = action.pageAuthMark || ''
    if (!pageAuthMark) return
    const actions = actionMap.get(pageAuthMark) || []
    actions.push(action)
    actionMap.set(pageAuthMark, actions)
  })

  const toTreeNode = (
    menu: PermissionMenuLike,
    index: number,
    depth: number,
    parentKey: string
  ): PermissionTreeNode | null => {
    const title = String(menu.meta?.title || menu.name || menu.path || `节点${index + 1}`)
    const pageAuthMark = menu.meta?.authMark || ''
    const prefix = pageAuthMark ? 'page' : 'module'
    const identity = menu.name || menu.path || pageAuthMark || String(depth)
    const nodeKey = permissionNodeValue(prefix, `${parentKey}:${identity}`, index)
    const children = (menu.children || [])
      .map((child, childIndex) => toTreeNode(child, childIndex, depth + 1, nodeKey))
      .filter((child): child is PermissionTreeNode => child !== null)

    if (pageAuthMark) {
      validPermissionValues.add(pageAuthMark)
      const actionNodes = buildPermissionActions(
        pageAuthMark,
        [...(menu.meta?.authList || []), ...(actionMap.get(pageAuthMark) || [])],
        validPermissionValues,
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

  if (modules.length === 0) {
    return { tree: [], validPermissionValues }
  }

  return {
    tree: [
      {
        label: '权限目录',
        key: 'root:permissions',
        value: 'root:permissions',
        type: 'root',
        permissionCount: countPermissionNodes(modules),
        children: modules
      }
    ],
    validPermissionValues
  }
}

export const permissionTreeKeysForValues = (nodes: PermissionTreeNode[], values: string[]) => {
  const expected = new Set(values)
  return collectPermissionNodes(nodes)
    .filter(
      (node) => !node.children?.length && node.permissionKey && expected.has(node.permissionKey)
    )
    .map((node) => node.key)
}

export const permissionValuesForTreeKeys = (
  nodes: PermissionTreeNode[],
  keys: unknown[],
  validPermissionValues: Set<string>
) => {
  const selected = new Set(keys.map(String))
  return Array.from(
    new Set(
      collectPermissionNodes(nodes)
        .filter((node) => selected.has(node.key) && node.permissionKey)
        .map((node) => node.permissionKey as string)
    )
  ).filter((value) => validPermissionValues.has(value))
}

export const allPermissionTreeKeys = (nodes: PermissionTreeNode[]) => {
  return collectPermissionNodes(nodes)
    .filter((node) => node.permissionKey)
    .map((node) => node.key)
}
