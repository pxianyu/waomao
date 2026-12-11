import type { DealerCartImport } from '@/api/dealer'
import type { CustomRequestOptions, HttpError } from '@/http/types'
import { http } from '@/http/http'

interface StaffSession {
  accessToken: string
  expiresAt: number
}

export interface StaffProfile {
  nickname: string
  username: string
  permissions: string[]
  afterSalesEnabled: boolean
  afterSalesVisible: boolean
}

export type StaffDataScope = 'SELF' | 'DEPT' | 'DEPT_AND_CHILD' | 'ALL'

export interface StaffAccess {
  name: string
  department: string | null
  roles: Array<{ id: number, name: string, data_scope: StaffDataScope }>
  customer_count: number | null
  customer_scope: StaffDataScope | null
  order_count: number | null
  direct_order_scope: StaffDataScope | null
  menus: Array<{
    name: string
    meta: { title: string }
    children: Array<{ name: string, meta: { title: string, authList: Array<{ title: string, authMark: string }> } }>
  }>
}

const sessionKey = 'dealerStaffSession'
const staffOptions = { skipDealerAuth: true, hideErrorToast: true }

export function staffSession(): StaffSession | undefined {
  const session = uni.getStorageSync(sessionKey) as StaffSession | undefined
  if (session?.accessToken && session.expiresAt * 1000 > Date.now())
    return session
  uni.removeStorageSync(sessionKey)
}

export async function signInStaff(username: string, password: string) {
  const session = await http.post<StaffSession & { identityType: string }>('/api/merchant/auth/login', { username, password }, undefined, undefined, staffOptions)
  if (session.identityType !== 'tenant_user')
    throw new Error('请使用厂家员工账号')
  uni.setStorageSync(sessionKey, { accessToken: session.accessToken, expiresAt: session.expiresAt })
}

export async function staffRequest<T>(url: string, options: Pick<CustomRequestOptions, 'method' | 'query' | 'data'> = {}) {
  const session = staffSession()
  if (!session)
    throw new Error('员工会话已失效，请重新登录')
  try {
    return await http<T>({ url, ...options, ...staffOptions, header: { Authorization: `Bearer ${session.accessToken}` } })
  }
  catch (error) {
    if ((error as HttpError).statusCode === 401 || (error as HttpError).code === 401)
      uni.removeStorageSync(sessionKey)
    throw error
  }
}

/** 核对员工代客导入，文本和文件使用相同的服务端解析。 */
export async function previewStaffOrderImport(storeId: number, customerId: number, text: string, file?: File) {
  const url = '/api/sales-orders/assisted/import'
  if (!file)
    return staffRequest<DealerCartImport>(url, { method: 'POST', data: { store_id: storeId, customer_id: customerId, text } })
  const session = staffSession()
  if (!session)
    throw new Error('员工会话已失效，请重新登录')

  const options = {
    url,
    files: [{ name: 'file', file }],
    formData: { store_id: String(storeId), customer_id: String(customerId) },
    header: { Authorization: `Bearer ${session.accessToken}` },
    ...staffOptions,
  }
  const response = await new Promise<UniApp.UploadFileSuccessCallbackResult>((resolve, reject) => {
    uni.uploadFile({ ...options, success: resolve, fail: failure => reject(new Error(failure.errMsg)) })
  })
  if (response.statusCode === 401)
    uni.removeStorageSync(sessionKey)
  const result = JSON.parse(response.data) as { code: number, msg: string, data: DealerCartImport }
  if (result.code !== 0)
    throw new Error(result.msg)
  return result.data
}

// #ifdef H5
/** 使用员工会话下载本人提成或已确认工资，复用 API 代理。 */
export async function downloadStaffCompensation(kind: 'events' | 'slips', query: Record<string, string | number>) {
  const session = staffSession()
  if (!session)
    throw new Error('员工会话已失效，请重新登录')

  const options: CustomRequestOptions = {
    url: '/api/dealer-compensation',
    query: { ...query, kind, mine: 1, format: 'xlsx' },
    ...staffOptions,
    responseType: 'arraybuffer',
    header: { Authorization: `Bearer ${session.accessToken}` },
  }
  const response = await uni.request(options)
  if (response.statusCode === 401) {
    uni.removeStorageSync(sessionKey)
    throw new Error('员工会话已失效，请重新登录')
  }
  if (response.statusCode !== 200 || !Object.entries(response.header).some(([name, value]) =>
    name.toLowerCase() === 'content-type' && String(value).includes('spreadsheetml'))) {
    throw new Error('导出失败，请检查权限后重试')
  }
  const url = URL.createObjectURL(new Blob([response.data as ArrayBuffer]))
  const link = document.createElement('a')
  link.href = url
  link.download = kind === 'events' ? '我的提成.xlsx' : '我的收入.xlsx'
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
// #endif

export async function signOutStaff() {
  const session = staffSession()
  try {
    if (session)
      await http.post('/api/merchant/auth/logout', undefined, undefined, { Authorization: `Bearer ${session.accessToken}` }, staffOptions)
  }
  finally {
    uni.removeStorageSync(sessionKey)
  }
}
