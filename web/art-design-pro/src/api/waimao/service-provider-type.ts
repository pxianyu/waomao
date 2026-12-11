import request from '@/utils/http'

export interface ServiceProviderTypeField {
  key: string
  label: string
  type?: 'text' | 'textarea'
}

export interface ServiceProviderTypeMeta {
  title: string
  searchFields: ServiceProviderTypeField[]
  columns: ServiceProviderTypeField[]
  formFields: ServiceProviderTypeField[]
}

export interface ServiceProviderTypeItem {
  [key: string]: string | number | undefined
  id: number
  name: string
  sort?: number
  sortnumber?: number
  beizhu?: string
  create_user?: string
  create_time?: string
  update_user?: string
  update_time?: string
}

export interface ServiceProviderTypePayload {
  [key: string]: string | number | undefined
  id?: number
  name?: string
  sortnumber?: number
  beizhu?: string
}

export type ServiceProviderTypePage = Api.Common.PaginatedResponse<ServiceProviderTypeItem>

export function fetchServiceProviderTypeMeta() {
  return request.get<ServiceProviderTypeMeta>({
    url: '/api/masterdata/service-provider-types/meta'
  })
}

export function fetchServiceProviderTypeList(params: Record<string, string | number>) {
  return request.get<ServiceProviderTypePage>({
    url: '/api/masterdata/service-provider-types',
    params
  })
}

export function fetchSaveServiceProviderType(params: ServiceProviderTypePayload) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/service-provider-types/save',
    params
  })
}

export function fetchDeleteServiceProviderType(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/service-provider-types/delete',
    params: { ids }
  })
}
