import request from '@/utils/http'

export interface PlatformPageParams {
  page?: number
  limit?: number
  keyword?: string
  status?: string | number
  packageId?: string | number
}

export interface PlatformTenantForm {
  id?: number
  name: string
  code?: string
  contactName?: string
  contactMobile?: string
  contactEmail?: string
  adminUsername?: string
  adminPassword?: string
  status?: number
  packageId?: number
  packageExpiredAt?: string
}

export interface PlatformPackageForm {
  id?: number
  name: string
  code: string
  description?: string
  durationDays?: number
  isTrial?: number
  price?: number | string
  status?: number
  sort?: number
}

export interface PlatformPermissionCatalog {
  menus: Array<{
    name: string
    meta: { title: string; icon: string }
    children: Array<{
      name: string
      meta: { title: string; authMark: string }
      actions: Array<{ title: string; authMark: string; required: boolean }>
    }>
  }>
}

export interface PlatformDatabaseStatus {
  connectionName: string
  database: string
  tableCount: number
  tables: Array<{
    name: string
    schema: string
    schema_qualified_name: string
    size: number | null
    comment: string | null
    collation: string | null
    engine: string | null
  }>
}

export function fetchPlatformDashboard() {
  return request.get<Record<string, any>>({
    url: '/api/platform/dashboard'
  })
}

export function fetchPlatformTenants(params: PlatformPageParams) {
  return request.get<Api.Common.PaginatedResponse<any>>({
    url: '/api/platform/tenants',
    params
  })
}

export function fetchSavePlatformTenant(params: PlatformTenantForm) {
  return request.post<any>({
    url: '/api/platform/tenants/save',
    params
  })
}

export function fetchUpdatePlatformTenantStatus(id: number, status: number) {
  return request.post<Record<string, never>>({
    url: '/api/platform/tenants/status',
    params: { id, status }
  })
}

export function fetchChangePlatformTenantPackage(params: {
  id: number
  packageId: number
  packageExpiredAt?: string
  remark?: string
}) {
  return request.post<any>({
    url: '/api/platform/tenants/package',
    params
  })
}

export function fetchResetPlatformTenantPassword(id: number, password: string) {
  return request.post<{ tenantId: number; userId: number; username: string }>({
    url: '/api/platform/tenants/reset-password',
    params: { id, password }
  })
}

export function fetchImpersonatePlatformTenant(id: number) {
  return request.post<
    Api.Auth.LoginResponse & { defaultRoute: string; tenant?: any; platformReturnPath?: string }
  >({
    url: `/api/platform/tenants/${id}/impersonate`
  })
}

export function fetchPlatformPackages(params: PlatformPageParams) {
  return request.get<Api.Common.PaginatedResponseWith<any, { options: any[] }>>({
    url: '/api/platform/packages',
    params
  })
}

export function fetchSavePlatformPackage(params: PlatformPackageForm) {
  return request.post<any>({
    url: '/api/platform/packages/save',
    params
  })
}

export function fetchDeletePlatformPackage(id: number) {
  return request.post<Record<string, never>>({
    url: '/api/platform/packages/delete',
    params: { id }
  })
}

export function fetchPlatformPackagePermissions(packageId: number) {
  return request.get<{
    catalog: PlatformPermissionCatalog
    checked: string[]
    checkedActions: string[]
  }>({
    url: '/api/platform/packages/permissions',
    params: { packageId }
  })
}

export function fetchSavePlatformPackagePermissions(
  packageId: number,
  permissions: string[],
  actions: string[]
) {
  return request.post<{ checked: string[] }>({
    url: '/api/platform/packages/permissions/save',
    params: { packageId, permissions, actions }
  })
}

export function fetchPlatformSettings() {
  return request.get<Record<string, string>>({
    url: '/api/platform/settings'
  })
}

export function fetchSavePlatformSettings(params: Record<string, string | number>) {
  return request.post<Record<string, never>>({
    url: '/api/platform/settings/save',
    params
  })
}

export function fetchPlatformDatabaseStatus() {
  return request.get<PlatformDatabaseStatus>({
    url: '/api/platform/maintenance/database-status'
  })
}

export function fetchUpdatePlatformDatabase() {
  return request.post<Record<string, any>>({
    url: '/api/platform/maintenance/database',
    timeout: 10 * 60_000
  })
}

export function fetchUpdatePlatformMenu() {
  return request.post<Record<string, any>>({
    url: '/api/platform/maintenance/menu'
  })
}

export function fetchPlatformOperationLogs(params: PlatformPageParams) {
  return request.get<Api.Common.PaginatedResponse<any>>({
    url: '/api/platform/operation-logs',
    params
  })
}
