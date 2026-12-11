import request from '@/utils/http'

export type CustomerDictScene = 'source' | 'progress' | 'follow-method' | 'country'

export interface CustomerDictPageParams {
  page?: number
  limit?: number
  name?: string
  beizhu?: string
  ename?: string
  tel?: string
  time?: string
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface CustomerDictItem {
  [key: string]: string | number | undefined
  id: number
  name: string
  sort?: number
  color?: string
  ename?: string
  tel?: string
  time?: string
  beizhu?: string
  create_user?: string
  create_time?: string
  update_user?: string
  update_time: string
}

export interface CustomerDictPayload {
  [key: string]: string | number | undefined
  id?: number
  name: string
  sort?: number
  color?: string
  ename?: string
  tel?: string
  time?: string
  beizhu?: string
}

export type CustomerDictPage = Api.Common.PaginatedResponse<CustomerDictItem>

export function fetchCustomerDictList(scene: CustomerDictScene, params: CustomerDictPageParams) {
  return request.get<CustomerDictPage>({
    url: `/api/customer/dicts/${scene}`,
    params
  })
}

export function fetchSaveCustomerDict(scene: CustomerDictScene, params: CustomerDictPayload) {
  return request.post<Record<string, never>>({
    url: `/api/customer/dicts/${scene}/save`,
    params
  })
}

export function fetchDeleteCustomerDict(scene: CustomerDictScene, ids: string) {
  return request.post<Record<string, never>>({
    url: `/api/customer/dicts/${scene}/delete`,
    params: { ids }
  })
}
