import request from '@/utils/http'
import type { AppRouteRecord } from '@/types/router'

// 获取系统设置
export function fetchGetSystemSettings() {
  return request.get<Api.SystemManage.SystemSettings>({
    url: '/api/system/settings'
  })
}

// 保存系统设置
export function fetchSaveSystemSettings(
  params: Api.SystemManage.SaveSystemSettingsParams | FormData
) {
  if (params instanceof FormData) {
    return request.post<Record<string, never>>({
      url: '/api/system/settings/save',
      data: params
    })
  }

  return request.post<Record<string, never>>({
    url: '/api/system/settings/save',
    params
  })
}

// 获取组织机构列表
export function fetchGetDepartmentList(params: Api.SystemManage.DepartmentSearchParams) {
  return request.get<Api.SystemManage.DepartmentList>({
    url: '/api/system/departments',
    params
  })
}

// 获取组织机构详情
export function fetchGetDepartmentDetail(id: number) {
  return request.get<Api.SystemManage.DepartmentForm>({
    url: '/api/system/departments/detail',
    params: { id }
  })
}

// 获取组织机构表单选项
export function fetchGetDepartmentOptions() {
  return request.get<Api.SystemManage.DepartmentOptions>({
    url: '/api/system/departments/options'
  })
}

// 保存组织机构
export function fetchSaveDepartment(params: Api.SystemManage.SaveDepartmentParams) {
  return request.post<Record<string, never>>({
    url: '/api/system/departments/save',
    params
  })
}

// 删除组织机构
export function fetchDeleteDepartment(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/system/departments/delete',
    params: { ids }
  })
}

// 获取用户列表
export function fetchGetUserList(params: Api.SystemManage.UserSearchParams) {
  return request.get<Api.SystemManage.UserList>({
    url: '/api/system/users',
    params
  })
}

// 获取用户详情
export function fetchGetUserDetail(id: number) {
  return request.get<Api.SystemManage.UserForm>({
    url: '/api/system/users/detail',
    params: { id }
  })
}

// 获取用户表单选项
export function fetchGetUserOptions() {
  return request.get<Api.SystemManage.UserOptions>({
    url: '/api/system/users/options'
  })
}

// 保存用户
export function fetchSaveUser(params: Api.SystemManage.SaveUserParams | FormData) {
  if (params instanceof FormData) {
    return request.post<{ id: number }>({
      url: '/api/system/users/save',
      data: params
    })
  }

  return request.post<Record<string, never>>({
    url: '/api/system/users/save',
    params
  })
}

// 删除用户
export function fetchDeleteUser(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/system/users/delete',
    params: { ids }
  })
}

// 获取用户登录日志
export function fetchGetUserLogs(params: Api.SystemManage.UserLogSearchParams) {
  return request.get<Api.SystemManage.UserLogList>({
    url: '/api/system/users/logs',
    params
  })
}

// 获取角色列表
export function fetchGetRoleList(params: Api.SystemManage.RoleSearchParams) {
  return request.get<Api.SystemManage.RoleList>({
    url: '/api/system/roles',
    params
  })
}

// 保存角色
export function fetchSaveRole(params: Api.SystemManage.SaveRoleParams) {
  return request.post<{ roleId: number }>({
    url: '/api/system/roles/save',
    params
  })
}

// 删除角色
export function fetchDeleteRole(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/system/roles/delete',
    params: { ids }
  })
}

// 获取角色已授权权限
export function fetchGetRolePermissions(roleId: number) {
  return request.get<Api.SystemManage.RolePermissionResponse>({
    url: '/api/system/roles/permissions',
    params: { roleId }
  })
}

// 保存角色权限
export function saveRoleDataScope(roleId: number, dataScope: string) {
  return request.post({ url: '/api/system/roles/data-scope', data: { roleId, dataScope } })
}

export function fetchSaveRolePermissions(params: Api.SystemManage.SaveRolePermissionParams) {
  return request.post<Record<string, never>>({
    url: '/api/system/roles/permissions/save',
    params
  })
}

// 获取菜单列表
export function fetchGetMenuList() {
  return request.get<AppRouteRecord[]>({
    url: '/api/system/menus'
  })
}

// 获取平台菜单列表
export function fetchGetPlatformMenuList() {
  return request.get<AppRouteRecord[]>({
    url: '/api/platform/system/menus'
  })
}

// 获取权限目录
export function fetchGetPermissionCatalog() {
  return request.get<Api.SystemManage.PermissionPayload>({
    url: '/api/system/permissions'
  })
}
